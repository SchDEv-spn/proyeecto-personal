<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Mi Perfil</title>
<?php include __DIR__ . '/../partials/_head_app.php'; ?>
<?php include __DIR__ . '/../partials/_head_fonts.php'; ?>
    <link rel="stylesheet" href="<?= asset_url('public/css/admin-unified.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body>
<?php
$usuario        = $usuario        ?? [];
$flash          = $flash          ?? null;
$sesiones       = $sesiones       ?? [];
$selectorActual = $selectorActual ?? null;

$perfNombre = $usuario['nombre'] ?? ($_SESSION['usuario_nombre'] ?? 'Admin');
$perfCorreo = $usuario['email']  ?? ($_SESSION['usuario_email']  ?? '');
$usuarioNombre = $perfNombre;
$usuarioEmail  = $perfCorreo;

$partes   = preg_split('/\s+/', trim($perfNombre));
$initials = mb_strtoupper(mb_substr($partes[0] ?? '?', 0, 1) . (isset($partes[1]) ? mb_substr($partes[1], 0, 1) : ''));

$meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
$fmtDia = function (string $f) use ($meses): string {
    $t = strtotime($f);
    return (int)date('j', $t) . ' ' . $meses[(int)date('n', $t) - 1] . ' ' . date('Y', $t);
};
$hace = function (string $f): string {
    $s = time() - strtotime($f);
    if ($s < 120)      return 'hace un momento';
    if ($s < 3600)     return 'hace ' . floor($s / 60) . ' min';
    if ($s < 86400)    return 'hace ' . floor($s / 3600) . ' h';
    $d = (int)floor($s / 86400);
    return $d === 1 ? 'ayer' : 'hace ' . $d . ' días';
};

// (Las variables de arriba llevan «perf» porque los parciales del encabezado reutilizan $nombre y la pisaban.)
// Este dispositivo: ¿tiene su sesión recordada?
$esta = null;
foreach ($sesiones as $f) {
    if ($selectorActual && $f['selector'] === $selectorActual) { $esta = $f; break; }
}
$otras = count($sesiones) - ($esta ? 1 : 0);

// Un mensaje con «panel» se muestra dentro de ese panel (que se vuelve a abrir); si no, arriba de la página
$panelFlash = $flash['panel'] ?? '';
$bannerFlash = function () use ($flash) {
    if (!$flash) return '';
    $ok = $flash['tipo'] === 'ok';
    return '<div class="flash-banner flash-' . ($ok ? 'ok' : 'error') . '" role="' . ($ok ? 'status' : 'alert') . '">'
         . '<i class="fas fa-' . ($ok ? 'check-circle' : 'exclamation-circle') . '" aria-hidden="true"></i> '
         . htmlspecialchars($flash['msg']) . '</div>';
};
?>

