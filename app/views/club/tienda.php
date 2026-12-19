<?php
$titulo = 'Tu tienda exclusiva';
require __DIR__ . '/_cab.php';
$primero  = mb_convert_case(explode(' ', trim((string)$a['nombre']))[0], MB_CASE_TITLE, 'UTF-8');
$enPedido = array_column($cuentas['lineas'], 'producto');
$conExtra = $reglas['extra'] > 0 && $reglas['extra_max'] > 0;
?>
    <header class="bienvenida">
        <div class="bienvenida__marca">
            <img src="<?= asset_url('public/img/club-logo.webp') ?>" alt="Promociones Tienda Online" width="40" height="52">
            <span>Tienda exclusiva para clientes</span>
        </div>
        <h1><?= $primero !== '' ? $e($primero) . ', esto es solo para ti' : 'Esto es solo para ti' ?></h1>
        <p>Porque ya recibiste tu pedido con nosotros.</p>
    </header>

    <?php if ($vivo): ?>
        <section class="regalo" aria-label="Tu regalo">
            <div>
                <?php if ($reglas['regalo'] > 0): ?>
                    <strong>Tu regalo: <em><?= $pesos($reglas['regalo']) ?></em></strong>
                    <?php if ($conExtra): ?><span>+ <?= $pesos($reglas['extra']) ?> por cada artículo extra, hasta <?= $reglas['extra_max'] ?> más</span><?php endif; ?>
                <?php else: ?>
                    <strong>Tu regalo: <em><?= $pesos($reglas['extra']) ?></em></strong>
                    <span>por cada artículo extra, hasta <?= $reglas['extra_max'] ?></span>
                <?php endif; ?>
                <small>Hasta el <?= $fecha($a['vence_at']) ?></small>
            </div>
            <span class="regalo__solo">Se aplica solo</span>
        </section>
    <?php elseif ($a['regalo'] !== 'vivo'): ?>
        <section class="regalo"><div>
            <strong><?= $a['regalo'] === 'usado' ? 'Ya usaste tu regalo' : 'Tu regalo venció' ?></strong>
            <span>Puedes seguir comprando aquí, con envío gratis y pago al recibir.</span>
        </div></section>
    <?php endif; ?>

    <?php if (!$productos): ?><p class="vacio">Estamos preparando los productos. Vuelve a entrar en unos días.</p><?php endif; ?>
    <section class="productos" aria-label="Productos">
        <?php $n = 0; foreach ($productos as $p): $ya = in_array($p['id'], $enPedido, true); $ver = $base . '/producto/' . $p['id']; ?>
            <article class="producto<?= $ya ? ' producto--ya' : '' ?>" id="p-<?= $p['id'] ?>">
                <a class="producto__foto" href="<?= $ver ?>" tabindex="-1" aria-hidden="true"><?= $foto($p['foto'], '', $n++ < 2) ?></a>
                <div class="producto__datos">
                    <div class="producto__cab"><h2><?= $e($p['nombre']) ?></h2>
                        <?= $precio($p['precio'], $ya) ?></div>
                    <div class="producto__bot">
                        <?php if ($ya && count($p['colores']) > 1): ?><a class="btn btn--linea" href="<?= $ver ?>#colores" aria-label="Llevar otro: <?= $e($p['nombre']) ?>">Llevar otro</a>
                        <?php else: ?><a class="btn btn--linea" href="<?= $ver ?>" aria-label="Ver <?= $e($p['nombre']) ?>">Ver</a><?php endif; ?>
                        <?php if ($ya): ?>
                            <a class="btn btn--ya" id="ya-<?= $p['id'] ?>" href="<?= $base ?>/pedido"><?= $ico('ok') ?>En tu pedido</a>
                        <?php elseif (count($p['colores']) > 1): ?>
                            <a class="btn btn--oro" href="<?= $ver ?>#colores">Elegir color</a>
                        <?php else: ?>
                            <form method="post" action="<?= $base ?>/agregar" data-sin-recargar data-foco="ya-<?= $p['id'] ?>">
                                <input type="hidden" name="producto" value="<?= $p['id'] ?>"><input type="hidden" name="desde" value="tienda">
                                <button class="btn btn--oro" aria-label="Agregar al pedido: <?= $e($p['nombre']) ?>">Agregar al pedido</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </section>

    <p class="garantias"><span>Envío gratis</span><span>Pagas al recibir</span><span>Garantía 1 año</span></p>

    <?php if ($cuentas['lineas']): ?>
        <div class="barra"><div class="barra__in">
            <?php if ($cuentas['proximo'] > 0): ?><span class="barra__mas">Agrega otro y te descontamos <?= $pesos($cuentas['proximo']) ?> más</span><?php endif; ?>
            <a class="barra__ver" href="<?= $base ?>/pedido">
                <span><small><?= $articulos($cuentas['articulos']) ?><?= $cuentas['descuento'] > 0 ? ' · ahorras ' . $pesos($cuentas['descuento']) : '' ?></small> <b>Ver mi pedido</b></span>
                <b><?= $pesos($cuentas['total']) ?></b>
            </a>
        </div></div>
    <?php endif; ?>
<?php require __DIR__ . '/_pie.php'; ?>
