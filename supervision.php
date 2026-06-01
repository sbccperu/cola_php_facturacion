<?php
require_once __DIR__ . '/db.php';
$db = DBConnection::getInstance()->getConnection();

// Obtener estadísticas
$resumen = $db->query("SELECT 
    SUM(CASE WHEN estado = 'procesado' THEN 1 ELSE 0 END) as completados,
    SUM(CASE WHEN estado = 'pendiente' OR estado = 'procesando' THEN 1 ELSE 0 END) as pendientes,
    SUM(CASE WHEN estado = 'error' THEN 1 ELSE 0 END) as errores
FROM cola_facturacion")->fetch();

$completados = $resumen['completados'] ?? 0;
$pendientes = $resumen['pendientes'] ?? 0;
$errores = $resumen['errores'] ?? 0;

// Obtener detalles
$lista = $db->query("SELECT * FROM cola_facturacion ORDER BY id DESC LIMIT 50")->fetchAll();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard de Facturación Electrónica</title>
    <link rel="stylesheet" href="dashboard.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
</head>
<body>
    <div class="dashboard-container">
        <header class="dashboard-header">
            <h1>Supervisión Nubefact</h1>
            <div class="actions">
                <button id="btnRefresh" class="btn btn-secondary">Actualizar</button>
                <button id="btnRetryAll" class="btn btn-primary" <?= $errores == 0 ? 'disabled' : '' ?>>Reintentar Todos los Errores</button>
            </div>
        </header>

        <div class="kpi-grid">
            <div class="kpi-card success">
                <div class="kpi-title">Completados Hoy</div>
                <div class="kpi-value"><?= number_format($completados) ?></div>
            </div>
            <div class="kpi-card warning">
                <div class="kpi-title">En Cola / Procesando</div>
                <div class="kpi-value"><?= number_format($pendientes) ?></div>
            </div>
            <div class="kpi-card danger">
                <div class="kpi-title">Con Errores</div>
                <div class="kpi-value"><?= number_format($errores) ?></div>
            </div>
        </div>

        <div class="table-container">
            <h3>Últimas Transacciones (50)</h3>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>ID Venta</th>
                        <th>Estado</th>
                        <th>Intentos</th>
                        <th>Mensaje / Error</th>
                        <th>Acción</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($lista as $fila): ?>
                    <tr>
                        <td><strong>#<?= $fila['venta_id'] ?></strong></td>
                        <td>
                            <span class="badge badge-<?= strtolower($fila['estado']) ?>">
                                <?= strtoupper($fila['estado']) ?>
                            </span>
                        </td>
                        <td><?= $fila['intentos'] ?></td>
                        <td class="error-text"><?= htmlspecialchars($fila['error_mensaje'] ?? '-') ?></td>
                        <td>
                            <?php if ($fila['estado'] === 'error'): ?>
                                <button class="btn-sm btn-retry" data-id="<?= $fila['id'] ?>">Reintentar</button>
                                <button class="btn-sm btn-edit" data-vid="<?= $fila['venta_id'] ?>">Corregir DNI/RUC</button>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if(empty($lista)): ?>
                    <tr><td colspan="5" style="text-align:center;">No hay registros en la cola.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal de Edición -->
    <div id="editModal" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(0,0,0,0.5); align-items:center; justify-content:center;">
        <div style="background:var(--card-bg); padding:2rem; border-radius:12px; width:400px; border:1px solid var(--border-color);">
            <h3 style="margin-bottom:1rem;">Corregir Datos del Cliente</h3>
            <form id="editForm">
                <input type="hidden" id="edit_cliente_id" name="cliente_id">
                <div style="margin-bottom:1rem;">
                    <label style="display:block; margin-bottom:0.5rem; color:var(--text-secondary); font-size:0.9rem;">DNI / RUC</label>
                    <input type="text" id="edit_documento" name="documento" style="width:100%; padding:0.5rem; border-radius:4px; border:1px solid var(--border-color); background:var(--bg-color); color:white;">
                </div>
                <div style="margin-bottom:1.5rem;">
                    <label style="display:block; margin-bottom:0.5rem; color:var(--text-secondary); font-size:0.9rem;">Razón Social / Nombre</label>
                    <input type="text" id="edit_razon" name="razon" style="width:100%; padding:0.5rem; border-radius:4px; border:1px solid var(--border-color); background:var(--bg-color); color:white;">
                </div>
                <div style="display:flex; justify-content:flex-end; gap:1rem;">
                    <button type="button" class="btn btn-secondary" onclick="document.getElementById('editModal').style.display='none'">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Guardar Cambios</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        document.getElementById('btnRefresh').addEventListener('click', () => location.reload());

        document.getElementById('btnRetryAll').addEventListener('click', () => {
            if (confirm('¿Estás seguro de reintentar todos los errores?')) {
                fetch('acciones_cola.php?action=retry_all')
                    .then(r => r.json())
                    .then(res => {
                        alert(res.msg);
                        location.reload();
                    });
            }
        });

        document.querySelectorAll('.btn-retry').forEach(btn => {
            btn.addEventListener('click', (e) => {
                const id = e.target.getAttribute('data-id');
                fetch('acciones_cola.php?action=retry_one&id=' + id)
                    .then(r => r.json())
                    .then(res => {
                        alert(res.msg);
                        location.reload();
                    });
            });
        });

        document.querySelectorAll('.btn-edit').forEach(btn => {
            btn.addEventListener('click', (e) => {
                const vid = e.target.getAttribute('data-vid');
                fetch('acciones_cola.php?action=get_datos&venta_id=' + vid)
                    .then(r => r.json())
                    .then(res => {
                        if(res.status === 'success') {
                            document.getElementById('edit_cliente_id').value = res.cliente.I052ID_CLIENTE_VENTA;
                            document.getElementById('edit_documento').value = res.cliente.V052NUMERO_DOC;
                            document.getElementById('edit_razon').value = res.cliente.V052RAZON_SOCIAL;
                            document.getElementById('editModal').style.display = 'flex';
                        } else {
                            alert(res.msg);
                        }
                    });
            });
        });

        document.getElementById('editForm').addEventListener('submit', (e) => {
            e.preventDefault();
            const formData = new FormData(e.target);
            fetch('acciones_cola.php?action=save_datos', {
                method: 'POST',
                body: formData
            }).then(r => r.json()).then(res => {
                alert(res.msg);
                document.getElementById('editModal').style.display = 'none';
            });
        });
    </script>
</body>
</html>
