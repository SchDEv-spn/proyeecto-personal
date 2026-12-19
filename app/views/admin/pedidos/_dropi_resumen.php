<?php
/**
 * Sección "Ventas reales · Dropi" del dashboard: lo que se vendió, entregó y devolvió según las
 * órdenes de Dropi importadas en Seguimiento, de todos los canales (landing, club, WhatsApp, vendedoras).
 * Tiene su propio período (dropi_rango) y su propio canal (dropi_canal); se cambian recargando la
 * página y dejando el filtro de los pedidos de la landing como estaba.
 *
 * Variables: $dropi (DashboardDropi::resumen + 'tendencias') y $renderTrend (la define pedidos/index.php).
 */
if (!isset($renderTrend)) { // la página ya lo define; cuando se pide solo la sección, aquí
    $renderTrend = static function (array $t): string {
        if (!isset($t['dir']) || $t['dir'] === 'flat') return '<span class="kpi-trend flat">—</span>';
        return '<span class="kpi-trend ' . htmlspecialchars($t['dir']) . '">' . ($t['dir'] === 'up' ? '↑' : '↓') . ' ' . htmlspecialchars($t['label'] ?? '') . '</span>';
    };
}
$h      = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$money  = static fn($n) => ((float)$n < 0 ? '−' : '') . '$' . number_format(abs((float)$n), 0, ',', '.'); // −$51.244, no $-51.244
$pct    = static fn($x) => $x === null ? '—' : round($x * 100) . '%';
$plural = static fn(int $n, string $uno, string $varios) => number_format($n, 0, ',', '.') . ' ' . ($n === 1 ? $uno : $varios);

$importarUrl = BASE_URL . '/AdminPlantillasWa/importarDropi';
$periodo     = $dropi['periodo'] ?? ['rango' => 'mes', 'etiqueta' => 'Este mes', 'desde' => null, 'hasta' => null];
$canalSel    = $dropi['canal_sel'] ?? 'todos';

// Los enlaces conservan lo demás de la URL (el filtro de los pedidos de la landing) y vuelven a esta sección.
$baseGet = $_GET;
unset($baseGet['url'], $baseGet['dropi_rango'], $baseGet['dropi_desde'], $baseGet['dropi_hasta'], $baseGet['dropi_canal']); // 'url' lo pone el enrutador, no es un filtro
$enlace = static function (array $cambios) use ($baseGet): string {
    return BASE_URL . '/AdminPedidos/index?' . http_build_query(array_merge($baseGet, $cambios)) . '#ventas-dropi';
};
$conCanal   = $canalSel !== 'todos' ? ['dropi_canal' => $canalSel] : [];
$conPeriodo = ['dropi_rango' => $periodo['rango']] + ($periodo['rango'] === 'personalizado' ? ['dropi_desde' => $periodo['desde'], 'dropi_hasta' => $periodo['hasta']] : []);

$rangos = ['hoy' => 'Hoy', 'ayer' => 'Ayer', 'semana' => 'Semana', 'mes' => 'Mes', 'mes_pasado' => 'Mes pasado', 'trimestre' => 'Trimestre', 'siempre' => 'Siempre'];
$nombreCanal = ['landing' => 'Landing', 'club' => 'Club', 'whatsapp' => 'WhatsApp / directo'];
$hayClub     = !empty($dropi['hay_club']); // sin pedidos del club ni club encendido no se muestra
if (!$hayClub) unset($nombreCanal['club']);
$canales     = ['todos' => 'Todos los canales'] + $nombreCanal;
$canalCorto  = ['todos' => 'Todos', 'whatsapp' => 'WhatsApp']; // en el celular

