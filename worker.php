<?php
/**
 * Worker de Facturación Electrónica para Nubefact
 * Ejecuta un bucle infinito procesando comprobantes pendientes.
 * Compatible con PHP 7.0+
 */

// Evitar límite de tiempo de ejecución
set_time_limit(0);

require_once __DIR__ . '/db.php';

// Cargar configuración
$config = require __DIR__ . '/config.php';
$interval = $config['worker']['intervalo_segundos'];
$maxAttempts = $config['worker']['intentos_maximos'];
$logPath = $config['worker']['log_path'];

// Función para escribir en el archivo de log
function writeLog($message) {
    global $logPath;
    $timestamp = date('Y-m-d H:i:s');
    $logLine = "[$timestamp] $message" . PHP_EOL;
    file_put_contents($logPath, $logLine, FILE_APPEND);
    echo $logLine; // También imprimir en consola
}

writeLog("Iniciando Worker de Facturación Electrónica...");

while (true) {
    try {
        // 1. Buscar una venta pendiente en la cola
        $sql = "SELECT * FROM cola_facturacion 
                WHERE estado = 'pendiente' OR (estado = 'error' AND intentos < :max_attempts) 
                ORDER BY id ASC LIMIT 1";
        $stmt = DBConnection::query($sql, ['max_attempts' => $maxAttempts]);
        $job = $stmt->fetch();

        if ($job) {
            $jobId = $job['id'];
            $ventaId = $job['venta_id'];
            $attempts = $job['intentos'] + 1;

            writeLog("Procesando cola ID $jobId (Venta ID $ventaId), intento $attempts...");

            // 2. Marcar como procesando e incrementar intentos
            $sqlUpdateJob = "UPDATE cola_facturacion SET estado = 'procesando', intentos = :intentos WHERE id = :id";
            DBConnection::query($sqlUpdateJob, ['intentos' => $attempts, 'id' => $jobId]);

            // 3. Obtener datos de la venta, cliente e ítems
            $processedSuccessfully = processSale($ventaId, $config['nubefact'], $jobId);

            if ($processedSuccessfully) {
                // Marcar como procesado
                $sqlUpdateJobSuccess = "UPDATE cola_facturacion SET estado = 'procesado', error_mensaje = NULL WHERE id = :id";
                DBConnection::query($sqlUpdateJobSuccess, ['id' => $jobId]);
                writeLog("Venta ID $ventaId procesada con éxito.");
            } else {
                // El error fue guardado por la función processSale
                writeLog("Fallo al procesar Venta ID $ventaId.");
                if ($attempts >= $maxAttempts) {
                    require_once __DIR__ . '/AlertSystem.php';
                    AlertSystem::enviarAlertaError($ventaId, "Revisar Dashboard. Rebasó el límite de intentos.");
                }
            }
        }
    } catch (Exception $e) {
        writeLog("Error en el ciclo del worker: " . $e->getMessage());
        // Destruir la instancia de BD por si el error fue por pérdida de conexión (MySQL server has gone away)
        DBConnection::destroyInstance();
    }

    // Limpiar memoria para evitar Memory Leaks en procesos de larga duración (PHP 7+)
    if (function_exists('gc_collect_cycles')) {
        gc_collect_cycles();
    }

    // Esperar el intervalo configurado
    sleep($interval);
}

/**
 * Procesa la venta: obtiene los datos, arma el JSON y lo envía a Nubefact
 */
