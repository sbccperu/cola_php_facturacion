<?php
/**
 * Clase para manejar el envío de alertas en segundo plano (Telegram)
 */

class AlertSystem {
    public static function enviarAlertaError($ventaId, $errorMensaje) {
        $config = require __DIR__ . '/config.php';
        $alertConfig = $config['alertas'] ?? null;

        if (!$alertConfig || empty($alertConfig['activar_telegram'])) {
            return false;
        }

        $botToken = $alertConfig['telegram_bot_token'];
        $chatId = $alertConfig['telegram_chat_id'];
        $prefijo = $alertConfig['prefijo_mensaje'];

        if ($botToken === 'TU_BOT_TOKEN_AQUI' || $chatId === 'TU_CHAT_ID_AQUI') {
            // No está configurado
            return false;
        }

        $mensaje = $prefijo . "\n";
        $mensaje .= "Fallo definitivo al enviar comprobante.\n";
        $mensaje .= "Venta ID: " . $ventaId . "\n";
        $mensaje .= "Detalle del error:\n" . substr($errorMensaje, 0, 500); // Limitar tamaño

        $url = "https://api.telegram.org/bot" . $botToken . "/sendMessage";
        
        $postData = [
            'chat_id' => $chatId,
            'text' => $mensaje,
        ];

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5); // Timeout corto para no trabar el worker
        
        $result = curl_exec($ch);
        curl_close($ch);

        return $result;
    }
}