// "hoy a las 10:05", "ayer a las 10:05" o la fecha.
$cuando = static function (?string $fecha): string {
    $ts = $fecha ? strtotime($fecha) : false;
    if (!$ts) return '';
    $dias = (int)floor((strtotime(date('Y-m-d')) - strtotime(date('Y-m-d', $ts))) / 86400);
    $hora = date('g:i a', $ts);
    if ($dias <= 0) return 'hoy a las ' . $hora;
    if ($dias === 1) return 'ayer a las ' . $hora;
    return 'el ' . date('d/m/Y', $ts) . ' a las ' . $hora;
};
?>
<section class="dash-dropi" id="ventas-dropi" aria-labelledby="dropiTitulo" data-fragmento="<?= BASE_URL ?>/AdminPedidos/dropiSeccion">
    <div class="dash-dropi__head">
        <div>
            <h2 id="dropiTitulo">Ventas reales · Dropi</h2>
            <p class="help solo-pc">
                Todos los canales: landing, <?= $hayClub ? 'club, ' : '' ?>WhatsApp y tus vendedoras.
                <?php if (!empty($dropi['hay_datos'])): ?>
                    Cuenta los pedidos hechos en el período: los de la landing desde que entran (estén o no ya en Dropi) y
                    lo demás según tu última importación de Dropi<?= !empty($dropi['hay_dropi']) ? ' (' . $h($cuando($dropi['ultima_actualizacion'] ?? null)) . ')' : '' ?>.
                    <?php if (empty($dropi['hay_dropi'])): ?><b>Todavía no has importado órdenes de Dropi:</b> por ahora solo se ven los pedidos de la landing.<?php endif; ?>
                <?php endif; ?>
            </p>
        </div>
        <div class="dash-dropi__acciones">
            <a href="<?= $importarUrl ?>" class="btn-detail"><i class="fas fa-file-import" aria-hidden="true"></i> Importar órdenes</a>
        </div>
    </div>

<?php if (empty($dropi['hay_datos'])): ?>

    <div class="panel">
        <div class="panel__body dash-dropi__vacio">
            <i class="fas fa-box-open" aria-hidden="true"></i>
            <div>
                <strong>Todavía no hay pedidos de la landing ni órdenes de Dropi importadas.</strong>
                <p class="help">Cuando entren pedidos por la landing los verás aquí. Descarga tus órdenes de Dropi y súbelas en Seguimiento para ver también cuánto vendes por WhatsApp, cuánto se entrega y cuánto se devuelve.</p>
            </div>
        </div>
    </div>

<?php else:
    $t  = $dropi['total'];
    $cn = $dropi['canal'];
    $tr = $dropi['tendencias'] ?? [];
    $flat = ['dir' => 'flat', 'label' => '—'];
    $serie = $dropi['serie'];
    $porPaso = ['hora' => 'hora', 'dia' => 'día', 'semana' => 'semana', 'mes' => 'mes'][$serie['paso']] ?? 'día';
