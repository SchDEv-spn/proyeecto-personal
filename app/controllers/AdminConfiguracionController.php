<?php

/**
 * Tokens de integraciones (Facebook CAPI, TikTok Events API, Telegram)
 * guardados en app_settings — misma idea que el token de Dropi en
 * AdminProductosController, para no depender de editar tienda_config.php
 * a mano en el servidor cada vez.
 */
class AdminConfiguracionController extends Controller
{
    /** Únicas claves que este panel puede leer/escribir en app_settings. */
    private const CLAVES = ['fb_capi_token', 'tiktok_capi_token', 'telegram_bot_token', 'telegram_chat_id',
                            'claude_api_key', 'replicate_api_key', 'dropi_api_token'];

    public function index()
    {
        $this->requireLogin();

        $settings = new AppSettings();
        $estado = [];
        foreach (self::CLAVES as $clave) {
            $estado[$clave] = $settings->hasKey($clave);
        }

        // Datos que no están en la base pero sí en el archivo de configuración del servidor
        // (tienda_config.php → variables de entorno): la tienda los usa igual cuando la base no tiene el dato.
        $envDe = ['fb_capi_token' => 'FB_CAPI_TOKEN', 'tiktok_capi_token' => 'TIKTOK_CAPI_TOKEN',
                  'telegram_bot_token' => 'TELEGRAM_BOT_TOKEN', 'telegram_chat_id' => 'TELEGRAM_CHAT_ID'];
        $servidor = [];
        foreach ($envDe as $clave => $var) {
            $servidor[$clave] = empty($estado[$clave]) && trim((string)getenv($var)) !== '';
        }

        // Solo las 4 últimas letras de los tokens, para reconocer cuál está guardado (nunca el valor completo).
        $fin = [];
        foreach (['fb_capi_token', 'tiktok_capi_token', 'telegram_bot_token', 'claude_api_key', 'replicate_api_key', 'dropi_api_token'] as $clave) {
            $v = (string)$settings->get($clave);
            if (strlen($v) >= 8) { $fin[$clave] = substr($v, -4); }
        }

        // Cuándo se guardó cada dato (la base ya lo anota en updated_at).
        $fechas = [];
        foreach (self::CLAVES as $clave) { $fechas[$clave] = $settings->fecha($clave); }
        $fechas['wa'] = $settings->fecha('wa_token') ?: $settings->fecha('wa_phone_number_id');
        $fechas['dropi'] = $settings->fecha('dropi_mcp_client_id') ?: $fechas['dropi_api_token'];

        $dropiMcp = false;
        try { $dropiMcp = (new DropiMcpAuth())->conectado(); } catch (\Throwable $e) {}

        $wa = new WhatsappConfig();
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';

        $this->view('admin/configuracion/index', [
            'estado'      => $estado,
            'fin'         => $fin,
            'servidor'    => $servidor,
            'fechas'      => $fechas,
            'dropiMcp'    => $dropiMcp,
            'salud'       => $this->salud($settings, $dropiMcp),
            'respaldoUltimo' => $settings->get('respaldo_ultimo'),
            'waEstado'    => $wa->estado(),
            'waFaltan'    => $wa->faltan(),
            'waVerify'    => $wa->verifyToken(),
            'waHook'      => (new WhatsappInbox())->resumen(),
            'waWebhook'   => $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'tu-dominio') . BASE_URL . '/WhatsappWebhook',
        ]);
    }

    /** «hace 5 min», «hace 3 h», «hace 2 d». */
    private static function hace(int $segundos): string
    {
        $m = (int)floor(max(0, $segundos) / 60);
        if ($m < 1)    return 'hace un momento';
        if ($m < 60)   return "hace $m min";
        if ($m < 1440) return 'hace ' . floor($m / 60) . ' h';
        return 'hace ' . floor($m / 1440) . ' d';
    }

    /**
     * Franja de «salud del sistema». Cada elemento: icono, título, texto y ok (true = bien, false = pide atención).
     * @return array<int, array{icono:string, titulo:string, texto:string, ok:bool}>
     */
    private function salud(AppSettings $settings, bool $dropiMcp): array
    {
        $out = [];

        $baseOk = $settings->responde();
        $out[] = ['icono' => 'fas fa-database', 'titulo' => 'Base de datos', 'texto' => $baseOk ? 'Responde bien' : 'No responde', 'ok' => $baseOk];

        // Dropi: conexión en vivo y cuándo se actualizó por última vez.
        if (!$dropiMcp) {
            $out[] = ['icono' => 'fas fa-truck-fast', 'titulo' => 'Dropi', 'texto' => 'Las guías en vivo no están conectadas', 'ok' => false];
        } else {
            $seg = null;
            try { $seg = (new DropiOrden(false))->segundosDesdeMcp(); } catch (\Throwable $e) {}
            if ($seg === null) {
                $out[] = ['icono' => 'fas fa-truck-fast', 'titulo' => 'Dropi', 'texto' => 'Conectado, sin actualizaciones todavía', 'ok' => true];
            } else {
                $out[] = ['icono' => 'fas fa-truck-fast', 'titulo' => 'Dropi', 'texto' => 'Última actualización ' . self::hace($seg), 'ok' => $seg < 36 * 3600];
            }
        }

        // Cron de Dropi: lo anota cada vez que corre solo (desde la consola).
        $cron = (string)$settings->get('dropi_cron_ultima', '');
        if ($cron === '') {
            $out[] = ['icono' => 'fas fa-clock', 'titulo' => 'Actualización automática', 'texto' => 'Todavía no ha corrido sola: falta programarla en Hostinger', 'ok' => false];
        } else {
            $seg = time() - (int)strtotime($cron);
            $out[] = ['icono' => 'fas fa-clock', 'titulo' => 'Actualización automática', 'texto' => 'Corrió ' . self::hace($seg), 'ok' => $seg < 36 * 3600];
        }

        $resp = (string)$settings->get('respaldo_ultimo', '');
        if ($resp === '') {
            $out[] = ['icono' => 'fas fa-download', 'titulo' => 'Copia de seguridad', 'texto' => 'Todavía no has descargado ninguna', 'ok' => false];
        } else {
            $seg = time() - (int)strtotime($resp);
            $out[] = ['icono' => 'fas fa-download', 'titulo' => 'Copia de seguridad', 'texto' => 'Última descargada ' . self::hace($seg), 'ok' => $seg < 14 * 86400];
        }
        return $out;
    }

    /** Descarga la copia de seguridad de la base (POST con el token de seguridad: no se puede pedir desde otra página). */
    public function respaldo()
    {
        $this->requireLogin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . BASE_URL . '/AdminConfiguracion/index');
            exit;
        }
        $this->requireCsrf();
        (new Respaldo())->descargar();
    }

    // ── WhatsApp (API oficial de Meta): datos de conexión ────────────────

    /** Guarda los datos de WhatsApp. Un campo vacío no borra el que ya estaba (AJAX). */
    public function whatsappGuardar()
    {
        $this->requireLogin();
        $this->requireCsrf();
        header('Content-Type: application/json; charset=utf-8');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
            return;
        }
        $r = (new WhatsappConfig())->guardar($_POST);
        if ($r['errores']) {
            echo json_encode(['ok' => false, 'error' => implode(' ', $r['errores']), 'guardados' => $r['guardados']]);
            return;
        }
        if (!$r['guardados']) {
            echo json_encode(['ok' => false, 'error' => 'No escribiste nada nuevo para guardar.']);
            return;
        }
        echo json_encode(['ok' => true, 'guardados' => $r['guardados']]);
    }

    /** Comprueba con Meta lo guardado, sin enviar ningún mensaje (AJAX). */
    public function whatsappProbar()
    {
        $this->requireLogin();
        $this->requireCsrf();
        header('Content-Type: application/json; charset=utf-8');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
            return;
        }
        echo json_encode(['ok' => true, 'resultados' => (new WhatsappConfig())->probar()]);
    }

    /** Suscribe la app a la cuenta de WhatsApp Business (AJAX). */
    public function whatsappSuscribir()
    {
        $this->requireLogin();
        $this->requireCsrf();
        header('Content-Type: application/json; charset=utf-8');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
            return;
        }
        echo json_encode((new WhatsappConfig())->suscribirApp());
    }

    /** Vuelve a intentar los avisos del webhook que agotaron sus intentos (AJAX). */
    public function whatsappReintentar()
    {
        $this->requireLogin();
        $this->requireCsrf();
        header('Content-Type: application/json; charset=utf-8');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
            return;
        }
        $inbox = new WhatsappInbox();
        $n = $inbox->reintentarAgotados();
        $r = $inbox->procesarPendientes(50);
        echo json_encode(['ok' => true, 'reintentados' => $n, 'procesados' => $r['procesados'], 'errores' => $r['errores']]);
    }

    /** Cambia el texto de verificación del webhook (hay que pegarlo de nuevo en Meta). */
    public function whatsappRegenerar()
    {
        $this->requireLogin();
        $this->requireCsrf();
        header('Content-Type: application/json; charset=utf-8');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
            return;
        }
        echo json_encode(['ok' => true, 'verify' => (new WhatsappConfig())->regenerarVerifyToken()]);
    }

    /** Guarda un token individual en app_settings (AJAX). */
    public function guardarToken()
    {
        $this->requireLogin();
        $this->requireCsrf();
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
            return;
        }

        $clave = trim((string)($_POST['clave'] ?? ''));
        $valor = trim((string)($_POST['valor'] ?? ''));

        if (!in_array($clave, self::CLAVES, true)) {
            echo json_encode(['ok' => false, 'error' => 'Clave no reconocida.']);
            return;
        }
        if ($valor === '') {
            echo json_encode(['ok' => false, 'error' => 'Ingresa un valor válido.']);
            return;
        }
        if ($clave === 'claude_api_key' && !str_starts_with($valor, 'sk-ant-')) {
            echo json_encode(['ok' => false, 'error' => 'La clave de Claude debe empezar con sk-ant-']);
            return;
        }
        if ($clave === 'replicate_api_key' && !str_starts_with($valor, 'r8_')) {
            echo json_encode(['ok' => false, 'error' => 'La clave de Replicate debe empezar con r8_']);
            return;
        }

        (new AppSettings())->set($clave, $valor);
        echo json_encode(['ok' => true]);
    }

    private function requireLogin(): void
    {
        if (empty($_SESSION['usuario_id'])) {
            header("Location: " . BASE_URL . "/Auth/login");
            exit;
        }
    }
}