<div class="sidebar-overlay" aria-hidden="true"></div>
<div class="app-shell">

    <?php require __DIR__ . '/../partials/_sidebar.php'; ?>

    <main class="material-main">
        <?php
        $pageTitle       = 'Mi perfil';
        $pageSubtitle    = 'Tu cuenta y tu seguridad';
        $showRangeFilter = false;
        $showSearch      = false;
        require __DIR__ . '/../partials/_header.php';
        ?>

        <section class="material-content">
            <div class="perf">

                <?php if ($flash && $panelFlash === '') echo $bannerFlash(); ?>

                <div class="perf-id">
                    <div class="avatar-ring" aria-hidden="true"><?= htmlspecialchars($initials ?: '?') ?></div>
                    <div class="perf-id__txt">
                        <strong><?= htmlspecialchars($perfNombre) ?></strong>
                        <span><?= htmlspecialchars($perfCorreo) ?></span>
                    </div>
                </div>

                <h2 class="cfg-sec">Cuenta</h2>
                <div class="perf-lista">
                    <button type="button" class="perf-fila" data-cfg-abrir="perf-cuenta">
                        <span class="cfg-ico cfg-ico--sky" aria-hidden="true"><i class="fas fa-id-card"></i></span>
                        <span class="perf-fila__txt"><b>Nombre y correo</b><small><?= htmlspecialchars($perfNombre) ?> · <?= htmlspecialchars($perfCorreo) ?></small></span>
                        <i class="fas fa-chevron-right perf-fila__ir" aria-hidden="true"></i>
                    </button>
                    <button type="button" class="perf-fila" data-cfg-abrir="perf-password">
                        <span class="cfg-ico cfg-ico--lilac" aria-hidden="true"><i class="fas fa-lock"></i></span>
                        <span class="perf-fila__txt"><b>Contraseña</b><small>Cámbiala cuando quieras</small></span>
                        <i class="fas fa-chevron-right perf-fila__ir" aria-hidden="true"></i>
                    </button>
                </div>

                <h2 class="cfg-sec">Seguridad</h2>
                <div class="perf-lista">
                    <button type="button" class="perf-fila" data-cfg-abrir="perf-sesiones">
                        <span class="cfg-ico cfg-ico--mint" aria-hidden="true"><i class="fas fa-mobile-screen-button"></i></span>
                        <span class="perf-fila__txt">
                            <b>Sesiones abiertas</b>
                            <small><?= $esta
                                ? 'Este dispositivo mantiene la sesión'
                                : 'Este dispositivo pide la contraseña al caducar la sesión' ?><?= $otras > 0 ? ' · ' . $otras . ($otras === 1 ? ' dispositivo más' : ' dispositivos más') : '' ?></small>
                        </span>
                        <?php if (count($sesiones) > 0): ?><span class="perf-fila__n"><?= count($sesiones) ?></span><?php endif; ?>
                        <i class="fas fa-chevron-right perf-fila__ir" aria-hidden="true"></i>
                    </button>
                </div>

                <h2 class="cfg-sec perf-solo-movil">En este celular</h2>
                <div class="perf-lista perf-solo-movil">
                    <button type="button" class="perf-fila" id="perfAvisos">
                        <span class="cfg-ico cfg-ico--sun" aria-hidden="true"><i class="fas fa-bell"></i></span>
                        <span class="perf-fila__txt"><b>Avisos de pedidos</b><small>Con sonido y logo de la tienda</small></span>
                        <i class="fas fa-chevron-right perf-fila__ir" aria-hidden="true"></i>
                    </button>
                </div>

                <div class="perf-lista perf-lista--salir">
                    <a class="perf-fila perf-fila--salir js-logout" href="<?= BASE_URL ?>/Auth/logout">
                        <span class="cfg-ico perf-ico--salir" aria-hidden="true"><i class="fas fa-right-from-bracket"></i></span>
                        <span class="perf-fila__txt"><b>Cerrar sesión</b><small>Salir de este dispositivo</small></span>
                    </a>
                </div>

            </div>

            <!-- ── Nombre y correo ── -->
            <dialog class="cfg-dlg" id="perf-cuenta" aria-labelledby="perf-cuenta-t">
                <div class="cfg-dlg__in">
                    <div class="cfg-dlg__head">
                        <span class="cfg-ico cfg-ico--sky" aria-hidden="true"><i class="fas fa-id-card"></i></span>
                        <div class="cfg-dlg__tit"><h2 id="perf-cuenta-t">Nombre y correo</h2></div>
                        <button type="button" class="cfg-dlg__x" data-cfg-cerrar aria-label="Cerrar"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                    </div>
                    <?php if ($flash && $panelFlash === 'cuenta') echo $bannerFlash(); ?>
                    <form method="POST" action="<?= BASE_URL ?>/AdminPerfil/guardar" autocomplete="off">
                        <?= csrf_field() ?>
                        <input type="hidden" name="accion" value="perfil">
                        <div class="form-group">
                            <label for="nombre">Nombre completo</label>
                            <input id="nombre" type="text" name="nombre" class="form-input" value="<?= htmlspecialchars($perfNombre) ?>" required maxlength="120">
                        </div>
                        <div class="form-group">
                            <label for="email">Correo electrónico</label>
                            <input id="email" type="email" name="email" class="form-input" value="<?= htmlspecialchars($perfCorreo) ?>" required maxlength="180">
                            <small class="help">Es el correo con el que entras al panel.</small>
                        </div>
                        <div class="cfg-dlg__acciones">
                            <button type="submit" class="btn-primary"><i class="fas fa-save" aria-hidden="true"></i> Guardar cambios</button>
                            <button type="button" class="btn-ghost" data-cfg-cerrar>Cancelar</button>
                        </div>
                    </form>
                </div>
            </dialog>

            <!-- ── Contraseña ── -->
            <dialog class="cfg-dlg" id="perf-password" aria-labelledby="perf-password-t">
                <div class="cfg-dlg__in">
                    <div class="cfg-dlg__head">
                        <span class="cfg-ico cfg-ico--lilac" aria-hidden="true"><i class="fas fa-lock"></i></span>
                        <div class="cfg-dlg__tit"><h2 id="perf-password-t">Contraseña</h2></div>
                        <button type="button" class="cfg-dlg__x" data-cfg-cerrar aria-label="Cerrar"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                    </div>
                    <?php if ($flash && $panelFlash === 'password') echo $bannerFlash(); ?>
                    <form method="POST" action="<?= BASE_URL ?>/AdminPerfil/guardar" autocomplete="off" id="perfFormPass">
                        <?= csrf_field() ?>
                        <input type="hidden" name="accion" value="password">
                        <div class="form-group">
                            <label for="password_actual">Contraseña actual</label>
                            <div class="cfg-campo">
                                <input id="password_actual" type="password" name="password_actual" class="form-input" required autocomplete="current-password">
                                <button type="button" class="cfg-ojo" data-cfg-ojo aria-label="Mostrar u ocultar la contraseña actual"><i class="fas fa-eye" aria-hidden="true"></i></button>
                            </div>
                        </div>
                        <div class="form-group">
                            <label for="password_nueva">Nueva contraseña</label>
                            <div class="cfg-campo">
                                <input id="password_nueva" type="password" name="password_nueva" class="form-input" required minlength="8" autocomplete="new-password">
                                <button type="button" class="cfg-ojo" data-cfg-ojo aria-label="Mostrar u ocultar la nueva contraseña"><i class="fas fa-eye" aria-hidden="true"></i></button>
                            </div>
                            <div class="perf-medidor" aria-hidden="true"><span id="perfMedidor"></span></div>
                            <small class="help" id="perfMedidorTxt" aria-live="polite">Al menos 8 caracteres.</small>
                        </div>
                        <div class="form-group">
                            <label for="password_confirmar">Confirmar nueva contraseña</label>
                            <div class="cfg-campo">
                                <input id="password_confirmar" type="password" name="password_confirmar" class="form-input" required minlength="8" autocomplete="new-password">
                                <button type="button" class="cfg-ojo" data-cfg-ojo aria-label="Mostrar u ocultar la confirmación"><i class="fas fa-eye" aria-hidden="true"></i></button>
                            </div>
                            <small class="help perf-error" id="perfNoCoincide" hidden>Las contraseñas no coinciden.</small>
                        </div>
                        <p class="cfg-dlg__desc cfg-dlg__desc--aviso"><i class="fas fa-circle-info" aria-hidden="true"></i> Al cambiarla, los demás dispositivos que tenían la sesión recordada tendrán que volver a entrar.</p>
                        <div class="cfg-dlg__acciones">
                            <button type="submit" class="btn-primary"><i class="fas fa-key" aria-hidden="true"></i> Cambiar contraseña</button>
                            <button type="button" class="btn-ghost" data-cfg-cerrar>Cancelar</button>
                        </div>
                    </form>
                </div>
            </dialog>

            <!-- ── Sesiones abiertas ── -->
            <dialog class="cfg-dlg" id="perf-sesiones" aria-labelledby="perf-sesiones-t">
                <div class="cfg-dlg__in">
                    <div class="cfg-dlg__head">
                        <span class="cfg-ico cfg-ico--mint" aria-hidden="true"><i class="fas fa-mobile-screen-button"></i></span>
                        <div class="cfg-dlg__tit"><h2 id="perf-sesiones-t">Sesiones abiertas</h2></div>
                        <button type="button" class="cfg-dlg__x" data-cfg-cerrar aria-label="Cerrar"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                    </div>
                    <?php if ($flash && $panelFlash === 'sesiones') echo $bannerFlash(); ?>

                    <div class="perf-aqui <?= $esta ? 'perf-aqui--si' : '' ?>">
                        <?php if ($esta): ?>
                            <p><b><i class="fas fa-circle-check" aria-hidden="true"></i> Este dispositivo mantiene la sesión</b>
                               Hasta el <?= htmlspecialchars($fmtDia($esta['expira_en'])) ?>; se renueva cada vez que lo usas.</p>
                            <form method="POST" action="<?= BASE_URL ?>/AdminPerfil/guardar">
                                <?= csrf_field() ?><input type="hidden" name="accion" value="olvidar_aqui">
                                <button type="submit" class="btn-ghost">Dejar de recordar este dispositivo</button>
                            </form>
                        <?php else: ?>
                            <p><b><i class="fas fa-circle-info" aria-hidden="true"></i> Este dispositivo pide la contraseña</b>
                               Cuando la sesión caduca (a los pocos minutos sin usar el panel) tienes que escribirla otra vez.</p>
                            <form method="POST" action="<?= BASE_URL ?>/AdminPerfil/guardar">
                                <?= csrf_field() ?><input type="hidden" name="accion" value="recordar_aqui">
                                <button type="submit" class="btn-primary"><i class="fas fa-check" aria-hidden="true"></i> Mantener sesión aquí por 90 días</button>
                            </form>
                        <?php endif; ?>
                    </div>

                    <?php if ($sesiones): ?>
                        <h3 class="perf-sub">Dispositivos con la sesión recordada</h3>
                        <ul class="perf-ses">
                        <?php foreach ($sesiones as $f):
                            $esEsta = $selectorActual && $f['selector'] === $selectorActual; ?>
                            <li class="perf-ses__item">
                                <span class="cfg-ico cfg-ico--<?= SesionRecordada::esMovil($f['dispositivo']) ? 'sun' : 'sky' ?>" aria-hidden="true"><i class="fas fa-<?= SesionRecordada::esMovil($f['dispositivo']) ? 'mobile-screen-button' : 'desktop' ?>"></i></span>
                                <span class="perf-ses__txt">
                                    <b><?= htmlspecialchars($f['dispositivo']) ?><?php if ($esEsta): ?> <span class="cfg-est cfg-est--ok">Este dispositivo</span><?php endif; ?></b>
                                    <small>Último uso <?= htmlspecialchars($hace($f['ultimo_uso'])) ?><?= $f['ip_fin'] !== '' ? ' · red ' . htmlspecialchars($f['ip_fin']) : '' ?></small>
                                </span>
                                <form method="POST" action="<?= BASE_URL ?>/AdminPerfil/guardar">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="accion" value="cerrar_sesion">
                                    <input type="hidden" name="sesion_id" value="<?= (int)$f['id'] ?>">
                                    <button type="submit" class="btn-ghost perf-ses__x">Cerrar</button>
                                </form>
                            </li>
                        <?php endforeach; ?>
                        </ul>
                        <?php if ($otras > 0): ?>
                            <form method="POST" action="<?= BASE_URL ?>/AdminPerfil/guardar" class="perf-otras">
                                <?= csrf_field() ?><input type="hidden" name="accion" value="cerrar_otras">
                                <button type="submit" class="btn-ghost"><i class="fas fa-right-from-bracket" aria-hidden="true"></i> Cerrar la sesión en los demás dispositivos</button>
                            </form>
                        <?php endif; ?>
                    <?php else: ?>
                        <p class="cfg-dlg__desc">Todavía no hay ningún dispositivo con la sesión recordada.</p>
                    <?php endif; ?>
                </div>
            </dialog>

        </section>
    </main>