?>

    <div class="dash-filtros">
        <div class="dash-filtros__grupo dash-filtros__grupo--periodo" role="group" aria-label="Período">
            <?php foreach ($rangos as $k => $nombre): ?>
                <a class="state-chip<?= $periodo['rango'] === $k ? ' is-active' : '' ?>" href="<?= $h($enlace(['dropi_rango' => $k] + $conCanal)) ?>"
                   <?= $periodo['rango'] === $k ? 'aria-current="true"' : '' ?>><?= $h($nombre) ?></a>
            <?php endforeach; ?>

            <details class="dtf-wrap<?= $periodo['rango'] === 'personalizado' ? ' dtf-wrap--active' : '' ?>" id="dropiFechaWrap">
                <summary class="dtf-btn">
                    <i class="fas fa-calendar-alt" aria-hidden="true"></i>
                    <span class="dtf-btn__label"><?= $periodo['rango'] === 'personalizado' ? $h($periodo['etiqueta']) : 'Fechas' ?></span>
                    <i class="fas fa-chevron-down dtf-btn__chev" aria-hidden="true"></i>
                </summary>
                <div class="dtf-panel">
                    <div class="dfd-custom">
                        <span class="dfd-custom__label"><i class="fas fa-sliders-h" aria-hidden="true"></i> Fecha del pedido</span>
                        <form class="dfd-custom__form" method="get" action="<?= BASE_URL ?>/AdminPedidos/index#ventas-dropi">
                            <?php foreach ($baseGet as $nombre => $valor): if (is_array($valor)) continue; ?>
                                <input type="hidden" name="<?= $h($nombre) ?>" value="<?= $h($valor) ?>">
                            <?php endforeach; ?>
                            <?php if ($canalSel !== 'todos'): ?><input type="hidden" name="dropi_canal" value="<?= $h($canalSel) ?>"><?php endif; ?>
                            <input type="hidden" name="dropi_rango" value="personalizado">
                            <input type="date" name="dropi_desde" required max="<?= date('Y-m-d') ?>" value="<?= $h($periodo['desde'] ?? '') ?>" aria-label="Desde">
                            <input type="date" name="dropi_hasta" required max="<?= date('Y-m-d') ?>" value="<?= $h($periodo['hasta'] ?? '') ?>" aria-label="Hasta">
                            <button type="submit">Aplicar</button>
                        </form>
                    </div>
                </div>
            </details>
        </div>

        <div class="dash-filtros__grupo dash-filtros__grupo--canal" role="group" aria-label="Canal">
            <?php foreach ($canales as $k => $nombre): ?>
                <a class="state-chip state-chip--canal<?= $canalSel === $k ? ' is-active' : '' ?>" href="<?= $h($enlace($conPeriodo + ($k !== 'todos' ? ['dropi_canal' => $k] : []))) ?>"
                   <?= $canalSel === $k ? 'aria-current="true"' : '' ?>><?php if ($k === 'club'): ?><i class="fas fa-gift canal-club" aria-hidden="true"></i><?php endif; ?><span class="canal-largo"><?= $h($nombre) ?></span><span class="canal-corto"><?= $h($canalCorto[$k] ?? $nombre) ?></span></a>
            <?php endforeach; ?>
        </div>
    </div>

    <p class="dash-resumen-periodo help">
        Mostrando <b><?= $h($periodo['etiqueta']) ?></b><?= $canalSel !== 'todos' ? ' · solo <b>' . $h($nombreCanal[$canalSel]) . '</b>' : '' ?>.
    </p>

<?php
    // Tarjeta grande (decisiones del dueño 2026-12-18): lo que se espera ganar con los pedidos montados en el período
    // elegido arriba (hoy, ayer, este mes…), landing y WhatsApp, sin restar devoluciones. Las barras dejan ver si la
    // operación va mejorando: Hoy y Ayer junto a los 6 días anteriores; los demás períodos por día, semana o mes.
    $ge      = $dropi['ganancia_esperada'] ?? ['valor' => 0.0, 'pedidos' => 0, 'sin_estimacion' => 0, 'barras' => [], 'actual' => null, 'comparar' => null];
    $barrasG = $ge['barras'];
    $nBarras = count($barrasG);
    $resaltar = $ge['actual'] ?? (in_array($periodo['rango'], ['semana', 'mes', 'trimestre', 'siempre'], true) ? $nBarras - 1 : -1);
    $muchas  = $nBarras > 7;   // con muchas barras las cifras no caben: se ven al pasar el mouse o al tocar
    $maxG    = max(1.0, $nBarras ? max(array_column($barrasG, 'ganancia')) : 1.0);
    $cuandoG = ['hoy' => 'hoy', 'ayer' => 'ayer', 'semana' => 'esta semana', 'mes' => 'este mes', 'mes_pasado' => 'el mes pasado',
                'trimestre' => 'este trimestre', 'siempre' => 'desde siempre'][$periodo['rango']] ?? $periodo['etiqueta'];
    $corto   = static function (float $n): string { // $85 mil, $1,2 M: que quepa sobre la barra
        $a = abs($n); $s = $n < 0 ? '−' : '';
        if ($a >= 1e6) return $s . '$' . rtrim(rtrim(number_format($a / 1e6, 1, ',', '.'), '0'), ',') . ' M';
        if ($a >= 1e3) return $s . '$' . number_format($a / 1e3, 0, ',', '.') . ' mil';
        return $s . '$' . number_format($a, 0, ',', '.');
    };
