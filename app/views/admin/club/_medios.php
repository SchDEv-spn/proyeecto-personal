<?php
/**
 * «Fotos y video» de un producto del club. Lo incluye _contenido.php (usa sus $e, $accion y $foto).
 * Espera $medios = ['producto' => fila, 'lista' => por puesto]. Cada archivo se guarda al escogerlo.
 */
$mp      = $medios['producto'];
$lista   = $medios['lista'];
$ocultos = csrf_field() . '<input type="hidden" name="id" value="' . $mp['id'] . '"><input type="hidden" name="medios" value="' . $mp['id'] . '">';
$subir = static function (int $puesto, bool $lleno, string $texto) use ($accion, $ocultos): void {
    $video = $puesto === ClubMedios::VIDEO; ?>
    <form method="post" action="<?= $accion('subirMedio') ?>" enctype="multipart/form-data" class="<?= $lleno ? 'btn-detail club-cambiar' : 'club-subir' ?>" data-club-subir="<?= $video ? 'video' : 'foto' ?>" data-tope="<?= ClubMedios::tope($video) ?>">
        <?= $ocultos ?><input type="hidden" name="puesto" value="<?= $puesto ?>">
        <?php if ($lleno): ?><span>Cambiar</span><?php else: ?>
            <i class="fas fa-<?= $video ? 'video' : 'image' ?>" aria-hidden="true"></i><b><?= $texto ?></b>
            <small class="club-subir__cel">Desde tu celular</small><small class="club-subir__pc">O arrástral<?= $video ? 'o' : 'a' ?> aquí</small>
        <?php endif; ?>
        <input type="file" name="archivo" id="clubMedio-<?= $puesto ?>" required accept="<?= $video ? 'video/mp4,video/quicktime,video/webm' : 'image/jpeg,image/png,image/webp' ?>" aria-label="<?= $lleno ? 'Cambiar ' . ($video ? 'el video' : 'la foto ' . $puesto) : $texto ?>">
        <noscript><button type="submit" class="btn-primary">Guardar</button></noscript>
    </form>
<?php };
$quitar = static function (int $puesto) use ($accion, $ocultos): void {
    $cosa = $puesto === ClubMedios::VIDEO ? 'el video' : 'la foto ' . $puesto; ?>
    <form method="post" action="<?= $accion('quitarMedio') ?>" data-club data-club-foco="clubMedio-<?= $puesto ?>" data-club-confirmar="¿Quitar <?= $cosa ?>?">
        <?= $ocultos ?><input type="hidden" name="puesto" value="<?= $puesto ?>">
        <button type="submit" class="btn-detail club-rojo" aria-label="Quitar <?= $cosa ?>">Quitar</button>
    </form>
<?php };
$v = $lista[ClubMedios::VIDEO] ?? null;
?>
<a class="club-volver" href="<?= $accion('index') ?>?tab=productos" data-club-ir data-club-foco="clubMedios-<?= $mp['id'] ?>"><i class="fas fa-chevron-left" aria-hidden="true"></i> Volver a los productos</a>
<section class="panel"><div class="panel__body club-medios__prod">
    <?= $foto($mp['imagen_principal']) ?>
    <div><h2 class="club-tit" id="clubMediosTit" tabindex="-1"><?= $e($mp['nombre']) ?></h2>
        <p class="club-nota">Esta es la foto principal. Siempre sale de primera y se cambia en <a href="<?= BASE_URL ?>/AdminProductos/editar?id=<?= $mp['id'] ?>">«Editar producto»</a>.</p></div>
</div></section>
<div class="club-medios">
    <section class="panel">
        <div class="panel__head"><div><h2>Más fotos</h2><span class="club-nota">Hasta <?= ClubMedios::FOTOS ?>, además de la principal. Cuadradas se ven mejor.</span></div></div>
        <div class="panel__body"><div class="club-medios__fotos">
            <?php for ($i = 1; $i <= ClubMedios::FOTOS; $i++): $m = $lista[$i] ?? null; ?>
                <div class="club-medio">
                    <?php if ($m): ?>
                        <div class="club-medio__marco"><img src="<?= $e($m['url']) ?>" alt="Foto <?= $i ?>"><span class="club-medio__chip">Foto <?= $i ?></span></div>
                        <div class="club-medio__acc"><?php $subir($i, true, ''); $quitar($i); ?></div>
                    <?php else: $subir($i, false, 'Subir foto ' . $i); endif; ?>
                </div>
            <?php endfor; ?>
        </div></div>
    </section>
    <section class="panel">
        <div class="panel__head"><div><h2>Video</h2><span class="club-nota">Uno, de hasta <?= tamano_legible(ClubMedios::tope(true)) ?>. Mejor corto, de unos 20 o 30 segundos.</span></div></div>
        <div class="panel__body"><div class="club-medio club-medio--video">
            <?php if ($v): ?>
                <div class="club-medio__marco"><video src="<?= $e($v['url']) ?>" controls playsinline preload="<?= $v['portada'] !== '' ? 'none' : 'metadata' ?>"<?= $v['portada'] !== '' ? ' poster="' . $e($v['portada']) . '"' : '' ?>></video>
                    <span class="club-medio__chip">Video<?= $v['segundos'] ? ' · ' . intdiv($v['segundos'], 60) . ':' . str_pad((string)($v['segundos'] % 60), 2, '0', STR_PAD_LEFT) : '' ?></span></div>
                <div class="club-medio__acc"><?php $subir(ClubMedios::VIDEO, true, ''); $quitar(ClubMedios::VIDEO); ?></div>
            <?php else: $subir(ClubMedios::VIDEO, false, 'Subir video'); endif; ?>
        </div></div>
    </section>
</div>
<div class="club-medios__pie">
    <p class="club-solo"><i class="fas fa-check" aria-hidden="true"></i> Cada archivo se guarda solo al subirlo.</p>
    <?php if ($mp['club_activo']): ?><a class="btn-detail" href="<?= BASE_URL ?>/club/vista/producto/<?= $mp['id'] ?>"><i class="fas fa-eye" aria-hidden="true"></i> Ver cómo queda en la tienda</a>
    <?php else: ?><p class="club-nota">Este producto está oculto. Enciéndelo en la lista para verlo en la tienda.</p><?php endif; ?>
</div>
