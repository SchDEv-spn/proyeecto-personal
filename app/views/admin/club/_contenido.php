<?php
/**
 * Contenido del Club de clientes (estado + pestañas + la pestaña elegida). Se pinta igual al abrir la página
 * y al cambiar algo sin recargar. Los ids sirven para devolver el foco al mismo control tras el cambio.
 */
$e      = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$pesos  = static fn($n) => ($n < 0 ? '−' : '') . '$' . number_format(abs((float)$n), 0, ',', '.');
$num    = static fn($n) => number_format((float)$n, 0, ',', '.');
$plural = static fn(int $n, string $uno, string $varios) => number_format($n, 0, ',', '.') . ' ' . ($n === 1 ? $uno : $varios);
$accion = static fn(string $m) => BASE_URL . '/AdminClub/' . $m;
$meses  = ['', 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
$dia    = static fn(?string $f) => $f ? (int)date('j', strtotime($f)) . ' de ' . $meses[(int)date('n', strtotime($f))] : '';
$foto   = static function (?string $img) use ($e): string {
    $img = trim((string)$img);
    if ($img === '') return '<span class="club-foto" aria-hidden="true"><i class="fas fa-image"></i></span>';
    if (!preg_match('#^(https?://|/)#i', $img)) $img = preg_match('#uploads/|public/#i', $img) ? BASE_URL . '/' . $img : BASE_URL . '/public/uploads/productos/' . $img;
    return '<img class="club-foto" src="' . $e($img) . '" alt="" loading="lazy" width="60" height="60">';
};
$interruptor = static function (string $id, bool $si, string $etiqueta) use ($e): string {
    return '<button type="submit" id="' . $id . '" class="club-switch" role="switch" aria-checked="' . ($si ? 'true' : 'false') . '" aria-label="' . $e($etiqueta) . '">'
         . '<span class="toggle-track' . ($si ? ' is-on' : '') . '"><span class="toggle-thumb"></span></span></button>';
};
$pestanas = ['productos' => 'Productos', 'reglas' => 'Reglas', 'clientes' => 'Clientes', 'resultados' => 'Resultados'];
?>
<div class="club-cab">
    <div class="club-estado<?= $encendido ? '' : ' club-estado--off' ?>">
        <strong><span class="club-estado__punto" aria-hidden="true"></span><?= $encendido ? 'Club encendido' : 'Club apagado' ?></strong>
        <span><?= $proveedor['id'] > 0 ? $plural($nVisibles, 'producto', 'productos') . ($encendido ? ' a la vista' : ' para mostrar') : 'Falta escoger el proveedor' ?></span>
        <?php if ($nVisibles): ?><a class="club-ver" href="<?= BASE_URL ?>/club/vista" target="_blank" rel="noopener"><i class="fas fa-eye" aria-hidden="true"></i> Ver la tienda</a><?php endif; ?>
    </div>
    <nav class="club-tabs" aria-label="Secciones del club">
        <?php foreach ($pestanas as $k => $nombre): ?>
            <a href="<?= $accion('index') ?>?tab=<?= $k ?>" id="clubTab-<?= $k ?>" data-club-ir<?= $k === $tab ? ' aria-current="page"' : '' ?>><?= $nombre ?></a>
        <?php endforeach; ?>
    </nav>
</div>

<?php if ($tab === 'productos' && $medios): require __DIR__ . '/_medios.php'; ?>
<?php elseif ($tab === 'productos'): ?>
<?php
    $delClub = $productos['club'];
    $visibles = array_values(array_filter($delClub, static fn($p) => $p['club_activo']));
    $ultimo = count($visibles) - 1;
?>
<?php
    $hay     = $proveedor['id'] > 0;
    $abierto = !$hay || $cambiar || $hallado !== null;
    $tuyos   = array_diff_key($conocidos, [$proveedor['id'] => 1]);
?>
<section class="panel club-prov<?= $hay ? ' club-alfinal' : '' ?>">
    <div class="panel__head">
        <?php if ($hay): ?>
            <div><h2><?= $e($proveedor['nombre'] !== '' ? $proveedor['nombre'] : 'Proveedor ' . $proveedor['id']) ?></h2><span class="club-nota">Proveedor del club, Dropi <?= $proveedor['id'] ?></span></div>
            <?php if (!$abierto): ?><a class="btn-detail club-prov__cambiar" href="<?= $accion('index') ?>?tab=productos&amp;cambiar=1" data-club-ir>Cambiar</a><?php endif; ?>
        <?php else: ?><h2>Busca tu proveedor en Dropi</h2><?php endif; ?>
    </div>
    <div class="panel__body club-prov__cuerpo<?= $abierto ? ' is-abierto' : '' ?>">
        <?php if ($hay): ?>
            <form method="post" action="<?= $accion('proveedor') ?>" class="club-linea" data-club>
                <?= csrf_field() ?><input type="hidden" name="proveedor_id" value="<?= $proveedor['id'] ?>">
                <label class="form-group"><span class="form-label">Nombre para reconocerlo</span>
                    <input class="form-input" name="nombre" maxlength="60" value="<?= $e($proveedor['nombre']) ?>" placeholder="Proveedor <?= $proveedor['id'] ?>" autocomplete="off"></label>
                <button type="submit" class="btn-detail" id="clubProvGuardar">Guardar</button>
            </form>
        <?php else: ?><p class="club-nota">Todo el club sale de un solo proveedor, para que cada pedido sea un solo envío.</p><?php endif; ?>
        <div class="club-prov__buscar">
            <label class="form-label" for="clubB"><?= $hay ? 'Cambiar: número del proveedor o un producto' : 'Número del proveedor o nombre de un producto' ?></label>
            <form method="get" action="<?= $accion('index') ?>" class="buscador buscador--ancho" data-club-hallar role="search">
                <input type="hidden" name="tab" value="productos">
                <input type="search" id="clubB" name="b" value="<?= $e($hallado['q'] ?? '') ?>" maxlength="60" required placeholder="Ej: 32318 o cepillo" autocomplete="off" enterkeyhint="search">
                <button type="submit" class="buscador__btn" aria-label="Buscar en Dropi"><i class="fas fa-search" aria-hidden="true"></i></button>
            </form>
            <?php if ($tuyos): ?>
                <p class="club-nota club-prov__tuyos"><b><?= $hay ? 'Otros proveedores de tus productos:' : 'O uno de los que ya están en tus productos:' ?></b>
                    <?php foreach ($tuyos as $id => $n): ?><a href="<?= $accion('index') ?>?tab=productos&amp;b=<?= (int)$id ?>" data-club-ir data-club-hallar><?= (int)$id ?> (<?= $plural($n, 'producto', 'productos') ?>)</a> <?php endforeach; ?></p>
            <?php endif; ?>
        </div>
    </div>
</section>

<?php if ($hallado !== null): $d = $hallado; $modo = 'busqueda'; $pid = $d['proveedor']; $mios = count(array_filter($d['productos'], static fn($p) => $p['mio'])); ?>
<section class="panel<?= $hay ? ' club-alfinal' : '' ?>">
    <div class="panel__head">
        <h2 id="clubHallado" tabindex="-1"><?= $pid > 0 ? 'Proveedor ' . $pid : 'Productos con «' . $e($d['q']) . '»' ?></h2>
        <?php if ($pid > 0 && $mios): ?><span class="chip"><?= $mios ?> ya <?= $mios === 1 ? 'lo' : 'los' ?> tienes</span><?php endif; ?>
    </div>
    <div class="panel__body">
        <?php if ($pid > 0 && $pid === $proveedor['id']): ?>
            <p class="club-nota">Es el que ya usas en el club.</p>
        <?php elseif ($pid > 0 && ($d['productos'] || isset($conocidos[$pid]))): ?>
            <form method="post" action="<?= $accion('proveedor') ?>" data-club data-club-espera="Guardando…" data-club-url="<?= $accion('index') ?>?tab=productos"<?php if ($nVisibles > 0): ?> data-club-confirmar="¿Cambiar de proveedor? Los productos del proveedor actual dejan de verse en el club."<?php endif; ?>>
                <?= csrf_field() ?><input type="hidden" name="proveedor_id" value="<?= $pid ?>">
                <button type="submit" class="btn-primary club-usar" id="clubUsar"><i class="fas fa-check" aria-hidden="true"></i> Usar este proveedor</button>
            </form>
        <?php endif; ?>
        <div class="club-ds"><?php require __DIR__ . '/_dropi.php'; ?></div>
    </div>
</section>
<?php endif; ?>

<?php if ($proveedor['id'] > 0): ?>
    <section class="panel club-prods">
        <div class="panel__head"><h2>Qué se muestra</h2><span class="club-nota"><?= count($visibles) ?> de <?= count($delClub) ?> a la vista</span></div>
        <div class="panel__body">
            <?php if (!$delClub): ?>
                <p class="club-vacio">Todavía no tienes productos de este proveedor. Trae el primero desde aquí abajo.</p>
            <?php else: ?>
                <div class="club-fila club-fila--cab" aria-hidden="true">
                    <span>Producto</span><span>Precio</span><span>Costo + envío</span><span>Ganas</span><span>Con el regalo</span><span>Orden</span><span>En el club</span>
                </div>
                <?php $pos = -1; foreach ($delClub as $p): if ($p['club_activo']) $pos++; ?>
                    <article class="club-fila<?= $p['club_activo'] ? '' : ' club-fila--oculta' ?>" data-producto="<?= $p['id'] ?>">
                        <div class="club-fila__prod">
                            <?= $foto($p['imagen_principal']) ?>
                            <div>
                                <h3><?= $e($p['nombre']) ?></h3>
                                <span class="club-fila__precio-movil"><?= $pesos($p['precio_venta']) ?></span>
                                <?php if (!(int)$p['activo']): ?><span class="club-nota">Sin landing, solo en el club</span><?php endif; ?>
                            </div>
                        </div>
                        <span class="club-dato club-dato--pc"><?= $pesos($p['precio_venta']) ?></span>
                        <span class="club-dato club-dato--pc"><?= $pesos($p['costo']) ?></span>
                        <span class="club-dato"><small>Ganas</small><?= $pesos($p['ganancia']) ?></span>
                        <span class="club-dato club-dato--fuerte<?= $p['poca'] ? ' is-poca' : '' ?>"><small>Con el regalo</small><?= $pesos($p['con_regalo']) ?></span>
                        <div class="club-fila__orden">
                            <?php if ($p['club_activo']): ?>
                                <?php foreach ([[-1, 'up', 'Subir', $pos === 0], [1, 'down', 'Bajar', $pos === $ultimo]] as [$paso, $ic, $txt, $tope]): ?>
                                    <form method="post" action="<?= $accion('mover') ?>" data-club>
                                        <?= csrf_field() ?><input type="hidden" name="id" value="<?= $p['id'] ?>"><input type="hidden" name="paso" value="<?= $paso ?>">
                                        <button type="submit" id="clubMover-<?= $p['id'] ?>-<?= $ic ?>" aria-label="<?= $txt ?> <?= $e($p['nombre']) ?>"<?= $tope ? ' disabled' : '' ?>><i class="fas fa-chevron-<?= $ic ?>" aria-hidden="true"></i></button>
                                    </form>
                                <?php endforeach; ?>
                            <?php else: ?><span class="club-nota">Oculto</span><?php endif; ?>
                        </div>
                        <form method="post" action="<?= $accion('mostrarProducto') ?>" class="club-fila__ver" data-club>
                            <?= csrf_field() ?><input type="hidden" name="id" value="<?= $p['id'] ?>"><input type="hidden" name="valor" value="<?= $p['club_activo'] ? 0 : 1 ?>">
                            <?= $interruptor('clubVer-' . $p['id'], $p['club_activo'], 'Mostrar ' . $p['nombre'] . ' en el club') ?>
                        </form>
                        <?php $cm = $conMedios[$p['id']] ?? ['fotos' => [], 'video' => null];
                              $cuantos = implode(' y ', array_filter([$cm['fotos'] ? $plural(count($cm['fotos']), 'foto', 'fotos') : '', $cm['video'] !== null ? 'video' : ''])); ?>
                        <a class="club-fila__medios<?= $cuantos ? '' : ' is-vacio' ?>" id="clubMedios-<?= $p['id'] ?>" href="<?= $accion('index') ?>?tab=productos&amp;medios=<?= $p['id'] ?>" data-club-ir data-club-foco="clubMediosTit" aria-label="Fotos y video de <?= $e($p['nombre']) ?>: <?= $cuantos ?: 'sin subir' ?>">
                            <?php if ($cuantos): ?><span class="club-minis" aria-hidden="true"><?php foreach ($cm['fotos'] as $u): ?><img src="<?= $e($u) ?>" alt="" loading="lazy"><?php endforeach; ?><?php if ($cm['video'] !== null): ?><span><?php if ($cm['video'] !== ''): ?><img src="<?= $e($cm['video']) ?>" alt="" loading="lazy"><?php endif; ?><i class="fas fa-play"></i></span><?php endif; ?></span><small><?= ucfirst($cuantos) ?></small><b>Editar</b>
                            <?php else: ?><i class="fas fa-plus" aria-hidden="true"></i><b>Agregar fotos y video</b><?php endif; ?></a>
                        <?php if ($p['falta_costo']): ?>
                            <p class="club-aviso"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><span>La ganancia no es real: falta el costo o el envío. <a href="<?= BASE_URL ?>/AdminProductos/editar?id=<?= $p['id'] ?>">Ponerlo en la ficha</a></span></p>
                        <?php elseif ($p['poca']): ?>
                            <p class="club-aviso"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><span>Poca ganancia si lo piden solo. Sube el precio o quítalo.</span></p>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

<?php if ($hay): ?>
<section class="panel">
    <div class="panel__head"><h2>Más productos de este proveedor</h2></div>
    <div class="panel__body">
        <p class="club-nota">Al traerlo se abre «Crear producto» ya lleno. Pones el precio, guardas y vuelves aquí.</p>
        <div class="club-cat__buscar">
            <label class="form-label" for="clubCq">Buscar solo en este proveedor</label>
            <form method="get" action="<?= $accion('index') ?>" class="buscador buscador--ancho" data-club-catbuscar role="search">
                <input type="hidden" name="tab" value="productos"><input type="hidden" name="cat" value="1">
                <input type="search" id="clubCq" name="cq" value="<?= $e($cq) ?>" maxlength="60" placeholder="Ej: cocina" autocomplete="off" enterkeyhint="search">
                <button type="submit" class="buscador__btn" aria-label="Buscar en este proveedor"><i class="fas fa-search" aria-hidden="true"></i></button>
            </form>
        </div>
        <div class="club-ds" id="clubCatalogo" data-prov="<?= $proveedor['id'] ?>"<?= $catalogo !== null ? ' data-listo' : '' ?>>
            <?php if ($catalogo !== null): $d = $catalogo; $modo = 'catalogo'; require __DIR__ . '/_dropi.php';
            else: ?><a class="btn-detail" href="<?= $accion('index') ?>?tab=productos&amp;cat=1">Ver sus productos en Dropi</a><?php endif; ?>
        </div>
    </div>
</section>
<?php endif; ?>

    <?php
        $sinId = array_filter($productos['sin'], static fn($p) => !$p['dropi_product_id']);
        $sin   = array_filter($productos['sin'], static fn($p) => (bool)$p['dropi_product_id']);
        $otros = $proveedor['id'] > 0 ? $productos['otros'] : [];
    ?>
    <?php if ($sin || $sinId || $otros): ?>
    <section class="panel club-alfinal">
        <div class="panel__head"><h2>No se pueden mostrar</h2></div>
        <div class="panel__body club-no">
            <?php if ($sin): ?>
                <div class="club-no__item">
                    <div class="club-no__cab">
                        <span><b><?= $plural(count($sin), 'producto', 'productos') ?></b> sin proveedor todavía</span>
                        <form method="post" action="<?= $accion('traerProveedores') ?>" data-club data-club-espera="Buscando en Dropi…"><?= csrf_field() ?>
                            <button type="submit" class="btn-detail" id="clubTraer"><i class="fas fa-rotate" aria-hidden="true"></i> Traer de Dropi</button></form>
                    </div>
                    <details class="club-detalle">
                        <summary>Ver cuáles</summary>
                        <?php foreach ($sin as $p): ?>
                            <form method="post" action="<?= $accion('ponerProveedor') ?>" class="club-linea club-linea--mano" data-club>
                                <?= csrf_field() ?><input type="hidden" name="id" value="<?= $p['id'] ?>">
                                <label class="form-group"><span class="form-label"><?= $e($p['nombre']) ?></span>
                                    <input class="form-input" name="proveedor_id" inputmode="numeric" maxlength="10" required placeholder="Número del proveedor" autocomplete="off"></label>
                                <button type="submit" class="btn-detail">Guardar</button>
                            </form>
                        <?php endforeach; ?>
                    </details>
                </div>
            <?php endif; ?>
            <?php foreach ([[$sinId, 'sin conectar con Dropi'], [$otros, 'de otro proveedor']] as [$lista, $motivo]): if (!$lista) continue; ?>
                <div class="club-no__item">
                    <div class="club-no__cab"><span><b><?= $plural(count($lista), 'producto', 'productos') ?></b> <?= $motivo ?></span></div>
                    <details class="club-detalle">
                        <summary>Ver cuáles</summary>
                        <ul class="club-lista">
                            <?php foreach ($lista as $p): ?><li><a href="<?= BASE_URL ?>/AdminProductos/editar?id=<?= $p['id'] ?>"><?= $e($p['nombre']) ?></a><?= $p['proveedor'] > 0 ? ' <span class="club-nota">Dropi ' . $p['proveedor'] . '</span>' : '' ?></li><?php endforeach; ?>
                        </ul>
                    </details>
                </div>
            <?php endforeach; ?>
        </div>
    </section>
    <?php endif; ?>

<?php elseif ($tab === 'reglas'): ?>
<?php
    $campo = static function (string $k, string $titulo, string $ayuda, bool $dinero) use ($reglas, $num): void { ?>
        <div class="club-regla">
            <label for="club-<?= $k ?>"><?= $titulo ?><small><?= $ayuda ?></small></label>
            <span class="club-regla__caja"><?= $dinero ? '<span aria-hidden="true">$</span>' : '' ?><input id="club-<?= $k ?>" name="<?= $k ?>" form="clubReglas" inputmode="numeric" required maxlength="9" autocomplete="off" value="<?= $num($reglas[$k]) ?>"></span>
        </div>
    <?php };
    $topeArt = $reglas['extra'] > 0 ? $reglas['extra_max'] + 1 : 1;
    $maximo  = Club::descuento($topeArt, $reglas);
?>
<div class="club-cols">
    <div class="club-col">
        <section class="panel"><div class="panel__body club-encender">
            <div><h2 class="club-tit">Club encendido</h2>
                <p class="club-nota"><?= Club::TIENDA_LISTA ? 'Al apagarlo, «Pedir foto» sale sin el enlace y la tienda avisa que está cerrada.' : 'La tienda todavía se está construyendo. Mientras tanto puedes dejar listos los productos y las reglas.' ?></p></div>
            <?php if (Club::TIENDA_LISTA): ?>
                <form method="post" action="<?= $accion('encender') ?>" data-club><?= csrf_field() ?><input type="hidden" name="valor" value="<?= $encendido ? 0 : 1 ?>">
                    <?= $interruptor('clubEncender', $encendido, 'Club encendido') ?></form>
            <?php else: ?><span class="chip">Pronto</span><?php endif; ?>
        </div></section>
        <section class="panel"><div class="panel__head"><h2>El regalo</h2></div><div class="panel__body">
            <?php $campo('regalo', 'Por cada pedido', 'Con un solo artículo', true);
                  $campo('extra', 'Por cada artículo extra', 'Se suma al anterior', true);
                  $campo('extra_max', 'Extras que dan regalo', 'Después ya no sube', false);
                  $campo('dias', 'Días para usarlo', 'Desde que se crea el enlace', false); ?>
        </div></section>
    </div>
    <div class="club-col">
        <section class="panel"><div class="panel__head"><h2>Así le queda al cliente</h2></div><div class="panel__body" id="clubEjemplo">
            <?php for ($i = 1; $i <= 4; $i++): $d = Club::descuento($i, $reglas); ?>
                <div class="club-ej" data-articulos="<?= $i ?>"><span><?= $i === 1 ? '1 artículo' : ($i === 4 ? '4 artículos' : $i . ' artículos') ?></span>
                    <span class="club-ej__barra"><span style="width:<?= $maximo > 0 ? round($d / $maximo * 100, 1) : 0 ?>%"></span></span><b><?= $pesos(-$d) ?></b></div>
            <?php endfor; ?>
            <p class="club-nota">Lo máximo que descuentas en un pedido: <b id="clubMaximo"><?= $pesos($maximo) ?></b>.</p>
        </div></section>
        <section class="panel"><div class="panel__head"><h2>Aviso de poca ganancia</h2></div><div class="panel__body">
            <?php $campo('aviso', 'Avísame si gano menos de', 'Ya descontado el regalo', true); ?>
        </div></section>
        <section class="panel"><div class="panel__head"><h2>Quién entra</h2></div><div class="panel__body">
            <ul class="club-checks">
                <li>Solo quien ya recibió un pedido, según Dropi.</li>
                <li>Un regalo por cada pedido recibido, y uno activo a la vez.</li>
                <li>Al usarlo o vencerse, sigue entrando con precios normales.</li>
            </ul>
        </div></section>
    </div>
</div>
<form method="post" action="<?= $accion('reglas') ?>" id="clubReglas" class="club-guardar" data-club>
    <?= csrf_field() ?>
    <button type="submit" class="btn-primary" id="clubGuardar"><i class="fas fa-check" aria-hidden="true"></i> Guardar reglas</button>
    <p class="club-nota">Los montos cambian de inmediato. Los días solo valen para los enlaces nuevos.</p>
</form>

<?php elseif ($tab === 'clientes'): ?>
<?php
    $estados = [
        'sin_abrir' => ['Sin abrir', 'status-nuevo'], 'abierto' => ['Abierto', 'status-enviado'], 'usado' => ['Usó el regalo', 'status-entregado'],
        'vencido' => ['Regalo vencido', 'status-novedad'], 'apagado' => ['Apagado', 'status-cancelado'],
    ];
    $nombresFiltro = ['todos' => 'Todos', 'sin_abrir' => 'Sin abrir', 'abierto' => 'Abiertos', 'usado' => 'Usaron el regalo', 'vencido' => 'Vencidos', 'apagado' => 'Apagados'];
    $url = static fn(array $x) => $accion('index') . '?' . http_build_query(array_filter($x + ['tab' => 'clientes', 'f' => $filtro, 'q' => $buscar], static fn($v) => $v !== ''));
    $tel = static fn($t) => preg_match('/^\d{10}$/', (string)$t) ? substr($t, 0, 3) . ' ' . substr($t, 3, 3) . ' ' . substr($t, 6) : (string)$t;
?>
<?php if ($conteo['todos'] === 0): ?>
    <section class="panel"><div class="panel__body club-vacio">
        <span class="club-vacio__ico" aria-hidden="true"><i class="fas fa-link"></i></span>
        <h2 class="club-tit">Todavía no hay enlaces</h2>
        <p class="club-nota">Cada cliente que reciba su pedido tendrá su enlace personal en el mensaje «Pedir foto», y aparecerá aquí.</p>
    </div></section>
<?php else: ?>
    <section class="panel club-cli"><div class="panel__body">
        <form method="get" action="<?= $accion('index') ?>" class="club-buscar" data-club-buscar role="search">
            <input type="hidden" name="tab" value="clientes"><input type="hidden" name="f" value="<?= $e($filtro) ?>">
            <i class="fas fa-search" aria-hidden="true"></i>
            <input type="search" id="clubQ" name="q" value="<?= $e($buscar) ?>" maxlength="60" placeholder="Nombre o teléfono" aria-label="Buscar cliente" autocomplete="off">
        </form>
        <div class="club-filtros">
            <?php foreach ($nombresFiltro as $k => $nombre): ?>
                <a href="<?= $e($url(['f' => $k])) ?>" id="clubF-<?= $k ?>" data-club-ir<?= $k === $filtro ? ' aria-current="true"' : '' ?>><?= $nombre ?> <b><?= $num($conteo[$k]) ?></b></a>
            <?php endforeach; ?>
        </div>
        <?php if (!$lista['filas']): ?>
            <p class="club-nota club-cli__nada">Ningún cliente coincide.</p>
        <?php else: ?>
            <div class="club-c club-c--cab" aria-hidden="true"><span>Cliente</span><span>Estado</span><span>Qué pasó</span><span>Regalo</span><span></span></div>
            <?php foreach ($lista['filas'] as $a):
                [$nomEstado, $clase] = $estados[$a['estado']];
                $veces = (int)$a['veces_visto'];
                $paso = $a['estado'] === 'apagado' ? 'Lo apagaste' . ($a['apagado_at'] ? ' el ' . $dia($a['apagado_at']) : '')
                      : ($a['estado'] === 'usado' ? 'Hizo su pedido' . ($a['cupon_usado_at'] ? ' el ' . $dia($a['cupon_usado_at']) : '')
                      : ($a['visto_at'] ? 'Abrió ' . $plural(max(1, $veces), 'vez', 'veces') . ', la última el ' . $dia($a['visto_at']) : 'Todavía no lo abre'));
                $regalo = $a['estado'] === 'usado' ? 'usado en el pedido #' . (int)$a['cupon_usado_pedido_id']
                        : ($a['estado'] === 'vencido' ? 'venció el ' : 'hasta el ') . $dia($a['vence_at']);
                $vivo = $a['estado'] !== 'apagado';
            ?>
                <article class="club-c">
                    <div class="club-c__quien"><h3><?= $e($a['nombre'] !== '' ? $a['nombre'] : 'Sin nombre') ?></h3><span><?= $e($tel($a['telefono'])) ?></span><span>Enlace del <?= $dia($a['creado_at']) ?></span></div>
                    <div class="club-c__estado"><span class="status-tag <?= $clase ?>"><?= $nomEstado ?></span></div>
                    <span class="club-c__paso"><?= $e($paso) ?></span>
                    <span class="club-c__regalo"><?php if ($vivo): ?><small>Regalo: </small><?php endif; ?><?= $e($vivo ? $regalo : 'No puede entrar') ?></span>
                    <div class="club-c__acc">
                        <?php if ($vivo): ?><button type="button" class="btn-detail" data-club-copiar="<?= $e($base . $a['token']) ?>"><i class="far fa-copy" aria-hidden="true"></i> Copiar enlace</button><?php endif; ?>
                        <form method="post" action="<?= $accion('acceso') ?>" data-club>
                            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"><input type="hidden" name="valor" value="<?= $vivo ? 0 : 1 ?>">
                            <input type="hidden" name="f" value="<?= $e($filtro) ?>"><input type="hidden" name="q" value="<?= $e($buscar) ?>"><input type="hidden" name="n" value="<?= (int)$n ?>">
                            <button type="submit" class="btn-detail<?= $vivo ? ' club-rojo' : '' ?>" id="clubAcc-<?= (int)$a['id'] ?>"><?= $vivo ? 'Apagar' : 'Encender enlace' ?></button>
                        </form>
                    </div>
                </article>
            <?php endforeach; ?>
            <div class="club-cli__pie">
                <span class="club-nota"><?= $num(count($lista['filas'])) ?> de <?= $plural($lista['total'], 'enlace', 'enlaces') ?></span>
                <?php if (count($lista['filas']) < $lista['total'] && $n < 1000): ?><a class="btn-detail" id="clubMas" href="<?= $e($url(['n' => $n + 30])) ?>" data-club-ir>Ver más clientes</a><?php endif; ?>
            </div>
        <?php endif; ?>
    </div></section>
<?php endif; ?>

<?php else: /* resultados */ ?>
<?php if (!$r['hay']): ?>
    <section class="panel"><div class="panel__body club-vacio">
        <span class="club-vacio__ico" aria-hidden="true"><i class="fas fa-chart-simple"></i></span>
        <h2 class="club-tit">Aún no hay resultados</h2>
        <p class="club-nota">Aquí verás cuántos clientes abren su enlace, cuántos compran y cuánto ganas con el club.</p>
    </div></section>
<?php else:
    $em = $r['embudo'];
    // «De cada 10 clientes que reciben el enlace, 6 entran y 1 compra» (de cada 100 si compran muy pocos)
    $cada = $em['pidieron'] > 0 && round($em['pidieron'] / max(1, $em['enviados']) * 10) < 1 ? 100 : 10;
    $de   = static fn(int $x) => (int)round($x / max(1, $em['enviados']) * $cada);
    $tarjetas = [
        ['Vendido y entregado', $pesos($r['vendido']), $r['entregados'] ? $plural($r['entregados'], 'pedido', 'pedidos') . ', ' . $plural($r['art_entregados'], 'artículo', 'artículos') : 'Aún no hay entregados'],
        ['Ganancia', $pesos($r['ganancia']), $r['fletes'] > 0 ? 'Descontados el regalo y ' . $pesos($r['fletes']) . ' de devoluciones' : 'Ya descontado el regalo'],
        ['Regalos dados', $pesos($r['regalos']), $r['entregados'] === 1 ? 'En el entregado' : 'En los ' . $num($r['entregados']) . ' entregados'],
        ['Artículos por pedido', $r['pedidos'] ? rtrim(rtrim(number_format($r['articulos'] / $r['pedidos'], 1, ',', '.'), '0'), ',') : '—', $plural($r['articulos'], 'artículo', 'artículos') . ' en ' . $plural($r['pedidos'], 'pedido', 'pedidos')],
    ];
?>
    <nav class="club-filtros club-periodo" aria-label="Período">
        <?php foreach (Club::PERIODOS as $k => $nombre): ?>
            <a href="<?= $accion('index') ?>?tab=resultados&amp;p=<?= $k ?>" id="clubP-<?= $k ?>" data-club-ir<?= (string)$k === $p ? ' aria-current="true"' : '' ?>><?= $nombre ?></a>
        <?php endforeach; ?>
    </nav>
    <div class="club-kpis">
        <?php foreach ($tarjetas as [$t, $v, $nota]): ?><section class="club-kpi"><h2><?= $t ?></h2><strong><?= $v ?></strong><span><?= $nota ?></span></section><?php endforeach; ?>
    </div>
    <div class="club-cols">
        <section class="panel"><div class="panel__head"><h2>Del enlace a la entrega</h2></div><div class="panel__body">
            <?php if ($em['enviados'] === 0): ?>
                <p class="club-nota">No enviaste enlaces en este período.</p>
            <?php else: ?>
                <?php foreach ([['Enlaces enviados', $em['enviados'], 'f-nuevo'], ['Abrieron la tienda', $em['abiertos'], 'f-enviado'], ['Hicieron pedido', $em['pidieron'], 'f-confirmado'], ['Lo recibieron', $em['recibieron'], 'f-entregado']] as [$t, $n, $c]): ?>
                    <div class="club-emb"><div><span><?= $t ?></span><b><?= $num($n) ?></b></div><div class="club-emb__barra"><span class="<?= $c ?>" style="width:<?= round($n / $em['enviados'] * 100, 1) ?>%"></span></div></div>
                <?php endforeach; ?>
                <?php if ($em['enviados'] >= 10): ?><p class="club-nota">De cada <?= $cada ?> clientes que reciben el enlace, <?= $plural($de($em['abiertos']), 'entra', 'entran') ?> y <?= $plural($de($em['pidieron']), 'compra', 'compran') ?>.</p><?php endif; ?>
            <?php endif; ?>
        </div></section>
        <section class="panel"><div class="panel__head"><h2>Lo más pedido</h2></div><div class="panel__body">
            <?php if (!$r['top']): ?><p class="club-nota">Todavía no hay pedidos en este período.</p><?php endif; ?>
            <?php foreach ($r['top'] as $t): ?>
                <div class="club-top"><?= $foto($t['foto']) ?><span><?= $e($t['nombre']) ?></span><b><?= $num($t['cantidad']) ?></b></div>
            <?php endforeach; ?>
        </div></section>
    </div>
<?php endif; ?>
<?php endif; ?>
