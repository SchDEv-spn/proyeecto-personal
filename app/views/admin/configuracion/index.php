<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>Admin - Configuración</title>
<?php include __DIR__ . '/../partials/_head_app.php'; ?>
<?php include __DIR__ . '/../partials/_head_fonts.php'; ?>
    <link rel="stylesheet" href="<?= asset_url('public/css/admin-unified.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <style>
        .config-grid {
            display: grid;
            grid-template-columns: 1fr;
            gap: var(--sp-5);
        }
        @media (min-width: 768px) { .config-grid { grid-template-columns: 1fr 1fr; } }
    </style>
</head>

<body>
<?php
    $estado = $estado ?? [];
    $usuarioNombre = $_SESSION['usuario_nombre'] ?? 'Admin';
    $usuarioEmail  = $_SESSION['usuario_email']  ?? 'admin@tuempresa.com';

    $tarjetas = [
        [
            'clave'       => 'fb_capi_token',
            'icono'       => 'fab fa-facebook',
            'titulo'      => 'Facebook Conversions API',
            'ayuda'       => 'Events Manager → tu pixel → Configuración → Conversions API → Generar token de acceso.',
            'placeholder' => 'EAAxxxxxxxxxxxxx...',
        ],
        [
            'clave'       => 'tiktok_capi_token',
            'icono'       => 'fab fa-tiktok',
            'titulo'      => 'TikTok Events API',
            'ayuda'       => 'TikTok Events Manager → tu pixel → Configuración → API de eventos → Generar token.',
            'placeholder' => 'Pega aquí el access token',
        ],
        [
            'clave'       => 'telegram_bot_token',
            'icono'       => 'fab fa-telegram',
            'titulo'      => 'Telegram — Bot token',
            'ayuda'       => 'Lo da @BotFather al crear el bot que manda las notificaciones de pedidos.',
            'placeholder' => '123456789:AAxxxxxxxxxxxxxxxxxxxxxxxxxxxxx',
        ],
        [
            'clave'       => 'telegram_chat_id',
            'icono'       => 'fas fa-comment-dots',
            'titulo'      => 'Telegram — Chat ID',
            'ayuda'       => 'El ID del chat o canal donde el bot debe avisar de cada pedido nuevo.',
            'placeholder' => 'Ej: -1001234567890',
        ],
    ];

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
            $pageSubtitle = 'Tokens de integraciones — se guardan en tu base de datos, no en el código';
            $showRangeFilter = false;
            $showSearch      = false;
            require __DIR__ . '/../partials/_header.php';
        ?>

        <section class="material-content">

            <div class="panel wa-cfg" id="waCfg">
                <div class="panel__head">
                    <h2><i class="fab fa-whatsapp" aria-hidden="true"></i> WhatsApp (API oficial de Meta)</h2>
                    <?php if (!$waFaltan): ?>
                        <span class="chip"><i class="fas fa-circle-check"></i> Datos completos</span>
                    <?php else: ?>
                        <span class="chip">Faltan <?= count($waFaltan) ?> de 4 datos</span>
                    <?php endif; ?>
                </div>
                <div class="panel__body">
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

            <div class="config-grid">
            <?php foreach ($tarjetas as $t): $configurado = !empty($estado[$t['clave']]); ?>
                <div class="panel" data-config-clave="<?= htmlspecialchars($t['clave']) ?>">
                    <div class="panel__head">
                        <h2><i class="<?= htmlspecialchars($t['icono']) ?>" aria-hidden="true"></i> <?= htmlspecialchars($t['titulo']) ?></h2>
                        <?php if ($configurado): ?>
                            <span class="chip"><i class="fas fa-circle-check"></i> Conectado</span>
                        <?php endif; ?>
                    </div>
                    <div class="panel__body">
                        <?php if ($configurado): ?>
                            <div class="dropi-token-saved" data-config-saved>
                                <i class="fas fa-circle-check" aria-hidden="true"></i> Configurado
                                <button type="button" class="btn-ghost" data-config-cambiar>Cambiar</button>
                            </div>
                        <?php endif; ?>

                        <div class="form-group form-group--full" data-config-section
                             style="<?= $configurado ? 'display:none' : '' ?>">
                            <label for="<?= htmlspecialchars($t['clave']) ?>"><?= htmlspecialchars($t['titulo']) ?></label>
                            <input type="password" id="<?= htmlspecialchars($t['clave']) ?>" class="form-input"
                                   placeholder="<?= htmlspecialchars($t['placeholder']) ?>" data-config-input>
                            <small class="help"><?= htmlspecialchars($t['ayuda']) ?></small>
                            <button type="button" class="btn-primary" style="margin-top:var(--sp-3)" data-config-guardar>
                                <i class="fas fa-save"></i> Guardar
                            </button>
                            <div class="dropi-token-msg" data-config-msg></div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
            </div>

        </section>
    </main>

</div>

<script>
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-config-clave]').forEach((panel) => {
        const clave    = panel.getAttribute('data-config-clave');
        const saved    = panel.querySelector('[data-config-saved]');
        const section  = panel.querySelector('[data-config-section]');
        const input    = panel.querySelector('[data-config-input]');
        const btnGuardar = panel.querySelector('[data-config-guardar]');
        const btnCambiar = panel.querySelector('[data-config-cambiar]');
        const msg      = panel.querySelector('[data-config-msg]');

        if (btnCambiar) {
            btnCambiar.addEventListener('click', () => {
                saved.style.display   = 'none';
                section.style.display = '';
                input.focus();
            });
        }

        if (btnGuardar) {
            btnGuardar.addEventListener('click', async () => {
                const valor = input.value.trim();
                msg.textContent = '';
                msg.className = 'dropi-token-msg';

                if (!valor) {
                    msg.textContent = 'Ingresa un valor antes de guardar.';
                    msg.className = 'dropi-token-msg dropi-token-msg--error';
                    return;
                }

                btnGuardar.disabled = true;
                try {
                    const r = await fetch('<?= BASE_URL ?>/AdminConfiguracion/guardarToken', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                        body: new URLSearchParams({ clave: clave, valor: valor, csrf_token: window.__CSRF__ || '' }),
                    });
                    const d = await r.json();
                    if (d.ok) {
                        msg.textContent = 'Guardado.';
                        msg.className = 'dropi-token-msg dropi-token-msg--ok';
                        setTimeout(() => window.location.reload(), 700);
                    } else {
                        msg.textContent = d.error || 'No se pudo guardar.';
                        msg.className = 'dropi-token-msg dropi-token-msg--error';
                    }
                } catch {
                    msg.textContent = 'Error de red al guardar.';
                    msg.className = 'dropi-token-msg dropi-token-msg--error';
                } finally {
                    btnGuardar.disabled = false;
                }
            });
        }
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
