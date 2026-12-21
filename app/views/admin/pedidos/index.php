<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>Admin - Dashboard</title>
<?php include __DIR__ . '/../partials/_head_app.php'; ?>
<?php include __DIR__ . '/../partials/_head_fonts.php'; ?>
    <link rel="stylesheet" href="<?= asset_url('public/css/admin-unified.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>/public/vendor/dataTables.dataTables.min.css">
</head>

<body>
    <?php
    $total_pedidos   = $total_pedidos   ?? 0;
    $total_utilidad  = $total_utilidad  ?? 0;
    $total_venta     = $total_venta     ?? 0;
    $pedidos_nuevos  = $pedidos_nuevos  ?? 0;
    $pedidos         = $pedidos         ?? [];
    $rango           = $rango           ?? 'hoy';
    $desde           = $desde           ?? null;
    $hasta           = $hasta           ?? null;
    $tendencias      = $tendencias      ?? [];
    $plantillas_wa   = $plantillas_wa   ?? [];
    $dropi           = $dropi           ?? null;  // ventas reales de Dropi (null: sin sección)
    $hoy             = $hoy             ?? null;  // "Para hoy": pendientes por avisar, novedades, recogidas y nuevos (null: sin bloque)
    $dropi_serie     = $dropi_serie     ?? null;
    $pedidos_js      = $pedidos_js      ?? [];
    $pedidos30       = $pedidos30       ?? [];
    $rango_etiqueta  = $rango_etiqueta  ?? 'Fecha';
    $csv_href        = $csv_href        ?? BASE_URL . '/AdminPedidos/exportarCsv';
    $usuarioNombre   = $_SESSION['usuario_nombre'] ?? 'Admin';
    $usuarioEmail    = $_SESSION['usuario_email'] ?? 'admin@tuempresa.com';
    $showRangeFilter = false; // usamos los botones Hoy/Ayer/Semana/Mes en la tabla
    $showSearch      = false; // buscador está en la sección de tabla, más cerca del contenido
    // Pestaña «Pedidos» de la barra de abajo: la misma página con solo la lista (el resto se oculta y el
    // controlador ni lo calcula). Sin ella es «Inicio».
    $vistaPedidos    = (($_GET['vista'] ?? '') === 'pedidos');
    if ($vistaPedidos) {
        $pageTitle    = 'Pedidos';
        $pageSubtitle = 'Los pedidos de tu landing';
    }

    $renderTrend = function(array $t): string {
        if (!isset($t['dir']) || $t['dir'] === 'flat') {
            return '<span class="kpi-trend flat">—</span>';
        }
        $icon = $t['dir'] === 'up' ? '↑' : '↓';
        return '<span class="kpi-trend ' . htmlspecialchars($t['dir']) . '">'
            . $icon . ' ' . htmlspecialchars($t['label'] ?? '') . '</span>';
    };
    ?>

    <!-- Overlay sidebar (mobile) -->
    <div class="sidebar-overlay" aria-hidden="true"></div>

    <div class="app-shell">

        <!-- Sidebar -->
        <?php require __DIR__ . '/../partials/_sidebar.php'; ?>

        <!-- Main Content -->
        <main class="material-main">
            <?php require __DIR__ . '/../partials/_header.php'; ?>

            <section class="material-content <?= $vistaPedidos ? 'vista-pedidos' : 'vista-inicio' ?>">

                <?php if (!empty($hoy)):
                    $_diasES  = [1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves', 5 => 'viernes', 6 => 'sábado', 7 => 'domingo'];
                    $_mesesES = [1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril', 5 => 'mayo', 6 => 'junio', 7 => 'julio', 8 => 'agosto', 9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre'];
                    $_ahora   = new DateTime('now', new DateTimeZone('America/Bogota'));
                    $_fechaHoy = $_diasES[(int)$_ahora->format('N')] . ' ' . (int)$_ahora->format('j') . ' de ' . $_mesesES[(int)$_ahora->format('n')];
                    $_seg = BASE_URL . '/AdminPlantillasWa/index';
                    $_tareas = [
                        ['color' => 'coral', 'titulo' => 'Por avisar', 'n' => $hoy['por_avisar'],
                         'texto' => $hoy['por_avisar'] === 1 ? 'cliente espera tu mensaje' : 'clientes esperan tu mensaje',
                         'extra' => '', 'href' => $_seg . '?vista=por_avisar', 'extraAttr' => ''],
                        ['color' => 'sun', 'titulo' => 'Con novedad', 'n' => $hoy['novedad'],
                         'texto' => $hoy['novedad'] === 1 ? 'entrega con novedad' : 'entregas con novedad',
                         'extra' => $hoy['novedad_sin_motivo'] > 0 ? $hoy['novedad_sin_motivo'] . ' sin motivo' : '',
                         'href' => $_seg . '?vista=novedad', 'extraAttr' => ''],
                        ['color' => 'mint', 'titulo' => 'Esperando recogida', 'n' => $hoy['esperando'],
                         'texto' => 'en la oficina de la transportadora',
                         'extra' => $hoy['piden_recordatorio'] > 0 ? $hoy['piden_recordatorio'] . ($hoy['piden_recordatorio'] === 1 ? ' pide recordatorio' : ' piden recordatorio') : '',
                         'href' => $_seg . '?vista=esperando', 'extraAttr' => ''],
                        ['color' => 'lilac', 'titulo' => 'Pedidos nuevos', 'n' => $hoy['nuevos'],
                         'texto' => 'de la landing sin contactar',
                         'extra' => '', 'href' => '#pedidosRecientes', 'extraAttr' => ' data-hoy-nuevos'],
                    ];
                ?>
                <!-- =========================
                     PARA HOY (lo que espera una acción tuya, sin importar el rango de fechas)
                     ========================= -->
                <section class="hoy" aria-labelledby="hoyTitulo">
                    <div class="hoy__head">
                        <h2 id="hoyTitulo">Para hoy</h2>
                        <span class="hoy__fecha"><?= htmlspecialchars($_fechaHoy) ?></span>
                    </div>
                    <div class="hoy__grid">
                        <?php foreach ($_tareas as $_t): ?>
                        <a class="hoy-card hoy-card--<?= $_t['color'] ?><?= $_t['n'] === 0 ? ' is-cero' : '' ?>" href="<?= htmlspecialchars($_t['href']) ?>"<?= $_t['extraAttr'] ?>>
                            <span class="hoy-card__top">
                                <span class="hoy-card__label"><?= htmlspecialchars($_t['titulo']) ?></span>
                                <span class="hoy-card__go" aria-hidden="true"><i class="fas fa-arrow-right"></i></span>
                            </span>
                            <strong class="hoy-card__num"><?= number_format($_t['n'], 0, ',', '.') ?></strong>
                            <span class="hoy-card__sub"><?= $_t['n'] === 0 ? 'Todo al día' : htmlspecialchars($_t['texto']) ?></span>
                            <?php if ($_t['extra'] !== '' && $_t['n'] > 0): ?><span class="hoy-card__extra"><?= htmlspecialchars($_t['extra']) ?></span><?php endif; ?>
                        </a>
                        <?php endforeach; ?>
                    </div>
                </section>
                <?php endif; ?>

                <!-- =========================
                     PEDIDOS RECIENTES (lo primero que se ve: es lo que hay que atender)
                     ========================= -->
                <div class="table-container" id="pedidosRecientes">
                        <div class="table-header">
                            <h2>Pedidos Recientes</h2>
                            <a href="<?= htmlspecialchars($csv_href) ?>"
                               class="btn-csv" title="Exportar a CSV">
                                <i class="fas fa-file-csv"></i> CSV
                            </a>
                            <a href="<?= BASE_URL ?>/AdminPedidos/index?vista=pedidos&amp;rango=semana" class="ped-ver-todos">Ver todos <i class="fas fa-arrow-right" aria-hidden="true"></i></a>
                        </div>

                        <?php
                        $rangoLabel  = $rango_etiqueta;
                        $rangoActivo = ($rango !== 'hoy');
                        ?>
                        <!-- Barra de filtros unificada -->
                        <div class="dt-filter-bar">

                            <!-- Filtro: Fecha (details/summary = toggle nativo) -->
                            <details class="dtf-wrap <?= $rangoActivo ? 'dtf-wrap--active' : '' ?>" id="fechaWrap">
                                <summary class="dtf-btn">
                                    <i class="fas fa-calendar-alt"></i>
                                    <span class="dtf-btn__label"><?= htmlspecialchars($rangoLabel) ?></span>
                                    <i class="fas fa-chevron-down dtf-btn__chev"></i>
                                </summary>
                                <div class="dtf-panel">
                                    <button type="button" class="dfd-item <?= $rango==='hoy'    ?'is-active':'' ?>" data-rango="hoy"    onclick="cambiarRango('hoy')"><i class="fas fa-sun"></i> Hoy</button>
                                    <button type="button" class="dfd-item <?= $rango==='ayer'   ?'is-active':'' ?>" data-rango="ayer"   onclick="cambiarRango('ayer')"><i class="fas fa-history"></i> Ayer</button>
                                    <button type="button" class="dfd-item <?= $rango==='semana' ?'is-active':'' ?>" data-rango="semana" onclick="cambiarRango('semana')"><i class="fas fa-calendar-week"></i> Esta semana</button>
                                    <button type="button" class="dfd-item <?= $rango==='mes'    ?'is-active':'' ?>" data-rango="mes"    onclick="cambiarRango('mes')"><i class="fas fa-calendar-alt"></i> Este mes</button>
                                    <button type="button" class="dfd-item <?= $rango==='siempre' ?'is-active':'' ?>" data-rango="siempre" onclick="cambiarRango('siempre')"><i class="fas fa-infinity"></i> Desde siempre</button>
                                    <div class="dfd-divider"></div>
                                    <div class="dfd-custom">
                                        <span class="dfd-custom__label"><i class="fas fa-sliders-h"></i> Rango personalizado</span>
                                        <form class="dfd-custom__form" onsubmit="cambiarRangoPersonalizado(this); return false;">
                                            <input type="date" id="fechaDesde" value="<?= htmlspecialchars($desde ?? '') ?>" max="<?= date('Y-m-d') ?>">
                                            <input type="date" id="fechaHasta" value="<?= htmlspecialchars($hasta ?? '') ?>" max="<?= date('Y-m-d') ?>">
                                            <button type="submit">Aplicar</button>
                                        </form>
                                    </div>
                                </div>
                            </details>

                            <!-- Filtro: Estado -->
                            <?php if ($hay_club): ?>
                            <button type="button" class="dtf-btn ped-solo-club" id="soloClub" aria-pressed="false"><i class="fas fa-gift" aria-hidden="true"></i> Solo del club</button>
                            <?php endif; ?>
                            <details class="dtf-wrap" id="estadoWrap">
                                <summary class="dtf-btn">
                                    <i class="fas fa-tag"></i>
                                    <span class="dtf-btn__label" id="estadoBtnLabel">Estado</span>
                                    <i class="fas fa-chevron-down dtf-btn__chev"></i>
                                </summary>
                                <div class="dtf-panel" id="estadoPanel">
                                    <div id="stateFilterContent">
                                        <button class="state-chip is-active" data-estado=""           onclick="filtrarEstado(this)">Todos</button>
                                        <button class="state-chip" data-estado="nuevo"                onclick="filtrarEstado(this)">Nuevo</button>
                                        <button class="state-chip" data-estado="contactado"           onclick="filtrarEstado(this)">Contactado</button>
                                        <button class="state-chip" data-estado="confirmado"           onclick="filtrarEstado(this)">Confirmado</button>
                                        <button class="state-chip" data-estado="enviado"              onclick="filtrarEstado(this)">Enviado</button>
                                        <button class="state-chip" data-estado="en_oficina"           onclick="filtrarEstado(this)">En oficina</button>
                                        <button class="state-chip" data-estado="entregado"            onclick="filtrarEstado(this)">Entregado</button>
                                        <button class="state-chip" data-estado="cancelado"            onclick="filtrarEstado(this)">Cancelado</button>
                                    </div>
                                </div>
                            </details>

                            <!-- Celular, pestaña Pedidos: el filtro por estado en botones a la vista (mismos chips de arriba) -->
                            <div class="ped-chips" role="group" aria-label="Filtrar por estado">
                                <button type="button" class="ped-chip is-active" data-estado="" aria-pressed="true"><span class="ped-chip__n">0</span><span class="ped-chip__txt">Todos</span></button>
                                <button type="button" class="ped-chip" data-estado="nuevo" aria-pressed="false"><span class="ped-chip__n">0</span><span class="ped-chip__txt">Nuevos</span></button>
                                <button type="button" class="ped-chip" data-estado="contactado" aria-pressed="false"><span class="ped-chip__n">0</span><span class="ped-chip__txt">Contactados</span></button>
                                <button type="button" class="ped-chip" data-estado="confirmado" aria-pressed="false"><span class="ped-chip__n">0</span><span class="ped-chip__txt">Confirmados</span></button>
                                <button type="button" class="ped-chip" data-estado="enviado" aria-pressed="false"><span class="ped-chip__n">0</span><span class="ped-chip__txt">Enviados</span></button>
                                <button type="button" class="ped-chip" data-estado="en_oficina" aria-pressed="false"><span class="ped-chip__n">0</span><span class="ped-chip__txt">En oficina</span></button>
                                <button type="button" class="ped-chip" data-estado="entregado" aria-pressed="false"><span class="ped-chip__n">0</span><span class="ped-chip__txt">Entregados</span></button>
                                <button type="button" class="ped-chip" data-estado="cancelado" aria-pressed="false"><span class="ped-chip__n">0</span><span class="ped-chip__txt">Cancelados</span></button>
                            </div>

                            <!-- Búsqueda -->
                            <form class="buscador" data-buscador role="search">
                                <input type="search" id="dtSearchInput" placeholder="Nombre, teléfono, ciudad o producto" aria-label="Buscar un pedido por nombre, teléfono, ciudad o producto" autocomplete="off" enterkeyhint="search">
                                <button type="submit" class="buscador__btn" aria-label="Buscar"><i class="fas fa-search" aria-hidden="true"></i></button>
                            </form>

                        </div><!-- /dt-filter-bar -->

                        <div id="contenedorPedidos" class="dt-table-wrap">
                        <table id="tablaPedidos" class="pedidos-dt">
                            <thead>
                                <tr>
                                    <th>Fecha</th>
                                    <th>Cliente</th>
                                    <th>Pedido</th>
                                    <th>Estado</th>
                                    <th><span class="vh">Acciones</span></th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php require __DIR__ . '/_pedidos_filas.php'; ?>
                            </tbody>
                        </table>
                        </div><!-- /contenedorPedidos -->
                    </div><!-- /table-container -->

                <?php if ($dropi !== null): ?>
                    <?php require __DIR__ . '/_dropi_resumen.php'; ?>
                    <h2 class="dash-etiqueta solo-pc">Landing <small>cómo van los pedidos de tu página, según el período de «Pedidos Recientes»</small></h2>
                <?php endif; ?>

                <!-- =========================
                     DASHBOARD (Chart.js)
                     ========================= -->
                <section class="dash-grid solo-pc" aria-label="Dashboard">
                    <article class="panel panel--kpi kpi-purple">
                        <div class="panel__head">
                            <h2>Pedidos últimos 30 días</h2>
                        </div>
                        <div class="panel__body dash-grafico">
                            <canvas id="chartPedidos14" height="120"></canvas>
                        </div>
                    </article>

                    <article class="panel panel--kpi kpi-cyan">
                        <div class="panel__head">
                            <h2>Ventas últimos 30 días</h2>
                            <span class="chip">COP</span>
                        </div>
                        <div class="panel__body dash-grafico">
                            <canvas id="chartVentas14" height="120"></canvas>
                        </div>
                    </article>

                    <article class="panel panel--wide">
                        <div class="panel__head">
                            <h2>Distribución por estado</h2>
                        </div>
                        <div class="panel__body panel__body--center">
                            <canvas id="chartEstados" height="160"></canvas>
                        </div>
                    </article>
                </section>

                <!-- =========================
                     TARJETAS DE RESUMEN
                     ========================= -->
                <div class="stats-grid solo-pc" id="dashTarjetas">
                    <?php require __DIR__ . '/_dash_tarjetas.php'; ?>
                </div>

                <!-- =========================
                     PEDIDOS
                     ========================= -->
                <!-- Embudo de conversión -->
                <div class="funnel-wrap solo-pc">
                    <div class="panel">
                        <div class="panel__head">
                            <h2>Embudo de conversión</h2>
                        </div>
                        <div class="panel__body">
                            <div id="funnelBars" class="funnel-bars">
                                <p style="color:var(--muted);text-align:center;font-size:13px;padding:4px 0;">Calculando...</p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Solo en el celular: los gráficos, embudos y tablas (.solo-pc) quedan ocultos hasta tocar aquí.
                     En el computador este botón no se ve y todo está a la vista. -->
                <button type="button" class="dash-ver-todo" aria-expanded="false">
                    <i class="fas fa-chart-line" aria-hidden="true"></i>
                    <span>Ver análisis completo</span>
                    <i class="fas fa-chevron-down dash-ver-todo__chev" aria-hidden="true"></i>
                </button>

            </section>
        </main>

        <!-- Modal Detalle Pedido -->
        <div id="pedidoDetalle" data-pedido-detalle>
            <div class="modal-overlay" id="pedidoModal" aria-hidden="true">
                <div class="modal-card" role="dialog" aria-modal="true" aria-labelledby="pedidoModalTitle">

                    <!-- Barra fija: de quién es el pedido y la X; en el celular, además, rayita para arrastrar -->
                    <div class="modal-topbar" id="pedidoModalBarra">
                        <span class="pd-barra__asa" aria-hidden="true"></span>
                        <span class="pd-barra__txt" id="pedidoModalBarraTxt" aria-hidden="true"></span>
                        <button class="modal-close" type="button" id="pedidoModalClose" aria-label="Cerrar">
                            <i class="fas fa-xmark" aria-hidden="true"></i>
                        </button>
                    </div>

                    <!-- ✅ Aquí SIEMPRE se reemplaza el contenido (partial / loading) -->
                    <div class="modal-body" id="pedidoModalBody">
                        <div class="modal-loading">
                            <div class="modal-spinner"></div>
                            <p>Cargando detalle...</p>
                        </div>
                    </div>

                </div>
            </div>
        </div>

    </div><!-- /app-shell -->

    <!-- Datos para JS -->
    <script>
        window.__PEDIDOS__     = <?= json_encode($pedidos_js, JSON_UNESCAPED_UNICODE) ?>;
        window.__PEDIDOS30__   = <?= json_encode($pedidos30, JSON_UNESCAPED_UNICODE) ?>; // para los gráficos de 30 días
        window.__PLANTILLAS__  = <?= json_encode($plantillas_wa, JSON_UNESCAPED_UNICODE) ?>;
        window.__RANGE_INIT__  = <?= json_encode(['hoy'=>'today','ayer'=>'yesterday','semana'=>'week','mes'=>'month','personalizado'=>'custom','siempre'=>'all'][$rango] ?? 'month') ?>;
        window.__RANGE_CUSTOM__ = <?= ($rango === 'personalizado' && $desde && $hasta)
            ? json_encode(['desde' => $desde, 'hasta' => $hasta])
            : 'null' ?>;
    </script>

    <!-- Chart.js -->
    <script src="<?= BASE_URL ?>/public/vendor/chart.umd.min.js"></script>
    <script src="<?= asset_url('public/js/chart-tema.js') ?>"></script>

    <?php if ($dropi !== null): ?>
    <!-- Ventas reales de Dropi: gráficos y cambio de período/canal sin recargar -->
    <script src="<?= asset_url('public/js/dashboard-dropi.js') ?>"></script>
    <?php endif; ?>

    <!-- jQuery (requerido por DataTables CDN) -->
    <script src="<?= BASE_URL ?>/public/vendor/jquery-3.7.1.slim.min.js"></script>
    <!-- DataTables -->
    <script src="<?= BASE_URL ?>/public/vendor/dataTables.min.js"></script>
    <script>
    // ── Declaraciones hoistadas: disponibles aunque el IIFE de abajo falle ──

    var RANGOS_JS = { hoy: 'today', ayer: 'yesterday', semana: 'week', mes: 'month', personalizado: 'custom', siempre: 'all' };
    var FECHA_ISO = /^\d{4}-\d{2}-\d{2}$/;
    var cargasRango = 0;

    // Qué rango se está viendo (lo que el servidor entiende: un rango raro cuenta como "hoy").
    function claveRango(params) {
        var r = params.get('rango') || 'hoy';
        if (!RANGOS_JS.hasOwnProperty(r)) r = 'hoy';
        var d = params.get('desde') || '', h = params.get('hasta') || '';
        if (r === 'personalizado' && (!FECHA_ISO.test(d) || !FECHA_ISO.test(h) || d > h)) r = 'hoy';
        return r === 'personalizado' ? r + '|' + d + '|' + h : r;
    }
    var rangoActual = <?= json_encode($rango === 'personalizado' ? $rango . '|' . $desde . '|' . $hasta : $rango) ?>;

    // Cambiar de rango no recarga la página: el servidor entrega las tarjetas y los pedidos del rango pedido
    // (no basta filtrar en el navegador: los pedidos de meses anteriores nunca se habrían cargado) y se vuelve a
    // pintar todo. Si algo falla (sin conexión, sesión vencida), se recarga como antes.
    function cambiarRango(rango, desde, hasta) {
        var qs = 'rango=' + encodeURIComponent(rango);
        if (rango === 'personalizado' && desde && hasta) {
            qs += '&desde=' + encodeURIComponent(desde) + '&hasta=' + encodeURIComponent(hasta);
        }
        // El período y el canal de la sección de Dropi no se pierden al cambiar el filtro de la landing.
        var actual = new URLSearchParams(window.location.search);
        ['vista', 'dropi_rango', 'dropi_desde', 'dropi_hasta', 'dropi_canal'].forEach(function (k) {
            if (actual.has(k)) qs += '&' + k + '=' + encodeURIComponent(actual.get(k));
        });
        var destino = '<?= BASE_URL ?>/AdminPedidos/index?' + qs;
        if (!window.fetch || !window.URL || !window.__dtTable) { window.location.href = destino; return; }
        cargarRango(destino, true);
    }

    function cargarRango(destino, apilar) {
        var url = new URL(destino, window.location.href);
        var consulta = new URLSearchParams();
        ['rango', 'desde', 'hasta'].forEach(function (k) { if (url.searchParams.has(k)) consulta.set(k, url.searchParams.get(k)); });
        var numero = ++cargasRango;
        var ocupados = [document.getElementById('dashTarjetas'), document.querySelector('.table-container')];
        ocupados.forEach(function (el) { if (el) { el.classList.add('is-cargando'); el.setAttribute('aria-busy', 'true'); } });
        window.fetch('<?= BASE_URL ?>/AdminPedidos/vistaRango?' + consulta.toString(), {
            credentials: 'same-origin',
            headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' }
        }).then(function (r) {
            if (!r.ok) throw new Error('HTTP ' + r.status);
            return r.json();
        }).then(function (j) {
            if (numero !== cargasRango) return; // llegó otra petición después: esta ya no sirve
            if (!j || typeof j.filas !== 'string' || typeof j.tarjetas !== 'string' || !Array.isArray(j.pedidos)) throw new Error('respuesta incompleta');
            // primero la dirección: los enlaces de la sección de Dropi se arman a partir de ella
            if (apilar) window.history.pushState({ rango: 1 }, '', url.pathname + url.search + url.hash);
            pintarRango(j);
        }).catch(function () {
            if (numero === cargasRango) window.location.href = destino;
        }).then(function () {
            if (numero !== cargasRango) return;
            ocupados.forEach(function (el) { if (el) { el.classList.remove('is-cargando'); el.removeAttribute('aria-busy'); } });
        });
    }

    // Pinta lo que cambia con el rango: pedidos en memoria, tarjetas, tabla y el filtro de fecha. Los KPIs, los
    // gráficos, el embudo y el filtro de fecha de la tabla los vuelve a calcular funciones.js con 'range:change'.
    function pintarRango(j) {
        // funciones.js guarda esta misma lista, por eso se cambia por dentro y no se reemplaza
        var lista = window.__PEDIDOS__;
        lista.length = 0;
        j.pedidos.forEach(function (p) { lista.push(p); });
        window.__RANGE_CUSTOM__ = (j.rango === 'personalizado' && j.desde && j.hasta) ? { desde: j.desde, hasta: j.hasta } : null;

        var tarjetas = document.getElementById('dashTarjetas');
        if (tarjetas) tarjetas.innerHTML = j.tarjetas;

        if (window.__dtTable) window.__dtTable.destroy();
        document.querySelector('#tablaPedidos tbody').innerHTML = j.filas;
        OPCIONES_TABLA.language.emptyTable = textoSinPedidos(j.rango);
        crearTabla();

        // Como al abrir la página: sin búsqueda ni estado elegido
        var buscar = document.getElementById('dtSearchInput');
        if (buscar) buscar.value = '';
        document.querySelectorAll('#stateFilterContent .state-chip').forEach(function (c) { c.classList.toggle('is-active', c.dataset.estado === ''); });
        document.getElementById('estadoWrap').classList.remove('dtf-wrap--active');
        var club = document.getElementById('soloClub');
        if (club) club.setAttribute('aria-pressed', 'false');

        // Filtro de fecha: etiqueta, opción marcada, fechas y enlace del CSV
        var fecha = document.getElementById('fechaWrap');
        var etiqueta = fecha.querySelector('.dtf-btn__label');
        if (etiqueta) etiqueta.textContent = j.etiqueta;
        fecha.classList.toggle('dtf-wrap--active', j.rango !== 'hoy');
        fecha.open = false;
        fecha.querySelectorAll('.dfd-item').forEach(function (b) { b.classList.toggle('is-active', b.getAttribute('data-rango') === j.rango); });
        document.getElementById('fechaDesde').value = j.desde || '';
        document.getElementById('fechaHasta').value = j.hasta || '';
        var csv = document.querySelector('.table-header .btn-csv');
        if (csv && j.csv) csv.setAttribute('href', j.csv);

        rangoActual = j.rango === 'personalizado' ? j.rango + '|' + j.desde + '|' + j.hasta : j.rango;
        var codigo = RANGOS_JS[j.rango] || 'month';
        window.__RANGE_INIT__ = codigo;
        window.__RANGE_SELECTED = codigo;
        window.dispatchEvent(new CustomEvent('range:change', { detail: { range: codigo } }));
        if (window.dropiActualizarEnlaces) window.dropiActualizarEnlaces();
    }

    // Llegó un pedido (lo avisa la campana): entra solo a la tabla, sin recargar y sin perder la página, la
    // búsqueda ni los filtros. Si algo falla no pasa nada: aparece al recargar, como siempre.
    window.addEventListener('pedidos:llegaron', function (ev) {
        if (!window.fetch || !window.__dtTable) return;
        var numero = cargasRango, partes = rangoActual.split('|');
        var qs = 'rango=' + encodeURIComponent(partes[0]);
        if (partes.length === 3) qs += '&desde=' + encodeURIComponent(partes[1]) + '&hasta=' + encodeURIComponent(partes[2]);
        window.fetch('<?= BASE_URL ?>/AdminPedidos/vistaRango?' + qs, {
            credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch', 'Accept': 'application/json' }
        }).then(function (r) {
            if (!r.ok) throw new Error('HTTP ' + r.status);
            return r.json();
        }).then(function (j) {
            if (numero !== cargasRango) return; // mientras tanto cambió de rango: esa carga ya los trae
            meterPedidosNuevos(j, ev.detail.ids);
        }).catch(function () {});
        // «Pedidos nuevos» de «Para hoy»
        var tarjeta = document.querySelector('[data-hoy-nuevos]');
        if (tarjeta) window.fetch('<?= BASE_URL ?>/AdminPedidos/contadores', { credentials: 'same-origin' })
            .then(function (r) { return r.json(); }).then(function (c) {
                var n = Number(c.pedidos_nuevos) || 0, num = tarjeta.querySelector('.hoy-card__num');
                if (!n || num.textContent === String(n)) return;
                num.textContent = n;
                tarjeta.classList.remove('is-cero');
                tarjeta.querySelector('.hoy-card__sub').textContent = 'de la landing sin contactar';
                window.brillar(num);
            }).catch(function () {});
    });

    function meterPedidosNuevos(j, ids) {
        var t = window.__dtTable, caja = document.createElement('tbody');
        caja.innerHTML = j.filas;
        var nuevas = Array.prototype.filter.call(caja.querySelectorAll('tr[data-pedido-id]'), function (tr) {
            var id = tr.getAttribute('data-pedido-id');
            return ids.indexOf(id) >= 0 && !t.rows().nodes().toArray().some(function (x) { return x.getAttribute('data-pedido-id') === id; });
        });
        if (!nuevas.length) return; // no son del período que se está viendo

        var lista = window.__PEDIDOS__;
        lista.length = 0;
        j.pedidos.forEach(function (p) { lista.push(p); });
        var tarjetas = document.getElementById('dashTarjetas');
        if (tarjetas) tarjetas.innerHTML = j.tarjetas;

        if (t.rows().count() === 0) {
            // Tabla vacía: se arma de nuevo, porque DataTables aprende de las filas iniciales cómo ordenar la fecha
            var busqueda = t.search();
            t.destroy();
            document.querySelector('#tablaPedidos tbody').replaceChildren.apply(document.querySelector('#tablaPedidos tbody'), nuevas);
            t = crearTabla();
            if (busqueda) t.search(busqueda);
        } else {
            nuevas.forEach(function (tr) { t.row.add(tr); });
        }
        window.dispatchEvent(new CustomEvent('range:change', { detail: { range: window.__RANGE_SELECTED || 'month' } }));
        t.draw(false);
        actualizarLabelEstado();
        nuevas.forEach(function (tr) {
            if (!tr.isConnected) return; // quedó en otra página o la tapa un filtro
            tr.classList.add('is-recien');
            tr.addEventListener('animationend', function (e) { if (e.animationName === 'ped-brilla') tr.classList.remove('is-recien'); });
        });
    }

    // Atrás y adelante del navegador: se muestra el rango de esa dirección (sin recargar, y solo si cambió).
    window.addEventListener('popstate', function () {
        if (claveRango(new URLSearchParams(window.location.search)) !== rangoActual) cargarRango(window.location.href, false);
    });

    // "Pedidos nuevos" de «Para hoy»: cuenta todos los pendientes (de cualquier fecha), así que abre la tabla en
    // "Desde siempre" filtrada por estado Nuevo. Sin JavaScript, el enlace baja a la tabla.
    function verNuevos() {
        var aplicar = function () {
            var chip = document.querySelector('#stateFilterContent .state-chip[data-estado="nuevo"]');
            if (chip) filtrarEstado(chip);
            var tabla = document.getElementById('pedidosRecientes');
            if (tabla && tabla.scrollIntoView) tabla.scrollIntoView({ behavior: 'smooth', block: 'start' });
        };
        if (rangoActual === 'siempre') { aplicar(); return; }
        window.addEventListener('range:change', function unaVez() {
            window.removeEventListener('range:change', unaVez);
            aplicar();
        });
        cambiarRango('siempre');
    }
    document.addEventListener('click', function (e) {
        var a = e.target.closest ? e.target.closest('[data-hoy-nuevos]') : null;
        if (!a) return;
        if (window.matchMedia && window.matchMedia('(max-width: 991px)').matches) {
            e.preventDefault();
            window.location.href = '<?= BASE_URL ?>/AdminPedidos/index?vista=pedidos&rango=siempre&estado=nuevo';
            return;
        }
        if (!window.__dtTable) return;
        e.preventDefault();
        verNuevos();
    });

    function cambiarRangoPersonalizado(form) {
        var desde = document.getElementById('fechaDesde').value;
        var hasta = document.getElementById('fechaHasta').value;
        if (!desde || !hasta || desde > hasta) {
            document.getElementById('fechaHasta').focus();
            return;
        }
        cambiarRango('personalizado', desde, hasta);
    }

    function soloClubActivo() {
        var b = document.getElementById('soloClub');
        return !!b && b.getAttribute('aria-pressed') === 'true';
    }

    function actualizarLabelEstado() {
        var chip = document.querySelector('#stateFilterContent .state-chip.is-active');
        var lbl  = document.getElementById('estadoBtnLabel');
        if (!chip || !lbl) return;
        var isAll = chip.dataset.estado === '';
        var label = chip.textContent.trim();
        if (!isAll && window.__dtTable) {
            var count = window.__dtTable.rows({ filter: 'applied' }).count();
            label += ' (' + count + ')';
        }
        lbl.textContent = label;
    }

    function filtrarEstado(chip) {
        document.querySelectorAll('#stateFilterContent .state-chip').forEach(function(c) { c.classList.remove('is-active'); });
        chip.classList.add('is-active');
        var isAll = chip.dataset.estado === '';
        document.getElementById('estadoWrap').classList.toggle('dtf-wrap--active', !isAll);
        document.getElementById('estadoWrap').open = false;
        if (window.__dtTable) {
            window.__dtTable.draw();
            actualizarLabelEstado();
        }
    }

    // ── DataTable ──
    // Opciones de la tabla de pedidos (se vuelve a crear al cambiar de rango sin recargar)
    function textoSinPedidos(rango) {
        // En el Inicio del celular no hay filtro de fecha: se manda a la pestaña Pedidos
        if (rango === 'hoy' && document.querySelector('.vista-inicio') && window.matchMedia('(max-width: 599px)').matches) {
            return 'Todavía no hay pedidos hoy. Toca «Ver todos» para ver los anteriores.';
        }
        return rango === 'hoy'
            ? 'Todavía no hay pedidos hoy. Cambia la fecha arriba para ver los anteriores.'
            : 'Sin pedidos en este período.';
    }

    var OPCIONES_TABLA = {
        pageLength: 10,
        lengthMenu: [[10, 25, 50, 100], ['10', '25', '50', '100']],
        searching: true,
        order: [[0, 'desc']],
        // autoWidth escribe anchos px inline en cada <th> y pisa el
        // table-layout:fixed del CSS responsive. El layout lo maneja el CSS.
        autoWidth: false,
        columnDefs: [
            { orderable: false, targets: [3, 4] }
        ],
        language: {
            search:          '',
            searchPlaceholder: 'Buscar nombre, teléfono, ciudad, producto…',
            lengthMenu:      'Mostrar _MENU_ por página',
            info:            '_TOTAL_ pedidos',
            infoEmpty:       'Sin pedidos',
            infoFiltered:    '(filtrado de _MAX_)',
            zeroRecords:     'Sin resultados para este filtro.',
            emptyTable:      textoSinPedidos(<?= json_encode($rango) ?>),
            paginate: { first: '«', last: '»', next: '›', previous: '‹' }
        },
        dom: 't<"dt-bottom"ip>',
        drawCallback: function() {
            if (typeof initModalWidgets === 'function') initModalWidgets(document.getElementById('tablaPedidos'));
        }
    };

    // Al pasar de página la tabla no se encoge: si la página nueva es más corta (o sus filas más bajas),
    // el paginador se queda donde estaba y la página no brinca. Buscar, filtrar u ordenar sí la deja encoger.
    function sinBrincosAlPaginar(t) {
        var caja = t.table().container();
        var porPagina = false;
        t.on('page', function () {
            porPagina = true;
            caja.style.minHeight = caja.offsetHeight + 'px';
        });
        t.on('draw', function () {
            if (!porPagina) caja.style.minHeight = '';
            porPagina = false;
        });
    }

    function crearTabla() {
        var t = new DataTable('#tablaPedidos', OPCIONES_TABLA);
        sinBrincosAlPaginar(t);
        window.__dtTable = t;
        window.__DT_PEDIDOS__ = t;
        return t;
    }

    try {
        (function () {
            crearTabla();

            // Filtro por estado: nTr primero, texto normalizado como fallback
            DataTable.ext.search.push(function (settings, data, dataIndex) {
                if (settings.nTable.id !== 'tablaPedidos') return true;
                var chip = document.querySelector('#stateFilterContent .state-chip.is-active');
                var estado = chip ? chip.dataset.estado : '';
                if (!estado) return true;
                var aoRow = settings.aoData[dataIndex];
                if (aoRow && aoRow.nTr) return aoRow.nTr.dataset.estado === estado;
                var txt = (data[3] || '').trim().toLowerCase().replace(/\s+/g, '_');
                return txt === estado;
            });

            // «Solo del club»
            DataTable.ext.search.push(function (settings, data, dataIndex) {
                if (settings.nTable.id !== 'tablaPedidos' || !soloClubActivo()) return true;
                var fila = settings.aoData[dataIndex];
                return !!(fila && fila.nTr) && fila.nTr.dataset.canal === 'club';
            });

            // Filtro por rango de fecha usando data-created-ts del <tr>
            DataTable.ext.search.push(function (settings, data, dataIndex) {
                if (settings.nTable.id !== 'tablaPedidos') return true;
                var startTs = window.__RANGE_START_TS;
                var endTs   = window.__RANGE_END_TS;
                if (!startTs || !endTs) return true;
                var aoRow = settings.aoData[dataIndex];
                if (!aoRow || !aoRow.nTr) return true;
                var rowTs = parseInt(aoRow.nTr.dataset.createdTs, 10);
                if (!rowTs || isNaN(rowTs)) return true;
                return (rowTs * 1000) >= startTs && (rowTs * 1000) < endTs;
            });
        })();
    } catch (e) {
        console.error('[DataTable] Error al inicializar:', e);
    }

    // ── Celular: botones de estado de la pestaña Pedidos ──
    // Cada botón hace lo mismo que su chip del desplegable (filtrarEstado) y muestra cuántos pedidos hay
    // en ese estado dentro del período elegido; los estados sin pedidos se esconden.
    function pintarChipsMovil() {
        var caja = document.querySelector('.ped-chips');
        if (!caja) return;
        var activo = document.querySelector('#stateFilterContent .state-chip.is-active');
        var estadoActivo = activo ? activo.dataset.estado : '';
        var cuenta = { '': 0 };
        if (window.__dtTable) {
            window.__dtTable.rows().nodes().toArray().forEach(function (tr) {
                if (soloClubActivo() && tr.getAttribute('data-canal') !== 'club') return;
                var e = tr.getAttribute('data-estado') || '';
                cuenta[''] += 1;
                cuenta[e] = (cuenta[e] || 0) + 1;
            });
        }
        caja.querySelectorAll('.ped-chip').forEach(function (b) {
            var e = b.dataset.estado, n = cuenta[e] || 0, esta = e === estadoActivo;
            b.classList.toggle('is-active', esta);
            b.setAttribute('aria-pressed', esta ? 'true' : 'false');
            b.querySelector('.ped-chip__n').textContent = n;
        });
    }
    document.querySelectorAll('.ped-chip').forEach(function (b) {
        b.addEventListener('click', function () {
            var chip = document.querySelector('#stateFilterContent .state-chip[data-estado="' + b.dataset.estado + '"]');
            if (chip) filtrarEstado(chip);
            pintarChipsMovil();
        });
    });
    (function () {
        var b = document.getElementById('soloClub');
        if (!b) return;
        b.addEventListener('click', function () {
            b.setAttribute('aria-pressed', soloClubActivo() ? 'false' : 'true');
            if (window.__dtTable) window.__dtTable.draw();
            actualizarLabelEstado();
            pintarChipsMovil();
        });
    })();
    window.addEventListener('range:change', function () { setTimeout(pintarChipsMovil, 0); });
    pintarChipsMovil();
    // ?estado=nuevo en la dirección (desde «Pedidos nuevos» de Inicio): abrir ya filtrado
    (function () {
        var e = new URLSearchParams(window.location.search).get('estado');
        var chip = e ? document.querySelector('#stateFilterContent .state-chip[data-estado="' + e + '"]') : null;
        if (chip) { filtrarEstado(chip); pintarChipsMovil(); }
    })();
    // Celular: tocar cualquier parte de la ficha abre el detalle (salvo el estado y los botones)
    document.getElementById('tablaPedidos').addEventListener('click', function (e) {
        if (!window.matchMedia('(max-width: 991px)').matches) return;
        if (e.target.closest('a, button, select, input, form, .csel, [popover]')) return;
        var tr = e.target.closest('tr[data-pedido-id]');
        var ver = tr ? tr.querySelector('a.js-ver-detalle') : null;
        if (ver) ver.click();
    });

    // ── Search en tiempo real ──
    document.getElementById('dtSearchInput').addEventListener('input', function() {
        if (window.__dtTable) { window.__dtTable.search(this.value).draw(); actualizarLabelEstado(); }
    });

    // ── details: cerrar los demás al abrir uno ──
    document.querySelectorAll('details.dtf-wrap').forEach(function(det) {
        det.addEventListener('toggle', function() {
            if (det.open) {
                document.querySelectorAll('details.dtf-wrap').forEach(function(other) {
                    if (other !== det) other.open = false;
                });
            }
        });
    });

    // ── Cerrar al hacer click fuera ──
    document.addEventListener('click', function(e) {
        if (!e.target.closest('details.dtf-wrap')) {
            document.querySelectorAll('details.dtf-wrap').forEach(function(d) { d.open = false; });
        }
    });
    </script>

    <!-- Tus scripts -->
    <script src="<?= asset_url('public/js/modal-a11y.js') ?>"></script>
    <script src="<?= asset_url('public/js/funciones.js') ?>"></script>

</body>

</html>