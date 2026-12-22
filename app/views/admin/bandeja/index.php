<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>Bandeja de WhatsApp</title>
<?php include __DIR__ . '/../partials/_head_app.php'; ?>
<?php include __DIR__ . '/../partials/_head_fonts.php'; ?>
    <link rel="stylesheet" href="<?= asset_url('public/css/admin-unified.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>

<body>
<?php
    require __DIR__ . '/_ayudas.php';
    $flash         = $flash ?? null;
    $firma         = $firma ?? '';
    $convPedida    = (int)($convPedida ?? 0);
    $usuarioNombre = $_SESSION['usuario_nombre'] ?? 'Admin';
    $usuarioEmail  = $_SESSION['usuario_email']  ?? '';
    $cli           = $conv['cliente'] ?? null;
    $puedeEscribir = $conv && $waListo && (int)$conv['ventana'] > 0;
?>

<div class="sidebar-overlay" aria-hidden="true"></div>

<div class="app-shell">

    <?php require __DIR__ . '/../partials/_sidebar.php'; ?>

    <main class="material-main">
        <?php
            $pageTitle    = 'Bandeja';
            $pageSubtitle = 'Los chats de WhatsApp en un solo lugar';
            $showRangeFilter = false;
            $showSearch      = false;
            $headerCtas = [];
            require __DIR__ . '/../partials/_header.php';
            require __DIR__ . '/_ayudas.php'; // el menú y la cabecera pueden pisar variables comunes
        ?>

        <section class="material-content bdj<?= $conv ? ' bdj--chat' : '' ?>" id="bdj"
                 data-c="<?= $conv ? (int)$conv['id'] : 0 ?>" data-filtro="<?= $esc($filtro) ?>" data-q="<?= $esc($q) ?>" data-firma="<?= $esc($firma) ?>">

            <?php if (!$waListo): ?>
                <div class="bdj-aviso">
                    <i class="fas fa-plug-circle-exclamation" aria-hidden="true"></i>
                    WhatsApp todavía no está conectado: faltan datos en <a href="<?= BASE_URL ?>/AdminConfiguracion/index">Configuración</a>. Puedes ver los chats, pero no responder.
                </div>
            <?php endif; ?>

            <div class="bdj-cols">
                <!-- Lista -->
                <div class="bdj-lista panel">
                    <form class="buscador buscador--ancho bdj-buscar" method="get" action="<?= BASE_URL ?>/AdminBandeja/index" role="search">
                        <?php if ($filtro !== 'todas'): ?><input type="hidden" name="filtro" value="<?= $esc($filtro) ?>"><?php endif; ?>
                        <input type="search" name="q" value="<?= $esc($q) ?>" maxlength="60" placeholder="Buscar chat" aria-label="Buscar un chat por nombre o teléfono" autocomplete="off" enterkeyhint="search">
                        <button type="submit" class="buscador__btn" aria-label="Buscar"><i class="fas fa-search" aria-hidden="true"></i></button>
                    </form>
                    <div id="bdjLista"><?php require __DIR__ . '/_lista.php'; ?></div>
                </div>

                <!-- Chat -->
                <div class="bdj-chat-panel panel">
                    <?php if (!$conv): ?>
                        <div class="bdj-elige">
                            <i class="far fa-comments" aria-hidden="true"></i>
                            <p><?= $convPedida > 0 ? 'Ese chat ya no existe.' : 'Elige un chat de la lista para leerlo y responder.' ?></p>
                        </div>
                    <?php else: ?>
                        <header class="bdj-cab" id="bdjCab"><?php require __DIR__ . '/_cabecera.php'; ?></header>

                        <div class="bdj-mensajes" id="bdjMensajes" aria-live="polite"><?php require __DIR__ . '/_mensajes.php'; ?></div>

                        <?php if ($flash): ?>
                            <div class="bdj-flash bdj-flash--<?= $flash['tipo'] === 'ok' ? 'ok' : 'error' ?>" role="status"><?= $esc($flash['texto']) ?></div>
                        <?php endif; ?>

                        <form class="bdj-escribir" id="bdjForm" method="post" action="<?= BASE_URL ?>/AdminBandeja/enviar">
                            <?= csrf_field() ?>
                            <input type="hidden" name="c" value="<?= (int)$conv['id'] ?>">
                            <p class="bdj-cerrada" id="bdjCerrada"<?= $puedeEscribir || !$waListo ? ' hidden' : '' ?>>
                                <i class="fas fa-lock" aria-hidden="true"></i>
                                Pasaron más de 24 horas desde el último mensaje del cliente: WhatsApp solo deja enviar plantillas aprobadas (llegan en la siguiente fase).
                            </p>
                            <div class="bdj-escribir__fila">
                                <textarea name="texto" id="bdjTexto" rows="1" maxlength="4096" placeholder="Escribe un mensaje" aria-label="Escribe un mensaje"
                                          <?= $puedeEscribir ? '' : 'disabled' ?>><?= $esc($flash['texto_borrador'] ?? '') ?></textarea>
                                <button type="submit" class="bdj-enviar" id="bdjEnviar" aria-label="Enviar" <?= $puedeEscribir ? '' : 'disabled' ?>>
                                    <i class="fas fa-paper-plane" aria-hidden="true"></i>
                                </button>
                            </div>
                            <p class="bdj-error-envio" id="bdjErrorEnvio" role="alert" hidden></p>
                        </form>
                    <?php endif; ?>
                </div>

                <!-- Cliente -->
                <?php if ($conv): ?>
                    <aside class="bdj-cliente panel" aria-label="Datos del cliente">
                        <?php if ($cli): ?>
                            <div class="bdj-cliente__cab">
                                <span class="cli-avatar cli-avatar--grande cli-avatar--<?= $esc($cli['riesgo']) ?>" aria-hidden="true"><?= $esc($bIniciales($cli['nombre'] ?: $conv['nombre_mostrar'])) ?></span>
                                <div>
                                    <h3><?= $esc($cli['nombre'] !== '' ? $cli['nombre'] : $conv['nombre_mostrar']) ?></h3>
                                    <span class="cli-nivel cli-nivel--<?= $esc($cli['riesgo']) ?>"><?= $esc($bNivelTxt[$cli['riesgo']] ?? $cli['riesgo']) ?></span>
                                </div>
                            </div>
                            <?php if ($cli['municipio'] !== ''): ?>
                                <p class="bdj-cliente__dato"><i class="fas fa-location-dot" aria-hidden="true"></i> <?= $esc($cli['municipio']) ?><?= $cli['departamento'] !== '' ? ', ' . $esc($cli['departamento']) : '' ?></p>
                            <?php endif; ?>
                            <div class="cli-kpis bdj-kpis">
                                <div class="cli-kpi"><b><?= (int)$cli['pedidos_total'] ?></b><span>Pedidos</span></div>
                                <div class="cli-kpi cli-kpi--ok"><b><?= (int)$cli['entregados'] ?></b><span>Entregados</span></div>
                                <div class="cli-kpi cli-kpi--malo"><b><?= (int)$cli['devueltos'] ?></b><span>Devueltos</span></div>
                            </div>
                            <?php if (!empty($cli['etiquetas'])): ?>
                                <div class="cli-etqs bdj-etqs">
                                    <?php foreach ($cli['etiquetas'] as $x): ?><span class="cli-tag"><?= $esc($x['etiqueta']) ?></span><?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                            <a class="ped-btn cli-btn-sec bdj-cliente__ficha" href="<?= BASE_URL ?>/AdminClientes/index?id=<?= (int)$cli['id'] ?>"><i class="fas fa-address-card" aria-hidden="true"></i> Ver ficha completa</a>
                        <?php else: ?>
                            <div class="bdj-cliente__cab">
                                <span class="cli-avatar cli-avatar--grande" aria-hidden="true"><?= $esc($bIniciales($conv['nombre_mostrar'])) ?></span>
                                <div><h3><?= $esc($conv['nombre_mostrar']) ?></h3><span class="cli-nivel cli-nivel--nuevo">Sin pedidos</span></div>
                            </div>
                            <p class="bdj-cliente__dato">Todavía no es cliente: aparece en Clientes cuando haga su primer pedido.</p>
                        <?php endif; ?>

                        <?php if (!empty($conv['referral_titulo']) || !empty($conv['referral_ad_id'])): ?>
                            <section class="bdj-cliente__sec">
                                <h4>Llegó por un anuncio</h4>
                                <p><?= $esc($conv['referral_titulo'] ?: 'Anuncio ' . $conv['referral_ad_id']) ?></p>
                                <?php if (!empty($conv['referral_url'])): ?><a href="<?= $esc($conv['referral_url']) ?>" target="_blank" rel="noopener noreferrer">Ver el anuncio</a><?php endif; ?>
                            </section>
                        <?php endif; ?>

                        <section class="bdj-cliente__sec">
                            <h4>Chat</h4>
                            <form method="post" action="<?= BASE_URL ?>/AdminBandeja/estado">
                                <?= csrf_field() ?>
                                <input type="hidden" name="c" value="<?= (int)$conv['id'] ?>">
                                <?php if ($conv['estado'] === 'abierta'): ?>
                                    <input type="hidden" name="estado" value="cerrada">
                                    <button type="submit" class="ped-btn cli-btn-sec"><i class="fas fa-check" aria-hidden="true"></i> Cerrar chat (ya quedó resuelto)</button>
                                <?php else: ?>
                                    <input type="hidden" name="estado" value="abierta">
                                    <button type="submit" class="ped-btn cli-btn-sec"><i class="fas fa-rotate-left" aria-hidden="true"></i> Abrir de nuevo</button>
                                <?php endif; ?>
                            </form>
                        </section>
                    </aside>
                <?php endif; ?>
            </div>
        </section>
    </main>
