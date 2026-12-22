<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Seguimiento WhatsApp</title>
<?php include __DIR__ . '/../partials/_head_app.php'; ?>
<?php include __DIR__ . '/../partials/_head_fonts.php'; ?>
    <link rel="stylesheet" href="<?= asset_url('public/css/admin-unified.css') ?>">
    <link rel="stylesheet" href="<?= BASE_URL ?>/public/vendor/dataTables.dataTables.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>
<body>
<?php
$plantillas    = $plantillas    ?? [];
$usuarioNombre = $_SESSION['usuario_nombre'] ?? 'Admin';
$usuarioEmail  = $_SESSION['usuario_email']  ?? '';
?>

<div class="sidebar-overlay" aria-hidden="true"></div>
<div class="app-shell">

    <?php require __DIR__ . '/../partials/_sidebar.php'; ?>

    <main class="material-main">
        <?php
        $pageTitle    = 'Seguimiento de WhatsApp';
        $pageSubtitle = 'Tus órdenes de Dropi y a quién avisarle hoy';
        $pageTitleMovil    = 'Avisar';
        $pageSubtitleMovil = 'A quién escribirle hoy';
        $showRangeFilter = false;
        $showSearch      = false;
        $headerCtas = [[
            'href'  => BASE_URL . '/AdminPlantillasWa/importarDropi',
            'label' => 'Importar de Dropi',
            'class' => 'btn-detail',
            'icon'  => 'fa-file-import',
        ], [
            'href'  => BASE_URL . '/AdminPlantillasWa/clientesRiesgo',
            'label' => 'Clientes con devolución' . (!empty($contadores['clientes_riesgo']) ? ' (' . (int)$contadores['clientes_riesgo'] . ')' : ''),
            'class' => 'btn-detail',
            'icon'  => 'fa-user-slash',
        ]];
        require __DIR__ . '/../partials/_header.php';
        ?>

        <section class="material-content">

            <?php
            // ── Órdenes de Dropi: lo que hay que avisar hoy y el historial ──
            $c = $contadores ?? [];
            $hayOrdenes = (int)($c['todas'] ?? 0) > 0;
            $ui = $ultimaImportacion ?? null;
            // Con la conexión en vivo al día las listas están vigentes aunque el Excel tenga días:
            // el Excel solo completa novedades y valores.
            $mcpAlDia = !empty($mcpConectado) && !empty($mcpUltima) && (int)$mcpUltima['horas'] < 30;
            $desactualizada = !$mcpAlDia && (!$ui || (int)$ui['horas'] >= 30);
            $cuando = '';
            if ($ui) {
                $t = strtotime($ui['creado_en']);
                $cuando = date('Y-m-d', $t) === date('Y-m-d') ? 'hoy a las ' . date('H:i', $t)
                    : (date('Y-m-d', $t) === date('Y-m-d', strtotime('-1 day')) ? 'ayer a las ' . date('H:i', $t) : date('d/m/Y \a \l\a\s H:i', $t));
            }
            $mu = $mcpUltima ?? null;
            $mcpCuando = '';
            if ($mu) {
                $t = strtotime($mu['creado_en']);
                $mcpCuando = date('Y-m-d', $t) === date('Y-m-d') ? 'hoy a las ' . date('H:i', $t)
                    : (date('Y-m-d', $t) === date('Y-m-d', strtotime('-1 day')) ? 'ayer a las ' . date('H:i', $t) : date('d/m/Y \a \l\a\s H:i', $t));
            }
            $tarjetas = [
                // El último dato es el nombre corto que se ve en el celular (tarjetas de 3 en fila).
                ['por_avisar', 'Por avisar hoy',      'fa-bell',                 'glow-red',    'Guías, llegadas y novedades', 'Por avisar'],
                ['esperando',  'Esperando recogida',  'fa-box-open',             'glow-gold',   null,                          'Esperando'],
                ['novedad',    'Con novedad',         'fa-triangle-exclamation', 'glow-purple', 'La transportadora reportó algo', 'Novedad'],
                ['en_camino',  'En camino',           'fa-truck',                'glow-blue',   'En preparación o despachados', 'En camino'],
                ['entregados', 'Entregados',          'fa-circle-check',         'glow-green',  'En tu historial',             'Entregados'],
                ['devoluciones', 'Devoluciones',      'fa-rotate-left',          'glow-red',    null,                          'Devoluciones'],
            ];
            ?>

            <?php
            // Conexión en vivo con Dropi: se muestra igual con o sin órdenes (es justo con la lista vacía
            // cuando sirve: "Actualizar ahora" trae las órdenes sin pasar por el Excel).
            ob_start();
            ?>
                    <?= !empty($mcpSuccess) ? alert_success($mcpSuccess) : '' ?>
                    <?= !empty($mcpError) ? alert_error([$mcpError], 'Dropi (actualización automática)') : '' ?>

                    <?php /* Tarjeta de Dropi (2026-12-16): estado arriba, dos botones iguales y «Desconectar»
                             escondido en ⋯ para no tocarlo sin querer. Los id (btnMcpProbar, mcpUltimaTxt,
                             mcpProbarMsg) los usa el JS de «Actualizar ahora». */ ?>
                    <section class="dropi-tarjeta<?= !empty($mcpConectado) ? ' is-on' : '' ?>" aria-label="Conexión con Dropi">
                        <div class="dropi-tarjeta__cab">
                            <span class="dropi-tarjeta__ico<?= !empty($mcpConectado) ? ' is-on' : '' ?>" aria-hidden="true"><i class="fas fa-bolt"></i></span>
                            <div class="dropi-tarjeta__txt">
                                <p class="dropi-tarjeta__titulo">Dropi en vivo</p>
                                <?php if (!empty($mcpConectado)): ?>
                                    <p class="dropi-tarjeta__estado is-on"><span class="dropi-tarjeta__punto" aria-hidden="true"></span><span class="dropi-tarjeta__con">Conectado · </span><span id="mcpUltimaTxt"><?= $mu ? 'actualizado ' . htmlspecialchars($mcpCuando) : 'aún sin actualizar' ?></span></p>
                                <?php else: ?>
                                    <p class="dropi-tarjeta__estado">Sin conectar · solo entra con el Excel</p>
                                <?php endif; ?>
                            </div>
                            <?php if (!empty($mcpConectado)): ?>
                            <details class="dropi-tarjeta__mas">
                                <summary aria-label="Más opciones de Dropi"><i class="fas fa-ellipsis" aria-hidden="true"></i></summary>
                                <div class="dropi-tarjeta__menu">
                                    <?php /* En el celular la tarjeta va en una sola fila: «Subir Excel» pasa a este menú. */ ?>
                                    <a href="<?= BASE_URL ?>/AdminPlantillasWa/importarDropi" class="dropi-tarjeta__menu-movil"><i class="fas fa-file-import" aria-hidden="true"></i> Subir Excel de Dropi</a>
                                    <form method="POST" action="<?= BASE_URL ?>/AdminDropiMcp/desconectar" onsubmit="return confirm('¿Desconectar la actualización automática de guías?');">
                                        <?= csrf_field() ?>
                                        <button type="submit"><i class="fas fa-plug-circle-xmark" aria-hidden="true"></i> Desconectar Dropi en vivo</button>
                                    </form>
                                </div>
                            </details>
                            <?php endif; ?>
                        </div>
                        <div class="dropi-tarjeta__botones">
                            <?php if (!empty($mcpConectado)): ?>
                                <button type="button" class="dropi-tarjeta__btn dropi-tarjeta__btn--main" id="btnMcpProbar"><i class="fas fa-rotate" aria-hidden="true"></i> <span>Actualizar<span class="dropi-tarjeta__ahora"> ahora</span></span></button>
                            <?php else: ?>
                                <a href="<?= BASE_URL ?>/AdminDropiMcp/conectar" class="dropi-tarjeta__btn dropi-tarjeta__btn--main"><i class="fas fa-bolt" aria-hidden="true"></i> Conectar</a>
                            <?php endif; ?>
                            <a href="<?= BASE_URL ?>/AdminPlantillasWa/importarDropi" class="dropi-tarjeta__btn"><i class="fas fa-file-import" aria-hidden="true"></i> Subir Excel</a>
                        </div>
                        <span id="mcpProbarMsg" class="dropi-mcp-estado__msg" role="status"></span>
                    </section>
            <?php $bloqueMcp = ob_get_clean(); ?>

            <div id="seguimientoDropi" style="margin-bottom:1rem;">
                <?php if (!$hayOrdenes): ?>
                    <div class="panel" style="padding:1.1rem 1.25rem 1.25rem;">
                        <h2 style="font-size:13px;font-weight:700;margin-bottom:.4rem;"><i class="fas fa-file-excel" aria-hidden="true"></i> Todavía no hay órdenes de Dropi</h2>
                        <p style="font-size:12.5px;color:var(--tx-muted);margin-bottom:.85rem;">
                            Conecta la actualización en vivo para traerlas directo de Dropi, o descarga tus órdenes en Excel (30 días) y súbelas aquí: verás a quién avisarle que su pedido ya llegó a la oficina,
                            quién espera recogida y quién tiene novedad, y podrás consultar todo el historial.
                        </p>
                        <?= $bloqueMcp ?>
                    </div>
                <?php else: ?>
                    <p class="seg-aviso<?= $desactualizada ? '' : ' seg-aviso--al-dia' ?>" style="font-size:12.5px;margin:0 0 .75rem;color:<?= $desactualizada ? 'var(--gold)' : 'var(--tx-muted)' ?>;">
                        <i class="fas <?= $desactualizada ? 'fa-triangle-exclamation' : 'fa-file-excel' ?>" aria-hidden="true"></i>
                        <?php if ($ui): ?>
                            Última importación de Excel: <strong><?= htmlspecialchars($cuando) ?></strong> · <?= (int)$ui['ordenes'] ?> órdenes.
                            <?= $desactualizada ? 'Las listas pueden estar desactualizadas.' : '' ?>
                        <?php else: ?>
                            Aún no se registra ninguna importación de Excel.
                        <?php endif; ?>
                        <?php if ($mcpAlDia): ?>
                            El Excel completa lo que la actualización en vivo no trae: el motivo de las novedades y los valores (costo, flete, ganancia).
                        <?php else: ?>
                            Dropi actualiza si el paquete llegó a la oficina hacia las 10 a. m.: importa después de esa hora.
                        <?php endif; ?>
                        <a href="<?= BASE_URL ?>/AdminPlantillasWa/importarDropi" style="font-weight:700;">Importar Excel →</a>
                    </p>

                    <?= $bloqueMcp ?>

                    <?php /* Novedades que el MCP vio pero cuyo motivo no trae (solo el Excel lo trae): se avisa para no dejarlas pasar. */
                    $novSinMotivo = (int)($c['novedad_sin_motivo'] ?? 0); ?>
                    <div id="segNovSinMotivo" <?= $novSinMotivo > 0 ? '' : 'hidden' ?>>
                    <div class="panel" style="padding:.7rem 1rem;margin-bottom:var(--sp-4);display:flex;align-items:center;gap:var(--sp-3);flex-wrap:wrap;">
                        <i class="fas fa-triangle-exclamation" style="color:var(--gold)" aria-hidden="true"></i>
                        <div style="flex:1;min-width:240px;font-size:12.5px;color:var(--tx-muted);">
                            <strong id="segNovSinMotivoTxt" style="color:var(--tx)"><?= $novSinMotivo === 1 ? 'Tienes 1 novedad sin motivo.' : 'Tienes ' . $novSinMotivo . ' novedades sin motivo.' ?></strong>
                            Al escribirles eliges qué pasó (no encontraron la dirección, se rehusó a recibir…) y sale el mensaje que corresponde; o sube el Excel de hoy y el motivo se completa solo.
                        </div>
                        <button type="button" class="btn-primary btn-primary--sm" id="segNovSinMotivoVer"><i class="fas fa-triangle-exclamation"></i> Ver novedades</button>
                        <a href="<?= BASE_URL ?>/AdminPlantillasWa/importarDropi" class="btn-ghost" style="font-weight:700;">Importar Excel →</a>
                    </div>
                    </div>

                    <div class="stats-grid stats-grid--compacta stats-grid--seis" id="segTarjetas">
                        <?php foreach ($tarjetas as [$vistaT, $titulo, $icono, $glow, $nota, $corto]): ?>
                            <div class="stat-card <?= $glow ?><?= ($vistaT === 'por_avisar' && (int)($c['por_avisar'] ?? 0) > 0) ? ' tiene-pend' : '' ?>" role="button" tabindex="0" data-vista="<?= $vistaT ?>">
                                <div class="stat-info">
                                    <small><?= $titulo ?></small>
                                    <h2 data-c="<?= $vistaT ?>"><?= (int)($c[$vistaT] ?? 0) ?></h2>
                                    <small class="stat-corto" aria-hidden="true"><?= $corto ?></small>
                                    <?php if ($vistaT === 'esperando'): ?>
                                        <span class="target"><b data-c="piden_recordatorio"><?= (int)($c['piden_recordatorio'] ?? 0) ?></b> piden recordatorio</span>
                                    <?php elseif ($vistaT === 'devoluciones'): ?>
                                        <span class="target"><b data-c="costo_devoluciones" data-fmt="pesos">$<?= number_format((float)($c['costo_devoluciones'] ?? 0), 0, ',', '.') ?></b> en fletes de regreso</span>
                                    <?php else: ?>
                                        <span class="target"><?= $nota ?></span>
                                    <?php endif; ?>
                                </div>
                                <i class="fas <?= $icono ?> stat-icon" aria-hidden="true"></i>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="table-container" style="margin-top:1rem;">
                        <div class="table-header">
                            <h2>Órdenes de Dropi</h2>
                        </div>

                        <div class="dt-filter-bar">
                            <?php /* Las opciones de estos dos desplegables las llena el JS con lo que haya en las órdenes (y cuántas). */ ?>
                            <details class="dtf-wrap" id="segEstatusWrap">
                                <summary class="dtf-btn">
                                    <i class="fas fa-flag"></i>
                                    <span class="dtf-btn__label" id="segEstatusLabel">Estado en Dropi</span>
                                    <i class="fas fa-chevron-down dtf-btn__chev"></i>
                                </summary>
                                <div class="dtf-panel" id="segEstatusPanel">
                                    <button type="button" class="dfd-item is-active" data-valor=""><i class="fas fa-list"></i> Todos los estados</button>
                                </div>
                            </details>

                            <details class="dtf-wrap" id="segTranspWrap">
                                <summary class="dtf-btn">
                                    <i class="fas fa-truck-fast"></i>
                                    <span class="dtf-btn__label" id="segTranspLabel">Transportadora</span>
                                    <i class="fas fa-chevron-down dtf-btn__chev"></i>
                                </summary>
                                <div class="dtf-panel" id="segTranspPanel">
                                    <button type="button" class="dfd-item is-active" data-valor=""><i class="fas fa-list"></i> Todas las transportadoras</button>
                                </div>
                            </details>

                            <details class="dtf-wrap" id="segFechaWrap">
                                <summary class="dtf-btn">
                                    <i class="fas fa-calendar-alt"></i>
                                    <span class="dtf-btn__label" id="segFechaLabel">Todo el historial</span>
                                    <i class="fas fa-chevron-down dtf-btn__chev"></i>
                                </summary>
                                <div class="dtf-panel">
                                    <button type="button" class="dfd-item is-active" data-rango="todo"><i class="fas fa-infinity"></i> Todo el historial</button>
                                    <button type="button" class="dfd-item" data-rango="15"><i class="fas fa-calendar-week"></i> Últimos 15 días</button>
                                    <button type="button" class="dfd-item" data-rango="30"><i class="fas fa-calendar-week"></i> Últimos 30 días</button>
                                    <button type="button" class="dfd-item" data-rango="mes"><i class="fas fa-calendar-alt"></i> Este mes</button>
                                    <div class="dfd-divider"></div>
                                    <div class="dfd-custom">
                                        <span class="dfd-custom__label"><i class="fas fa-sliders-h"></i> Fecha del pedido</span>
                                        <form class="dfd-custom__form" id="segFechaForm">
                                            <input type="date" id="segDesde" max="<?= date('Y-m-d') ?>" aria-label="Desde">
                                            <input type="date" id="segHasta" max="<?= date('Y-m-d') ?>" aria-label="Hasta">
                                            <button type="submit">Aplicar</button>
                                        </form>
                                    </div>
                                </div>
                            </details>

                            <button type="button" class="state-chip seg-pendientes" id="segPendientes" aria-pressed="false"
                                    title="Muestra solo a quienes todavía les falta un mensaje: cada orden sale de la lista cuando le avisas">
                                <i class="fas fa-bell" aria-hidden="true"></i> Faltan por avisar <span class="seg-opcion-n" id="segPendientesN">0</span>
                            </button>

                            <button type="button" class="state-chip seg-limpiar" id="segLimpiar" hidden><i class="fas fa-xmark" aria-hidden="true"></i> Limpiar filtros</button>

                            <form class="buscador" id="segBuscarForm" role="search">
                                <input type="search" id="segBuscar" placeholder="Nombre, teléfono o guía" aria-label="Buscar una orden por nombre, teléfono, guía, producto o ciudad" autocomplete="off" enterkeyhint="search">
                                <button type="submit" class="buscador__btn" aria-label="Buscar"><i class="fas fa-search" aria-hidden="true"></i></button>
                            </form>
                        </div>

                        <?php /* Al buscar un teléfono o una guía se actualiza solo desde Dropi; aquí se dice en qué va. */ ?>
                        <p class="seg-dropi-consulta" id="segDropiConsulta" role="status" hidden></p>

                        <?php /* Solo en la cola de avisos: arrancar a avisar y seguir con el siguiente sin buscarlo en la lista. */ ?>
                        <div class="seg-cola" id="segCola" hidden>
                            <button type="button" class="btn-primary" id="segEmpezar"><i class="fab fa-whatsapp" aria-hidden="true"></i> Empezar a avisar<span class="seg-empezar-n"> (<span id="segEmpezarN"><?= (int)($c['por_avisar'] ?? 0) ?></span>)</span></button>
                            <label class="seg-cola__siguiente"><input type="checkbox" id="segSiguiente" checked> Al avisar a uno, abrir el siguiente</label>
                            <span class="seg-cola__listo" id="segListo" role="status" hidden><i class="fas fa-circle-check" aria-hidden="true"></i> Listo: ya no queda nadie por avisar.</span>
                        </div>

                        <div class="dt-table-wrap">
                            <table id="tablaOrdenesDropi" class="pedidos-dt">
                                <thead>
                                    <tr>
                                        <th>Cliente</th>
                                        <th>Estado</th>
                                        <th>Tiempo</th>
                                        <th>Producto</th>
                                        <th>Municipio</th>
                                        <th>Acción</th>
                                    </tr>
                                </thead>
                                <tbody></tbody>
                            </table>
                        </div>
                    </div>

                    <?php /* Debajo de la tabla: lo de todos los días son los pedidos; emparejar es de vez en cuando. */ ?>
                    <?php if (!empty($sinEmparejar) || !empty($emparejados)):
                        $h = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
                        $idsTienda = array_map(static fn($p) => (int)$p['id'], $productosTienda);
                        $nombresTienda = [];
                        foreach ($productosTienda as $pt) $nombresTienda[(int)$pt['id']] = $pt['nombre'] . ((int)$pt['activo'] ? '' : ' (inactivo)');

                        // Una fila por producto de Dropi: [producto, elección actual, sugerido]. La elección actual es
                        // 'ninguno', el id de tu producto, o '' si todavía no hay (o si ese producto ya no existe en la tienda).
                        $filasProductos = [];
                        foreach ($sinEmparejar as $s) $filasProductos[] = [$s, '', $s['sugerido']];
                        foreach ($emparejados as $s) {
                            $actual = $s['producto_id'] === null ? 'ninguno' : (in_array($s['producto_id'], $idsTienda, true) ? (string)$s['producto_id'] : '');
                            $filasProductos[] = [$s, $actual, null];
                        }
                        $nPend = count(array_filter($filasProductos, static fn($f) => $f[1] === ''));
                    ?>
                    <details class="panel" id="segEmparejar" <?= $nPend > 0 ? 'open' : '' ?> style="margin:var(--sp-4) 0;">
                        <summary class="panel__head" style="cursor:pointer;">
                            <h2><i class="fas fa-link" aria-hidden="true"></i> Emparejar productos de Dropi con los tuyos<span data-pend-wrap <?= $nPend > 0 ? '' : 'hidden' ?>> (<span data-pend><?= $nPend ?></span> por emparejar)</span></h2>
                        </summary>
                        <div class="panel__body">
                            <small class="help" style="display:block;margin-bottom:var(--sp-3)">
                                Elige cuál de tus productos es cada uno de Dropi: las órdenes (también las ya importadas) pasan a mostrar el nombre del tuyo.
                                Si dice <b>sugerido</b>, es por el parecido del nombre: confírmalo. Si no lo tienes, elige "No lo tengo en mi tienda".
                                ¿Te equivocaste? Pulsa <b>Editar</b> en esa fila.
                            </small>
                            <?php if (count($filasProductos) >= 6): ?>
                                <form class="buscador dropi-busca" data-buscador role="search">
                                    <input type="search" id="segEmparejarBuscar" placeholder="Buscar entre <?= count($filasProductos) ?> productos…" autocomplete="off" aria-label="Buscar un producto de Dropi o tuyo" enterkeyhint="search">
                                    <button type="submit" class="buscador__btn" aria-label="Buscar"><i class="fas fa-search" aria-hidden="true"></i></button>
                                </form>
                            <?php endif; ?>
                            <div class="dropi-scroll" tabindex="0" role="region" aria-label="Productos de Dropi y los tuyos">
                                <table class="pedidos-dt" id="tablaEmparejar">
                                    <thead><tr><th>Producto en Dropi</th><th>Tu producto</th></tr></thead>
                                    <tbody>
                                    <?php foreach ($filasProductos as [$s, $actual, $sugerido]): $pend = $actual === ''; ?>
                                        <tr data-dropi="<?= $h($s['id']) ?>" data-actual="<?= $h($actual) ?>" <?= $pend ? 'class="is-pendiente" data-pendiente' : '' ?>>
                                            <td>
                                                <div class="dropi-prod__nombre"><?= $h($s['nombre']) ?></div>
                                                <div class="dropi-prod__meta">ID en Dropi <?= $h($s['id']) ?> · <?= (int)$s['ordenes'] ?> <?= (int)$s['ordenes'] === 1 ? 'orden' : 'órdenes' ?><?= (isset($s['producto_id']) && $actual === '') ? '<span data-huerfano> · el producto que tenía ya no existe en tu tienda</span>' : '' ?></div>
                                            </td>
                                            <td>
                                                <div class="dropi-cel dropi-cel--lectura" <?= $pend ? 'hidden' : '' ?>>
                                                    <span class="dropi-cel__actual<?= $actual === 'ninguno' ? ' is-ninguno' : '' ?>" data-actual-txt><?= $h($actual === 'ninguno' ? 'No lo tengo en mi tienda' : ($nombresTienda[(int)$actual] ?? '')) ?></span>
                                                    <span class="dropi-cel__ok" role="status" hidden><i class="fas fa-check" aria-hidden="true"></i> Guardado</span>
                                                    <button type="button" class="btn-ghost" data-act="editar"><i class="fas fa-pen" aria-hidden="true"></i> Editar</button>
                                                </div>
                                                <div class="dropi-cel dropi-cel--edicion" <?= $pend ? '' : 'hidden' ?>>
                                                    <select class="form-select-sm" aria-label="Producto de tu tienda para <?= $h($s['nombre']) ?>">
                                                        <option value="">Elige tu producto…</option>
                                                        <?php foreach ($productosTienda as $pt): $esSug = $sugerido === (int)$pt['id']; $esActual = $actual === (string)(int)$pt['id']; ?>
                                                            <option value="<?= (int)$pt['id'] ?>" <?= ($esSug || $esActual) ? 'selected' : '' ?>>
                                                                <?= $h($pt['nombre']) ?><?= (int)$pt['activo'] ? '' : ' (inactivo)' ?><?= $esSug ? ' — sugerido' : '' ?>
                                                            </option>
                                                        <?php endforeach; ?>
                                                        <option value="ninguno" <?= $actual === 'ninguno' ? 'selected' : '' ?>>No lo tengo en mi tienda</option>
                                                    </select>
                                                    <button type="button" class="btn-primary btn-primary--sm" data-act="emparejar">Guardar</button>
                                                    <button type="button" class="btn-ghost" data-act="cancelar">Cancelar</button>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <p class="help" data-sin-resultados hidden style="margin:var(--sp-3) 0 0">Ningún producto coincide con tu búsqueda.</p>
                        </div>
                    </details>
                    <?php endif; ?>

                    <?php /* Celular (2026-12-16): «Avisando», una persona a la vez con el mensaje ya armado.
                             Se abre con «Empezar a avisar» o al tocar una ficha; el JS de abajo la llena.
                             En el PC no se usa (ahí sigue la ventana del mensaje). */ ?>
                    <section class="seg-ronda" id="segRonda" hidden aria-labelledby="segRondaTitulo">
                        <div class="seg-ronda__cab">
                            <button type="button" class="seg-ronda__volver" data-ronda="volver" aria-label="Volver a la lista"><i class="fas fa-chevron-left" aria-hidden="true"></i></button>
                            <h2 id="segRondaTitulo">Avisando</h2>
                            <span class="seg-ronda__pos" id="segRondaPos"></span>
                        </div>
                        <div class="seg-ronda__barra" aria-hidden="true"><span id="segRondaBarra"></span></div>
                        <div class="seg-ronda__cuerpo">
                            <div class="seg-ronda__tarjeta" id="segRondaTarjeta">
                                <div class="seg-ronda__quien">
                                    <div class="seg-ronda__quien-txt">
                                        <p class="seg-ronda__cuando" id="segRondaCuando"></p>
                                        <h3 class="seg-ronda__nombre" id="segRondaNombre"></h3>
                                        <p class="seg-ronda__lugar" id="segRondaLugar"></p>
                                        <a class="seg-ronda__ver" id="segRondaVer" href="#" hidden><i class="fas fa-address-book" aria-hidden="true"></i> Ver cliente</a>
                                    </div>
                                    <span class="seg-est" id="segRondaEst"><span class="seg-est__p" aria-hidden="true"></span><span id="segRondaEstTxt"></span></span>
                                </div>
                                <div class="seg-ronda__motivo" id="segRondaMotivo" hidden>
                                    <p class="seg-ronda__sec">¿Qué pasó con la entrega?</p>
                                    <div class="seg-ronda__motivos" id="segRondaMotivos"></div>
                                </div>
                                <div class="seg-ronda__msg" id="segRondaMsg"></div>
                                <button type="button" class="seg-ronda__editar" data-ronda="editar">Cambiar o editar el mensaje</button>
                                <div class="seg-ronda__guia" id="segRondaGuia">
                                    <div class="seg-ronda__guia-txt"><small id="segRondaTransp"></small><strong id="segRondaGuiaN"></strong></div>
                                    <button type="button" class="seg-ronda__copiar" data-ronda="copiar" aria-label="Copiar la guía"><i class="far fa-copy" aria-hidden="true"></i></button>
                                </div>
                                <a class="seg-ronda__enviar" id="segRondaEnviar" href="#" target="_blank" rel="noopener"><i class="fab fa-whatsapp" aria-hidden="true"></i> Enviar por WhatsApp</a>
                                <div class="seg-ronda__dos">
                                    <button type="button" data-ronda="saltar">Saltar por ahora</button>
                                    <button type="button" data-ronda="ya" class="seg-ronda__ya">Ya le avisé</button>
                                </div>
                            </div>
                            <p class="seg-ronda__sec seg-ronda__despues-t" id="segRondaDespuesT">Después</p>
                            <div class="seg-ronda__despues" id="segRondaDespues"></div>
                            <div class="seg-ronda__listo" id="segRondaListo" hidden>
                                <span class="seg-ronda__listo-ico" aria-hidden="true"><i class="fas fa-check"></i></span>
                                <h3>Listo por ahora</h3>
                                <p id="segRondaListoTxt"></p>
                                <button type="button" data-ronda="volver">Volver a la lista</button>
                            </div>
                        </div>
                    </section>
                <?php endif; ?>
            </div>
        </section>
    </main>
