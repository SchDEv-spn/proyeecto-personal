<?php
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

// Cargar variables del .env
$_envFile = __DIR__ . '/.env';
if (file_exists($_envFile)) {
    foreach (file($_envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $_line) {
        if (str_starts_with(trim($_line), '#') || !str_contains($_line, '=')) continue;
        [$_k, $_v] = explode('=', $_line, 2);
        putenv(trim($_k) . '=' . trim($_v));
    }
}
unset($_envFile, $_line, $_k, $_v);

session_start();
date_default_timezone_set('America/Bogota');

// Garantizar que los directorios de uploads existan tras cada deploy
foreach (['public/uploads/productos', 'public/uploads/landing'] as $_d) {
    if (!is_dir(__DIR__ . '/' . $_d)) @mkdir(__DIR__ . '/' . $_d, 0755, true);
}
unset($_d);

// BASE_URL: vacío en producción (raíz), '/tienda_mvc' en local.
$_cfgFile = __DIR__ . '/app/config/config.php';
$_baseCfg = file_exists($_cfgFile) ? (require $_cfgFile) : [];
define('BASE_URL', rtrim(($_baseCfg['base_url'] ?? ''), '/'));
// Exportar claves del config como env vars (para código que usa getenv())
foreach ([
    'telegram_bot_token' => 'TELEGRAM_BOT_TOKEN',
    'telegram_chat_id'   => 'TELEGRAM_CHAT_ID',
    'fb_capi_token'      => 'FB_CAPI_TOKEN', // Conversions API del Pixel — ver AUDITORIA.md C3
    'tiktok_capi_token'  => 'TIKTOK_CAPI_TOKEN', // Events API del TikTok Pixel
    'dropi_api_token'    => 'DROPI_API_TOKEN', // Token de integración de Dropi (app.dropi.co → Integraciones)
] as $_k => $_v) {
    if (!empty($_baseCfg[$_k]) && !getenv($_v)) putenv($_v . '=' . $_baseCfg[$_k]);
}
unset($_cfgFile, $_baseCfg, $_k, $_v);

require_once __DIR__ . '/app/helpers.php';
require_once __DIR__ . '/app/core/Controller.php';
require_once __DIR__ . '/app/core/Model.php';
require_once __DIR__ . '/app/core/Database.php';

spl_autoload_register(function ($class) {
    if (file_exists(__DIR__ . "/app/controllers/{$class}.php")) {
        require_once __DIR__ . "/app/controllers/{$class}.php";
    } elseif (file_exists(__DIR__ . "/app/models/{$class}.php")) {
        require_once __DIR__ . "/app/models/{$class}.php";
    }
});

// «Mantener sesión iniciada»: si la sesión de PHP caducó pero este dispositivo tiene su cookie, se reabre sola.
if (empty($_SESSION['usuario_id']) && !empty($_COOKIE['tm_recordar'])) {
    try { (new SesionRecordada())->restaurar(); } catch (Throwable $_e) { error_log('sesion recordada: ' . $_e->getMessage()); }
    unset($_e);
}

$url = isset($_GET['url']) ? rtrim($_GET['url'], '/') : '';
$url = filter_var($url, FILTER_SANITIZE_URL);
$urlParts = explode('/', $url);

// --- RUTA ESPECIAL: /producto/{slug} ---
if (!empty($urlParts[0]) && $urlParts[0] === 'producto' && !empty($urlParts[1])) {
    $controllerName = 'LandingController';
    $method         = 'verPorSlug';
    $params         = [$urlParts[1]];
// --- RUTA ESPECIAL: /club/{enlace personal}[/pantalla[/dato]] ---
} elseif (strtolower($urlParts[0]) === 'club') {
    $controllerName = 'ClubController';
    $method         = 'abrir';
    $params         = array_slice($urlParts, 1, 3);
} else {
    // Controller por defecto: LandingController@index
    $controllerName = !empty($urlParts[0]) ? ucfirst($urlParts[0]) . 'Controller' : 'LandingController';
    $method         = $urlParts[1] ?? 'index';
    $params         = array_slice($urlParts, 2);

    if (!class_exists($controllerName)) {
        $controllerName = 'LandingController';
        $method         = 'index';
        $params         = [];
    }
}

$controller = new $controllerName();

if (!method_exists($controller, $method)) {
    $method = 'index';
}

call_user_func_array([$controller, $method], $params);