</div>

<script src="<?= asset_url('public/js/modal-a11y.js') ?>"></script>
<script src="<?= asset_url('public/js/funciones.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
    // ── Paneles: abrir / cerrar ──
    const abrir = (d) => { if (d && typeof d.showModal === 'function') { d.showModal(); } else if (d) { d.setAttribute('open', ''); } };
    document.querySelectorAll('[data-cfg-abrir]').forEach((b) => {
        b.addEventListener('click', () => abrir(document.getElementById(b.getAttribute('data-cfg-abrir'))));
    });
    document.querySelectorAll('dialog.cfg-dlg').forEach((d) => {
        const cerrar = () => { if (typeof d.close === 'function') { d.close(); } else { d.removeAttribute('open'); } };
        d.querySelectorAll('[data-cfg-cerrar]').forEach((b) => b.addEventListener('click', cerrar));
        d.addEventListener('click', (e) => { if (e.target === d) cerrar(); });
    });
    document.querySelectorAll('[data-cfg-ojo]').forEach((b) => {
        b.addEventListener('click', () => {
            const input = b.parentNode.querySelector('input');
            const ver = input.type === 'password';
            input.type = ver ? 'text' : 'password';
            b.querySelector('i').className = ver ? 'fas fa-eye-slash' : 'fas fa-eye';
        });
    });

    // ── Si el guardado dejó un mensaje para un panel, se vuelve a abrir ──
    <?php if ($flash && $panelFlash !== ''): ?>
    abrir(document.getElementById('perf-<?= htmlspecialchars($panelFlash, ENT_QUOTES) ?>'));
    <?php endif; ?>

    // ── Avisos de pedidos: la campana ya abre la hoja de ajustes del celular ──
    const av = document.getElementById('perfAvisos');
    if (av) av.addEventListener('click', () => { const c = document.getElementById('notifBell'); if (c) c.click(); });

    // ── Medidor de la contraseña nueva y comprobación de que coincide ──
    const nueva = document.getElementById('password_nueva');
    const conf  = document.getElementById('password_confirmar');
    const barra = document.getElementById('perfMedidor');
    const txt   = document.getElementById('perfMedidorTxt');
    const noCoin = document.getElementById('perfNoCoincide');
    const nivel = (p) => {
        if (!p) return 0;
        let n = 0;
        if (p.length >= 8) n++;
        if (p.length >= 12) n++;
        if (/[a-z]/.test(p) && /[A-Z]/.test(p)) n++;
        if (/\d/.test(p) && /[^A-Za-z0-9]/.test(p)) n++;
        return p.length < 8 ? 1 : Math.max(2, Math.min(4, n));
    };
    const etiquetas = ['Al menos 8 caracteres.', 'Muy corta: usa 8 caracteres o más.', 'Aceptable. Mejor si es más larga.', 'Buena.', 'Segura.'];
    const colores = ['', 'var(--coral-tx)', 'var(--sun)', 'var(--green-dark)', 'var(--green-dark)'];
    const revisar = () => {
        const n = nivel(nueva.value);
        barra.style.width = (n * 25) + '%';
        barra.style.background = colores[n];
        txt.textContent = etiquetas[n];
        noCoin.hidden = !(conf.value && conf.value !== nueva.value);
    };
    nueva.addEventListener('input', revisar);
    conf.addEventListener('input', revisar);
    document.getElementById('perfFormPass').addEventListener('submit', (e) => {
        if (nueva.value !== conf.value) { e.preventDefault(); noCoin.hidden = false; conf.focus(); }
    });
});
</script>
</body>
</html>
