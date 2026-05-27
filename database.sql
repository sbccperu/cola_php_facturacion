-- Script de base de datos para la cola de facturación
USE bd_cebicheria_paisita;

CREATE TABLE IF NOT EXISTS cola_facturacion (
    id INT AUTO_INCREMENT PRIMARY KEY,
    venta_id INT NOT NULL,
    estado VARCHAR(20) DEFAULT 'pendiente', -- 'pendiente', 'procesando', 'procesado', 'error'
    intentos INT DEFAULT 0,
    error_mensaje TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (venta_id) REFERENCES tb043_venta(I043ID_VENTA)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
