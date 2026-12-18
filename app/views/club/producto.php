<?php
$titulo = $p['nombre'];
require __DIR__ . '/_cab.php';
$colores   = array_map('strval', array_keys($p['colores']));
$enPedido  = in_array($p['id'], array_column($cuentas['lineas'], 'producto'), true);
$conocida  = ($a['entrega']['tipo_entrega'] ?? '') === 'domicilio' && ($a['entrega']['direccion'] ?? '') !== '';
?>
    <header class="cab">
        <img src="<?= asset_url('public/img/club-logo.webp') ?>" alt="Promociones Tienda Online" width="37" height="48">
        <a href="<?= $base ?>"><?= $ico('atras') ?>Volver a la tienda</a>
    </header>
    <form method="post" action="<?= $base ?>/agregar" class="ficha">
        <input type="hidden" name="producto" value="<?= $p['id'] ?>">
        <div class="fotos">
            <div class="fotos__tira" id="fotos"<?= count($fotos) > 1 ? ' tabindex="0" role="group" aria-label="Fotos del producto"' : '' ?>>
                <?php foreach ($fotos ?: [''] as $i => $f): ?><?= $foto($f, $p['nombre'] . ($i ? ', foto ' . ($i + 1) : ''), $i === 0) ?><?php endforeach; ?>
            </div>
            <?php if (count($fotos) > 1): ?><span class="fotos__num" id="fotosNum" data-total="<?= count($fotos) ?>"><?= count($fotos) ?> fotos</span><?php endif; ?>
        </div>
        <div class="ficha__datos">
            <h1><?= $e($p['nombre']) ?></h1>
            <p class="ficha__precio"><?= $pesos($p['precio']) ?></p>
            <?php if ($vivo && $reglas['regalo'] > 0): ?><p class="ficha__regalo">Con tu regalo pagas <b><?= $pesos(max(0, $p['precio'] - $reglas['regalo'])) ?></b></p><?php endif; ?>

            <?php if (count($colores) > 1): ?>
                <fieldset class="colores" id="colores">
                    <legend>Elige el color</legend>
                    <?php if ($aviso !== ''): ?><p class="error" role="alert"><?= $e($aviso) ?></p><?php endif; ?>
                    <div><?php foreach ($colores as $c): ?>
                        <label><input type="radio" name="color" value="<?= $e($c) ?>" required data-foto="<?= $e($p['colores'][$c]) ?>"><span><?= $e($c) ?></span></label>
                    <?php endforeach; ?></div>
                </fieldset>
            <?php elseif ($aviso !== ''): ?><p class="error" role="alert"><?= $e($aviso) ?></p><?php endif; ?>

            <?php if ($vivo && $reglas['extra'] > 0 && $reglas['extra_max'] > 0): ?>
                <p class="otro"><?= $ico('regalo') ?><span><b>¿Llevas otro?</b> Por cada artículo extra te descontamos <em><?= $pesos($reglas['extra']) ?> más</em> (hasta <?= $reglas['extra_max'] ?>). Llega todo junto.</span></p>
            <?php endif; ?>

            <ul class="promesas">
                <li><i><?= $ico('camion') ?></i><span><b>Envío gratis</b><?= $conocida ? 'A tu misma dirección de siempre' : 'A tu casa o a la oficina de tu municipio' ?></span></li>
                <li><i><?= $ico('billete') ?></i><span><b>Pagas al recibir</b>Nada por adelantado</span></li>
                <li><i><?= $ico('escudo') ?></i><span><b>Garantía de 1 año</b>Por defectos de fabricación</span></li>
            </ul>
            <?php if ($p['descripcion'] !== ''): ?>
                <section class="sobre"><h2>Sobre el producto</h2><p><?= nl2br($e($p['descripcion'])) ?></p></section>
            <?php endif; ?>
        </div>
        <div class="barra"><div class="barra__in barra__in--dos">
            <a class="btn btn--linea" href="<?= $base ?>">Seguir viendo</a>
            <?php if ($enPedido && count($colores) < 2): ?>
                <a class="btn btn--ya" href="<?= $base ?>/pedido"><?= $ico('ok') ?>En tu pedido</a>
            <?php else: ?>
                <button class="btn btn--oro">Agregar al pedido</button>
            <?php endif; ?>
        </div></div>
    </form>
<?php require __DIR__ . '/_pie.php'; ?>
