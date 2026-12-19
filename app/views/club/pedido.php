<?php
$titulo = 'Tu pedido';
require __DIR__ . '/_cab.php';
$en    = $a['entrega'];
$tel4  = substr((string)$a['telefono'], -4);   // el enlace se puede reenviar: el número no se muestra completo
$err   = static fn(string $k) => isset($falta[$k]) ? '<p class="error" id="err-' . $k . '">' . $e($falta[$k]) . '</p>' : '';
$mal   = static fn(string $k) => isset($falta[$k]) ? ' aria-invalid="true" aria-describedby="err-' . $k . '"' : '';
?>
    <header class="cab">
        <img src="<?= asset_url('public/img/club-logo.webp') ?>" alt="Promociones Tienda Online" width="37" height="48">
        <a href="<?= $base ?>"><?= $ico('atras') ?>Seguir viendo</a>
    </header>
    <div class="pedido">
    <h1>Tu pedido</h1>
    <?php if ($aviso !== ''): ?><p class="aviso" role="status"><?= $e($aviso) ?></p><?php endif; ?>
    <?php if ($cuentas['quitados']): ?><p class="aviso" role="status">Un producto que tenías aquí ya no está disponible y lo quitamos.</p><?php endif; ?>
    <?php if (!$cuentas['lineas']): ?>
        <p class="vacio">Todavía no has agregado nada.</p>
        <a class="btn btn--oro" href="<?= $base ?>">Ver los productos</a>
    <?php else: ?>
    <?php /* Un solo formulario: los botones − y + mandan a /cantidad y de paso se guarda lo que ya escribió de la entrega. */ ?>
    <form method="post" action="<?= $base ?>/confirmar">
        <?php $porProducto = []; foreach ($cuentas['lineas'] as $k => $l) $porProducto[$l['producto']][$k] = $l; ?>
        <button class="oculto" tabindex="-1" aria-hidden="true">Confirmar</button><?php /* el de la tecla Enter: que no sea el «−» */ ?>
        <?php if ($editar): ?><input type="hidden" name="cambiar" value="1"><?php endif; ?>
        <input type="hidden" name="total" value="<?= $cuentas['total'] ?>"><?php /* lo que dice el botón: si al confirmar ya no es eso, se avisa */ ?>
        <?php foreach ($porProducto as $pid => $suyas): foreach ($suyas as $k => $l): $n = $l['cantidad']; $nom = $l['nombre'] . ($l['color'] !== '' ? ' ' . $l['color'] : '');
            $tope = $n >= ClubTienda::MAX_POR_LINEA || $cuentas['articulos'] >= ClubTienda::MAX_ARTICULOS; ?>
            <div class="linea">
                <div class="linea__foto"><?= $foto($l['foto'], '', true) ?></div>
                <div class="linea__datos"><b><?= $e($l['nombre']) ?></b><?php if ($l['color'] !== ''): ?><small><?= $e($l['color']) ?></small><?php endif; ?><em><?= $pesos($l['precio']) ?></em></div>
                <div class="linea__n">
                    <button id="menos-<?= $k ?>" name="linea" value="<?= $k ?>:<?= $n - 1 ?>" formaction="<?= $base ?>/cantidad" formnovalidate data-sin-recargar aria-label="<?= $n === 1 ? 'Sacar del pedido: ' : 'Quitar uno: ' ?><?= $e($nom) ?>">−</button>
                    <span><?= $n ?></span>
                    <button id="mas-<?= $k ?>" name="linea" value="<?= $k ?>:<?= $n + 1 ?>" formaction="<?= $base ?>/cantidad" formnovalidate data-sin-recargar aria-label="Agregar uno: <?= $e($nom) ?>"<?= $tope ? ' disabled' : '' ?>>+</button>
                </div>
            </div>
        <?php endforeach;
            $sus = $colores[$pid] ?? []; $van = array_sum(array_column($suyas, 'cantidad'));
            if (count($sus) > 1 && $cuentas['articulos'] < ClubTienda::MAX_ARTICULOS): $lleva = array_column($suyas, 'cantidad', 'color'); ?>
            <details class="otro-color"><summary id="otro-<?= $pid ?>"><?= $ico('mas') ?>Llevar otro y elegir el color</summary>
                <div><?php foreach ($sus as $c): $c = (string)$c; ?>
                    <button name="otro" value="<?= $pid ?>:<?= $van ?>:<?= $e($c) ?>" formaction="<?= $base ?>/cantidad" formnovalidate data-sin-recargar data-foco="otro-<?= $pid ?>" aria-label="Agregar otro: <?= $e($l['nombre'] . ' ' . $c) ?>"<?= ($lleva[$c] ?? 0) >= ClubTienda::MAX_POR_LINEA ? ' disabled' : '' ?>><?= $e($c) ?></button>
                <?php endforeach; ?></div></details>
        <?php endif; endforeach; ?>
        <?php if ($cuentas['proximo'] > 0): ?><a class="agrega" href="<?= $base ?>"><?= $ico('mas') ?>Agrega otro y ahorras <?= $pesos($cuentas['proximo']) ?> más</a><?php endif; ?>

        <dl class="cuentas">
            <div><dt><?= $articulos($cuentas['articulos']) ?></dt><dd><?= $pesos($cuentas['subtotal']) ?></dd></div>
            <?php if ($cuentas['base'] > 0): ?><div class="oro"><dt>Regalo de cliente</dt><dd>− <?= $pesos($cuentas['base']) ?></dd></div><?php endif; ?>
            <?php if ($cuentas['extra'] > 0): ?><div class="oro"><dt><?= $cuentas['extras'] === 1 ? '1 artículo extra' : $cuentas['extras'] . ' artículos extra' ?></dt><dd>− <?= $pesos($cuentas['extra']) ?></dd></div><?php endif; ?>
            <div><dt>Envío</dt><dd>Gratis</dd></div>
            <div class="total"><dt>Pagas al recibir</dt><dd><?= $pesos($cuentas['total']) ?></dd></div>
        </dl>

        <section class="entrega" id="entrega">
            <div class="entrega__cab"><h2><?= $editar ? '¿A dónde te lo enviamos?' : 'Te lo enviamos a' ?></h2>
                <?php if (!$editar): ?><a href="<?= $base ?>/pedido?cambiar=1#entrega">Cambiar</a><?php endif; ?></div>
            <?php if (!$editar): ?>
                <p class="entrega__datos"><b><?= $e($en['nombre']) ?></b>
                    <span><?= $en['tipo_entrega'] === 'oficina' ? 'Lo recoges en la oficina de Interrapidísimo' : $e($en['direccion']) ?></span>
                    <span><?= $e($en['municipio']) ?>, <?= $e($en['departamento']) ?></span>
                    <span>Celular terminado en <?= $e($tel4) ?></span></p>
            <?php else: ?>
                <?php if ($falta): ?><p class="error" role="alert">Nos falta un dato para enviarte el pedido.</p><?php endif; ?>
                <label for="nombre">Nombre y apellido</label>
                <input id="nombre" name="nombre" value="<?= $e($en['nombre'] ?? '') ?>" maxlength="150" autocomplete="name" required<?= $mal('nombre') ?>><?= $err('nombre') ?>
                <label for="departamento">Departamento</label>
                <select id="departamento" name="departamento" required<?= $mal('departamento') ?>>
                    <option value="">— Escoge tu departamento —</option>
                    <?php foreach (ClubTienda::ubicaciones() as $d => $_m): ?><option<?= $d === ($en['departamento'] ?? '') ? ' selected' : '' ?>><?= $e($d) ?></option><?php endforeach; ?>
                </select><?= $err('departamento') ?>
                <label for="municipio">Ciudad o municipio</label>
                <select id="municipio" name="municipio" required<?= $mal('municipio') ?>>
                    <option value="">— Escoge tu municipio —</option>
                    <?php foreach (ClubTienda::ubicaciones() as $d => $muns): ?><optgroup label="<?= $e($d) ?>"><?php foreach ($muns as $m): ?><option<?= $d === ($en['departamento'] ?? '') && $m === ($en['municipio'] ?? '') ? ' selected' : '' ?>><?= $e($m) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?>
                </select><?= $err('municipio') ?>
                <fieldset class="como"><legend>¿Cómo quieres recibirlo?</legend>
                    <label><input type="radio" name="tipo_entrega" value="domicilio" required<?= ($en['tipo_entrega'] ?? '') === 'domicilio' ? ' checked' : '' ?>><span><b>Me lo llevan a mi casa</b>Te lo entregan en la puerta</span></label>
                    <label><input type="radio" name="tipo_entrega" value="oficina"<?= ($en['tipo_entrega'] ?? '') === 'oficina' ? ' checked' : '' ?>><span><b>Lo recojo en la oficina</b>Interrapidísimo más cercana</span></label>
                </fieldset><?= $err('tipo_entrega') ?>
                <div id="casa"><label for="direccion">Dirección de tu casa</label>
                    <input id="direccion" name="direccion" value="<?= $e($en['direccion'] ?? '') ?>" maxlength="255" autocomplete="street-address" placeholder="Ej: Calle 5 # 10-20, frente a la escuela"<?= $mal('direccion') ?>><?= $err('direccion') ?></div>
                <p class="entrega__tel">Te escribimos al celular terminado en <?= $e($tel4) ?>.</p>
            <?php endif; ?>
        </section>

        <div class="barra"><div class="barra__in">
            <button class="btn btn--oro btn--grande">Confirmar pedido · <?= $pesos($cuentas['total']) ?></button>
            <span class="barra__nota">Te escribimos por WhatsApp para confirmar. Pagas cuando lo recibes.</span>
        </div></div>
    </form>
    <?php endif; ?>
    </div>
<?php require __DIR__ . '/_pie.php'; ?>