function processSale($ventaId, $nubefactConfig, $jobId) {
    try {
        $db = DBConnection::getInstance()->getConnection();

        // 1. Obtener cabecera de la venta
        $sqlVenta = "SELECT * FROM tb043_venta WHERE I043ID_VENTA = :venta_id";
        $stmtVenta = $db->prepare($sqlVenta);
        $stmtVenta->execute(['venta_id' => $ventaId]);
        $venta = $stmtVenta->fetch();

        if (!$venta) {
            throw new Exception("No existe la venta en tb043_venta");
        }

        // 2. Obtener datos del cliente
        $clienteId = $venta['I052ID_CLIENTE_VENTA'];
        $sqlCliente = "SELECT * FROM tb052_cliente_venta WHERE I052ID_CLIENTE_VENTA = :cliente_id";
        $stmtCliente = $db->prepare($sqlCliente);
        $stmtCliente->execute(['cliente_id' => $clienteId]);
        $cliente = $stmtCliente->fetch();

        if (!$cliente) {
            throw new Exception("No existe el cliente asignado a la venta");
        }

        // 3. Obtener detalle del pedido (productos)
        $pedidoId = $venta['I050ID_PEDIDO'];
        $sqlDetalle = "SELECT * FROM tb051_pedido_detalle WHERE I050ID_PEDIDO = :pedido_id";
        $stmtDetalle = $db->prepare($sqlDetalle);
        $stmtDetalle->execute(['pedido_id' => $pedidoId]);
        $itemsData = $stmtDetalle->fetchAll();

        if (empty($itemsData)) {
            throw new Exception("El pedido asociado a la venta no tiene ítems en tb051_pedido_detalle");
        }

        // 4. Determinar tipo de comprobante (1 = Factura, 2 = Boleta)
        $tipoComprobante = 2; // Boleta por defecto
        $tipoVentaRaw = strtoupper(trim($venta['T043TIPO']));
        if ($tipoVentaRaw === 'FACTURA' || $venta['I044ID_TIPO_VENTA'] == 1 || strpos(strtoupper($venta['T043SERIE']), 'F') === 0) {
            $tipoComprobante = 1;
        }

        // Determinar tipo de documento del cliente (1 = DNI, 6 = RUC, 0 = Sin Documento)
        $docNumero = trim($cliente['V052NUMERO_DOC']);
        $docTipo = 0; // Sin documento por defecto
        if (strlen($docNumero) == 8) {
            $docTipo = 1; // DNI
        } elseif (strlen($docNumero) == 11) {
            $docTipo = 6; // RUC
        }

        // Si es Factura, el RUC es obligatorio
        if ($tipoComprobante == 1 && $docTipo != 6) {
            throw new Exception("Comprobante es FACTURA pero el cliente no tiene un RUC válido (11 dígitos).");
        }

        // 5. Mapear ítems del comprobante
        $items = [];
        foreach ($itemsData as $item) {
            $cantidad = (float) $item['I051CANTIDAD'];
            $precioUnitario = (float) $item['D051PRECIO'];

            // Calcular valores unitarios e IGV (asumiendo IGV 18% incluido)
            $valorUnitario = round($precioUnitario / 1.18, 2);
            $igvItem = round($precioUnitario - $valorUnitario, 2);
            $subtotal = round($valorUnitario * $cantidad, 2);
            $total = round($precioUnitario * $cantidad, 2);

            $items[] = [
                'unidad_de_medida'          => 'NIU',
                'codigo'                    => 'PROD-' . $item['I051ID_PEDIDO_DETALLE'],
                'descripcion'               => $item['V051NOMBRE'],
                'cantidad'                  => $cantidad,
                'valor_unitario'            => $valorUnitario,
                'precio_unitario'           => $precioUnitario,
                'subtotal'                  => $subtotal,
                'tipo_de_igv'               => 1, // Gravado - Operación Onerosa
                'igv'                       => $igvItem,
                'total'                     => $total,
                'anticipo_regularizacion'   => false,
            ];
        }

        // 6. Armar JSON para Nubefact
        $totalVenta = (float) $venta['D043TOTAL'];
        $totalIgv = (float) $venta['I043IGV'];
        $subtotalVenta = (float) $venta['D043SUBTOTAL'];
        $totalDescuento = (float) $venta['D043DSCT'];

        $payload = [
            'operacion'                 => 'generar_comprobante',
            'tipo_de_comprobante'       => $tipoComprobante,
            'serie'                     => trim($venta['T043SERIE']),
            'numero'                    => (int) $venta['T043NUMERO'],
            'sunat_transaction'         => 1, // Venta interna
            'cliente_tipo_de_documento' => $docTipo,
            'cliente_numero_de_documento'=> $docNumero ?: '00000000',
            'cliente_denominacion'      => trim($cliente['V052RAZON_SOCIAL']) ?: 'CLIENTE VARIOS',
            'cliente_direccion'         => trim($cliente['V052DIRECCION']) ?: '-',
            'cliente_email'             => trim($cliente['V052CORREO']) ?: null,
            'fecha_de_emision'          => date('Y-m-d', strtotime($venta['F043FECHA'])),
            'moneda'                    => 1, // Soles
            'porcentaje_igv'            => 18.00,
            'total_descuento'           => $totalDescuento ?: 0.00,
            'total_igv'                 => $totalIgv ?: round($totalVenta - ($totalVenta / 1.18), 2),
            'total_gravada'             => $subtotalVenta ?: round($totalVenta / 1.18, 2),
            'total_venta'               => $totalVenta,
            'enviar_a_delosi'           => false,
            'items'                     => $items,
        ];

        // 7. Enviar petición a Nubefact usando cURL
        writeLog("Enviando petición HTTP a Nubefact: " . $nubefactConfig['ruta']);
        $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE);

        $ch = curl_init($nubefactConfig['ruta']);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $jsonPayload);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15); // Timeout de 15 segundos para no colgar el worker
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Authorization: Token token="' . $nubefactConfig['token'] . '"'
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            throw new Exception("Error de conexión cURL: " . $curlError);
        }

        if ($httpCode != 200) {
            throw new Exception("El API de Nubefact respondió con código HTTP $httpCode. Respuesta: " . $response);
        }

        $result = json_decode($response, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception("Error al decodificar respuesta JSON de Nubefact: " . json_last_error_msg() . ". Respuesta: " . $response);
        }

        // 8. Procesar respuesta de Nubefact
        if (isset($result['errors'])) {
            throw new Exception("Error retornado por Nubefact: " . $result['errors']);
        }

        // Guardar la respuesta exitosa en la tabla de ventas tb043_venta
        $sqlSaveVenta = "UPDATE tb043_venta SET 
                            T043ENLACE = :enlace,
                            T043ACEPTADA_POR_SUNAT = :aceptada,
                            T043SUNAT_DESCRIPCION = :sunat_desc,
                            T043SUNAT_NOTE = :sunat_note,
                            T043SUNAT_RESPONSE_CODE = :sunat_code,
                            T043SUNAT_SOAP_ERROR = :sunat_soap_error,
                            T043PDF_ZIP_BASE_64 = :pdf_zip,
                            T043XML_ZIP_BASE_64 = :xml_zip,
                            T043CDR_ZIP_BASE_64 = :cdr_zip,
                            T043CODIGO_QR = :qr,
                            T043CODIGO_HASH = :hash
                         WHERE I043ID_VENTA = :venta_id";

        $stmtSave = $db->prepare($sqlSaveVenta);
        $stmtSave->execute([
            'enlace'            => isset($result['enlace']) ? $result['enlace'] : null,
            'aceptada'          => (isset($result['aceptada_por_sunat']) && $result['aceptada_por_sunat']) ? 'SI' : 'NO',
            'sunat_desc'        => isset($result['sunat_description']) ? $result['sunat_description'] : null,
            'sunat_note'        => isset($result['sunat_note']) ? $result['sunat_note'] : null,
            'sunat_code'        => isset($result['sunat_responsecode']) ? $result['sunat_responsecode'] : null,
            'sunat_soap_error'  => isset($result['sunat_soap_error']) ? $result['sunat_soap_error'] : null,
            'pdf_zip'           => isset($result['pdf_zip_base64']) ? $result['pdf_zip_base64'] : null,
            'xml_zip'           => isset($result['xml_zip_base64']) ? $result['xml_zip_base64'] : null,
            'cdr_zip'           => isset($result['cdr_zip_base64']) ? $result['cdr_zip_base64'] : null,
            'qr'                => isset($result['cadena_para_codigo_qr']) ? $result['cadena_para_codigo_qr'] : null,
            'hash'              => isset($result['codigo_hash']) ? $result['codigo_hash'] : null,
            'venta_id'          => $ventaId
        ]);

        return true;

    } catch (Exception $e) {
        $errorMessage = $e->getMessage();
        writeLog("Error procesando Venta ID $ventaId: " . $errorMessage);

        // Actualizar cola con el error
        $sqlUpdateJobError = "UPDATE cola_facturacion 
                              SET estado = 'error', error_mensaje = :error_msg 
                              WHERE id = :id";
        DBConnection::query($sqlUpdateJobError, [
            'error_msg' => $errorMessage,
            'id'        => $jobId
        ]);

        return false;
    }
}
