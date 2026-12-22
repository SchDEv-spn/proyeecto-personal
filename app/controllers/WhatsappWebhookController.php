<?php

/**
 * Webhook de WhatsApp Cloud API: https://<dominio>/WhatsappWebhook
 *
 *  GET  → verificación de Meta al registrar el webhook (hub.mode, hub.verify_token, hub.challenge).
 *  POST → avisos de Meta (mensajes y estados). Se valida la firma X-Hub-Signature-256 con el App Secret,
 *         se guarda el aviso en la cola y SOLO ENTONCES se contesta 200; el procesamiento ocurre después
 *         de contestar (y, de respaldo, en cron_whatsapp.php).
 *
 * Esta ruta NO usa sesión ni login (la llama Meta) y nunca devuelve datos: ni mensajes, ni credenciales.
 * Regla: sin App Secret configurado o con firma mala no se guarda nada.
 */
class WhatsappWebhookController extends Controller
{
    public function index()
    {
        // index.php abre sesión en cada petición; Meta no la necesita ni debe recibir una cookie.
        if (session_status() === PHP_SESSION_ACTIVE) session_abort();
        header_remove('Set-Cookie');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');

        $metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if ($metodo === 'GET')  { $this->verificar(); return; }
        if ($metodo === 'POST') { $this->recibir();   return; }

        header('Allow: GET, POST');
        $this->responder(405, 'Método no permitido');
    }

    /** Verificación inicial: Meta manda un token de verificación y espera el «challenge» de vuelta. */
    private function verificar(): void
    {
        // PHP cambia los puntos de los nombres de parámetros por guiones bajos (hub.mode → hub_mode).
        $modo      = (string)($_GET['hub_mode'] ?? $_GET['hub.mode'] ?? '');
        $token     = (string)($_GET['hub_verify_token'] ?? $_GET['hub.verify_token'] ?? '');
        $challenge = (string)($_GET['hub_challenge'] ?? $_GET['hub.challenge'] ?? '');

        $esperado = (new WhatsappConfig())->verifyToken();
        if ($modo === 'subscribe' && $token !== '' && hash_equals($esperado, $token)) {
            // El challenge es un número; se acepta solo un texto simple para no devolver contenido ajeno.
            if (preg_match('/^[A-Za-z0-9_\-]{1,200}$/', $challenge)) {
                $this->responder(200, $challenge);
                return;
            }
            $this->responder(400, 'Challenge no válido');
            return;
        }
        $this->responder(403, 'Verificación rechazada');
    }

    private function recibir(): void
    {
        $secreto = (new WhatsappConfig())->credenciales()['app_secret'];
        if ($secreto === '') {
            // Nunca se aceptan avisos sin poder comprobar la firma.
            error_log('WhatsappWebhook: llegó un aviso pero no hay App Secret guardado; rechazado.');
            $this->responder(503, 'Webhook sin configurar');
            return;
        }

        $crudo = (string)file_get_contents('php://input', false, null, 0, WhatsappInbox::MAX_CUERPO + 1);
        if (strlen($crudo) > WhatsappInbox::MAX_CUERPO) {
            $this->responder(413, 'Demasiado grande');
            return;
        }

        // Firma: HMAC-SHA256 del cuerpo EXACTO, con el App Secret. Comparación en tiempo constante.
        $cabecera = (string)($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '');
        $esperada = 'sha256=' . hash_hmac('sha256', $crudo, $secreto);
        if ($cabecera === '' || !hash_equals($esperada, $cabecera)) {
            error_log('WhatsappWebhook: firma inválida o ausente; rechazado.');
            $this->responder(403, 'Firma no válida');
            return;
        }

        $datos = json_decode($crudo, true);
        if (!is_array($datos) || ($datos['object'] ?? '') !== 'whatsapp_business_account') {
            $this->responder(400, 'Aviso no reconocido');
            return;
        }

        $inbox = new WhatsappInbox();
        try {
            $inbox->encolar($crudo);
        } catch (\Throwable $e) {
            // No se pudo guardar: contestar error para que Meta reintente en vez de perder el aviso.
            error_log('WhatsappWebhook: no se pudo encolar: ' . $e->getMessage());
            $this->responder(500, 'No se pudo guardar');
            return;
        }

        // Contestar YA y seguir trabajando después de cerrar la respuesta.
        $this->responder(200, 'OK');
        $this->cerrarRespuesta();

        ignore_user_abort(true);
        @set_time_limit(60);
        try {
            $inbox->procesarPendientes(20);
        } catch (\Throwable $e) {
            error_log('WhatsappWebhook: procesamiento: ' . $e->getMessage()); // queda en la cola; el cron lo reintenta
        }
    }

    private function responder(int $codigo, string $texto): void
    {
        http_response_code($codigo);
        header('Content-Type: text/plain; charset=utf-8');
        echo $texto;
    }

    /** Cierra la conexión con Meta sin terminar el script (LiteSpeed / FPM; respaldo genérico). */
    private function cerrarRespuesta(): void
    {
        if (function_exists('litespeed_finish_request')) { litespeed_finish_request(); return; }
        if (function_exists('fastcgi_finish_request'))   { fastcgi_finish_request();   return; }
        if (!headers_sent()) {
            header('Connection: close');
            header('Content-Length: ' . (ob_get_length() ?: 0));
        }
        while (ob_get_level() > 0) @ob_end_flush();
        flush();
    }
}
