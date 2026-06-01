<?php
/**
 * Configuración del Sistema de Colas de Facturación
 */

return [
    // Configuración de Base de Datos
    'db' => [
        'host' => '127.0.0.1',
        'port' => '3306',
        'database' => 'bd_cebicheria_paisita',
        'username' => 'root',
        'password' => '',
        'charset' => 'utf8mb4',
    ],

    // Configuración del API de Nubefact
    'nubefact' => [
        // Reemplaza con la ruta (URL) que te proporciona Nubefact en tu panel de control
        'ruta' => 'https://api.nubefact.com/api/v1/TU_CODIGO_DE_NUBEFACT',
        // Reemplaza con el Token de Integración que te proporciona Nubefact
        'token' => 'TU_TOKEN_DE_NUBEFACT',
    ],

    // Configuración del Worker
    'worker' => [
        'intervalo_segundos' => 3, // Tiempo de espera entre consultas a la base de datos
        'intentos_maximos' => 3,    // Intentos máximos antes de marcar como fallido
        'log_path' => __DIR__ . '/worker.log',
    ],

    // Configuración de Alertas (Telegram/Email)
    'alertas' => [
        'activar_telegram' => true,
        'telegram_bot_token' => 'TU_BOT_TOKEN_AQUI',
        'telegram_chat_id' => 'TU_CHAT_ID_AQUI',
        'prefijo_mensaje' => '[ALERTA FACTURACIÓN] 🚨'
    ],
];
