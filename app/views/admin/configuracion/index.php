<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>Admin - Configuración</title>
<?php include __DIR__ . '/../partials/_head_app.php'; ?>
<?php include __DIR__ . '/../partials/_head_fonts.php'; ?>
    <link rel="stylesheet" href="<?= asset_url('public/css/admin-unified.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>

<body>
<?php
    $estado = $estado ?? [];
    $usuarioNombre = $_SESSION['usuario_nombre'] ?? 'Admin';
    $usuarioEmail  = $_SESSION['usuario_email']  ?? 'admin@tuempresa.com';

    $fin = $fin ?? [];
    $servidor = $servidor ?? [];
    $fechas = $fechas ?? [];
    $salud = $salud ?? [];
    $dropiMcp = $dropiMcp ?? false;
    $respaldoUltimo = $respaldoUltimo ?? null;
    $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $fmtFecha = function ($f) use ($meses) {
        $t = $f ? strtotime((string)$f) : false;
        return $t ? (int)date('j', $t) . ' ' . $meses[(int)date('n', $t) - 1] . ' ' . date('Y', $t) : '';
    };
    // Una tarjeta por conexión. «campos»: [clave en app_settings, etiqueta, ejemplo, tipo].
    $conexiones = [
        [
            'id' => 'fb', 'icono' => 'fab fa-facebook', 'tono' => 'sky',
            'titulo' => 'Facebook', 'sub' => 'Conversions API',
            'desc' => 'Le cuenta a Facebook cada compra de tu landing, para que muestre el anuncio a quien más se parece a tus compradores.',
            'campos' => [['fb_capi_token', 'Token de acceso', 'EAAxxxxxxxxxxxxx...', 'password']],
            'pasos' => ['Abre <b>Events Manager</b> y elige tu pixel.', 'Entra a <b>Configuración → Conversions API</b>.', 'Pulsa <b>Generar token de acceso</b> y pégalo aquí.'],
        ],
        [
            'id' => 'tiktok', 'icono' => 'fab fa-tiktok', 'tono' => 'lilac',
            'titulo' => 'TikTok', 'sub' => 'Events API',
            'desc' => 'Lo mismo para TikTok: cada compra vuelve al anuncio que la trajo.',
            'campos' => [['tiktok_capi_token', 'Token de acceso', 'Pega aquí el access token', 'password']],
            'pasos' => ['Abre <b>TikTok Events Manager</b> y elige tu pixel.', 'Entra a <b>Configuración → API de eventos</b>.', 'Pulsa <b>Generar token</b> y pégalo aquí.'],
        ],
        [
            'id' => 'telegram', 'icono' => 'fab fa-telegram', 'tono' => 'sun',
            'titulo' => 'Telegram', 'sub' => 'Avisos de pedidos',
            'desc' => 'Un bot te escribe en el momento en que entra un pedido, aunque no tengas el panel abierto.',
            'campos' => [
                ['telegram_bot_token', 'Token del bot', '123456789:AAxxxxxxxxxxxxxxxxxxxxxxxxxxxxx', 'password'],
                ['telegram_chat_id', 'ID del chat', 'Ej: -1001234567890', 'text'],
            ],
            'pasos' => ['En Telegram abre <b>@BotFather</b> y crea el bot: ahí te entrega el <b>token</b>.', 'El <b>ID del chat</b> es el del chat o canal donde el bot debe avisar de cada pedido nuevo.'],
        ],
        [
            'id' => 'dropi', 'icono' => 'fas fa-truck-fast', 'tono' => 'mint', 'fecha_clave' => 'dropi',
            'titulo' => 'Dropi', 'sub' => 'Pedidos y guías',
            'desc' => 'Manda tus pedidos confirmados a Dropi y trae el estado de las guías a tu panel.',
            'extra' => '<p class="cfg-dlg__desc cfg-dlg__desc--aviso"><i class="fas ' . ($dropiMcp ? 'fa-circle-check' : 'fa-circle-info') . '" aria-hidden="true"></i> '
                     . ($dropiMcp ? 'Las guías en vivo están conectadas.' : 'Las guías en vivo todavía no están conectadas.') . '</p>'
                     . '<p><a class="btn-ghost" href="' . BASE_URL . '/AdminDropiMcp/conectar"><i class="fas fa-plug" aria-hidden="true"></i> ' . ($dropiMcp ? 'Volver a conectar Dropi' : 'Conectar Dropi') . '</a></p>',
            'campos' => [['dropi_api_token', 'Token de la API de integración (opcional)', 'Pega aquí el token', 'password']],
            'pasos' => ['Para las guías en vivo usa el botón <b>Conectar Dropi</b>: no necesita ningún token.', 'El token de la API de integración es el método anterior: solo hace falta si ya tenías uno. Está en <b>app.dropi.co → Integraciones</b>.'],
        ],
        [
            'id' => 'claude', 'icono' => 'fas fa-wand-magic-sparkles', 'tono' => 'lilac',
            'titulo' => 'Claude', 'sub' => 'Textos e IA',
            'desc' => 'Escribe los textos de tus landings y lee tus estadísticas con inteligencia artificial.',
            'campos' => [['claude_api_key', 'Clave de la API', 'sk-ant-…', 'password']],
            'pasos' => ['Entra a <b>console.anthropic.com</b> → <b>API Keys</b>.', 'Pulsa <b>Create Key</b> y copia la clave (empieza por sk-ant-).', 'Pégala aquí: solo se muestra una vez.'],
        ],
        [
            'id' => 'replicate', 'icono' => 'fas fa-image', 'tono' => 'sky',
            'titulo' => 'Replicate', 'sub' => 'Imágenes',
            'desc' => 'Genera y retoca imágenes en el editor de landing.',
            'campos' => [['replicate_api_key', 'Clave de la API', 'r8_…', 'password']],
            'pasos' => ['Entra a <b>replicate.com</b> → tu cuenta → <b>API tokens</b>.', 'Crea un token y cópialo (empieza por r8_).', 'Pégalo aquí: solo se muestra una vez.'],
        ],
    ];
    foreach ($conexiones as $i => $c) {
        $conexiones[$i]['ok'] = true;
        $conexiones[$i]['servidor'] = false;   // conectada solo por el archivo del servidor, no por el panel
        foreach ($c['campos'] as $campo) {
            if (!empty($servidor[$campo[0]])) { $conexiones[$i]['servidor'] = true; }
            if (empty($estado[$campo[0]]) && empty($servidor[$campo[0]])) { $conexiones[$i]['ok'] = false; }
        }
        $conexiones[$i]['servidor'] = $conexiones[$i]['ok'] && $conexiones[$i]['servidor'];
        if ($c['id'] === 'dropi') {   // Dropi cuenta como conectado por las guías en vivo o por el token antiguo
            $conexiones[$i]['ok'] = $dropiMcp || !empty($estado['dropi_api_token']);
            $conexiones[$i]['servidor'] = false;
        }
    }

    // WhatsApp (API oficial de Meta): ids visibles, secretos solo «termina en …».
    $waEstado = $waEstado ?? [];
    $waFaltan = $waFaltan ?? [];
    $waVerify = $waVerify ?? '';
    $waWebhook = $waWebhook ?? '';
    $waCampos = [
        ['wa_phone_number_id', 'ID del número de teléfono', 'Ej: 123456789012345',
         'En developers.facebook.com → tu app → WhatsApp → Configuración de la API, debajo del número.', false],
        ['wa_waba_id', 'ID de la cuenta de WhatsApp Business', 'Ej: 109876543210987',
         'En esa misma pantalla de Configuración de la API.', false],
        ['wa_app_id', 'ID de la app', 'Ej: 1234567890123456',
         'Arriba, en tu app → Configuración → Básica. Sirve para comprobar el App Secret.', false],
        ['wa_token', 'Token permanente', 'EAAxxxxxxxxxxxx…',
         'El del usuario del sistema (paso 6 de la guía). No sirve el temporal de 24 horas.', true],
        ['wa_app_secret', 'App Secret (clave secreta de la app)', 'Pega aquí la clave secreta',
         'Tu app → Configuración → Básica → Clave secreta. Sirve para confirmar que los avisos vienen de Meta.', true],
    ];