</div>

<script src="<?= BASE_URL ?>/public/vendor/jquery-3.7.1.min.js"></script>
<script src="<?= BASE_URL ?>/public/vendor/dataTables.min.js"></script>
<script src="<?= asset_url('public/js/modal-a11y.js') ?>"></script>
<script src="<?= asset_url('public/js/form-labels.js') ?>"></script>
<script src="<?= asset_url('public/js/funciones.js') ?>"></script>
<script>
// Plantillas de mensaje: las usa el compositor de WhatsApp (funciones.js) al abrir una orden.
window.__PLANTILLAS__ = <?= json_encode($plantillas, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
</script>
<script>
// Órdenes de Dropi: lista de trabajo (por avisar, esperando recogida, novedad…) e historial.
// Tabla en modo servidor: el historial puede tener miles de filas.
(() => {
    const tabla = document.getElementById('tablaOrdenesDropi');
    if (!tabla) return; // todavía no hay órdenes importadas

    const BASE = window.BASE_URL || '';
    const tarjetas  = document.querySelectorAll('#segTarjetas [data-vista]');
    const btnLimpiar = document.getElementById('segLimpiar');
    const btnPendientes = document.getElementById('segPendientes');
    const cola = document.getElementById('segCola'), btnEmpezar = document.getElementById('segEmpezar');
    const chkSiguiente = document.getElementById('segSiguiente'), msgListo = document.getElementById('segListo');
    const datos     = new Map(); // id de orden → datos para armar el mensaje
    let diasCola = null, hoySrv = ''; // en la cola de avisos: cuántas órdenes hay por día, y qué día es hoy para el servidor
    let vista  = <?= json_encode($vistaInicial ?? 'todas') ?>;
    // Los enlaces del Dashboard llegan con ?vista=…: se usa una vez y se quita de la dirección,
    // para que al recargar la página abra sin filtros.
    try {
        const dir = new URL(location.href);
        if (dir.searchParams.has('vista')) {
            dir.searchParams.delete('vista');
            history.replaceState(history.state, '', dir.pathname + dir.search + dir.hash);
        }
    } catch (e) { /* navegador viejo: el filtro se quita con «Limpiar filtros» */ }
    let buscar = '', desde = '', hasta = '', estatus = '', transp = '', pendientes = false, temporizador = null;

    const esMovil = () => window.matchMedia('(max-width: 599px)').matches;
    let ultimosContadores = {};

    const marcarVista = () => {
        tarjetas.forEach(t => t.classList.toggle('is-active', t.dataset.vista === vista));
        // Celular: en la cola de avisos, de los filtros solo queda el buscador.
        document.getElementById('seguimientoDropi').classList.toggle('seg-vista-cola', vista === 'por_avisar');
        // En "Por avisar hoy" ya se ve solo lo pendiente: el botón "Faltan por avisar" sobra.
        btnPendientes.hidden = vista === 'por_avisar';
    };

    // "Limpiar filtros" solo aparece cuando hay algo filtrado: es la forma de volver a ver todas las órdenes.
    const hayFiltros = () => vista !== 'todas' || pendientes || !!(estatus || transp || buscar || desde || hasta);

    const pintarContadores = (c) => {
        if (!c) return;
        ultimosContadores = c;
        if (c.por_avisar !== undefined) {
            const n = Number(c.por_avisar) || 0;
            const tPend = document.querySelector('#segTarjetas [data-vista="por_avisar"]');
            if (tPend) tPend.classList.toggle('tiene-pend', n > 0);   // el punto rojo del celular
            const nEmp = document.getElementById('segEmpezarN');
            if (nEmp) nEmp.textContent = n;
        }
        // El globito de "Seguimiento" en el menú se actualiza solo al ir avisando.
        // Hay dos: el del menú lateral (PC) y el de la barra de abajo (celular).
        if (c.por_avisar !== undefined) document.querySelectorAll('[data-seg-badge]').forEach(globo => { globo.textContent = c.por_avisar; globo.hidden = !c.por_avisar; });
        document.querySelectorAll('#segTarjetas [data-c]').forEach(el => {
            if (c[el.dataset.c] === undefined) return;
            el.textContent = el.dataset.fmt === 'pesos' ? '$' + Number(c[el.dataset.c]).toLocaleString('es-CO') : c[el.dataset.c];
        });
        // Aviso de "novedades sin motivo": se oculta solo cuando ya no queda ninguna.
        const avisoNov = document.getElementById('segNovSinMotivo');
        if (avisoNov && c.novedad_sin_motivo !== undefined) {
            const n = Number(c.novedad_sin_motivo) || 0;
            avisoNov.hidden = n === 0;
            document.getElementById('segNovSinMotivoTxt').textContent = n === 1 ? 'Tienes 1 novedad sin motivo.' : 'Tienes ' + n + ' novedades sin motivo.';
        }
    };

    // La cola de avisos ("Por avisar hoy" y "Faltan por avisar") sale agrupada por día: desde cuándo toca avisar a cada uno
    // (el día en que su estatus llegó al de ahora), los más atrasados primero. Cada grupo lleva su título con el total.
    const etiquetaDia = (clave) => {
        if (!clave) return { titulo: 'Sin fecha', detalle: '', atrasado: false };
        const dia = new Date(clave + 'T00:00:00');
        const hoy = new Date((hoySrv || clave) + 'T00:00:00');
        const dif = Math.round((hoy - dia) / 86400000);
        return {
            titulo: dif <= 0 ? 'Hoy' : (dif === 1 ? 'Ayer' : 'Hace ' + dif + ' días'),
            detalle: dia.toLocaleDateString('es-CO', { weekday: 'long', day: 'numeric', month: 'long' }),
            atrasado: dif > 0,
        };
    };
    const agruparPorDia = (api) => {
        tabla.querySelectorAll('tbody tr.seg-grupo').forEach(t => t.remove());
        if (!diasCola) return;
        let previo = null;
        api.rows({ page: 'current' }).every(function () {
            const fila = this.node(), clave = (this.data() || {}).dia || '';
            if (!fila || clave === previo) return;
            previo = clave;
            const e = etiquetaDia(clave), n = diasCola[clave] || 0;
            const tr = document.createElement('tr');
            tr.className = 'seg-grupo' + (e.atrasado ? ' seg-grupo--atrasado' : '');
            const td = document.createElement('td');
            td.colSpan = 6;
            const t = document.createElement('span'); t.className = 'seg-grupo__t'; t.textContent = e.titulo;
            const d = document.createElement('span'); d.className = 'seg-grupo__d'; d.textContent = e.detalle;
            const c = document.createElement('span'); c.className = 'seg-grupo__n'; c.textContent = n + ' por avisar';
            const acc = document.createElement('span'); acc.className = 'seg-grupo__acciones';
            acc.append(c);
            if (clave) {
                const ya = document.createElement('button');
                ya.type = 'button'; ya.className = 'btn-ghost seg-grupo__ya'; ya.dataset.act = 'dia'; ya.dataset.dia = clave; ya.dataset.n = n;
                ya.title = 'Márcalos como avisados sin enviar mensajes (si ya les escribiste por otro medio)';
                ya.textContent = 'Ya avisé a todos';
                acc.append(ya);
            }
            td.append(t, d, acc);
            tr.append(td);
            fila.parentNode.insertBefore(tr, fila);
        });
    };

    // Barra de la cola ("Empezar a avisar" y "abrir el siguiente"): solo se ve en la cola de avisos y si queda alguien.
    const enCola = () => vista === 'por_avisar' || pendientes;
    const primeraPendiente = () => {
        for (const b of tabla.querySelectorAll('tbody tr:not(.seg-grupo) button[data-act="avisar"]')) {
            const d = datos.get(Number(b.dataset.id));
            if (d && d.siguiente) return d;
        }
        return null;
    };
    const actualizarCola = () => { cola.hidden = !(enCola() && primeraPendiente()) && msgListo.hidden; };

    const dt = new DataTable('#tablaOrdenesDropi', {
        serverSide: true,
        searching: false,
        ordering: false,
        autoWidth: false,
        // Celular: de a 10 para que la lista no sea eterna, con «‹ Página 2 de 17 ›» en vez de la fila de números.
        pageLength: esMovil() ? 10 : 25,
        pagingType: esMovil() ? 'simple' : 'full_numbers',
        infoCallback: function (settings, inicio, fin, max, total, texto) {
            if (!esMovil() || !total) return texto.replace(/^1 órdenes/, '1 orden');
            const p = this.api().page.info();
            const num = (n) => Number(n).toLocaleString('es-CO');
            if (p.pages <= 1) return '<span>' + num(total) + (total === 1 ? ' orden' : ' órdenes') + '</span>';
            return '<b>Página ' + num(p.page + 1) + ' de ' + num(p.pages) + '</b><span>' + num(inicio) + '–' + num(fin) + ' de ' + num(total) + ' órdenes</span>';
        },
        lengthMenu: [[10, 25, 50, 100], ['10', '25', '50', '100']],
        ajax: {
            url: BASE + '/AdminPlantillasWa/ordenesDropi',
            type: 'GET',
            data: (d) => { d.vista = vista; d.buscar = buscar; d.desde = desde; d.hasta = hasta; d.estatus = estatus; d.transportadora = transp; d.aviso = pendientes ? 'pendiente' : ''; },
            dataSrc: (json) => {
                datos.clear();
                Object.keys(json.datos || {}).forEach(k => datos.set(Number(k), json.datos[k]));
                diasCola = json.dias || null;
                hoySrv = json.hoy || '';
                pintarContadores(json.contadores);
                pintarOpciones(json.opciones);
                return json.data || [];
            },
        },
        columns: [
            { data: 'cliente' }, { data: 'estado' }, { data: 'tiempo' },
            { data: 'producto' }, { data: 'lugar' }, { data: 'accion' },
        ],
        language: {
            lengthMenu:   'Mostrar _MENU_ por página',
            info:         '_TOTAL_ órdenes',
            infoEmpty:    'Sin órdenes',
            infoFiltered: '(de _MAX_ en esta lista)',
            zeroRecords:  'No hay órdenes que coincidan.',
            emptyTable:   'No hay órdenes en esta lista.',
            paginate:     { first: '«', last: '»', next: '›', previous: '‹' },
        },
        dom: 't<"dt-bottom"lip>',
        drawCallback: function () { agruparPorDia(this.api()); actualizarCola(); },
    });

    // Al pasar de página en el celular se vuelve al comienzo de la lista (el paginador queda abajo).
    // Y si la última página se quedó vacía (se avisó a todos los de ahí), se muestra la anterior.
    const enRonda = () => document.body.classList.contains('seg-ronda-abierta');
    let cambioPagina = false;
    dt.on('page', () => { cambioPagina = true; });
    dt.on('draw', () => {
        const subir = cambioPagina && esMovil() && !enRonda();
        cambioPagina = false;
        if (enRonda()) return;
        const p = dt.page.info();
        if (p.recordsDisplay > 0 && p.start >= p.recordsDisplay) { setTimeout(() => dt.page('last').draw('page'), 0); return; }
        if (subir && tabla.getBoundingClientRect().top < 76) tabla.scrollIntoView({ block: 'start' });
    });

    const recargar = (volverAlInicio = true) => { btnLimpiar.hidden = !hayFiltros(); return dt.ajax.reload(null, volverAlInicio); };

    // ── Tarjetas = listas ──
    const cambiarVista = (v) => { vista = v; marcarVista(); recargar(); };
    tarjetas.forEach(t => {
        t.addEventListener('click', () => cambiarVista(t.dataset.vista));
        t.addEventListener('keydown', (e) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); cambiarVista(t.dataset.vista); } });
    });
    marcarVista();
    btnLimpiar.hidden = !hayFiltros();

    // ── Estado en Dropi y transportadora ──
    // Las opciones salen de las órdenes mismas, con cuántas hay de cada una dentro de lo que ya se filtró
    // (el servidor las cuenta sin aplicar el propio filtro, para poder cambiar de una a otra).
    const desplegables = {
        estatus: { wrap: document.getElementById('segEstatusWrap'), panel: document.getElementById('segEstatusPanel'), label: document.getElementById('segEstatusLabel'), vacio: 'Estado en Dropi', todos: 'Todos los estados' },
        transportadora: { wrap: document.getElementById('segTranspWrap'), panel: document.getElementById('segTranspPanel'), label: document.getElementById('segTranspLabel'), vacio: 'Transportadora', todos: 'Todas las transportadoras' },
    };
    const elegido = (clave) => clave === 'estatus' ? estatus : transp;
    const nombres = { estatus: {}, transportadora: {} }; // valor → rótulo ya visto, para la opción elegida que se queda en 0

    const itemOpcion = (icono, texto, n, valor, activo) => {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'dfd-item' + (activo ? ' is-active' : '');
        b.dataset.valor = valor;
        const i = document.createElement('i'); i.className = 'fas ' + icono; i.setAttribute('aria-hidden', 'true');
        const t = document.createElement('span'); t.textContent = texto;
        b.append(i, t);
        if (n !== null) { const c = document.createElement('span'); c.className = 'seg-opcion-n'; c.textContent = n; b.append(c); }
        return b;
    };

    function pintarOpciones(op) {
        if (!op) return;
        if (op.avisos) document.getElementById('segPendientesN').textContent = op.avisos.pendientes;
        Object.keys(desplegables).forEach((clave) => {
            const d = desplegables[clave];
            const sel = elegido(clave);
            const lista = (op[clave] || []).slice();
            // La opción elegida se queda en la lista aunque en esta vista ya no tenga órdenes.
            lista.forEach(o => { nombres[clave][o.valor] = o.etiqueta; });
            if (sel && !lista.some(o => o.valor === sel)) lista.push({ valor: sel, etiqueta: nombres[clave][sel] || sel, n: 0 });
            d.panel.replaceChildren(itemOpcion('fa-list', d.todos, null, '', sel === ''));
            lista.forEach(o => d.panel.append(itemOpcion('fa-circle', o.etiqueta, o.n, o.valor, o.valor === sel)));
            const actual = lista.find(o => o.valor === sel);
            d.label.textContent = sel ? (clave === 'estatus' ? 'Estado: ' : '') + (actual ? actual.etiqueta : sel) : d.vacio;
            d.wrap.classList.toggle('dtf-wrap--active', sel !== '');
        });
    }

    Object.keys(desplegables).forEach((clave) => {
        const d = desplegables[clave];
        d.panel.addEventListener('click', (e) => {
            const b = e.target.closest('.dfd-item');
            if (!b) return;
            if (clave === 'estatus') estatus = b.dataset.valor; else transp = b.dataset.valor;
            d.wrap.open = false;
            recargar();
        });
    });

    // Un desplegable abierto se cierra al hacer clic fuera.
    document.addEventListener('click', (e) => {
        document.querySelectorAll('#segEstatusWrap[open], #segTranspWrap[open], #segFechaWrap[open]').forEach((w) => { if (!w.contains(e.target)) w.open = false; });
    });

    // ── Faltan por avisar: solo las órdenes con un mensaje pendiente; al avisar una, sale de la lista ──
    const marcarPendientes = () => { btnPendientes.classList.toggle('is-active', pendientes); btnPendientes.setAttribute('aria-pressed', pendientes ? 'true' : 'false'); };
    btnPendientes.addEventListener('click', () => { pendientes = !pendientes; marcarPendientes(); recargar(); });

    // ── Búsqueda ──
    // Mientras se busca se esconde «Ya avisé a todos»: marca el día entero, no solo lo encontrado.
    const marcarBusqueda = () => document.getElementById('seguimientoDropi').classList.toggle('seg-buscando', buscar !== '');
    const aplicarBusqueda = (texto) => {
        texto = texto.trim();
        if (texto === buscar) return;
        buscar = texto; marcarBusqueda(); recargar();
        ponerAlDia();
    };

    // Al consultar un número completo (teléfono o guía) se le pregunta a Dropi por las órdenes de ese cliente:
    // primero se ve lo guardado y, si algo cambió, la lista se vuelve a cargar sin perder la búsqueda.
    const mcpConectado = <?= !empty($mcpConectado) ? 'true' : 'false' ?>;
    const msgConsulta = document.getElementById('segDropiConsulta');
    const esNumeroCompleto = (t) => /^[\d\s+().-]+$/.test(t) && t.replace(/\D/g, '').length >= 10;
    let turnoAlDia = 0; // si se busca otra cosa mientras Dropi responde, la respuesta vieja no cambia el aviso
    const avisarConsulta = (icono, texto) => {
        const i = document.createElement('i');
        i.className = 'fas ' + icono; i.setAttribute('aria-hidden', 'true');
        msgConsulta.replaceChildren(i, ' ' + texto);
        msgConsulta.hidden = false;
    };
    function ponerAlDia() {
        const mio = ++turnoAlDia;
        if (!mcpConectado || !esNumeroCompleto(buscar)) { msgConsulta.hidden = true; return; }
        avisarConsulta('fa-spinner fa-spin', 'Revisando en Dropi si hay algo más nuevo…');
        const fd = new FormData();
        fd.append('csrf_token', window.__CSRF__ || '');
        fd.append('numero', buscar);
        fetch(BASE + '/AdminDropiMcp/alDia', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'fetch' } })
            .then(r => r.json())
            .catch(() => ({ ok: false, error: 'No se pudo consultar Dropi.' }))
            .then(j => {
                const ultima = document.getElementById('mcpUltimaTxt');
                if (j.completa && ultima) ultima.textContent = 'actualizado justo ahora';
                if (j.cambio) recargar(false);
                if (mio !== turnoAlDia) return;
                if (j.ok) avisarConsulta('fa-circle-check', 'Al día con Dropi.');
                else avisarConsulta('fa-circle-exclamation', (j.error || 'No se pudo consultar Dropi.') + ' Esto es lo último guardado.');
            });
    }
    document.getElementById('segBuscar').addEventListener('input', (e) => {
        clearTimeout(temporizador);
        temporizador = setTimeout(() => aplicarBusqueda(e.target.value), 300);
    });
    // La lupa (o Enter): busca ya; en el celular esconde el teclado para ver los resultados.
    // Con el campo vacío, la lupa solo pone el cursor en él.
    document.getElementById('segBuscarForm').addEventListener('submit', (e) => {
        e.preventDefault();
        const campo = document.getElementById('segBuscar');
        clearTimeout(temporizador);
        if (!campo.value.trim() && !buscar) { campo.focus(); return; }
        aplicarBusqueda(campo.value);
        if (esMovil()) campo.blur();
    });

    // ── Fecha del pedido ──
    const fechaWrap  = document.getElementById('segFechaWrap');
    const fechaLabel = document.getElementById('segFechaLabel');
    const iso = (d) => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
    const ponerFecha = (d, h, etiqueta, activo) => {
        desde = d; hasta = h;
        fechaLabel.textContent = etiqueta;
        fechaWrap.classList.toggle('dtf-wrap--active', !!(d || h));
        fechaWrap.querySelectorAll('.dfd-item').forEach(b => b.classList.toggle('is-active', b.dataset.rango === activo));
    };
    const aplicarFecha = (d, h, etiqueta, activo) => {
        ponerFecha(d, h, etiqueta, activo);
        fechaWrap.open = false;
        recargar();
    };
    fechaWrap.querySelectorAll('.dfd-item').forEach(b => b.addEventListener('click', () => {
        const hoy = new Date();
        const r = b.dataset.rango;
        if (r === 'todo') return aplicarFecha('', '', 'Todo el historial', 'todo');
        if (r === 'mes')  return aplicarFecha(iso(new Date(hoy.getFullYear(), hoy.getMonth(), 1)), iso(hoy), 'Este mes', 'mes');
        const ini = new Date(hoy); ini.setDate(ini.getDate() - Number(r));
        aplicarFecha(iso(ini), iso(hoy), 'Últimos ' + r + ' días', r);
    }));
    document.getElementById('segFechaForm').addEventListener('submit', (e) => {
        e.preventDefault();
        const d = document.getElementById('segDesde').value, h = document.getElementById('segHasta').value;
        if (!d && !h) return;
        if (d && h && d > h) { document.getElementById('segHasta').focus(); return; }
        aplicarFecha(d, h, (d || '…') + ' → ' + (h || '…'), '');
    });

    // "Ver novedades" del aviso de arriba: lo mismo que tocar la tarjeta "Con novedad".
    const btnVerNov = document.getElementById('segNovSinMotivoVer');
    if (btnVerNov) btnVerNov.addEventListener('click', () => {
        const tarjeta = document.querySelector('#segTarjetas [data-vista="novedad"]');
        if (tarjeta) tarjeta.click();
    });

    // ── Limpiar filtros: vuelve a "todas las órdenes", sin estado, transportadora, búsqueda ni fecha ──
    btnLimpiar.addEventListener('click', () => {
        vista = 'todas'; estatus = ''; transp = ''; buscar = ''; pendientes = false;
        marcarPendientes();
        clearTimeout(temporizador);
        marcarBusqueda();
        ponerAlDia(); // sin búsqueda: solo quita el aviso
        document.getElementById('segBuscar').value = '';
        document.getElementById('segDesde').value = '';
        document.getElementById('segHasta').value = '';
        ponerFecha('', '', 'Todo el historial', 'todo');
        marcarVista();
        recargar();
    });

    // ── Acciones de cada fila ──
    // despues: lo que se hace cuando la lista ya se actualizó (la tarjeta «Avisando» del celular pasa al siguiente).
    // texto: lo que se envió; si llevaba el enlace del club, el servidor le abre el acceso a ese cliente.
    const registrar = (d, estado, guia, soloMarcar, seguir, novedadTipo, despues, texto) => {
        const fd = new FormData();
        fd.append('orden_id', d.ordenId);
        fd.append('estado', estado);
        fd.append('guia', guia || '');
        if (novedadTipo) fd.append('novedad_tipo', novedadTipo);   // el motivo que se eligió al escribir por la novedad
        if (soloMarcar) fd.append('solo_marcar', '1');
        if (d.club && !soloMarcar && String(texto || '').includes(d.club.enlace)) fd.append('club', '1');
        fd.append('csrf_token', window.__CSRF__ || '');
        return fetch(BASE + '/AdminPlantillasWa/registrarAvisoDropi', { method: 'POST', body: fd, keepalive: true, headers: { 'X-Requested-With': 'fetch' } })
            .then(r => r.json())
            .then(j => {
                if (!j.ok) { alert(j.error || 'No se pudo guardar el aviso.'); return; }
                pintarContadores(j.contadores);
                if (seguir) dt.one('draw.dt', siguienteDeLaCola);   // cuando la lista ya se actualizó, abre el mensaje del siguiente
                if (typeof despues === 'function') dt.one('draw.dt', despues);
                recargar(false);
            })
            .catch(() => alert('No se pudo guardar el aviso. Revisa tu conexión.'));
    };

    // Abre el mensaje de una orden; al enviarlo se anota y, en la cola con "abrir el siguiente" puesto, sigue con la que toque.
    const abrirAviso = (d) => {
        // Sin "id": el compositor lo usa para pedidos de la landing y aquí no aplica.
        window.WaPicker.open({ ...d }, {
            onSend: (mensaje, estado, guia, novedadTipo) => { registrar(d, estado, guia, false, enCola() && chkSiguiente.checked, novedadTipo, null, mensaje); },
        });
    };
    function siguienteDeLaCola() {
        const d = primeraPendiente();
        if (d) { abrirAviso(d); return; }
        window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));   // cierra el último mensaje
        msgListo.hidden = false; cola.hidden = false;
        setTimeout(() => { msgListo.hidden = true; actualizarCola(); }, 8000);
    }
    try { chkSiguiente.checked = window.localStorage.getItem('segSiguiente') !== '0'; } catch (e) { /* sin almacenamiento: queda marcado */ }
    chkSiguiente.addEventListener('change', () => { try { window.localStorage.setItem('segSiguiente', chkSiguiente.checked ? '1' : '0'); } catch (e) { /* nada */ } });
    btnEmpezar.addEventListener('click', () => {
        msgListo.hidden = true;
        const d = primeraPendiente();
        if (!d) return;
        if (esMovil()) ronda.abrir(d); else abrirAviso(d);
    });

    // ── Celular: «Avisando», una persona a la vez ──
    // La tarjeta arma el mensaje con las mismas plantillas que la ventana del PC (WaPicker). Enviar abre
    // WhatsApp y anota el aviso; Saltar deja a la persona para después; Ya le avisé la anota sin mensaje.
    // La cola son las órdenes de la lista que se ve, en su orden (los más atrasados primero).
    const ronda = (() => {
        const el = document.getElementById('segRonda');
        if (!el) return { abrir: () => {} };
        const $ = (id) => document.getElementById(id);
        const enviar = $('segRondaEnviar');
        let actual = null, saltados = new Set(), avisados = 0, total = 0, tipoNovedad = '', abierta = false;

        const pendientesDeLaLista = () => {
            const lista = [];
            tabla.querySelectorAll('tbody tr:not(.seg-grupo) button.seg-wa-red').forEach((b) => {
                const d = datos.get(Number(b.dataset.id));
                if (d && d.siguiente) lista.push(d);
            });
            return lista;
        };
        const cuandoTxt = (d) => {
            const e = etiquetaDia(d.dia || '');
            return d.dia ? { txt: e.titulo + (e.atrasado ? ' · atrasado' : ' · para hoy'), tarde: e.atrasado } : { txt: '', tarde: false };
        };
        const datosConMotivo = (d) => {
            if (!d.novedadOpciones || !tipoNovedad) return d;
            const op = d.novedadOpciones.find(o => o.tipo === tipoNovedad);
            return op ? { ...d, novedadMotivo: op.motivo, novedadPeticion: op.peticion } : d;
        };
        const mensaje = (d) => {
            const W = window.WaPicker;
            return W.resolveMsg(W.getTemplate(d.siguiente), datosConMotivo(d)).replace(/{guia}/g, d.numeroGuia || '{guia}');
        };
        const ponerEstado = (nodo, txtNodo, d) => {
            nodo.className = 'seg-est seg-est--' + (d.estClase || 'otro');
            txtNodo.textContent = d.estCorto || '';
        };

        const pintar = () => {
            const d = actual;
            $('segRondaTarjeta').hidden = !d;
            $('segRondaListo').hidden = !!d;
            const pos = Math.min(avisados + 1, Math.max(total, 1));
            $('segRondaPos').textContent = d ? pos + ' de ' + Math.max(total, pos) : '';
            $('segRondaBarra').style.width = (total ? Math.min(100, Math.round(avisados / total * 100)) : 100) + '%';
            const despues = d ? pendientesDeLaLista().filter(x => x.ordenId !== d.ordenId && !saltados.has(x.ordenId)) : [];
            if (!d) {
                $('segRondaDespuesT').hidden = true;
                $('segRondaDespues').replaceChildren();
                const n = saltados.size;
                $('segRondaListoTxt').textContent = n
                    ? (n === 1 ? 'Saltaste a 1 persona: sigue en la lista para después.' : 'Saltaste a ' + n + ' personas: siguen en la lista para después.')
                    : 'Ya no queda nadie por avisar en esta lista.';
                return;
            }
            const c = cuandoTxt(d);
            $('segRondaCuando').textContent = c.txt;
            $('segRondaCuando').classList.toggle('is-tarde', c.tarde);
            $('segRondaNombre').textContent = (d.nombre + ' ' + (d.apellidos || '')).trim() || 'Sin nombre';
            $('segRondaLugar').textContent = [d.municipio, d.producto].filter(Boolean).join(' · ');
            // «Ver cliente»: la ficha del CRM, por los últimos 10 dígitos del teléfono (sirve con +57, espacios o 0 delante).
            const tel10 = String(d.telefono || '').replace(/\D+/g, '').slice(-10);
            $('segRondaVer').hidden = !/^3\d{9}$/.test(tel10);
            $('segRondaVer').href = window.BASE_URL + '/AdminClientes/telefono/' + tel10;
            ponerEstado($('segRondaEst'), $('segRondaEstTxt'), d);

            // Novedad: se elige qué pasó (cambia el mensaje). Las órdenes del MCP no traen el motivo.
            const ops = d.siguiente === 'novedad' && Array.isArray(d.novedadOpciones) ? d.novedadOpciones : [];
            $('segRondaMotivo').hidden = !ops.length;
            $('segRondaMotivos').replaceChildren(...ops.map((o) => {
                const b = document.createElement('button');
                b.type = 'button'; b.className = 'seg-ronda__motivo-op' + (o.tipo === tipoNovedad ? ' is-active' : '');
                b.textContent = o.etiqueta; b.dataset.tipo = o.tipo;
                b.setAttribute('aria-pressed', o.tipo === tipoNovedad ? 'true' : 'false');
                return b;
            }));

            const msg = mensaje(d);
            $('segRondaMsg').textContent = msg.replace(/{guia}/g, '(falta la guía)');
            enviar.href = window.WaPicker.buildWaUrl(d.telefono || '', msg.replace(/[{}]/g, ''));
            enviar.dataset.faltaGuia = msg.includes('{guia}') ? '1' : '';

            const guia = (d.numeroGuia || '').trim();
            $('segRondaGuia').hidden = !guia;
            $('segRondaTransp').textContent = 'Guía' + (d.transportadora ? ' · ' + d.transportadora : '');
            $('segRondaGuiaN').textContent = guia;
            const cp = el.querySelector('[data-ronda="copiar"]');
            cp.classList.remove('is-ok'); cp.querySelector('i').className = 'far fa-copy';

            $('segRondaDespuesT').hidden = !despues.length;
            $('segRondaDespues').replaceChildren(...despues.slice(0, 3).map((x) => {
                const f = document.createElement('div'); f.className = 'seg-ronda__fila';
                const n = document.createElement('span'); n.className = 'seg-ronda__fila-n'; n.textContent = (x.nombre + ' ' + (x.apellidos || '')).trim();
                const s = document.createElement('span'); const st = document.createElement('span'); st.className = 'seg-est__p'; st.setAttribute('aria-hidden', 'true');
                const t = document.createElement('span'); s.append(st, t); ponerEstado(s, t, x);
                f.append(n, s);
                return f;
            }));
        };

        const ir = (d) => {
            actual = d || null;
            tipoNovedad = d && d.novedadTipo && d.novedadTipo !== 'otra' ? d.novedadTipo : (d && d.novedadTipo ? 'otra' : '');
            pintar();
            el.querySelector('.seg-ronda__cuerpo').scrollTop = 0;
        };
        // El siguiente después de este: el que sigue en la lista ya actualizada, sin los saltados.
        // Si en esta página ya no queda nadie, se busca en las demás antes de decir «Listo».
        let buscando = false;
        const candidato = () => pendientesDeLaLista().find(x => !saltados.has(x.ordenId) && (!actual || x.ordenId !== actual.ordenId));
        const siguiente = () => {
            if (buscando) return;
            const x = candidato();
            const pag = dt.page.info();
            if (x || (pag.pages <= 1 && pag.start === 0)) { ir(x); return; }
            buscando = true;
            const probar = (i) => {
                if (!abierta) { buscando = false; return; }
                if (i >= dt.page.info().pages) { buscando = false; ir(undefined); return; }
                dt.one('draw', () => {
                    const y = candidato();
                    if (!y) { probar(i + 1); return; }
                    buscando = false;
                    if (abierta) ir(y);
                });
                dt.page(i).draw('page');
            };
            probar(0);
        };

        const cerrar = (desdeAtras) => {
            if (!abierta) return;
            abierta = false;
            el.hidden = true;
            document.body.classList.remove('seg-ronda-abierta');
            if (!desdeAtras && history.state && history.state.segRonda) history.back();
        };
        const abrir = (d) => {
            saltados = new Set(); avisados = 0; buscando = false;
            total = Math.max(Number(ultimosContadores.por_avisar) || 0, pendientesDeLaLista().length);
            if (vista !== 'por_avisar') total = pendientesDeLaLista().length;
            ir(d);
            el.hidden = false;
            document.body.classList.add('seg-ronda-abierta');
            if (!abierta) { abierta = true; try { history.pushState({ segRonda: 1 }, ''); } catch (e) { /* nada */ } }
            el.querySelector('.seg-ronda__volver').focus();
        };
        // El botón «atrás» del celular cierra la tarjeta en vez de salir de la página.
        window.addEventListener('popstate', () => cerrar(true));
        window.addEventListener('keydown', (e) => { if (e.key === 'Escape' && abierta && !document.querySelector('.wa-picker-overlay')) cerrar(false); });

        // Anotar el aviso y pasar al siguiente cuando la lista ya se actualizó.
        const anotar = (soloMarcar, estado, guia, novTipo, texto) => {
            const d = actual;
            if (!d) return;
            avisados++;
            registrar(d, estado || d.siguiente, guia !== undefined ? guia : (d.numeroGuia || ''), soloMarcar, false,
                novTipo !== undefined ? novTipo : (d.siguiente === 'novedad' ? tipoNovedad : ''), () => { if (abierta) siguiente(); },
                texto !== undefined ? texto : mensaje(d));
        };

        enviar.addEventListener('click', (e) => {
            if (buscando) { e.preventDefault(); return; }
            if (enviar.dataset.faltaGuia && !confirm('Esta orden no tiene número de guía. ¿Enviar así de todas formas?')) { e.preventDefault(); return; }
            anotar(false);   // el enlace abre WhatsApp; aquí solo se anota
        });

        el.addEventListener('click', (e) => {
            const op = e.target.closest('.seg-ronda__motivo-op');
            if (op) { tipoNovedad = op.dataset.tipo; pintar(); return; }
            const b = e.target.closest('[data-ronda]');
            if (!b) return;
            const acc = b.dataset.ronda;
            if (acc === 'volver') { cerrar(false); return; }
            if (!actual || buscando) return;
            if (acc === 'saltar') { saltados.add(actual.ordenId); siguiente(); return; }
            if (acc === 'ya') { anotar(true); return; }
            if (acc === 'copiar') {
                const listo = () => { b.classList.add('is-ok'); b.querySelector('i').className = 'fas fa-check'; };
                if (navigator.clipboard) navigator.clipboard.writeText(actual.numeroGuia || '').then(listo).catch(() => {});
                return;
            }
            if (acc === 'editar') {
                // La ventana de siempre, con todas las plantillas y el texto editable.
                const d = actual;
                window.WaPicker.open({ ...datosConMotivo(d), estado: d.siguiente, novedadTipo: tipoNovedad || d.novedadTipo }, {
                    onSend: (m, estado, guia, novTipo) => {
                        setTimeout(() => window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' })), 300);   // cierra la ventana
                        anotar(false, estado, guia, novTipo, m);
                    },
                });
            }
        });

        return { abrir };
    })();

    // "Ya avisé a todos" de un día: los marca sin enviar mensajes (los mismos filtros de la lista que se está viendo).
    const marcarDia = (dia, n) => {
        const e = etiquetaDia(dia);
        if (!confirm('¿Marcar como avisadas las ' + n + ' de "' + e.titulo + '"? No se envía ningún mensaje: solo se anotan como avisadas (úsalo si ya les escribiste por otro medio).')) return;
        const fd = new FormData();
        fd.append('dia', dia); fd.append('vista', vista); fd.append('aviso', pendientes ? 'pendiente' : '');
        fd.append('buscar', buscar); fd.append('desde', desde); fd.append('hasta', hasta);
        fd.append('estatus', estatus); fd.append('transportadora', transp);
        fd.append('csrf_token', window.__CSRF__ || '');
        return fetch(BASE + '/AdminPlantillasWa/marcarAvisadosDia', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'fetch' } })
            .then(r => r.json())
            .then(j => {
                if (!j.ok) { alert(j.error || 'No se pudo marcar.'); return; }
                pintarContadores(j.contadores);
                recargar(false);
            })
            .catch(() => alert('No se pudo marcar. Revisa tu conexión.'));
    };

    // ── Emparejar un producto de Dropi con uno de la tienda, y corregirlo después ──
    const panelEmparejar = document.getElementById('segEmparejar');
    if (panelEmparejar) {
        // En el celular empieza cerrado aunque haya pendientes: abierto ocupa más de una pantalla
        // y empuja las órdenes hacia abajo. El título ya dice cuántos faltan; se abre al tocarlo.
        // Desde «Más» › «Emparejar productos» se llega con #segEmparejar: ahí sí se abre y se muestra.
        const abrirEmparejar = () => {
            if (location.hash !== '#segEmparejar') return false;
            panelEmparejar.open = true;
            setTimeout(() => panelEmparejar.scrollIntoView({ block: 'start' }), 50);
            return true;
        };
        if (!abrirEmparejar() && window.matchMedia('(max-width: 599px)').matches) panelEmparejar.open = false;
        window.addEventListener('hashchange', abrirEmparejar);
        const tablaEmp   = document.getElementById('tablaEmparejar');
        const buscarEmp  = document.getElementById('segEmparejarBuscar');
        const sinResEmp  = panelEmparejar.querySelector('[data-sin-resultados]');
        const filasEmp   = () => tablaEmp.querySelectorAll('tbody tr[data-dropi]');
        const sinTildes  = (t) => String(t || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');

        // Una fila ya emparejada solo se puede guardar si la elección cambió; una pendiente siempre (y avisa si falta elegir).
        const refrescarBoton = (fila) => {
            const sel = fila.querySelector('select'), btn = fila.querySelector('[data-act="emparejar"]');
            btn.disabled = fila.dataset.actual !== '' && (!sel.value || sel.value === fila.dataset.actual);
        };
        // Lectura: el nombre de tu producto y "Editar". Edición: el selector con Guardar y Cancelar.
        const modoEdicion = (fila, editando) => {
            fila.querySelector('.dropi-cel--lectura').hidden = editando;
            fila.querySelector('.dropi-cel--edicion').hidden = !editando;
            if (editando) { refrescarBoton(fila); fila.querySelector('select').focus(); }
        };
        const cancelar = (fila) => { fila.querySelector('select').value = fila.dataset.actual; modoEdicion(fila, false); };
        const contarPendientes = () => {
            const n = tablaEmp.querySelectorAll('tbody tr[data-pendiente]').length;
            panelEmparejar.querySelector('[data-pend]').textContent = n;
            panelEmparejar.querySelector('[data-pend-wrap]').hidden = n === 0;
        };

        filasEmp().forEach(refrescarBoton);
        panelEmparejar.addEventListener('change', (e) => {
            const fila = e.target.closest('tr[data-dropi]');
            if (fila) refrescarBoton(fila);
        });
        panelEmparejar.addEventListener('keydown', (e) => {
            const fila = e.key === 'Escape' ? e.target.closest('tr[data-dropi]') : null;
            if (fila && fila.dataset.actual !== '' && !fila.querySelector('.dropi-cel--edicion').hidden) cancelar(fila);
        });

        if (buscarEmp) {
            buscarEmp.addEventListener('input', () => {
                const q = sinTildes(buscarEmp.value).trim();
                let visibles = 0;
                filasEmp().forEach((fila) => {
                    const texto = sinTildes(fila.cells[0].textContent + ' ' + fila.querySelector('[data-actual-txt]').textContent);
                    fila.hidden = !!q && !texto.includes(q);
                    if (!fila.hidden) visibles++;
                });
                sinResEmp.hidden = visibles > 0;
            });
        }

        panelEmparejar.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-act]');
            const fila = btn && btn.closest('tr[data-dropi]');
            if (!fila) return;
            if (btn.dataset.act === 'editar')   { modoEdicion(fila, true); return; }
            if (btn.dataset.act === 'cancelar') { cancelar(fila); return; }
            if (btn.dataset.act !== 'emparejar') return;

            const sel = fila.querySelector('select');
            if (!sel.value) { sel.focus(); alert('Elige tu producto, o "No lo tengo en mi tienda".'); return; }

            const fd = new FormData();
            fd.append('dropi_id', fila.dataset.dropi);
            fd.append('producto_id', sel.value);
            fd.append('csrf_token', window.__CSRF__ || '');
            btn.disabled = true;
            fetch(BASE + '/AdminPlantillasWa/emparejarProducto', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'fetch' } })
                .then(r => r.json())
                .then(j => {
                    if (!j.ok) { alert(j.error || 'No se pudo guardar.'); refrescarBoton(fila); return; }

                    // La fila se queda donde está, ahora en modo lectura con el producto elegido.
                    const ninguno = sel.value === 'ninguno';
                    fila.dataset.actual = sel.value;
                    fila.removeAttribute('data-pendiente');
                    fila.classList.remove('is-pendiente');
                    sel.querySelectorAll('option').forEach(o => { o.textContent = o.textContent.replace(/\s*— sugerido\s*$/, ''); });
                    const actual = fila.querySelector('[data-actual-txt]');
                    actual.textContent = ninguno ? 'No lo tengo en mi tienda' : sel.options[sel.selectedIndex].textContent.trim();
                    actual.classList.toggle('is-ninguno', ninguno);
                    const huerfano = fila.querySelector('[data-huerfano]');
                    if (huerfano) huerfano.remove();
                    modoEdicion(fila, false);

                    const ok = fila.querySelector('.dropi-cel__ok');
                    ok.hidden = false;
                    clearTimeout(fila._t);
                    fila._t = setTimeout(() => { ok.hidden = true; }, 2000);

                    contarPendientes();
                    recargar(false);   // la tabla muestra ya el nombre de tu producto
                })
                .catch(() => { alert('No se pudo guardar. Revisa tu conexión.'); refrescarBoton(fila); });
        });
    }

    // ── Actualización automática de guías (MCP): "Actualizar ahora" ──
    const btnMcpProbar = document.getElementById('btnMcpProbar');
    if (btnMcpProbar) {
        btnMcpProbar.addEventListener('click', () => {
            const msg = document.getElementById('mcpProbarMsg');
            const ultima = document.getElementById('mcpUltimaTxt');
            btnMcpProbar.disabled = true;
            msg.classList.remove('dropi-mcp-estado__msg--ok', 'dropi-mcp-estado__msg--error');
            msg.textContent = 'Consultando Dropi…';

            const fd = new FormData();
            fd.append('csrf_token', window.__CSRF__ || '');
            fetch(BASE + '/AdminDropiMcp/probar', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'fetch' } })
                .then(r => r.json())
                .then(j => {
                    btnMcpProbar.disabled = false;
                    if (!j.ok) { msg.classList.add('dropi-mcp-estado__msg--error'); msg.textContent = j.error || 'No se pudo actualizar.'; return; }
                    msg.classList.add('dropi-mcp-estado__msg--ok');
                    msg.textContent = `${j.nuevas || 0} nueva(s), ${j.actualizadas} actualizada(s), ${j.iguales} sin cambios.`
                        + (j.pendientes > 0 ? ` Faltan ${j.pendientes} por traer: vuelve a darle actualizar.` : '')
                        + (j.pedidos > 0 ? ` ${j.pedidos === 1 ? '1 pedido de la landing cambió' : j.pedidos + ' pedidos de la landing cambiaron'} de estado.` : '')
                        + (j.pedidos === null ? ' No se pudo actualizar el estado de los pedidos de la landing.' : '');
                    const raros = Object.keys(j.sin_clasificar || {});
                    if (raros.length) {
                        msg.textContent += ` Estatus que no conozco (quedan "Sin clasificar"): ${raros.map(k => `${k} (${j.sin_clasificar[k]})`).join(', ')}.`;
                    }
                    if (ultima) ultima.textContent = 'actualizado justo ahora';
                    if (j.actualizadas > 0 || j.nuevas > 0 || j.pedidos > 0) setTimeout(() => location.reload(), j.pedidos > 0 ? 2500 : 900);
                })
                .catch(() => { btnMcpProbar.disabled = false; msg.classList.add('dropi-mcp-estado__msg--error'); msg.textContent = 'Error de red.'; });
        });
    }

    tabla.addEventListener('click', (e) => {
        let btn = e.target.closest('[data-act]');
        // Celular: toda la ficha se toca. Con aviso pendiente abre «Avisando» en esa persona; sin aviso, la ventana del mensaje.
        if (esMovil() && (!btn || btn.classList.contains('seg-wa-red'))) {
            const fila = e.target.closest('tr[data-id]');
            const d = fila && datos.get(Number(fila.dataset.id));
            if (!d) return;
            if (d.siguiente) ronda.abrir(d); else abrirAviso(d);
            return;
        }
        if (!btn) return;
        if (btn.dataset.act === 'dia') { marcarDia(btn.dataset.dia, Number(btn.dataset.n)); return; }
        const d = datos.get(Number(btn.dataset.id));
        if (!d) return;

        if (btn.dataset.act === 'ya') {
            if (confirm('¿Marcar que ya le avisaste a este cliente por otro medio?')) registrar(d, d.siguiente, '', true);
            return;
        }
        abrirAviso(d);
    });
})();
</script>
</body>
</html>