</div>

<script>
(function () {
    var raiz = document.getElementById('bdj');
    if (!raiz) return;
    var base = window.BASE_URL || '<?= BASE_URL ?>';
    var conv = parseInt(raiz.getAttribute('data-c'), 10) || 0;
    var firma = raiz.getAttribute('data-firma') || '';
    var caja = document.getElementById('bdjMensajes');
    var texto = document.getElementById('bdjTexto');
    var form = document.getElementById('bdjForm');
    var btn = document.getElementById('bdjEnviar');
    var errorEnvio = document.getElementById('bdjErrorEnvio');
    var cerrada = document.getElementById('bdjCerrada');
    var waListo = <?= $waListo ? 'true' : 'false' ?>;

    var alFondo = function () { if (caja) caja.scrollTop = caja.scrollHeight; };
    var cercaDelFondo = function () { return !caja || caja.scrollHeight - caja.scrollTop - caja.clientHeight < 120; };
    alFondo();

    // El cuadro de texto crece con lo que se escribe (hasta un tope).
    var ajustar = function () { if (!texto) return; texto.style.height = 'auto'; texto.style.height = Math.min(texto.scrollHeight, 160) + 'px'; };
    if (texto) {
        texto.addEventListener('input', ajustar);
        // En PC, Enter envía y Mayús+Enter hace un salto de línea. En el celular, Enter es salto de línea.
        texto.addEventListener('keydown', function (ev) {
            if (ev.key === 'Enter' && !ev.shiftKey && window.matchMedia('(min-width: 992px)').matches) {
                ev.preventDefault();
                if (form.requestSubmit) form.requestSubmit(); else form.submit();
            }
        });
        ajustar();
    }

    // Enviar sin recargar (si algo falla, el formulario normal sigue funcionando sin JavaScript).
    if (form) {
        form.addEventListener('submit', function (ev) {
            ev.preventDefault();
            if (!texto || !texto.value.trim() || btn.disabled) return;
            btn.disabled = true;
            errorEnvio.hidden = true;
            fetch(form.action, { method: 'POST', body: new FormData(form), headers: { 'X-Requested-With': 'fetch' }, credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (d.ok) { texto.value = ''; ajustar(); firma = ''; refrescar(true); }
                    else { errorEnvio.textContent = d.error || 'No se pudo enviar.'; errorEnvio.hidden = false; }
                })
                .catch(function () { errorEnvio.textContent = 'No hay conexión. Intenta de nuevo.'; errorEnvio.hidden = false; })
                .then(function () { btn.disabled = !puede; texto.focus(); });
        });
    }
    var puede = !!(texto && !texto.disabled);

    // Preguntar cada pocos segundos si llegó algo (se pausa con la pestaña oculta).
    var ocupado = false;
    function refrescar(forzarFondo) {
        if (ocupado || document.hidden) return;
        ocupado = true;
        var p = new URLSearchParams({ c: conv, filtro: raiz.getAttribute('data-filtro'), q: raiz.getAttribute('data-q'), firma: firma });
        fetch(base + '/AdminBandeja/refrescar?' + p.toString(), { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
            .then(function (r) { if (r.redirected || !r.ok) throw new Error('sesion'); return r.json(); })
            .then(function (d) {
                if (!d.cambio) return;
                firma = d.firma;
                document.getElementById('bdjLista').innerHTML = d.lista;
                if (d.cabecera !== null && document.getElementById('bdjCab')) document.getElementById('bdjCab').innerHTML = d.cabecera;
                if (d.mensajes !== null && caja) {
                    var abajo = forzarFondo || cercaDelFondo();
                    caja.innerHTML = d.mensajes;
                    if (abajo) alFondo();
                }
                if (texto && typeof d.ventana === 'number') {
                    puede = waListo && d.ventana > 0;
                    texto.disabled = !puede; btn.disabled = !puede;
                    if (cerrada) cerrada.hidden = puede || !waListo;
                }
                document.querySelectorAll('[data-bdj-badge]').forEach(function (b) { b.textContent = d.sinLeer; b.hidden = !(d.sinLeer > 0); });
            })
            .catch(function () {})
            .then(function () { ocupado = false; });
    }
    setInterval(refrescar, 8000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) refrescar(); });
})();
</script>
</body>
</html>
