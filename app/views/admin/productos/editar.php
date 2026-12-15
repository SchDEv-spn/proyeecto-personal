<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>Admin - Editar producto</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="manifest" href="<?= BASE_URL ?>/public/manifest.php">
    <meta name="theme-color" content="#0E4B39">
<?php include __DIR__ . '/../partials/_head_fonts.php'; ?>
    <link rel="stylesheet" href="<?= asset_url('public/css/admin-unified.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <script>if('serviceWorker' in navigator) navigator.serviceWorker.register('<?= BASE_URL ?>/sw.js');</script>
</head>

<body>
<?php
    $errores  = $errores  ?? [];
    $old      = $old      ?? [];
    $producto = $producto ?? null;
    $colores  = $colores  ?? [];

    $usuarioNombre = $_SESSION['usuario_nombre'] ?? 'Admin';
    $usuarioEmail  = $_SESSION['usuario_email']  ?? 'admin@tuempresa.com';

    $productoId = $old['id'] ?? ($producto['id'] ?? '');
    $imgActual  = $old['imagen_principal'] ?? ($producto['imagen_principal'] ?? '');
    $nombreProd = $old['nombre'] ?? ($producto['nombre'] ?? '');
    $activoVal  = $old['activo'] ?? ($producto['activo'] ?? 1);

    $coloresForm = $old['colores'] ?? $colores;
    if (is_string($coloresForm)) $coloresForm = array_map('trim', explode(',', $coloresForm));
    if (!is_array($coloresForm)) $coloresForm = [];
    /* Cada fila lleva nombre + foto. Llega como texto (importación de Dropi, listas viejas)
       o como ['color' => …, 'foto' => …] (lo que guarda el formulario). */
    $filasColor = [];
    foreach ($coloresForm as $c) {
        $nombreColor = trim((string)(is_array($c) ? ($c['color'] ?? '') : $c));
        if ($nombreColor === '') continue;
        $filasColor[] = ['color' => $nombreColor, 'foto' => is_array($c) ? trim((string)($c['foto'] ?? '')) : ''];
    }
    if (empty($filasColor)) $filasColor = [['color' => '', 'foto' => '']];

    $UPLOADS_BASE = BASE_URL . '/public/uploads/productos/';
    $imgPreviewUrl = '';
    $tmp = trim((string)$imgActual);
    if ($tmp !== '') {
        if (preg_match('#^https?://#i', $tmp))          $imgPreviewUrl = $tmp;
        elseif ($tmp[0] === '/')                         $imgPreviewUrl = $tmp;
        elseif (stripos($tmp, 'uploads/') !== false || stripos($tmp, 'public/') !== false)
                                                         $imgPreviewUrl = BASE_URL . '/' . ltrim($tmp, '/');
        else                                             $imgPreviewUrl = $UPLOADS_BASE . $tmp;
    }

    $v = fn($key, $fallback = '') => htmlspecialchars($old[$key] ?? ($producto[$key] ?? $fallback));
?>

<div class="sidebar-overlay" aria-hidden="true"></div>

