<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>Clientes</title>
<?php include __DIR__ . '/../partials/_head_app.php'; ?>
<?php include __DIR__ . '/../partials/_head_fonts.php'; ?>
    <link rel="stylesheet" href="<?= asset_url('public/css/admin-unified.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>

<body>
<?php
    $lista         = $lista ?? ['filas' => [], 'total' => 0, 'paginas' => 1, 'pagina' => 1];
    $filtros       = $filtros ?? ['q' => '', 'nivel' => '', 'etiqueta' => '', 'pag' => 1];
    $contadores    = $contadores ?? ['todos' => 0, 'confiable' => 0, 'nuevo' => 0, 'riesgo' => 0];
    $etiquetas     = $etiquetas ?? [];
    $ficha         = $ficha ?? null;
    $usuarioNombre = $_SESSION['usuario_nombre'] ?? 'Admin';
    $usuarioEmail  = $_SESSION['usuario_email']  ?? '';

    $e = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $n = static fn($x) => number_format((int)$x, 0, ',', '.');

    /** Dirección de la lista con los filtros de ahora y los cambios que se pidan ('' o null = quitar ese filtro). */
    $url = static function (array $cambios = []) use ($filtros): string {
        $q = array_merge(['q' => $filtros['q'], 'nivel' => $filtros['nivel'], 'etiqueta' => $filtros['etiqueta'], 'pag' => $filtros['pag']], $cambios);
        $q = array_filter($q, static fn($v, $k) => $v !== '' && $v !== null && !($k === 'pag' && (int)$v === 1), ARRAY_FILTER_USE_BOTH);
        return BASE_URL . '/AdminClientes/index' . ($q ? '?' . http_build_query($q) : '');
    };
    /** Campos ocultos para que un formulario devuelva a la misma lista. */
    $volver = static function () use ($filtros, $e): string {
        $h = '';
        foreach (['q', 'nivel', 'etiqueta', 'pag'] as $k) {
            if ((string)$filtros[$k] !== '') $h .= '<input type="hidden" name="v_' . $k . '" value="' . $e($filtros[$k]) . '">';
        }
        return $h;
    };
    $tel = static function (string $t): string {
        return strlen($t) === 10 ? substr($t, 0, 3) . ' ' . substr($t, 3, 3) . ' ' . substr($t, 6) : $t;
    };
    $iniciales = static function (string $nombre): string {
        $p = preg_split('/\s+/', trim($nombre), -1, PREG_SPLIT_NO_EMPTY);
        if (!$p) return '#';
        $s = mb_substr($p[0], 0, 1) . (isset($p[1]) ? mb_substr($p[1], 0, 1) : '');
        return mb_strtoupper($s, 'UTF-8');
    };
    $nivelTxt = ['confiable' => 'Confiable', 'nuevo' => 'Nuevo', 'riesgo' => 'Riesgo'];
    $nivelAyuda = [
        'confiable' => 'Ha recibido más de la mitad de sus pedidos.',
        'nuevo'     => 'Todavía no tiene pedidos entregados ni devueltos.',
        'riesgo'    => 'Devolvió pedidos y recibió la mitad o menos, o lo marcaste a mano.',
    ];
    $claseEtiqueta = static function (string $t): string {
        if ($t === 'Club') return ' cli-tag--club';
        if ($t === 'Recoge en oficina') return ' cli-tag--oficina';
        if ($t === 'Con novedad') return ' cli-tag--novedad';
        if (strpos($t, 'Vendedora:') === 0) return ' cli-tag--vend';
        return '';
    };
    $etiquetasHtml = static function (array $lista) use ($e, $claseEtiqueta): string {
        $h = '';
        foreach ($lista as $x) $h .= '<span class="cli-tag' . $claseEtiqueta($x['etiqueta']) . '">' . $e($x['etiqueta']) . '</span>';
        return $h;
    };
    $fechaCorta = static function (?string $f): string {
        if (!$f) return '';
        $t = strtotime($f);
        if (!$t) return '';
        $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
        $txt = (int)date('j', $t) . ' ' . $meses[(int)date('n', $t) - 1];
        return date('Y', $t) !== date('Y') ? $txt . ' ' . date('Y', $t) : $txt;
    };
?>

<div class="sidebar-overlay" aria-hidden="true"></div>

