<?php
/**
 * CRON — Respaldo del webhook de WhatsApp
 * =============================================================
 * El webhook (/WhatsappWebhook) procesa cada aviso justo después de contestarle a Meta. Este cron
 * recoge lo que haya quedado pendiente (un error, un proceso cortado) y reintenta hasta 5 veces, y
 * limpia avisos viejos ya procesados.
 *
 * Programar en el cron de Hostinger (hPanel → Avanzado → Cron Jobs), cada minuto:
 *   php /home/<usuario>/public_html/cron_whatsapp.php
 *
 * No hace nada si no hay avisos pendientes. Igual que cron_dropi_mcp_sync.php: solo por línea de
 * comandos, nunca por web (este archivo vive en el webroot).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

date_default_timezone_set('America/Bogota');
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

$inbox = new WhatsappInbox();
$r = $inbox->procesarPendientes(200);
$inbox->limpiar();

if ($r['procesados'] || $r['errores']) {
    echo sprintf("[whatsapp] %d aviso(s) procesado(s), %d con error.\n", $r['procesados'], $r['errores']);
}
exit($r['errores'] ? 1 : 0);