<div class="app-shell">

    <?php require __DIR__ . '/../partials/_sidebar.php'; ?>

    <main class="material-main material-main--simple">
        <?php
            $pageTitle    = 'Editar producto';
            $pageSubtitle = $producto ? 'Editando: ' . ($producto['nombre'] ?? '') : 'Edita la información del producto';
            $showRangeFilter = false;
            $showSearch      = false;
            $headerCtas = [[
                'href'  => BASE_URL . '/AdminProductos/index',
                'label' => '← Volver',
                'class' => 'btn-detail',
                'icon'  => 'fa-arrow-left',
            ]];
            require __DIR__ . '/../partials/_header.php';
        ?>

        <section class="material-content">

            <?php if (!$producto && empty($productoId)): ?>
                <div class="admin-alert-error">
                    <div class="admin-alert-title">
                        <i class="fas fa-triangle-exclamation"></i> Producto no encontrado
                    </div>
                    <p style="margin:0">Vuelve al listado e intenta de nuevo.</p>
                </div>
            <?php endif; ?>

            <?= alert_error($errores) ?>

            <div class="form-card wizard-card wizard-card--free">

                <!-- ── Indicador de pasos ── -->
                <div class="wizard-header">
                    <div class="wizard-track">
                        <div class="wizard-step is-active" data-step="0">
                            <div class="ws-dot"><i class="fas fa-tag"></i></div>
                            <span class="ws-label">Básico</span>
                        </div>
                        <div class="ws-line"></div>
                        <div class="wizard-step" data-step="1">
                            <div class="ws-dot"><i class="fas fa-dollar-sign"></i></div>
                            <span class="ws-label">Precios</span>
                        </div>
                        <div class="ws-line"></div>
                        <div class="wizard-step" data-step="2">
                            <div class="ws-dot"><i class="fas fa-percent"></i></div>
                            <span class="ws-label">Descuentos</span>
                        </div>
                        <div class="ws-line"></div>
                        <div class="wizard-step" data-step="3">
                            <div class="ws-dot"><i class="fas fa-image"></i></div>
                            <span class="ws-label">Extras</span>
                        </div>
                    </div>
                </div>

                <form action="<?= BASE_URL ?>/AdminProductos/actualizar"
                      method="POST"
                      id="wizardForm"
                      class="admin-form"
                      enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="id"                     value="<?= htmlspecialchars($productoId) ?>">
                    <input type="hidden" name="imagen_principal_actual" value="<?= htmlspecialchars($imgActual) ?>">

                    <!-- ══ PASO 1 — Básico ══ -->
                    <div class="wizard-panel is-active" data-panel="0">
                        <div class="wizard-panel__head">
                            <div class="wph-icon"><i class="fas fa-tag"></i></div>
                            <div class="wph-text"><h2>Información básica</h2><p>Nombre e ID del producto en la plataforma.</p></div>
                        </div>
                        <div class="form-grid">
                            <div class="form-group form-group--full">
                                <label for="nombre">Nombre del producto <span class="req">*</span></label>
                                <input type="text" id="nombre" name="nombre"
                                       value="<?= $v('nombre') ?>" required>
                            </div>
                            <div class="form-group form-group--full">
                                <label for="descripcion">Descripción del producto</label>
                                <textarea id="descripcion" name="descripcion" rows="4" maxlength="4000" class="form-textarea"
                                          placeholder="Qué es, de qué está hecho, medidas, qué incluye y qué problema le resuelve al cliente."><?= $v('descripcion') ?></textarea>
                                <small class="help">Con esto Claude escribe los textos de la landing. Pon solo datos ciertos.</small>
                            </div>
                            <div class="form-group form-group--full">
                                <label class="check-row">
                                    <input type="checkbox" name="activo" value="1"
                                           <?= ((int)$activoVal === 1) ? 'checked' : '' ?>>
                                    <span>Producto activo (visible en landings)</span>
                                </label>
                            </div>
                        </div>
                    </div>

                    <!-- ══ PASO 2 — Precios ══ -->
                    <div class="wizard-panel" data-panel="1">
                        <div class="wizard-panel__head">
                            <div class="wph-icon"><i class="fas fa-dollar-sign"></i></div>
                            <div class="wph-text"><h2>Precios</h2><p>Ajusta los precios de venta y el costo interno.</p></div>
                        </div>
                        <div class="form-grid">
                            <div class="form-group">
                                <label for="precio_regular">Precio regular (antes) <span class="req">*</span></label>
                                <input type="number" id="precio_regular" name="precio_regular"
                                       value="<?= $v('precio_regular') ?>" step="100" min="0" required>
                                <small class="help">Precio tachado en la landing. Debe ser ≥ precio de venta.</small>
                            </div>
                            <div class="form-group">
                                <label for="precio_venta">Precio de venta <span class="req">*</span></label>
                                <input type="number" id="precio_venta" name="precio_venta"
                                       value="<?= $v('precio_venta') ?>" step="100" min="0" required>
                                <small class="help">Precio real que paga el cliente.</small>
                            </div>
                            <div class="form-group">
                                <label for="precio_proveedor">Precio proveedor <span class="req">*</span></label>
                                <input type="number" id="precio_proveedor" name="precio_proveedor"
                                       value="<?= $v('precio_proveedor') ?>" step="100" min="0" required>
                                <small class="help">Costo base para calcular utilidad.</small>
                            </div>
                            <div class="form-group">
                                <label for="costo_envio">Costo de envío (interno)</label>
                                <input type="number" id="costo_envio" name="costo_envio"
                                       value="<?= $v('costo_envio', '0') ?>" step="100" min="0">
                                <small class="help">No visible al cliente. Descuenta de la utilidad.</small>
                                <?php $fleteSug = (new DropiOrden(false))->fletePromedio((int)($producto['id'] ?? 0)); ?>
                                <?php if ($fleteSug): ?>
                                <small class="help flete-sug">
                                    Tu flete real promedio<?= $fleteSug['de_producto'] ? ' de este producto' : '' ?>:
                                    <b>$<?= number_format($fleteSug['valor'], 0, ',', '.') ?></b>
                                    (de <?= (int)$fleteSug['pedidos'] ?> pedidos de Dropi, últimos 4 meses).
                                    <button type="button" class="flete-sug__btn" data-flete="<?= (int)$fleteSug['valor'] ?>">Usar este valor</button>
                                </small>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="wizard-kpi-bar" id="utilidadBar">
                            <div class="wkpi">
                                <span class="wkpi__label">Precio venta</span>
                                <strong class="wkpi__val" id="kpiVenta">—</strong>
                            </div>
                            <div class="wkpi">
                                <span class="wkpi__label">Costo total</span>
                                <strong class="wkpi__val" id="kpiCosto">—</strong>
                            </div>
                            <div class="wkpi wkpi--accent">
                                <span class="wkpi__label">Utilidad</span>
                                <strong class="wkpi__val" id="kpiUtilidad">—</strong>
                            </div>
                        </div>
                    </div>

                    <!-- ══ PASO 3 — Descuentos ══ -->
                    <div class="wizard-panel" data-panel="2">
                        <div class="wizard-panel__head">
                            <div class="wph-icon"><i class="fas fa-percent"></i></div>
                            <div class="wph-text"><h2>Estrategia de descuentos</h2><p>Configura los descuentos por cantidad.</p></div>
                        </div>
                        <div class="form-grid">
                            <div class="form-group form-group--full">
                                <input type="hidden" name="descuento_multicantidad_activo" value="0">
                                <label class="check-row">
                                    <input type="checkbox" name="descuento_multicantidad_activo" value="1"
                                           id="multiActivo"
                                           <?= ((int)($old['descuento_multicantidad_activo'] ?? ($producto['descuento_multicantidad_activo'] ?? 1)) === 1) ? 'checked' : '' ?>>
                                    <span>Activar descuentos por multicantidad</span>
                                </label>
                                <small class="help">Si lo desactivas, siempre se cobra precio normal.</small>
                            </div>
                            <div class="form-group" id="wrap2da">
                                <label for="descuento_2da">Descuento 2ª unidad (%)</label>
                                <input type="number" id="descuento_2da" name="descuento_2da"
                                       value="<?= $v('descuento_2da', '15') ?>" min="0" max="100" step="1">
                                <small class="help">Ej: 40 → 40% OFF en la segunda unidad.</small>
                            </div>
                            <div class="form-group" id="wrap3ra">
                                <label for="descuento_3ra">Descuento 3ª+ unidad (%)</label>
                                <input type="number" id="descuento_3ra" name="descuento_3ra"
                                       value="<?= $v('descuento_3ra', '20') ?>" min="0" max="100" step="1">
                                <small class="help">Ej: 50 → 50% OFF de la tercera en adelante.</small>
                            </div>
                        </div>
                    </div>

                    <!-- ══ PASO 4 — Extras ══ -->
                    <div class="wizard-panel" data-panel="3">
                        <div class="wizard-panel__head">
                            <div class="wph-icon"><i class="fas fa-image"></i></div>
                            <div class="wph-text"><h2>Imagen y colores</h2><p>Reemplaza la imagen principal o gestiona los colores disponibles.</p></div>
                        </div>
                        <div class="form-grid">

                            <!-- Imagen -->
                            <div class="form-group">
                                <label>Imagen principal</label>
                                <div class="img-drop-zone" id="imgDropZone">
                                    <input type="file" id="imagen_principal_file"
                                           name="imagen_principal_file"
                                           accept="image/*"
                                           class="img-drop-input">
                                    <!-- Placeholder (sin imagen actual ni nueva seleccionada) -->
                                    <div class="img-drop-placeholder" id="imgPlaceholder"
                                         style="<?= $imgPreviewUrl ? 'display:none' : '' ?>">
                                        <i class="fas fa-cloud-arrow-up"></i>
                                        <p>Arrastra la imagen aquí o <span>haz clic para seleccionar</span></p>
                                        <small>JPG · PNG · WEBP — buena resolución</small>
                                    </div>
                                    <!-- Preview (imagen actual o nueva) -->
                                    <div class="img-drop-preview" id="imgPreview"
                                         style="<?= $imgPreviewUrl ? 'display:flex' : 'display:none' ?>">
                                        <img id="imgPreviewImg"
                                             src="<?= htmlspecialchars($imgPreviewUrl) ?>"
                                             alt="Imagen actual">
                                        <button type="button" class="img-drop-remove" id="imgRemove" title="Quitar imagen">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </div>
                                </div>
                                <?php if ($imgPreviewUrl): ?>
                                    <small class="help">Imagen actual. Sube una nueva para reemplazarla.</small>
                                <?php endif; ?>
                            </div>

                            <!-- Colores -->
                            <div class="form-group">
                                <label>Colores disponibles (opcional)</label>
                                <div id="colorsWrap" class="colors-wrap">
                                    <?php foreach ($filasColor as $fc): $fotoColor = $fc['foto']; ?>
                                        <div class="color-row color-row--foto<?= $fotoColor !== '' ? ' tiene-foto' : '' ?>">
                                            <?php /* La casilla de foto va a la izquierda del nombre: una por color. La foto
                                                     que ya tenía viaja en color_foto_actual y una nueva en color_foto_file;
                                                     las tres listas (nombre, actual, archivo) van alineadas por fila. */ ?>
                                            <label class="color-foto-slot" title="Foto de este color">
                                                <input type="file" name="color_foto_file[]" accept="image/jpeg,image/png,image/webp" class="color-foto-input">
                                                <img class="color-foto-prev" alt=""<?= $fotoColor !== '' ? ' src="' . htmlspecialchars($fotoColor) . '"' : '' ?>>
                                                <span class="color-foto-vacio"><i class="fas fa-camera"></i></span>
                                            </label>
                                            <input type="hidden" name="color_foto_actual[]" value="<?= htmlspecialchars($fotoColor) ?>">
                                            <input type="text" name="colores[]"
                                                   placeholder="Ej: Negro"
                                                   value="<?= htmlspecialchars($fc['color']) ?>">
                                            <button type="button" class="btn-quitar-foto" aria-label="Quitar la foto de este color" title="Quitar foto">
                                                <i class="fas fa-xmark"></i>
                                            </button>
                                            <button type="button" class="btn-remove-color" aria-label="Quitar">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <button type="button" id="addColorBtn" class="btn-ghost btn-add-color">
                                    <i class="fas fa-plus"></i> Agregar color
                                </button>
                                <small class="help">Si los dejas vacíos, la landing no mostrará selector de color.</small>
                                <small class="help">La foto de cada color (opcional) es la que ve el cliente al elegirlo en el formulario de pedido; no toca la galería. JPG, PNG o WEBP de hasta 5 MB: si es muy pesada se reduce sola.</small>
                            </div>

                            <!-- Dropi -->
                            <div class="form-group form-group--full">
                                <label for="dropi_product_id">ID de producto en Dropi (opcional)</label>
                                <input type="number" id="dropi_product_id" name="dropi_product_id"
                                       value="<?= $v('dropi_product_id') ?>" min="1" placeholder="Ej: 48213">
                                <small class="help">
                                    Lo ves en app.dropi.co al abrir el producto. Vacío = este producto no se
                                    envía a Dropi al confirmar un pedido.
                                </small>
                            </div>

                            <?php if (!empty($coloresDropi)): ?>
                            <div class="form-group form-group--full">
                                <label>Variación de Dropi por color (solo si el producto es VARIABLE en Dropi)</label>
                                <div class="dropi-variations-wrap">
                                    <?php foreach ($coloresDropi as $cd): ?>
                                        <div class="color-row">
                                            <span class="dropi-variation-color"><?= htmlspecialchars($cd['color']) ?></span>
                                            <input type="number" min="1"
                                                   name="dropi_variation[<?= htmlspecialchars($cd['color']) ?>]"
                                                   value="<?= htmlspecialchars((string)($cd['dropi_variation_id'] ?? '')) ?>"
                                                   placeholder="variation_id">
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <small class="help">
                                    Si el producto es SIMPLE en Dropi (sin variantes), deja todos estos campos vacíos.
                                </small>
                            </div>
                            <?php endif; ?>

                        </div>
                    </div>

                    <!-- ── Navegación del wizard ── -->
                    <div class="wizard-nav">
                        <button type="button" id="wz-prev" class="btn-ghost" style="visibility:hidden">
                            <i class="fas fa-arrow-left"></i> Anterior
                        </button>
                        <span class="wizard-nav__label">Paso <strong id="wz-num">1</strong> de 4</span>
                        <div class="wizard-nav__right">
                            <button type="button" id="wz-next" class="btn-primary">
                                Siguiente <i class="fas fa-arrow-right"></i>
                            </button>
                            <button type="submit" id="wz-submit" class="btn-primary" style="display:none">
                                <i class="fas fa-save"></i> Guardar cambios
                            </button>
                        </div>
                    </div>

                </form>
            </div>

        </section>
    </main>

