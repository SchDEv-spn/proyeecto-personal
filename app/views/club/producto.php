<?php
$titulo = $p['nombre'];
require __DIR__ . '/_cab.php';
$colores   = array_map('strval', array_keys($p['colores']));
$mios      = array_filter($cuentas['lineas'], static fn($l) => $l['producto'] === $p['id']);
$enPedido  = $mios !== [];
$conocida  = ($a['entrega']['tipo_entrega'] ?? '') === 'domicilio' && ($a['entrega']['direccion'] ?? '') !== '';
?>
    <header class="cab">
        <img src="<?= asset_url('public/img/club-logo.webp') ?>" alt="Promociones Tienda Online" width="37" height="48">
        <a href="<?= $base ?>"><?= $ico('atras') ?>Volver a la tienda</a>
    </header>
    <form method="post" action="<?= $base ?>/agregar" class="ficha">
        <input type="hidden" name="producto" value="<?= $p['id'] ?>"><input type="hidden" name="van" value="<?= array_sum(array_column($mios, 'cantidad')) ?>">
        <div class="fotos">
            <div class="fotos__marco"><div class="fotos__tira" id="fotos"<?= count($fotos) > 1 ? ' tabindex="0" role="group" aria-label="Fotos del producto"' : '' ?>>
                <?php if (!$fotos): ?><?= $foto('', '') ?><?php endif; ?>
                <?php foreach ($fotos as $i => $f): if (!$f['video']): ?><?= $foto($f['url'], $p['nombre'] . ($i ? ', foto ' . ($i + 1) : ''), $i === 0) ?>
                <?php else: $dura = $f['segundos'] ? ' · ' . intdiv($f['segundos'], 60) . ':' . str_pad((string)($f['segundos'] % 60), 2, '0', STR_PAD_LEFT) : ''; ?>
                    <div class="foto fotos__video"><video src="<?= $e($f['url']) ?>" controls playsinline preload="none" poster="<?= $e($f['portada']) ?>" aria-label="Video de <?= $e($p['nombre']) ?>"></video>
                        <button type="button" class="fotos__play" hidden aria-label="Ver el video"><?= $ico('play') ?></button>
                        <span class="fotos__dura">Video<?= $dura ?></span></div>
                <?php endif; endforeach; ?>
            </div>
            <?php if (count($fotos) > 1): $hayVideo = in_array(true, array_column($fotos, 'video'), true); ?><span class="fotos__num" id="fotosNum" data-total="<?= count($fotos) ?>"<?= $hayVideo ? ' data-video' : '' ?>><?= count($fotos) ?><?= $hayVideo ? ' con el video' : ' fotos' ?></span><?php endif; ?></div>
            <?php if (count($fotos) > 1): ?>
                <div class="minis" id="fotosMinis" hidden>
                    <?php foreach ($fotos as $i => $f): ?><button type="button" aria-label="<?= $f['video'] ? 'Ir al video' : 'Ver la foto ' . ($i + 1) ?>"<?= $i ? '' : ' aria-current="true"' ?>><img src="<?= $e($f['video'] ? $f['portada'] : $f['url']) ?>" alt="" loading="lazy" decoding="async"><?= $f['video'] ? $ico('play') : '' ?></button><?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
        <div class="ficha__datos">
            <h1><?= $e($p['nombre']) ?></h1>
            <p class="ficha__precio"><?= $pesos($p['precio']) ?></p>
            <?php if ($vivo && $reglas['regalo'] > 0): ?><p class="ficha__regalo">Con tu regalo pagas <b><?= $pesos(max(0, $p['precio'] - $reglas['regalo'])) ?></b></p><?php endif; ?>

            <?php if (count($colores) > 1): ?>
                <fieldset class="colores" id="colores">
                    <legend><?= $enPedido ? '¿Llevas otro? Elige el color' : 'Elige el color' ?></legend>
                    <?php if ($enPedido): ?><p class="colores__ya">Ya llevas <?= $e(implode(' y ', array_map(static fn($l) => $l['cantidad'] . ' ' . $l['color'], $mios))) ?>.</p><?php endif; ?>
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
                <button class="btn btn--oro"><?= $enPedido ? 'Agregar otro' : 'Agregar al pedido' ?></button>
            <?php endif; ?>
        </div></div>
    </form>
<?php require __DIR__ . '/_pie.php'; ?>
