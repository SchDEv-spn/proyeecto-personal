<?php
/**
 * «Fotos y video» de un producto del club. Lo incluye _contenido.php (usa sus $e y $accion).
 * Espera $medios = ['producto' => fila, 'lista' => por puesto, 'descripcion' => texto]. Los cuadros van en el orden de la tienda y cada
 * archivo se guarda al escogerlo: el campo tapa todo el cuadro, así que se toca en cualquier parte.
 */
$mp      = $medios['producto'];
$lista   = $medios['lista'];
$ocultos = csrf_field() . '<input type="hidden" name="id" value="' . $mp['id'] . '"><input type="hidden" name="medios" value="' . $mp['id'] . '">';
$puestos = [1 => 'Foto 1', 2 => 'Foto 2', 3 => 'Foto 3', ClubMedios::VIDEO => 'Video'];
$princ   = trim((string)$mp['imagen_principal']);
if ($princ !== '' && !preg_match('#^(https?://|/)#i', $princ)) $princ = BASE_URL . (preg_match('#uploads/|public/#i', $princ) ? '/' : '/public/uploads/productos/') . $princ;
?>
<a class="club-volver" href="<?= $accion('index') ?>?tab=productos" data-club-ir data-club-foco="clubMedios-<?= $mp['id'] ?>"><i class="fas fa-chevron-left" aria-hidden="true"></i> Volver a los productos</a>
<section class="panel"><div class="panel__body club-medios">
    <div class="club-medios__tit">
        <h2 class="club-tit" id="clubMediosTit" tabindex="-1"><?= $e($mp['nombre']) ?></h2>
        <p class="club-nota">Toca un cuadro para subir: fotos cuadradas y un video de 20 a 30 segundos, de hasta <?= tamano_legible(ClubMedios::tope(true)) ?>. Todo se guarda solo.</p>
    </div>
    <div class="club-gal">
        <a class="club-medio club-medio--princ" href="<?= BASE_URL ?>/AdminProductos/editar?id=<?= $mp['id'] ?>" aria-label="Foto principal: se cambia en Editar producto">
            <?php if ($princ !== ''): ?><img src="<?= $e($princ) ?>" alt=""><?php else: ?><i class="fas fa-image" aria-hidden="true"></i><?php endif; ?>
            <span class="club-medio__pie">Foto principal</span>
        </a>
        <?php foreach ($puestos as $i => $nombre):
            $m = $lista[$i] ?? null; $video = $i === ClubMedios::VIDEO; $cosa = $video ? 'el video' : 'la foto ' . $i; ?>
            <div class="club-medio<?= $m ? '' : ' is-vacio' ?><?= $video ? ' club-medio--video' : '' ?>">
                <form method="post" action="<?= $accion('subirMedio') ?>" enctype="multipart/form-data" class="club-subir" data-club-subir="<?= $video ? 'video' : 'foto' ?>" data-tope="<?= ClubMedios::tope($video) ?>">
                    <?= $ocultos ?><input type="hidden" name="puesto" value="<?= $i ?>">
                    <?php if (!$m): ?><i class="fas fa-<?= $video ? 'video' : 'plus' ?>" aria-hidden="true"></i><b><?= $nombre ?></b>
                    <?php else: ?>
                        <?php if (!$video): ?><img src="<?= $e($m['url']) ?>" alt="<?= $nombre ?>">
                        <?php else: ?>
                            <?php if ($m['portada'] !== ''): ?><img src="<?= $e($m['portada']) ?>" alt="Video"><?php else: ?><video src="<?= $e($m['url']) ?>#t=0.5" preload="metadata" muted playsinline></video><?php endif; ?>
                            <span class="club-medio__play" aria-hidden="true"><i class="fas fa-play"></i></span>
                        <?php endif; ?>
                        <span class="club-medio__pie">Cambiar<?= $video && $m['segundos'] ? ' · ' . intdiv($m['segundos'], 60) . ':' . str_pad((string)($m['segundos'] % 60), 2, '0', STR_PAD_LEFT) : '' ?></span>
                    <?php endif; ?>
                    <input type="file" name="archivo" id="clubMedio-<?= $i ?>" required accept="<?= $video ? 'video/mp4,video/quicktime,video/webm' : 'image/jpeg,image/png,image/webp' ?>" aria-label="<?= ($m ? 'Cambiar ' : 'Subir ') . $cosa ?>">
                    <noscript><button type="submit" class="btn-primary">Guardar</button></noscript>
                </form>
                <?php if ($m): ?>
                    <form method="post" action="<?= $accion('quitarMedio') ?>" class="club-medio__quitar" data-club data-club-foco="clubMedio-<?= $i ?>" data-club-confirmar="¿Quitar <?= $cosa ?>?">
                        <?= $ocultos ?><input type="hidden" name="puesto" value="<?= $i ?>">
                        <button type="submit" aria-label="Quitar <?= $cosa ?>"><i class="fas fa-xmark" aria-hidden="true"></i></button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
    <form method="post" action="<?= $accion('descripcion') ?>" class="club-desc">
        <?= $ocultos ?>
        <label for="clubDesc">Descripción <span id="clubDescVa" role="status"></span></label>
        <textarea id="clubDesc" name="descripcion" rows="6" maxlength="4000" class="form-textarea" data-club-solo placeholder="Qué es, de qué está hecho, medidas y qué incluye."><?= $e($medios['descripcion']) ?></textarea>
        <noscript><button type="submit" class="btn-primary">Guardar descripción</button></noscript>
    </form>
    <div class="club-medios__pie">
        <?php if ($mp['club_activo']): ?><a class="btn-primary" href="<?= BASE_URL ?>/club/vista/producto/<?= $mp['id'] ?>" target="_blank" rel="noopener"><i class="fas fa-eye" aria-hidden="true"></i> Ver cómo queda en la tienda</a>
        <?php else: ?><p class="club-nota">Está oculto: enciéndelo en la lista para verlo en la tienda.</p><?php endif; ?>
    </div>
</div></section>