?>
    <div class="dash-kpis" id="dropiTarjetas">
        <div class="stat-card stat-card--hero glow-blue">
            <div class="stat-info">
                <small>Ganancia esperada <?= $h($cuandoG) ?></small>
                <h2><?= $money($ge['valor']) ?></h2>
                <span class="target">
                    <?= $ge['pedidos'] > 0 ? 'De ' . $plural($ge['pedidos'], 'pedido montado', 'pedidos montados') . ', si se entregan' : 'Todavía no hay pedidos ' . $h($cuandoG) ?><?= $canalSel !== 'todos' ? ' · solo ' . $h($nombreCanal[$canalSel]) : '' ?>
                </span>
                <?php if (!empty($ge['comparar'])): ?>
                    <span class="target"><?= $h($ge['comparar'][0]) ?>: <b><?= $money($ge['comparar'][1]) ?></b></span>
                <?php endif; ?>
                <?php if ($ge['sin_estimacion'] > 0): ?>
                    <span class="target dash-aviso" title="Ni Dropi trae el costo del proveedor ni el producto está emparejado con uno tuyo con precio de proveedor (Seguimiento › Emparejar productos).">
                        <?= $plural($ge['sin_estimacion'], 'pedido sin costo', 'pedidos sin costo') ?>: no suman todavía
                    </span>
                <?php endif; ?>
            </div>
            <?php if ($nBarras > 1): ?>
            <ol class="hero-dias<?= $muchas ? ' hero-dias--muchas' : '' ?>" aria-label="Ganancia esperada en el tiempo">
                <?php foreach ($barrasG as $i => $b):
                    $lado = $i < $nBarras / 3 ? ' is-izq' : ($i >= $nBarras * 2 / 3 ? ' is-der' : '');
                    $ext  = $i === 0 || $i === $nBarras - 1 ? ' is-extremo' : '';
                    $txt  = $b['titulo'] . ': ' . $money($b['ganancia']) . ' · ' . $plural($b['pedidos'], 'pedido', 'pedidos'); ?>
                    <li class="hero-dias__dia<?= $i === $resaltar ? ' is-hoy' : '' ?><?= $lado . $ext ?>" tabindex="0" aria-label="<?= $h($txt) ?>">
                        <?php if (!$muchas): ?><span class="hero-dias__valor" aria-hidden="true"><?= $b['pedidos'] > 0 ? $corto($b['ganancia']) : '—' ?></span><?php endif; ?>
                        <span class="hero-dias__pista" aria-hidden="true"><i style="--h:<?= max(3, (int)round(max(0, $b['ganancia']) / $maxG * 100)) ?>%"></i></span>
                        <span class="hero-dias__dia-txt" aria-hidden="true"><?= $h($muchas && !in_array($b['etiqueta'], ['Hoy', 'Ayer', 'Antier'], true) ? $b['fecha'] : $b['etiqueta']) ?></span>
                        <span class="hero-dias__tip" aria-hidden="true"><b><?= $money($b['ganancia']) ?></b> <?= $h($b['titulo']) ?> · <?= $plural($b['pedidos'], 'pedido', 'pedidos') ?></span>
                    </li>
                <?php endforeach; ?>
            </ol>
            <?php endif; ?>
            <?php /* Del período elegido arriba, cuando ya hay pedidos cerrados (entregados o devueltos):
                     cuánto se entrega y lo que de verdad quedó, ya restados los fletes de las devoluciones. */
            if ($t['cerradas'] > 0): $tasaPct = (int)round(($t['tasa_entrega'] ?? 0) * 100); ?>
            <div class="hero-tasa">
                <div class="hero-tasa__fila"><span>Tasa de entrega · <?= $h($periodo['etiqueta']) ?></span><b><?= $pct($t['tasa_entrega']) ?></b></div>
                <div class="hero-tasa__pista" aria-hidden="true"><span style="width:<?= $tasaPct ?>%"></span></div>
                <span class="hero-tasa__nota">
                    <?= $plural($t['entregadas'], 'entregada', 'entregadas') ?> · <?= $plural($t['devoluciones'], 'devuelta', 'devueltas') ?>.
                    Ganancia de lo entregado: <b><?= $money($t['ganancia_entregada_neta']) ?></b><?= $t['flete_devolucion'] > 0 ? ' (' . $money($t['ganancia_entregada']) . ' − fletes de regreso ' . $money($t['flete_devolucion']) . ')' : '' ?><?= $canalSel === 'club' ? ', ya descontado el regalo' : '' ?>
                </span>
            </div>
            <?php endif; ?>
        </div>

        <div class="stat-card glow-green">
            <div class="stat-info">
                <small>Órdenes</small>
                <h2><?= number_format($t['ordenes'], 0, ',', '.') ?></h2>
                <?php if ($canalSel === 'todos'): ?>
                    <span class="target"><?= number_format($cn['landing']['ordenes'], 0, ',', '.') ?> landing · <?php if ($hayClub): ?><b class="canal-club"><?= number_format($cn['club']['ordenes'], 0, ',', '.') ?> club</b> · <?php endif; ?><?= number_format($cn['whatsapp']['ordenes'], 0, ',', '.') ?> WhatsApp</span>
                <?php else: ?>
                    <span class="target">Solo <?= $h($nombreCanal[$canalSel]) ?></span>
                <?php endif; ?>
                <?php if ($t['canceladas'] > 0): ?>
                    <span class="target"><?= $plural($t['canceladas'], 'cancelada', 'canceladas') ?> (cuentan como órdenes, no como venta)</span>
                <?php endif; ?>
                <span class="target"><?= ($renderTrend)($tr['ordenes'] ?? $flat) ?> vs per. ant.</span>
            </div>
            <i class="fas fa-clipboard-list stat-icon" aria-hidden="true"></i>
        </div>

        <div class="stat-card glow-purple">
            <div class="stat-info">
                <small>Entregado</small>
                <h2><?= $money($t['valor_entregado']) ?></h2>
                <span class="target"><?= $plural($t['entregadas'], 'orden entregada', 'órdenes entregadas') ?></span>
                <span class="target"><?= ($renderTrend)($tr['entregado'] ?? $flat) ?> vs per. ant.</span>
            </div>
            <i class="fas fa-circle-check stat-icon" aria-hidden="true"></i>
        </div>

        <div class="stat-card glow-red">
            <div class="stat-info">
                <small>Devoluciones</small>
                <h2><?= number_format($t['devoluciones'], 0, ',', '.') ?></h2>
                <span class="target"><b><?= $money($t['flete_devolucion']) ?></b> en fletes de regreso</span>
                <span class="target"><?= $money($t['valor_devuelto']) ?> en producto devuelto</span>
            </div>
            <i class="fas fa-rotate-left stat-icon" aria-hidden="true"></i>
        </div>

        <div class="stat-card glow-gold">
            <div class="stat-info">
                <small>En camino</small>
                <h2><?= number_format($t['en_proceso'], 0, ',', '.') ?></h2>
                <span class="target"><?= $money($t['valor_en_proceso']) ?> por cobrar</span>
                <span class="target">Ya en Dropi, sin entregar ni devolver</span>
                <?php if ($t['por_confirmar'] > 0): ?>
                    <span class="target"><b><?= number_format($t['por_confirmar'], 0, ',', '.') ?></b> por confirmar (<?= $money($t['valor_por_confirmar']) ?>)</span>
                <?php endif; ?>
            </div>
            <i class="fas fa-truck-fast stat-icon" aria-hidden="true"></i>
        </div>
    </div>

    <?php if ($canalSel === 'club'): ?>
        <a class="btn-detail dash-ver-club" href="<?= BASE_URL ?>/AdminClub/index?tab=resultados"><i class="fas fa-gift canal-club" aria-hidden="true"></i> Ver resultados del club <i class="fas fa-chevron-right" aria-hidden="true"></i></a>
    <?php endif; ?>

    <?php /* solo-pc: en el celular se ve tras «Ver análisis completo» (ver index.php) */ ?>
    <section class="dash-grid solo-pc" aria-label="Gráficos de Dropi">
        <article class="panel panel--kpi kpi-purple">
            <div class="panel__head"><h2>Órdenes por <?= $h($porPaso) ?></h2></div>
            <div class="panel__body dash-grafico">
                <canvas id="chartDropiOrdenes" role="img" aria-label="Órdenes de Dropi por <?= $h($porPaso) ?>, separadas por canal"></canvas>
            </div>
        </article>

        <article class="panel panel--kpi kpi-cyan">
            <div class="panel__head"><h2>Ventas por <?= $h($porPaso) ?></h2><span class="chip">COP</span></div>
            <div class="panel__body dash-grafico">
                <canvas id="chartDropiVentas" role="img" aria-label="Ventas de Dropi por <?= $h($porPaso) ?> en pesos, separadas por canal"></canvas>
            </div>
        </article>

        <article class="panel panel--wide">
            <div class="panel__head"><h2>Distribución por estado</h2></div>
            <div class="panel__body panel__body--center">
                <canvas id="chartDropiEstados" height="160" role="img" aria-label="Órdenes de Dropi por estado"></canvas>
            </div>
        </article>

        <script type="application/json" id="dropiGraficos"><?= json_encode([
            'serie'  => $serie,
            'canal'  => $canalSel,
            'club'   => $hayClub,
            'estados' => $t['estados'],
        ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
    </section>

    <div class="dash-embudos solo-pc">
        <?php foreach ($nombreCanal as $k => $nombre):
            $c = $cn[$k];
            $base = max(0, (int)$c['creadas']);
            $principal = [['Creadas', $c['creadas'], 'f-nuevo'], ['Despachadas', $c['despachadas'], 'f-enviado'], ['Entregadas', $c['entregadas'], 'f-entregado']];
            $resto = [['Devueltas', $c['devoluciones'], 'f-cancelado'], ['Canceladas', $c['canceladas'], 'f-gris'], ['Por confirmar', $c['por_confirmar'], 'f-confirmado'], ['En camino', $c['en_proceso'], 'f-contactado']];
            $fila = static function (array $f) use ($base): string {
                $p = $base > 0 ? (int)round($f[1] / $base * 100) : 0;
                return '<div class="funnel-row"><span class="funnel-label">' . htmlspecialchars($f[0]) . '</span>'
                    . '<div class="funnel-bar-track"><div class="funnel-bar-fill ' . $f[2] . '" style="width:' . $p . '%"></div></div>'
                    . '<span class="funnel-pct">' . $p . '%</span><span class="funnel-count">' . number_format((int)$f[1], 0, ',', '.') . '</span></div>';
            };
        ?>
        <article class="panel">
            <div class="panel__head"><h2>Entrega · <?= $h($k === 'whatsapp' ? 'WhatsApp' : $nombre) ?></h2><span class="chip"><?= $plural($base, 'orden', 'órdenes') ?></span></div>
            <div class="panel__body">
                <?php if ($base === 0): ?>
                    <p class="help dash-vacio-p">Sin órdenes de este canal en el período.</p>
                <?php else: ?>
                    <div class="funnel-bars" role="list" aria-label="Embudo de entrega de <?= $h($nombre) ?>">
                        <?php foreach ($principal as $f) echo $fila($f); ?>
                    </div>
                    <p class="help dash-embudo-resto">Y el resto de las órdenes creadas:</p>
                    <div class="funnel-bars">
                        <?php foreach ($resto as $f) echo $fila($f); ?>
                    </div>
                    <p class="help dash-nota">
                        <b>En camino</b> son las que ya están en Dropi y aún no se entregan ni se devuelven (preparándose, en camino o esperando recogida).
                        <?php if ($k !== 'whatsapp'): ?><b>Por confirmar</b> son pedidos <?= $k === 'club' ? 'del club' : 'de la landing' ?> nuevos o contactados que todavía no pasan a Dropi.<?php endif; ?>
                        De las ya cerradas, se entrega el <b><?= $pct($c['tasa_entrega']) ?></b>.
                    </p>
                <?php endif; ?>
                <?php if ($k === 'whatsapp'): ?>
                    <p class="help dash-nota">Empieza cuando la orden se crea en Dropi: las conversaciones que no llegaron a ser orden no se ven aquí.</p>
                <?php elseif ($k === 'landing'): ?>
                    <p class="help dash-nota">El embudo completo de la landing, con cada estado que les pones (nuevo, contactado, confirmado…), sigue más abajo.</p>
                <?php endif; ?>
            </div>
        </article>
        <?php endforeach; ?>
    </div>

    <div class="dash-dropi__grid solo-pc">

        <article class="panel">
            <div class="panel__head"><h2>Por canal</h2><span class="chip"><?= $hayClub ? 'Landing, Club y WhatsApp' : 'Landing vs WhatsApp' ?></span></div>
            <div class="panel__body">
                <div class="dash-tabla-wrap">
                    <table class="dash-tabla">
                        <thead>
                            <tr><th scope="col">Canal</th><th scope="col" class="num">Órdenes</th><th scope="col" class="num dash-opc">Entregadas</th><th scope="col" class="num dash-opc">Devol.</th><th scope="col" class="num dash-opc">Canceladas</th><th scope="col" class="num">Entrega</th><th scope="col" class="num">Ganancia neta</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($nombreCanal as $k => $nombre): $c = $cn[$k]; $icono = ['landing' => 'fa-globe', 'club' => 'fa-gift canal-club', 'whatsapp' => 'fa-whatsapp'][$k]; ?>
                            <tr<?= $k === 'club' ? ' class="fila-club"' : '' ?>>
                                <th scope="row"><i class="<?= $k === 'whatsapp' ? 'fab' : 'fas' ?> <?= $icono ?>" aria-hidden="true"></i> <?= $h($nombre) ?></th>
                                <td class="num"><?= number_format($c['ordenes'], 0, ',', '.') ?></td>
                                <td class="num dash-opc"><?= number_format($c['entregadas'], 0, ',', '.') ?></td>
                                <td class="num dash-opc"><?= number_format($c['devoluciones'], 0, ',', '.') ?></td>
                                <td class="num dash-opc"><?= number_format($c['canceladas'], 0, ',', '.') ?></td>
                                <td class="num"><?= $pct($c['tasa_entrega']) ?></td>
                                <td class="num"><?= $money($c['ganancia_entregada_neta']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="help dash-nota">
                    <b>Landing</b> es todo pedido que entra por tu landing, esté o no ya en Dropi: mientras sigue nuevo o contactado cuenta como orden
                    (por confirmar), y cuando lo creas en Dropi (mismo teléfono en esos días, o el mismo ID) pasa a mostrar el estado de Dropi.
                    También cuentan los cancelados, aparte.
                    <?php if ($hayClub): ?><b>Club</b> es lo que piden tus clientes desde su enlace; la ganancia ya tiene descontado el regalo.<?php endif; ?>
                    Lo demás que hay en Dropi —lo que vendes por WhatsApp o directo— es <b>WhatsApp / directo</b>.
                </p>
            </div>
        </article>

        <article class="panel">
            <div class="panel__head"><h2>Por transportadora</h2><span class="chip">Quién entrega y quién devuelve</span></div>
            <div class="panel__body">
                <div class="dash-tabla-wrap">
                    <table class="dash-tabla">
                        <thead>
                            <tr><th scope="col">Transportadora</th><th scope="col" class="num">Órdenes</th><th scope="col" class="num">Entrega</th><th scope="col" class="num">Devolución</th><th scope="col" class="num dash-opc">Fletes de regreso</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($dropi['transportadora'] as $f): ?>
                            <tr>
                                <th scope="row"><?= $h($f['nombre']) ?></th>
                                <td class="num"><?= number_format($f['ordenes'], 0, ',', '.') ?></td>
                                <td class="num"><?= $pct($f['tasa_entrega']) ?></td>
                                <td class="num <?= ($f['tasa_devolucion'] ?? 0) >= 0.25 ? 'dash-mal' : '' ?>"><?= $pct($f['tasa_devolucion']) ?></td>
                                <td class="num dash-opc"><?= $money($f['flete_devolucion']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (!$dropi['transportadora']): ?><tr><td colspan="5" class="dash-vacio">Sin órdenes en este período.</td></tr><?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <p class="help dash-nota">Entrega y devolución se calculan sobre las órdenes ya cerradas (entregadas o devueltas). En rojo, las que devuelven una de cada cuatro o más.</p>
            </div>
        </article>

        <article class="panel">
            <div class="panel__head"><h2>Por producto</h2><span class="chip">Lo que más sale</span></div>
            <div class="panel__body">
                <?php $soloSinProducto = count($dropi['producto']) === 1 && $dropi['producto'][0]['nombre'] === 'Sin producto'; ?>
                <?php if ($soloSinProducto): ?>
                    <p class="help dash-nota" style="margin:0">
                        Estas órdenes vienen de una descarga de Dropi sin productos. Sube la descarga <b>“órdenes con productos”</b> para ver cuánto vende y devuelve cada producto.
                    </p>
                <?php else: ?>
                    <div class="dash-tabla-wrap">
                        <table class="dash-tabla">
                            <thead>
                                <tr><th scope="col">Producto</th><th scope="col" class="num">Órdenes</th><th scope="col" class="num">Entrega</th><th scope="col" class="num dash-opc">Devol.</th><th scope="col" class="num">Ganancia neta</th></tr>
                            </thead>
                            <tbody>
                            <?php foreach ($dropi['producto'] as $f): ?>
                                <tr>
                                    <th scope="row"><?= $h($f['nombre']) ?></th>
                                    <td class="num"><?= number_format($f['ordenes'], 0, ',', '.') ?></td>
                                    <td class="num"><?= $pct($f['tasa_entrega']) ?></td>
                                    <td class="num dash-opc"><?= number_format($f['devoluciones'], 0, ',', '.') ?></td>
                                    <td class="num"><?= $money($f['ganancia_entregada_neta']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (!$dropi['producto']): ?><tr><td colspan="5" class="dash-vacio">Sin órdenes en este período.</td></tr><?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                    <?php if (($dropi['productos_extra'] ?? 0) > 0): ?>
                        <p class="help dash-nota">Y <?= $plural((int)$dropi['productos_extra'], 'producto más', 'productos más') ?> con menos órdenes.</p>
                    <?php endif; ?>
                    <?php if (array_filter($dropi['producto'], static fn($f) => $f['nombre'] === 'Sin producto')): ?>
                        <p class="help dash-nota"><b>Sin producto</b> son órdenes de una descarga de Dropi sin productos; sube la descarga <b>“órdenes con productos”</b> para verlas por producto.</p>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </article>

    </div>

<?php endif; ?>
</section>
