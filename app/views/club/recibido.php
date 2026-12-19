<?php
$titulo = 'Pedido recibido';
require __DIR__ . '/_cab.php';
$desc  = (int)$p['descuento_total'];
$total = $pesos((int)$p['precio_total']);
$texto = 'Hola, soy ' . $p['nombre'] . '. Hice el pedido #' . $p['id'] . ' en la tienda de clientes.';
?>
    <header class="cab cab--sola"><img src="<?= asset_url('public/img/club-logo.webp') ?>" alt="Promociones Tienda Online" width="37" height="48"></header>
    <div class="recibido">
        <div class="recibido__cab">
            <i><?= $ico('ok') ?></i>
            <h1>¡Listo, <?= $e($p['nombre']) ?>!</h1>
            <?php if ($a['vista']): ?><p>Así lo ve el cliente al confirmar. No se pidió nada.</p>
            <?php else: ?><p>Recibimos tu pedido <b>#<?= (int)$p['id'] ?></b>.</p><?php endif; ?>
        </div>
        <section class="caja"><h2>Qué sigue</h2>
            <ol class="pasos">
                <li><b>Te escribimos por WhatsApp</b>Al celular terminado en <?= $e(substr((string)$a['telefono'], -4)) ?>, para confirmar.</li>
                <li><b>Te lo enviamos</b>Con el número de guía para rastrearlo.</li>
                <li><b>Pagas al recibir: <?= $total ?></b>En efectivo. Nada por adelantado.</li>
            </ol>
        </section>
        <section class="caja"><h2>Tu pedido</h2>
            <?php foreach ($p['items'] as $l): ?>
                <div class="pedida"><div><?= $foto((string)$l['foto'], '', true) ?></div>
                    <span><?= $e($l['nombre']) ?><?php if ($l['color'] !== ''): ?><small><?= $e($l['color']) ?></small><?php endif; ?></span><em>× <?= (int)$l['cantidad'] ?></em></div>
            <?php endforeach; ?>
            <?php if ($desc > 0): ?><p class="caja__mas caja__oro"><span>Ahorraste con tu regalo</span><span><?= $pesos($desc) ?></span></p><?php endif; ?>
            <div class="caja__mas"><b>Te lo enviamos a</b>
                <span><?= $p['tipo_entrega'] === 'oficina' ? 'Lo recoges en la oficina de Interrapidísimo' : $e($p['direccion']) ?></span>
                <span><?= $e($p['municipio']) ?>, <?= $e($p['departamento']) ?></span></div>
        </section>
        <?php if ($reglas['regalo'] > 0): ?><div class="otro"><?= $ico('regalo') ?><span><b>Cuando lo recibas te ganas otro regalo</b> para tu próximo pedido.</span></div><?php endif; ?>
        <?php if ($whatsapp !== ''): ?><a class="btn btn--oro btn--grande" href="https://wa.me/<?= $e($whatsapp) ?>?text=<?= rawurlencode($texto) ?>" target="_blank" rel="noopener"><?= $ico('chat') ?>Escribirnos por WhatsApp</a><?php endif; ?>
        <a class="btn btn--linea" href="<?= $base ?>">Volver a la tienda</a>
    </div>
<?php require __DIR__ . '/_pie.php'; ?>