<div class="app-shell">

    <?php require __DIR__ . '/../partials/_sidebar.php'; ?>

    <main class="material-main">
        <?php
            $pageTitle    = 'Clientes';
            $pageSubtitle = 'Cada teléfono con su historial: pedidos, entregas, notas y etiquetas';
            $showRangeFilter = false;
            $showSearch      = false;
            $headerCtas = [];
            require __DIR__ . '/../partials/_header.php';
        ?>

        <section class="material-content cli">

            <div id="cliAvisos" class="vend-avisos" aria-live="polite"><?= alert_success($ok ?? '') ?><?= alert_error($errores ?? [], 'No se pudo') ?></div>

            <div class="cli-barra">
                <form class="buscador buscador--ancho cli-buscar" method="get" action="<?= BASE_URL ?>/AdminClientes/index" role="search">
                    <?php if ($filtros['nivel'] !== ''): ?><input type="hidden" name="nivel" value="<?= $e($filtros['nivel']) ?>"><?php endif; ?>
                    <?php if ($filtros['etiqueta'] !== ''): ?><input type="hidden" name="etiqueta" value="<?= $e($filtros['etiqueta']) ?>"><?php endif; ?>
                    <input type="search" name="q" value="<?= $e($filtros['q']) ?>" maxlength="60" placeholder="Buscar cliente" aria-label="Buscar un cliente por nombre, teléfono o municipio" autocomplete="off" enterkeyhint="search">
                    <button type="submit" class="buscador__btn" aria-label="Buscar"><i class="fas fa-search" aria-hidden="true"></i></button>
                </form>
                <form method="post" action="<?= BASE_URL ?>/AdminClientes/reconstruir" class="cli-actualizar">
                    <?= csrf_field() ?><?= $volver() ?>
                    <button type="submit" class="ped-btn cli-btn-sec" title="Rehace la lista con los pedidos y las órdenes de Dropi de ahora"><i class="fas fa-rotate" aria-hidden="true"></i> <span>Actualizar</span></button>
                </form>
            </div>

            <nav class="cli-filtros" aria-label="Filtrar clientes">
                <?php foreach (['' => ['Todos', $contadores['todos']], 'confiable' => ['Confiables', $contadores['confiable']], 'nuevo' => ['Nuevos', $contadores['nuevo']], 'riesgo' => ['En riesgo', $contadores['riesgo']]] as $k => [$nombre, $cuantos]): ?>
                    <a class="cli-filtro cli-filtro--<?= $k === '' ? 'todos' : $e($k) ?>" href="<?= $e($url(['nivel' => $k, 'pag' => 1, 'id' => null])) ?>"<?= $filtros['nivel'] === $k ? ' aria-current="true"' : '' ?>><?= $e($nombre) ?> <b><?= $n($cuantos) ?></b></a>
                <?php endforeach; ?>
                <?php if ($etiquetas): ?>
                    <span class="cli-filtros__sep" aria-hidden="true"></span>
                    <?php foreach ($etiquetas as $x): ?>
                        <?php $activa = $filtros['etiqueta'] === $x['etiqueta']; ?>
                        <a class="cli-filtro cli-filtro--etq" href="<?= $e($url(['etiqueta' => $activa ? '' : $x['etiqueta'], 'pag' => 1])) ?>"<?= $activa ? ' aria-current="true"' : '' ?>><?= $e($x['etiqueta']) ?> <b><?= $n($x['n']) ?></b></a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </nav>

            <div class="cli-cols<?= $ficha ? ' cli-cols--ficha' : '' ?>">

                <div class="cli-lista panel">
                    <?php if (!$lista['filas']): ?>
                        <div class="cli-vacio">
                            <i class="fas fa-user-group" aria-hidden="true"></i>
                            <?php if ($filtros['q'] !== '' || $filtros['nivel'] !== '' || $filtros['etiqueta'] !== ''): ?>
                                <p>No hay clientes con esa búsqueda.</p>
                                <a class="cli-vacio__link" href="<?= BASE_URL ?>/AdminClientes/index">Ver todos los clientes</a>
                            <?php else: ?>
                                <p>Todavía no hay clientes. Aparecen solos cuando entra un pedido o se importa Dropi.</p>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <div class="cli-cab" aria-hidden="true"><span>Cliente</span><span>Municipio</span><span>Nivel</span><span>Pedidos</span></div>
                        <ul class="cli-filas">
                        <?php foreach ($lista['filas'] as $c): ?>
                            <?php $sel = $ficha && (int)$ficha['cliente']['id'] === (int)$c['id']; ?>
                            <li>
                                <a class="cli-fila<?= $sel ? ' is-activa' : '' ?>" href="<?= $e($url(['id' => (int)$c['id']])) ?>"<?= $sel ? ' aria-current="true"' : '' ?>>
                                    <span class="cli-avatar cli-avatar--<?= $e($c['riesgo']) ?>" aria-hidden="true"><?= $e($iniciales((string)$c['nombre'])) ?></span>
                                    <span class="cli-fila__quien">
                                        <b><?= $c['nombre'] !== '' ? $e($c['nombre']) : 'Sin nombre' ?></b>
                                        <small><?= $e($tel((string)$c['telefono'])) ?></small>
                                    </span>
                                    <span class="cli-fila__muni"><?= $e($c['municipio']) ?><?= $c['ultimo_pedido_at'] ? '<small>Último pedido: ' . $e($fechaCorta($c['ultimo_pedido_at'])) . '</small>' : '' ?></span>
                                    <span class="cli-fila__nivel"><span class="cli-nivel cli-nivel--<?= $e($c['riesgo']) ?>"><?= $e($nivelTxt[$c['riesgo']] ?? $c['riesgo']) ?></span></span>
                                    <span class="cli-fila__pedidos"><b><?= $n($c['pedidos_total']) ?></b><small><?= (int)$c['pedidos_total'] === 1 ? 'pedido' : 'pedidos' ?></small></span>
                                    <?php if ($c['etiquetas']): ?><span class="cli-fila__tags"><?= $etiquetasHtml($c['etiquetas']) ?></span><?php endif; ?>
                                </a>
                            </li>
                        <?php endforeach; ?>
                        </ul>
                        <?php if ($lista['paginas'] > 1): ?>
                            <nav class="cli-paginas" aria-label="Páginas">
                                <?php if ($lista['pagina'] > 1): ?><a href="<?= $e($url(['pag' => $lista['pagina'] - 1, 'id' => null])) ?>"><i class="fas fa-chevron-left" aria-hidden="true"></i> Anterior</a><?php else: ?><span></span><?php endif; ?>
                                <span>Página <?= $n($lista['pagina']) ?> de <?= $n($lista['paginas']) ?> · <?= $n($lista['total']) ?> clientes</span>
                                <?php if ($lista['pagina'] < $lista['paginas']): ?><a href="<?= $e($url(['pag' => $lista['pagina'] + 1, 'id' => null])) ?>">Siguiente <i class="fas fa-chevron-right" aria-hidden="true"></i></a><?php else: ?><span></span><?php endif; ?>
                            </nav>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <?php if ($ficha): $c = $ficha['cliente']; ?>
                    <a class="cli-fondo" href="<?= $e($url(['id' => null])) ?>" aria-label="Cerrar la ficha" tabindex="-1"></a>
                    <aside class="cli-ficha" aria-label="Ficha de <?= $e($c['nombre'] !== '' ? $c['nombre'] : $tel((string)$c['telefono'])) ?>">
                        <span class="cli-ficha__asa" aria-hidden="true"></span>
                        <a class="cli-ficha__cerrar" href="<?= $e($url(['id' => null])) ?>" aria-label="Cerrar la ficha"><i class="fas fa-xmark" aria-hidden="true"></i></a>

                        <header class="cli-ficha__cab">
                            <span class="cli-avatar cli-avatar--grande cli-avatar--<?= $e($c['riesgo']) ?>" aria-hidden="true"><?= $e($iniciales((string)$c['nombre'])) ?></span>
                            <div class="cli-ficha__quien">
                                <h2><?= $c['nombre'] !== '' ? $e($c['nombre']) : 'Sin nombre' ?></h2>
                                <p><?= $e($tel((string)$c['telefono'])) ?><?php if ($c['municipio'] !== ''): ?> · <?= $e($c['municipio']) ?><?= $c['departamento'] !== '' ? ', ' . $e($c['departamento']) : '' ?><?php endif; ?></p>
                            </div>
                            <span class="cli-nivel cli-nivel--<?= $e($c['riesgo']) ?>"><?= $e($nivelTxt[$c['riesgo']] ?? $c['riesgo']) ?></span>
                        </header>
                        <p class="cli-ficha__ayuda"><?= $e($nivelAyuda[$c['riesgo']] ?? '') ?></p>

                        <div class="cli-kpis">
                            <div class="cli-kpi"><b><?= $n($c['pedidos_total']) ?></b><span>Pedidos</span></div>
                            <div class="cli-kpi cli-kpi--ok"><b><?= $n($c['entregados']) ?></b><span>Entregados</span></div>
                            <div class="cli-kpi cli-kpi--malo"><b><?= $n($c['devueltos']) ?></b><span>Devueltos</span></div>
                            <div class="cli-kpi"><b><?= $n($c['en_curso']) ?></b><span>En camino</span></div>
                        </div>

                        <div class="cli-acciones">
                            <a class="ped-btn cli-btn-wa" href="https://wa.me/57<?= $e($c['telefono']) ?>" target="_blank" rel="noopener"><i class="fab fa-whatsapp" aria-hidden="true"></i> Abrir WhatsApp</a>
                        </div>

                        <?php if ($c['direccion'] !== ''): ?>
                            <p class="cli-dato"><i class="fas fa-location-dot" aria-hidden="true"></i> <?= $e($c['direccion']) ?></p>
                        <?php endif; ?>

                        <section class="cli-sec">
                            <h3>Etiquetas</h3>
                            <div class="cli-etqs">
                                <?php foreach ($c['etiquetas'] as $x): ?>
                                    <?php if ($x['origen'] === 'manual'): ?>
                                        <form method="post" action="<?= BASE_URL ?>/AdminClientes/quitarEtiqueta" class="cli-tag cli-tag--quitable<?= $claseEtiqueta($x['etiqueta']) ?>">
                                            <?= csrf_field() ?><?= $volver() ?>
                                            <input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="etiqueta" value="<?= $e($x['etiqueta']) ?>">
                                            <?= $e($x['etiqueta']) ?>
                                            <button type="submit" aria-label="Quitar la etiqueta <?= $e($x['etiqueta']) ?>"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                                        </form>
                                    <?php else: ?>
                                        <span class="cli-tag<?= $claseEtiqueta($x['etiqueta']) ?>" title="La pone el sistema solo"><?= $e($x['etiqueta']) ?></span>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                                <?php if (!$c['etiquetas']): ?><span class="cli-sec__vacio">Sin etiquetas todavía.</span><?php endif; ?>
                            </div>
                            <form method="post" action="<?= BASE_URL ?>/AdminClientes/etiqueta" class="cli-form-linea">
                                <?= csrf_field() ?><?= $volver() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                                <input type="text" name="etiqueta" maxlength="40" placeholder="Nueva etiqueta, p. ej. VIP" aria-label="Nueva etiqueta" autocomplete="off">
                                <button type="submit" class="ped-btn cli-btn-sec">Agregar</button>
                            </form>
                        </section>

                        <section class="cli-sec">
                            <h3>Notas privadas</h3>
                            <form method="post" action="<?= BASE_URL ?>/AdminClientes/nota" class="cli-form-nota">
                                <?= csrf_field() ?><?= $volver() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                                <textarea name="texto" rows="2" maxlength="2000" placeholder="Algo que conviene recordar de este cliente" aria-label="Nueva nota"></textarea>
                                <button type="submit" class="ped-btn cli-btn-sec">Guardar nota</button>
                            </form>
                            <?php foreach ($ficha['notas'] as $nota): ?>
                                <div class="cli-nota">
                                    <p><?= nl2br($e($nota['texto'])) ?></p>
                                    <div class="cli-nota__pie">
                                        <span><?= $e($nota['usuario_nombre'] !== '' ? $nota['usuario_nombre'] . ' · ' : '') ?><?= $e($fechaCorta($nota['creado_at'])) ?></span>
                                        <form method="post" action="<?= BASE_URL ?>/AdminClientes/borrarNota">
                                            <?= csrf_field() ?><?= $volver() ?><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"><input type="hidden" name="nota_id" value="<?= (int)$nota['id'] ?>">
                                            <button type="submit" aria-label="Borrar esta nota"><i class="fas fa-trash-can" aria-hidden="true"></i></button>
                                        </form>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </section>

                        <section class="cli-sec">
                            <h3>Línea de tiempo</h3>
                            <?php if (!$ficha['tiempo']): ?>
                                <p class="cli-sec__vacio">Todavía no hay movimientos de este cliente.</p>
                            <?php else: ?>
                                <ol class="cli-tiempo">
                                    <?php foreach ($ficha['tiempo'] as $ev): ?>
                                        <li class="cli-tiempo__ev cli-tiempo__ev--<?= $e($ev['tono']) ?>">
                                            <b><?= $e($ev['titulo']) ?></b>
                                            <?php if ($ev['detalle'] !== ''): ?><span><?= $e($ev['detalle']) ?></span><?php endif; ?>
                                            <small><?= $e($fechaCorta($ev['fecha'])) ?></small>
                                        </li>
                                    <?php endforeach; ?>
                                </ol>
                            <?php endif; ?>
                        </section>
                    </aside>
                <?php endif; ?>

            </div>
        </section>
    </main>
</div>
</body>
</html>