</div>

<script src="<?= asset_url('public/js/modal-a11y.js') ?>"></script>

<script src="<?= asset_url('public/js/form-labels.js') ?>"></script>

<script src="<?= asset_url('public/js/funciones.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {

    // ── Wizard ──────────────────────────────────────────
    const panels  = document.querySelectorAll('.wizard-panel');
    const steps   = document.querySelectorAll('.wizard-step');
    const lines   = document.querySelectorAll('.ws-line');
    const btnPrev = document.getElementById('wz-prev');
    const btnNext = document.getElementById('wz-next');
    const btnSub  = document.getElementById('wz-submit');
    const numLbl  = document.getElementById('wz-num');
    let current   = 0;

    function goTo(n) {
        panels[current].classList.remove('is-active');
        steps[current].classList.remove('is-active');
        if (n > current) steps[current].classList.add('is-done');
        else             steps[current].classList.remove('is-done');
        current = n;
        panels[current].classList.add('is-active');
        steps[current].classList.add('is-active');
        numLbl.textContent = current + 1;
        lines.forEach((l, i) => l.classList.toggle('is-done', i < current));
        btnPrev.style.visibility = current === 0 ? 'hidden' : 'visible';
        btnNext.style.display    = current === panels.length - 1 ? 'none' : '';
        btnSub.style.display     = current === panels.length - 1 ? ''     : 'none';
    }

    function validateCurrent() {
        const required = panels[current].querySelectorAll('[required]');
        let ok = true;
        required.forEach(el => {
            el.classList.remove('input-error');
            if (!el.value.trim()) { el.classList.add('input-error'); ok = false; }
        });
        return ok;
    }

    btnNext.addEventListener('click', () => { if (current < panels.length - 1) goTo(current + 1); });
    btnPrev.addEventListener('click', () => { if (current > 0) goTo(current - 1); });
    steps.forEach((s, i) => s.addEventListener('click', () => goTo(i)));

    // ── Preview utilidad ────────────────────────────────
    const fmtCOP = n => '$' + Math.round(n).toLocaleString('es-CO');
    function recalc() {
        const venta    = parseFloat(document.getElementById('precio_venta').value)     || 0;
        const prov     = parseFloat(document.getElementById('precio_proveedor').value) || 0;
        const envio    = parseFloat(document.getElementById('costo_envio').value)      || 0;
        const utilidad = venta - prov - envio;
        document.getElementById('kpiVenta').textContent    = fmtCOP(venta);
        document.getElementById('kpiCosto').textContent    = fmtCOP(prov + envio);
        document.getElementById('kpiUtilidad').textContent = fmtCOP(utilidad);
        document.getElementById('kpiUtilidad').style.color = utilidad >= 0 ? 'var(--green)' : 'var(--red)';
    }
    // «Usar este valor»: pone el flete promedio real en el costo de envío.
    document.querySelectorAll('.flete-sug__btn').forEach((b) => b.addEventListener('click', () => {
        const el = document.getElementById('costo_envio');
        if (!el) return;
        el.value = b.dataset.flete;
        el.dispatchEvent(new Event('input', { bubbles: true }));
    }));

    ['precio_venta','precio_proveedor','costo_envio'].forEach(id => {
        const el = document.getElementById(id);
        if (el) { el.addEventListener('input', recalc); }
    });
    recalc(); // calcular al cargar con valores existentes

    // ── Toggle descuentos ───────────────────────────────
    const chkMulti = document.getElementById('multiActivo');
    function toggleDesc() {
        const on = chkMulti.checked;
        ['wrap2da','wrap3ra'].forEach(id => {
            const w = document.getElementById(id);
            if (w) w.style.opacity = on ? '1' : '.4';
        });
    }
    if (chkMulti) { chkMulti.addEventListener('change', toggleDesc); toggleDesc(); }

    // ── Colores ─────────────────────────────────────────
    const colorsWrap = document.getElementById('colorsWrap');
    const FOTO_COLOR_MAX = 5 * 1024 * 1024;

    // Una fila de color = casilla de foto + nombre. Las listas colores[], color_foto_actual[]
    // y color_foto_file[] llegan al servidor en el mismo orden de fila.
    const filaColorHtml = () => `<div class="color-row color-row--foto">
            <label class="color-foto-slot" title="Foto de este color">
                <input type="file" name="color_foto_file[]" accept="image/jpeg,image/png,image/webp" class="color-foto-input">
                <img class="color-foto-prev" alt="">
                <span class="color-foto-vacio"><i class="fas fa-camera"></i></span>
            </label>
            <input type="hidden" name="color_foto_actual[]" value="">
            <input type="text" name="colores[]" placeholder="Ej: Azul">
            <button type="button" class="btn-quitar-foto" aria-label="Quitar la foto de este color" title="Quitar foto"><i class="fas fa-xmark"></i></button>
            <button type="button" class="btn-remove-color" aria-label="Quitar"><i class="fas fa-trash"></i></button>
        </div>`;

    const limpiarFotoDeFila = row => {
        if (!row) return;
        row.querySelector('.color-foto-input').value = '';
        row.querySelector('input[name="color_foto_actual[]"]').value = '';
        row.querySelector('.color-foto-prev').removeAttribute('src');
        row.classList.remove('tiene-foto');
    };

    document.getElementById('addColorBtn').addEventListener('click', () => {
        colorsWrap.insertAdjacentHTML('beforeend', filaColorHtml());
        colorsWrap.lastElementChild.querySelector('input[name="colores[]"]').focus();
    });

    // Vista previa al elegir la foto (y se rechaza lo que el servidor rechazaría igual)
    colorsWrap.addEventListener('change', e => {
        const input = e.target.closest('.color-foto-input');
        if (!input) return;
        const archivo = input.files && input.files[0];
        if (!archivo) return;
        if (!/^image\/(jpeg|png|webp)$/.test(archivo.type)) {
            alert('La foto debe ser JPG, PNG o WEBP.');
            input.value = '';
            return;
        }
        if (archivo.size > FOTO_COLOR_MAX) {
            alert('La foto pesa más de 5 MB. Comprímela o usa una más pequeña.');
            input.value = '';
            return;
        }
        const row = input.closest('.color-row');
        row.querySelector('.color-foto-prev').src = URL.createObjectURL(archivo);
        row.classList.add('tiene-foto');
    });

    colorsWrap.addEventListener('click', e => {
        const quitarFoto = e.target.closest('.btn-quitar-foto');
        if (quitarFoto) { limpiarFotoDeFila(quitarFoto.closest('.color-row')); return; }
        const btn = e.target.closest('.btn-remove-color');
        if (!btn) return;
        const rows = colorsWrap.querySelectorAll('.color-row');
        if (rows.length <= 1) {
            colorsWrap.querySelector('input[name="colores[]"]').value = '';
            limpiarFotoDeFila(rows[0]);
            return;
        }
        btn.closest('.color-row').remove();
    });

    // ── Imagen con preview ──────────────────────────────
    const zone        = document.getElementById('imgDropZone');
    const fileInput   = document.getElementById('imagen_principal_file');
    const placeholder = document.getElementById('imgPlaceholder');
    const preview     = document.getElementById('imgPreview');
    const previewImg  = document.getElementById('imgPreviewImg');
    const btnRemove   = document.getElementById('imgRemove');
    const hasExisting = previewImg.src && previewImg.src !== window.location.href;

    function showPreview(file) {
        if (!file || !file.type.startsWith('image/')) return;
        previewImg.src = URL.createObjectURL(file);
        placeholder.style.display = 'none';
        preview.style.display = 'flex';
        zone.classList.add('has-image');
    }
    function clearPreview() {
        previewImg.src = '';
        fileInput.value = '';
        placeholder.style.display = '';
        preview.style.display = 'none';
        zone.classList.remove('has-image');
    }

    zone.addEventListener('click', e => {
        if (!e.target.closest('.img-drop-remove')) fileInput.click();
    });
    fileInput.addEventListener('change', () => { if (fileInput.files[0]) showPreview(fileInput.files[0]); });
    btnRemove.addEventListener('click', e => { e.stopPropagation(); clearPreview(); });
    zone.addEventListener('dragover',  e => { e.preventDefault(); zone.classList.add('is-dragging'); });
    zone.addEventListener('dragleave', ()  => zone.classList.remove('is-dragging'));
    zone.addEventListener('drop', e => {
        e.preventDefault();
        zone.classList.remove('is-dragging');
        const file = e.dataTransfer.files[0];
        if (file) { fileInput.files = e.dataTransfer.files; showPreview(file); }
    });

    if (hasExisting) zone.classList.add('has-image');
});
</script>

</body>
</html>
