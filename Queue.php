<?php
/**
 * Clase Helper para gestionar la cola de facturación desde el sistema principal
 * Compatible con PHP 7.0+
 */

require_once __DIR__ . '/db.php';

class Queue {
    /**
     * Encola una venta para ser enviada a Nubefact en segundo plano.
     * 
     * @param int $ventaId ID de la venta (I043ID_VENTA)
     * @return bool True si se encoló correctamente, False de lo contrario.
     */
    public static function push($ventaId) {
        try {
            // Verificar si ya existe en la cola
            $sqlCheck = "SELECT estado FROM cola_facturacion WHERE venta_id = :venta_id";
            $stmtCheck = DBConnection::query($sqlCheck, ['venta_id' => $ventaId]);
            $row = $stmtCheck->fetch();

            if ($row) {
                // Si la venta ya existe en la cola y tiene estado de 'error', la re-encolamos
                if ($row['estado'] === 'error') {
                    $sqlUpdate = "UPDATE cola_facturacion 
                                  SET estado = 'pendiente', intentos = 0, error_mensaje = NULL 
                                  WHERE venta_id = :venta_id";
                    DBConnection::query($sqlUpdate, ['venta_id' => $ventaId]);
                }
                return true;
            }

            // Si no existe, la insertamos como pendiente
            $sqlInsert = "INSERT INTO cola_facturacion (venta_id, estado, intentos) 
                          VALUES (:venta_id, 'pendiente', 0)";
            DBConnection::query($sqlInsert, ['venta_id' => $ventaId]);
            return true;
        } catch (Exception $e) {
            // Escribir en el log de PHP del sistema principal
            error_log("Error al encolar venta ID $ventaId: " . $e->getMessage());
            return false;
        }
    }
}
