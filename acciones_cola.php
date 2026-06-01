<?php
require_once __DIR__ . '/db.php';

header('Content-Type: application/json');

$action = $_GET['action'] ?? '';

if ($action === 'retry_all') {
    try {
        $sql = "UPDATE cola_facturacion SET estado = 'pendiente', intentos = 0 WHERE estado = 'error'";
        DBConnection::query($sql);
        echo json_encode(['status' => 'success', 'msg' => 'Todos los errores fueron enviados a reintentar.']);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
    }
} elseif ($action === 'retry_one') {
    $id = (int)($_GET['id'] ?? 0);
    try {
        $sql = "UPDATE cola_facturacion SET estado = 'pendiente', intentos = 0 WHERE id = :id";
        DBConnection::query($sql, ['id' => $id]);
        echo json_encode(['status' => 'success', 'msg' => 'Comprobante enviado a reintentar.']);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
    }
} elseif ($action === 'get_datos') {
    $venta_id = (int)($_GET['venta_id'] ?? 0);
    try {
        // Obtener cliente asociado a la venta
        $sqlVenta = "SELECT I052ID_CLIENTE_VENTA FROM tb043_venta WHERE I043ID_VENTA = :vid";
        $venta = DBConnection::query($sqlVenta, ['vid' => $venta_id])->fetch();
        if ($venta) {
            $clienteId = $venta['I052ID_CLIENTE_VENTA'];
            $cliente = DBConnection::query("SELECT * FROM tb052_cliente_venta WHERE I052ID_CLIENTE_VENTA = :cid", ['cid' => $clienteId])->fetch();
            echo json_encode(['status' => 'success', 'cliente' => $cliente]);
        } else {
            echo json_encode(['status' => 'error', 'msg' => 'Venta no encontrada.']);
        }
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
    }
} elseif ($action === 'save_datos') {
    $cliente_id = (int)($_POST['cliente_id'] ?? 0);
    $documento = trim($_POST['documento'] ?? '');
    $razon = trim($_POST['razon'] ?? '');
    
    try {
        $sql = "UPDATE tb052_cliente_venta SET V052NUMERO_DOC = :doc, V052RAZON_SOCIAL = :razon WHERE I052ID_CLIENTE_VENTA = :cid";
        DBConnection::query($sql, ['doc' => $documento, 'razon' => $razon, 'cid' => $cliente_id]);
        echo json_encode(['status' => 'success', 'msg' => 'Datos de facturación actualizados. Ya puedes reintentar.']);
    } catch (Exception $e) {
        echo json_encode(['status' => 'error', 'msg' => $e->getMessage()]);
    }
} else {
    echo json_encode(['status' => 'error', 'msg' => 'Acción inválida.']);
}