?>

<div class="sidebar-overlay" aria-hidden="true"></div>

<div class="app-shell">

    <?php require __DIR__ . '/../partials/_sidebar.php'; ?>

    <main class="material-main">
        <?php
            $pageTitle    = 'Configuración';
            $pageSubtitle = 'Conexiones y estado del sistema — los datos se guardan en tu base de datos, no en el código';
            $showRangeFilter = false;
            $showSearch      = false;
            require __DIR__ . '/../partials/_header.php';
        ?>

        <section class="material-content">

            <?php
                $waOk = !$waFaltan;
                $wa4 = max(0, 4 - count($waFaltan));
            ?>
            <?php if ($salud): ?>
            <div class="cfg-salud" role="list" aria-label="Estado del sistema">
                <?php foreach ($salud as $sl): ?>
                <div class="cfg-salud__item<?= $sl['ok'] ? '' : ' cfg-salud__item--atencion' ?>" role="listitem">
                    <span class="cfg-ico cfg-ico--<?= $sl['ok'] ? 'mint' : 'sun' ?>" aria-hidden="true"><i class="<?= htmlspecialchars($sl['icono']) ?>"></i></span>
                    <div>
                        <b><?= htmlspecialchars($sl['titulo']) ?></b>
                        <span class="cfg-salud__txt"><?= $sl['ok'] ? '' : '<i class="fas fa-triangle-exclamation" aria-hidden="true"></i> ' ?><?= htmlspecialchars($sl['texto']) ?></span>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <h2 class="cfg-sec">Conexiones</h2>
            <div class="cfg-grid">
            <?php foreach ($conexiones as $c):
                $sufijo = (!empty($c['ok']) && !empty($fin[$c['campos'][0][0]])) ? ' · ••••' . $fin[$c['campos'][0][0]] : ''; ?>
                <button type="button" class="cfg-tile <?= $c['ok'] ? 'cfg-tile--ok' : 'cfg-tile--falta' ?>" data-cfg-abrir="cfg-<?= $c['id'] ?>" aria-haspopup="dialog">
                    <span class="cfg-tile__ico" aria-hidden="true"><i class="<?= $c['icono'] ?>"></i></span>
                    <span class="cfg-tile__ir" aria-hidden="true"><i class="fas fa-arrow-right"></i></span>
                    <span class="cfg-tile__txt">
                        <b><?= htmlspecialchars($c['titulo']) ?></b>
                        <span class="cfg-tile__sub"><?= htmlspecialchars($c['sub'] . $sufijo) ?></span>
                        <?php $fq = $fechas[$c['fecha_clave'] ?? $c['campos'][0][0]] ?? null;
                              $fTxt = $c['servidor'] ? 'desde el servidor' : (($c['ok'] && $fq) ? 'guardado ' . $fmtFecha($fq) : ''); ?>
                        <?php if ($fTxt !== ''): ?><span class="cfg-tile__fecha"><?= htmlspecialchars($fTxt) ?></span><?php endif; ?>
                        <span class="cfg-tile__est"><?php if ($c['ok']): ?><i class="fas fa-check" aria-hidden="true"></i> <?= $c['servidor'] ? 'Funcionando desde el servidor' : 'Conectado' ?><?php else: ?><i class="fas fa-circle" aria-hidden="true"></i> Falta conectar<?php endif; ?></span>
                    </span>
                </button>
            <?php endforeach; ?>
                <button type="button" class="cfg-tile <?= $waOk ? 'cfg-tile--ok' : 'cfg-tile--falta' ?>" data-cfg-abrir="cfg-wa" aria-haspopup="dialog">
                    <span class="cfg-tile__ico" aria-hidden="true"><i class="fab fa-whatsapp"></i></span>
                    <span class="cfg-tile__ir" aria-hidden="true"><i class="fas fa-arrow-right"></i></span>
                    <span class="cfg-tile__txt">
                        <b>WhatsApp</b>
                        <span class="cfg-tile__sub">API oficial de Meta</span>
                        <?php if (!empty($fechas['wa'])): ?><span class="cfg-tile__fecha">guardado <?= htmlspecialchars($fmtFecha($fechas['wa'])) ?></span><?php endif; ?>
                        <span class="cfg-tile__est"><?php if ($waOk): ?><i class="fas fa-check" aria-hidden="true"></i> Datos completos<?php else: ?><i class="fas fa-circle" aria-hidden="true"></i> Faltan <?= count($waFaltan) ?> de 4 datos<?php endif; ?></span>
                    </span>
                </button>
            </div>

            <p class="cfg-nota"><i class="fas fa-lock" aria-hidden="true"></i> Los datos se guardan en tu base de datos, nunca en el código. Por seguridad no se vuelven a mostrar completos.</p>

            <section class="panel cfg-respaldo" aria-labelledby="cfg-resp-t">
                <div class="panel__head"><h2 id="cfg-resp-t"><i class="fas fa-download" aria-hidden="true"></i> Copia de seguridad</h2></div>
                <div class="panel__body">
                    <p class="cfg-dlg__desc">Descarga toda la información de la tienda (pedidos, clientes, productos y ajustes) en un solo archivo, para guardarla en tu computador.</p>
                    <p class="cfg-respaldo__aviso"><i class="fas fa-lock" aria-hidden="true"></i> El archivo incluye tus claves y tokens: guárdalo en un lugar privado y no lo envíes por chat.</p>
                    <form method="post" action="<?= BASE_URL ?>/AdminConfiguracion/respaldo">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token(), ENT_QUOTES) ?>">
                        <button type="submit" class="btn-primary"><i class="fas fa-download" aria-hidden="true"></i> Descargar copia ahora</button>
                    </form>
                    <p class="help cfg-respaldo__ult"><?= $respaldoUltimo ? 'Última descarga: ' . htmlspecialchars($fmtFecha($respaldoUltimo)) . ' a las ' . date('g:i a', strtotime((string)$respaldoUltimo)) : 'Todavía no has descargado ninguna.' ?></p>
                    <p class="help">Para restaurarla: en phpMyAdmin descomprime el archivo (.gz) e impórtalo en la base de la tienda. Si el archivo no termina con la línea «-- Fin del respaldo», la descarga se cortó y no sirve.</p>
                </div>
            </section>

            <dialog class="cfg-dlg cfg-dlg--ancho" id="cfg-wa" aria-labelledby="cfg-wa-t">
            <div class="cfg-dlg__in wa-cfg" id="waCfg">
                <div class="cfg-dlg__head">
                    <span class="cfg-ico cfg-ico--mint" aria-hidden="true"><i class="fab fa-whatsapp"></i></span>
                    <div class="cfg-dlg__tit">
                        <h2 id="cfg-wa-t">WhatsApp · API oficial de Meta</h2>
                        <?php if ($waOk): ?>
                            <span class="cfg-est cfg-est--ok"><i class="fas fa-check" aria-hidden="true"></i> Datos completos</span>
                        <?php else: ?>
                            <span class="cfg-est cfg-est--falta"><i class="fas fa-circle" aria-hidden="true"></i> Faltan <?= count($waFaltan) ?> de 4 datos</span>
                        <?php endif; ?>
                    </div>
                    <button type="button" class="cfg-dlg__x" data-cfg-cerrar aria-label="Cerrar"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                </div>
                <div class="cfg-dlg__cuerpo">
                    <p class="help wa-cfg__intro">
                        Aquí se pegan los datos que te da Meta. Se guardan en tu base de datos, nunca en el código ni en el chat.
                        Si dejas un campo vacío, se conserva el que ya estaba guardado.
                    </p>

                    <div class="wa-cfg__grid">
                    <?php foreach ($waCampos as [$k, $titulo, $ph, $ayuda, $secreto]):
                        $e = $waEstado[$k] ?? ['puesto' => false]; ?>
                        <div class="form-group">
                            <label for="<?= $k ?>"><?= htmlspecialchars($titulo) ?>
                                <?php if (!empty($e['puesto'])): ?><span class="wa-cfg__ok"><i class="fas fa-circle-check" aria-hidden="true"></i> guardado<?= $secreto ? ' · termina en ' . htmlspecialchars($e['termina']) : '' ?></span><?php endif; ?>
                            </label>
                            <?php if ($secreto): ?>
                                <input type="password" id="<?= $k ?>" class="form-input" autocomplete="new-password"
                                       placeholder="<?= !empty($e['puesto']) ? 'Déjalo vacío para no cambiarlo' : htmlspecialchars($ph) ?>" data-wa-campo="<?= $k ?>">
                            <?php else: ?>
                                <input type="text" id="<?= $k ?>" class="form-input" inputmode="numeric" autocomplete="off"
                                       value="<?= htmlspecialchars((string)($e['valor'] ?? '')) ?>" placeholder="<?= htmlspecialchars($ph) ?>" data-wa-campo="<?= $k ?>">
                            <?php endif; ?>
                            <small class="help"><?= htmlspecialchars($ayuda) ?></small>
                        </div>
                    <?php endforeach; ?>
                    </div>

                    <div class="wa-cfg__acciones">
                        <button type="button" class="btn-primary" id="waGuardar"><i class="fas fa-save"></i> Guardar</button>
                        <button type="button" class="btn-ghost" id="waProbar"><i class="fas fa-plug"></i> Probar conexión</button>
                    </div>
                    <div class="dropi-token-msg" id="waMsg" role="status"></div>
                    <ul class="wa-cfg__res" id="waRes" aria-live="polite"></ul>
                    <p class="help">«Probar conexión» le pregunta a Meta si lo guardado es correcto. No envía ningún mensaje.</p>

                    <div class="wa-cfg__hook">
                        <h3>Para el paso del webhook en Meta</h3>
                        <p class="help">
                            En developers.facebook.com → tu app → WhatsApp → Configuración → Webhooks → «Editar»: pega estos dos valores,
                            pulsa «Verificar y guardar» y, en «Campos del webhook», suscríbete a <strong>messages</strong>.
                            Después pulsa aquí «Suscribir la app» (si no, Meta verifica el webhook pero no manda mensajes).
                        </p>
                        <div class="form-group">
                            <label for="waUrl">URL de devolución de llamada</label>
                            <div class="wa-cfg__copiar">
                                <input type="text" id="waUrl" class="form-input" readonly value="<?= htmlspecialchars($waWebhook) ?>">
                                <button type="button" class="btn-ghost" data-wa-copiar="waUrl"><i class="fas fa-copy"></i> Copiar</button>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="waVerify">Token de verificación</label>
                            <div class="wa-cfg__copiar">
                                <input type="text" id="waVerify" class="form-input" readonly value="<?= htmlspecialchars($waVerify) ?>">
                                <button type="button" class="btn-ghost" data-wa-copiar="waVerify"><i class="fas fa-copy"></i> Copiar</button>
                                <button type="button" class="btn-ghost" id="waRegenerar" title="Crea otro texto; habría que pegarlo de nuevo en Meta"><i class="fas fa-rotate"></i> Generar otro</button>
                            </div>
                            <small class="help">Lo creó el sistema: no tienes que inventarlo.</small>
                        </div>
                        <?php
                            $waHook = $waHook ?? ['ultimo' => null, 'pendientes' => 0, 'agotados' => 0, 'mensajes' => 0];
                            if ($waHook['ultimo'] === null) {
                                $waHookTxt = 'Meta todavía no ha mandado ningún aviso.';
                            } else {
                                $min = max(0, (int)floor((time() - strtotime($waHook['ultimo'])) / 60));
                                $hace = $min < 1 ? 'hace un momento' : ($min < 60 ? "hace $min min" : ($min < 1440 ? 'hace ' . floor($min / 60) . ' h' : 'hace ' . floor($min / 1440) . ' d'));
                                $waHookTxt = 'Último aviso de Meta: ' . $hace . ' · ' . (int)$waHook['mensajes'] . ' mensaje(s) guardados';
                            }
                        ?>
                        <p class="wa-cfg__hook-estado <?= $waHook['agotados'] > 0 ? 'wa-cfg__hook-estado--mal' : '' ?>">
                            <i class="fas fa-satellite-dish" aria-hidden="true"></i> <?= htmlspecialchars($waHookTxt) ?>
                            <?php if ($waHook['pendientes'] > 0): ?> · <?= (int)$waHook['pendientes'] ?> por procesar<?php endif; ?>
                            <?php if ($waHook['agotados'] > 0): ?> · <strong><?= (int)$waHook['agotados'] ?> con error que no se pudo procesar</strong><?php endif; ?>
                        </p>
                        <div class="wa-cfg__acciones">
                            <button type="button" class="btn-ghost" id="waSuscribir"><i class="fas fa-link"></i> Suscribir la app a la cuenta</button>
                            <?php if ($waHook['agotados'] > 0): ?>
                                <button type="button" class="btn-ghost" id="waReintentar"><i class="fas fa-rotate-right"></i> Volver a intentar los avisos con error</button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            </dialog>

            <?php foreach ($conexiones as $c): ?>
            <dialog class="cfg-dlg" id="cfg-<?= $c['id'] ?>" aria-labelledby="cfg-<?= $c['id'] ?>-t" data-cfg-conexion>
                <div class="cfg-dlg__in">
                    <div class="cfg-dlg__head">
                        <span class="cfg-ico cfg-ico--<?= $c['tono'] ?>" aria-hidden="true"><i class="<?= $c['icono'] ?>"></i></span>
                        <div class="cfg-dlg__tit">
                            <h2 id="cfg-<?= $c['id'] ?>-t"><?= htmlspecialchars($c['titulo']) ?> · <?= htmlspecialchars($c['sub']) ?></h2>
                            <?php if ($c['ok']): ?>
                                <span class="cfg-est cfg-est--ok"><i class="fas fa-check" aria-hidden="true"></i> <?= $c['servidor'] ? 'Funcionando desde el servidor' : 'Conectado' ?></span>
                            <?php else: ?>
                                <span class="cfg-est cfg-est--falta"><i class="fas fa-circle" aria-hidden="true"></i> Falta conectar</span>
                            <?php endif; ?>
                        </div>
                        <button type="button" class="cfg-dlg__x" data-cfg-cerrar aria-label="Cerrar"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                    </div>
                    <div class="cfg-dlg__cuerpo">
                        <p class="cfg-dlg__desc"><?= htmlspecialchars($c['desc']) ?></p>
                        <?php if (!empty($c['extra'])) { echo $c['extra']; } ?>
                        <?php if ($c['servidor']): ?>
                            <p class="cfg-dlg__desc cfg-dlg__desc--aviso"><i class="fas fa-circle-info" aria-hidden="true"></i> Ya funciona con el dato que está en el archivo de configuración del servidor. No tienes que hacer nada. Si pegas uno aquí, la tienda usará este en su lugar.</p>
                        <?php endif; ?>

                        <?php foreach ($c['campos'] as $k => [$clave, $etiqueta, $ph, $tipo]):
                            $enBase = !empty($estado[$clave]);
                            $enServidor = !empty($servidor[$clave]);
                            $puesto = $enBase || $enServidor; ?>
                            <div class="form-group">
                                <label for="<?= $clave ?>"><?= htmlspecialchars($etiqueta) ?>
                                    <?php if ($puesto): ?><span class="wa-cfg__ok"><i class="fas fa-circle-check" aria-hidden="true"></i> <?= $enServidor ? 'en el servidor' : 'guardado' . (!empty($fechas[$clave]) ? ' el ' . htmlspecialchars($fmtFecha($fechas[$clave])) : '') ?><?= ($k === 0 && !empty($fin[$clave])) ? ' · termina en ' . htmlspecialchars($fin[$clave]) : '' ?></span><?php endif; ?>
                                </label>
                                <div class="cfg-campo">
                                    <input type="<?= $tipo ?>" id="<?= $clave ?>" class="form-input" autocomplete="off"
                                           placeholder="<?= $puesto ? ($enServidor ? 'Déjalo vacío para seguir usando el del servidor' : 'Déjalo vacío para no cambiarlo') : htmlspecialchars($ph) ?>" data-config-input="<?= $clave ?>">
                                    <?php if ($tipo === 'password'): ?>
                                        <button type="button" class="cfg-ojo" data-cfg-ojo aria-label="Mostrar u ocultar <?= htmlspecialchars(mb_strtolower($etiqueta)) ?>"><i class="fas fa-eye" aria-hidden="true"></i></button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>

                        <div class="cfg-pasos">
                            <h3>Dónde lo consigo</h3>
                            <ol>
                                <?php foreach ($c['pasos'] as $paso): ?><li><span><?= $paso ?></span></li><?php endforeach; ?>
                            </ol>
                        </div>

                        <div class="cfg-dlg__acciones">
                            <button type="button" class="btn-primary" data-cfg-guardar><i class="fas fa-save" aria-hidden="true"></i> <?= ($c['ok'] && !$c['servidor']) ? 'Guardar cambios' : ($c['servidor'] ? 'Guardar aquí' : 'Guardar y conectar') ?></button>
                            <button type="button" class="btn-ghost" data-cfg-cerrar>Cancelar</button>
                        </div>
                        <div class="dropi-token-msg" data-config-msg role="status"></div>
                    </div>
                </div>
            </dialog>
            <?php endforeach; ?>

        </section>
    </main>

