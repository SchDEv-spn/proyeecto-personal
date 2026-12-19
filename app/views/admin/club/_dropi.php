<?php
/**
 * Productos de Dropi en el club: los de una búsqueda ($modo 'busqueda') o los del proveedor ya escogido ('catalogo').
 * $d viene de Club::buscarEnDropi(). Se usa dentro de la pestaña y solo, cuando el JS pide las filas.
 */
$e     = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$plata = static fn($n) => '$' . number_format((float)$n, 0, ',', '.');
$base  = BASE_URL . '/AdminClub/index?tab=productos';
$deCatalogo  = $modo === 'catalogo';
$porProducto = !$deCatalogo && $d['proveedor'] <= 0;
?>
<?php if (!$d['conectado']): ?>
    <p class="club-nota">Para buscar en Dropi hay que conectar tu cuenta una vez. Es la misma conexión de Seguimiento.</p>
    <a class="btn-detail" href="<?= BASE_URL ?>/AdminDropiMcp/conectar"><i class="fas fa-plug" aria-hidden="true"></i> Conectar Dropi</a>
<?php elseif ($d['error'] !== ''): ?>
    <p class="club-aviso"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i><span><?= $e($d['error']) ?></span></p>
    <?php if ($deCatalogo): ?><a class="btn-detail" href="<?= $e($base . '&cat=1&cq=' . urlencode($d['q'])) ?>" data-club-mas="<?= $e('modo=catalogo&q=' . urlencode($d['q']) . '&desde=' . $d['desde']) ?>"><i class="fas fa-rotate" aria-hidden="true"></i> Intentar otra vez</a><?php endif; ?>
<?php elseif (!$d['productos'] && !$d['mas']): ?>
    <p class="club-nota"><?php
        if ($d['desde'] > 0) echo 'No hay más productos.';
        elseif ($porProducto) echo 'Dropi no encontró productos con «' . $e($d['q']) . '». Prueba con una sola palabra.';
        elseif ($d['texto'] !== '') echo 'Este proveedor no tiene productos con «' . $e($d['texto']) . '». Prueba con otra palabra.';
        else echo 'Dropi no encontró productos del proveedor ' . (int)$d['proveedor'] . '. Revisa el número, o busca por el nombre de un producto suyo.';
    ?></p>
<?php else: ?>
    <?php if ($d['desde'] === 0): ?>
        <div class="club-d club-d--cab" aria-hidden="true"><span>Producto en Dropi</span><span>Te cuesta</span><span>Sugerido</span><span>En bodega</span><span></span></div>
    <?php endif; ?>
    <?php foreach ($d['productos'] as $p): ?>
        <article class="club-d">
            <div class="club-d__prod">
                <?php if (preg_match('#^https?://#i', $p['foto'])): ?><img class="club-foto" src="<?= $e($p['foto']) ?>" alt="" loading="lazy" width="60" height="60" referrerpolicy="no-referrer">
                <?php else: ?><span class="club-foto" aria-hidden="true"><i class="fas fa-image"></i></span><?php endif; ?>
                <div><h3><?= $e($p['nombre']) ?></h3><?php if ($porProducto && $p['proveedor_id'] > 0): ?><span class="club-nota">Proveedor <b><?= (int)$p['proveedor_id'] ?></b></span><?php endif; ?></div>
            </div>
            <span class="club-d__dato"><small>Te cuesta</small> <?= $p['costo'] > 0 ? $plata($p['costo']) : 'Sin dato' ?></span>
            <span class="club-d__dato"><small>Sugerido</small> <?= $p['sugerido'] > 0 ? $plata($p['sugerido']) : 'Sin dato' ?></span>
            <span class="club-d__dato<?= $p['stock'] === 0 ? ' is-poca' : '' ?>"><small>En bodega</small> <?= $p['stock'] === null ? 'Sin dato' : ($p['stock'] > 0 ? number_format($p['stock'], 0, ',', '.') : 'Sin unidades') ?></span>
            <div class="club-d__acc"><?php if ($porProducto && $p['proveedor_id'] > 0): ?>
                <a class="btn-detail" href="<?= $e($base . '&b=' . (int)$p['proveedor_id']) ?>" data-club-ir data-club-hallar aria-label="Ver este proveedor, <?= (int)$p['proveedor_id'] ?>, de <?= $e($p['nombre']) ?>">Ver este proveedor <i class="fas fa-chevron-right" aria-hidden="true"></i></a>
            <?php elseif (!$porProducto && $p['mio']): ?>
                <span class="club-d__mio"><i class="fas fa-check" aria-hidden="true"></i> Ya lo tienes</span>
            <?php elseif ($deCatalogo): ?>
                <form method="post" action="<?= BASE_URL ?>/AdminProductos/buscarDropi" data-club-traer>
                    <?= csrf_field() ?>
                    <input type="hidden" name="dropi_product_id" value="<?= (int)$p['id'] ?>"><input type="hidden" name="q" value="<?= $e($p['nombre']) ?>"><input type="hidden" name="volver" value="club">
                    <?php $traer = $p['stock'] === 0 ? 'Traer de todos modos' : 'Traer a mi tienda'; ?>
                    <button type="submit" class="btn-detail" aria-label="<?= $traer ?>: <?= $e($p['nombre']) ?>"><?= $traer ?></button>
                </form>
            <?php endif; ?></div>
        </article>
    <?php endforeach; ?>
    <?php if ($d['mas']): ?>
        <a class="btn-detail club-d__mas" href="<?= $e($base . ($deCatalogo ? '&cat=1&cq=' : '&b=') . urlencode($d['q']) . '&desde=' . $d['siguiente']) ?>"
           data-club-mas="<?= $e('modo=' . $modo . '&q=' . urlencode($d['q']) . '&desde=' . $d['siguiente']) ?>">Ver más productos</a>
    <?php endif; ?>
<?php endif; ?>
