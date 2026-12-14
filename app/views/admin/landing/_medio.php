<?php
/**
 * Casilla de foto o video del editor de landing: miniatura con la misma forma que ve el cliente,
 * «Subir / Cambiar» y, donde toca, «✨ IA» (la pone el script de imágenes junto al input).
 * El comportamiento (arrastrar, reproducir, tipo automático) vive en public/js/editor-medios.js.
 *
 * $o = [
 *   'name'   => 'hero_media_file',          // input de archivo (name e id)
 *   'path'   => '/…/foto.jpg',              // lo guardado hoy
 *   'actual' => 'hero_media_path_actual',   // campo oculto que conserva esa ruta
 *   'alt'    => 'Video principal',          // nombre de la casilla (lectores de pantalla)
 *   'rotulo' => 'Portada',                  // opcional: título visible encima
 *   'forma'  => 'vertical' | 'cuadrada' | 'ancha',
 *   'accept' => 'image/*',
 *   'tipo'   => 'hero_media_type',          // opcional: el <select> de tipo que se ajusta según el archivo
 *   'vacio'  => ['fa-image', 'Sin imagen'], // icono, texto y (opcional) una línea de ayuda
 *   'falta'  => true,                       // resaltar cuando está vacía porque hace falta
 * ]
 */
function ed_medio(array $o): void
{
    $h      = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    $name   = $o['name'];
    $path   = (string)($o['path'] ?? '');
    $alt    = $o['alt'] ?? 'Imagen';
    $vacio  = $o['vacio'] ?? ['fa-image', 'Sin imagen'];
    $vacia  = $path === '';
    $clases = 'medio medio--' . ($o['forma'] ?? 'vertical')
        . ($vacia ? ' medio--vacio' : '')
        . ($vacia && !empty($o['falta']) ? ' medio--falta' : '');
    ?>
    <div class="<?= $clases ?>" data-medio<?= !empty($o['tipo']) ? ' data-tipo="' . $h($o['tipo']) . '"' : '' ?>>
        <?php if (!empty($o['rotulo'])): ?>
            <span class="medio__rotulo"><?= $h($o['rotulo']) ?></span>
        <?php endif; ?>
        <div class="medio__marco media-preview">
            <?php if ($vacia): ?>
                <div class="media-empty">
                    <i class="fas <?= $h($vacio[0]) ?>" aria-hidden="true"></i>
                    <span><?= $h($vacio[1]) ?></span>
                    <?php if (!empty($vacio[2])): ?><small><?= $h($vacio[2]) ?></small><?php endif; ?>
                </div>
            <?php elseif (es_video($path)): ?>
                <video src="<?= $h($path) ?>#t=0.5" muted playsinline preload="metadata"></video>
            <?php else: ?>
                <img src="<?= $h($path) ?>" alt="<?= $h($alt) ?>" class="js-media-check">
            <?php endif; ?>
        </div>
        <div class="medio__botones">
            <label class="medio__btn" for="<?= $h($name) ?>"><span class="medio__verbo"><?= $vacia ? 'Subir' : 'Cambiar' ?></span><span class="vh"> <?= $h($alt) ?></span></label>
            <input type="file" id="<?= $h($name) ?>" name="<?= $h($name) ?>" accept="<?= $h($o['accept'] ?? 'image/jpeg,image/png,image/webp,image/gif') ?>" class="medio__input" data-no-dropzone="1">
        </div>
        <p class="medio__nuevo" role="status" hidden></p>
    </div>
    <?php if (!empty($o['actual'])): ?>
        <input type="hidden" name="<?= $h($o['actual']) ?>" value="<?= $h($path) ?>">
    <?php endif; ?>
    <?php
}