</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    // ── Conexiones: abrir/cerrar el panel lateral ──
    document.querySelectorAll('[data-cfg-abrir]').forEach((b) => {
        b.addEventListener('click', () => {
            const d = document.getElementById(b.getAttribute('data-cfg-abrir'));
            if (!d) return;
            if (typeof d.showModal === 'function') { d.showModal(); } else { d.setAttribute('open', ''); }
        });
    });
    document.querySelectorAll('dialog.cfg-dlg').forEach((d) => {
        const cerrar = () => { if (typeof d.close === 'function') { d.close(); } else { d.removeAttribute('open'); } };
        d.querySelectorAll('[data-cfg-cerrar]').forEach((b) => b.addEventListener('click', cerrar));
        // Tocar fuera del panel (el fondo oscuro) lo cierra.
        d.addEventListener('click', (e) => { if (e.target === d) cerrar(); });
    });

    // ── Ver / ocultar lo que se pega ──
    document.querySelectorAll('[data-cfg-ojo]').forEach((b) => {
        b.addEventListener('click', () => {
            const input = b.parentNode.querySelector('input');
            const ver = input.type === 'password';
            input.type = ver ? 'text' : 'password';
            b.querySelector('i').className = ver ? 'fas fa-eye-slash' : 'fas fa-eye';
        });
    });

    // ── Facebook, TikTok y Telegram: guardar lo que se haya escrito (un campo vacío no borra el guardado) ──
    document.querySelectorAll('[data-cfg-conexion]').forEach((dlg) => {
        const btn = dlg.querySelector('[data-cfg-guardar]');
        const msg = dlg.querySelector('[data-config-msg]');
        const aviso = (t, tipo) => { msg.textContent = t; msg.className = 'dropi-token-msg' + (tipo ? ' dropi-token-msg--' + tipo : ''); };
        btn.addEventListener('click', async () => {
            const campos = Array.from(dlg.querySelectorAll('[data-config-input]'))
                .map((i) => ({ clave: i.getAttribute('data-config-input'), valor: i.value.trim() }))
                .filter((c) => c.valor !== '');
            if (!campos.length) { aviso('Escribe un valor antes de guardar.', 'error'); return; }
            btn.disabled = true;
            aviso('', '');
            try {
                for (const c of campos) {
                    const r = await fetch('<?= BASE_URL ?>/AdminConfiguracion/guardarToken', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: new URLSearchParams({ clave: c.clave, valor: c.valor, csrf_token: window.__CSRF__ || '' }),
                    });
                    const d = await r.json();
                    if (!d.ok) { aviso(d.error || 'No se pudo guardar.', 'error'); btn.disabled = false; return; }
                }
                aviso('Guardado.', 'ok');
                setTimeout(() => window.location.reload(), 700);
            } catch {
                aviso('Error de red al guardar.', 'error');
                btn.disabled = false;
            }
        });
    });

    // ── WhatsApp: guardar, probar y copiar ──
    const waMsg = document.getElementById('waMsg');
    const waRes = document.getElementById('waRes');
    const waPost = async (url, datos) => {
        const r = await fetch('<?= BASE_URL ?>/AdminConfiguracion/' + url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams(Object.assign({ csrf_token: window.__CSRF__ || '' }, datos || {})),
        });
        return r.json();
    };
    const waAviso = (texto, tipo) => {
        waMsg.textContent = texto;
        waMsg.className = 'dropi-token-msg' + (tipo ? ' dropi-token-msg--' + tipo : '');
    };

    const btnWaGuardar = document.getElementById('waGuardar');
    if (btnWaGuardar) {
        btnWaGuardar.addEventListener('click', async () => {
            const datos = {};
            document.querySelectorAll('[data-wa-campo]').forEach((i) => { datos[i.getAttribute('data-wa-campo')] = i.value; });
            btnWaGuardar.disabled = true;
            waAviso('', '');
            try {
                const d = await waPost('whatsappGuardar', datos);
                if (d.ok) {
                    waAviso('Guardado: ' + d.guardados.join(', ') + '.', 'ok');
                    setTimeout(() => window.location.reload(), 900);
                } else {
                    waAviso(d.error || 'No se pudo guardar.', 'error');
                }
            } catch { waAviso('Error de red al guardar.', 'error'); }
            finally { btnWaGuardar.disabled = false; }
        });
    }

    const btnWaProbar = document.getElementById('waProbar');
    if (btnWaProbar) {
        btnWaProbar.addEventListener('click', async () => {
            btnWaProbar.disabled = true;
            waRes.textContent = '';
            waAviso('Preguntándole a Meta…', '');
            try {
                const d = await waPost('whatsappProbar');
                if (!d.ok) { waAviso(d.error || 'No se pudo probar.', 'error'); return; }
                waAviso('', '');
                const iconos = { ok: 'fa-circle-check', error: 'fa-circle-xmark', aviso: 'fa-triangle-exclamation' };
                d.resultados.forEach((x) => {
                    const li = document.createElement('li');
                    li.className = 'wa-cfg__res--' + x.estado;
                    const ic = document.createElement('i');
                    ic.className = 'fas ' + (iconos[x.estado] || iconos.aviso);
                    ic.setAttribute('aria-hidden', 'true');
                    const t = document.createElement('strong');
                    t.textContent = x.titulo;
                    const tx = document.createElement('span');
                    tx.textContent = x.detalle;
                    li.append(ic, t, tx);
                    waRes.appendChild(li);
                });
            } catch { waAviso('Error de red al probar.', 'error'); }
            finally { btnWaProbar.disabled = false; }
        });
    }

    document.querySelectorAll('[data-wa-copiar]').forEach((b) => {
        b.addEventListener('click', async () => {
            const input = document.getElementById(b.getAttribute('data-wa-copiar'));
            const antes = b.innerHTML;
            try {
                if (navigator.clipboard && window.isSecureContext) { await navigator.clipboard.writeText(input.value); }
                else { input.select(); document.execCommand('copy'); }
                b.textContent = 'Copiado';
            } catch { input.select(); b.textContent = 'Selecciónalo y copia'; }
            setTimeout(() => { b.innerHTML = antes; }, 1500);
        });
    });

    const btnWaSus = document.getElementById('waSuscribir');
    if (btnWaSus) {
        btnWaSus.addEventListener('click', async () => {
            btnWaSus.disabled = true;
            waAviso('Suscribiendo…', '');
            try {
                const d = await waPost('whatsappSuscribir');
                waAviso(d.ok ? 'Listo: la app quedó suscrita a la cuenta.' : (d.error || 'No se pudo suscribir.'), d.ok ? 'ok' : 'error');
            } catch { waAviso('Error de red.', 'error'); }
            finally { btnWaSus.disabled = false; }
        });
    }

    const btnWaRe = document.getElementById('waReintentar');
    if (btnWaRe) {
        btnWaRe.addEventListener('click', async () => {
            btnWaRe.disabled = true;
            waAviso('Reintentando…', '');
            try {
                const d = await waPost('whatsappReintentar');
                if (!d.ok) { waAviso(d.error || 'No se pudo reintentar.', 'error'); return; }
                waAviso(d.errores ? ('Se reintentaron ' + d.reintentados + '; ' + d.errores + ' siguen con error (se volverán a intentar solos).') : ('Listo: ' + d.procesados + ' aviso(s) procesado(s).'), d.errores ? 'error' : 'ok');
                if (!d.errores) setTimeout(() => window.location.reload(), 900);
            } catch { waAviso('Error de red.', 'error'); }
            finally { btnWaRe.disabled = false; }
        });
    }

    const btnWaReg = document.getElementById('waRegenerar');
    if (btnWaReg) {
        btnWaReg.addEventListener('click', async () => {
            if (!confirm('Se crea otro texto de verificación. Si ya lo pegaste en Meta, tendrás que pegar el nuevo. ¿Continuar?')) return;
            try {
                const d = await waPost('whatsappRegenerar');
                if (d.ok) document.getElementById('waVerify').value = d.verify;
            } catch { waAviso('Error de red.', 'error'); }
        });
    }
});
</script>

</body>
</html>
