<?php
$pedido = $pedido ?? null;
if (!$pedido) {
  echo "<div style='padding:2rem;color:var(--tx-muted);text-align:center;'>No se encontró el pedido.</div>";
  return;
}

$estadosPosibles = ['nuevo','contactado','confirmado','enviado','en_oficina','entregado','cancelado'];
$estadoActual    = $pedido['estado'] ?? 'nuevo';
$estadoSafe      = in_array($estadoActual, $estadosPosibles, true) ? $estadoActual : 'nuevo';

$cantidadTotal   = max(1, (int)($pedido['cantidad_total'] ?? 1));
$precioUnit      = (float)($pedido['precio_venta']     ?? 0);
$proveedorUnit   = (float)($pedido['precio_proveedor'] ?? 0);
$subtotal        = $precioUnit * $cantidadTotal;
$descuentoTotal  = max(0, (float)($pedido['descuento_total'] ?? 0));
$precioTotal     = (float)($pedido['precio_total'] ?? 0) ?: max(0, $subtotal - $descuentoTotal);
$costoEnvio      = max(0, (float)($pedido['costo_envio'] ?? $pedido['producto_costo_envio'] ?? 0));
$costoTotal      = ($proveedorUnit * $cantidadTotal) + $costoEnvio;
if (($pedido['canal'] ?? '') === 'club') $costoTotal = $precioTotal - (float)$pedido['utilidad_total'];   // ya viene con el costo de cada producto
$utilidadTotal   = is_finite($precioTotal - $costoTotal) ? $precioTotal - $costoTotal : 0.0;

$telRaw    = $pedido['telefono'] ?? '';
$telLimpio = preg_replace('/\D+/', '', $telRaw);
if ($telLimpio !== '') {
  if (strpos($telLimpio, '00') === 0) $telLimpio = substr($telLimpio, 2);
  if (strpos($telLimpio, '57') !== 0) {
    if (strlen($telLimpio) === 11 && $telLimpio[0] === '0') $telLimpio = substr($telLimpio, 1);
    $telLimpio = '57' . $telLimpio;
  }
}

$_meses   = ['ene','feb','mar','abr','may','jun','jul','ago','sep','oct','nov','dic'];
$_fechaTs = !empty($pedido['created_at']) ? strtotime($pedido['created_at']) : 0;
$_fechaFmt = '';
if ($_fechaTs) {
  $_dtM      = (new DateTime('@'.$_fechaTs))->setTimezone(new DateTimeZone('America/Bogota'));
  $_fechaFmt = $_dtM->format('j').' '.$_meses[(int)$_dtM->format('n')-1].'. '.$_dtM->format('Y').', '.$_dtM->format('g:i a');
}

$nombreCompleto   = trim(($pedido['nombre']??'').' '.($pedido['apellidos']??''));
$ubicacionTexto   = trim(($pedido['municipio']??'').', '.($pedido['departamento']??''), ', ');
?>

<?php
// Detalle del pedido (diseño «elegido», 2026-12-16): cabecera clara, WhatsApp y Llamar,
// el estado como pasos que se guardan al tocar, y cada dato del cliente con su botón de copiar.
$_pasos      = ['nuevo' => 'Nuevo', 'contactado' => 'Contactado', 'confirmado' => 'Confirmado',
                'enviado' => 'Enviado', 'en_oficina' => 'En oficina', 'entregado' => 'Entregado'];
$_idxEstado  = array_search($estadoSafe, array_keys($_pasos), true); // false si está cancelado
$_copiar = function (string $valor, string $que): string {
  if (trim($valor) === '') return '';
  return '<button type="button" class="pd-copiar js-copy" data-copy="' . htmlspecialchars($valor) . '" aria-label="Copiar ' . htmlspecialchars($que) . '" title="Copiar"><i class="fas fa-copy" aria-hidden="true"></i></button>';
};
$_entrega = [
  'oficina'   => 'Recoge en oficina',
  'domicilio' => 'A domicilio',
][$pedido['tipo_entrega'] ?? ''] ?? ucfirst((string)($pedido['tipo_entrega'] ?? ''));
?>
<div class="pedido-modal-wrap pd" data-pedido-id="<?= htmlspecialchars($pedido['id'] ?? '') ?>">

  <!-- CABECERA -->
  <div class="pd-head">
    <p class="pd-meta">#<?= htmlspecialchars($pedido['id'] ?? '') ?><?= $_fechaFmt ? ' · ' . htmlspecialchars($_fechaFmt) : '' ?></p>
    <h2 id="pedidoModalTitle" class="pd-nombre"><?= htmlspecialchars($nombreCompleto ?: 'Pedido #' . ($pedido['id'] ?? '')) ?></h2>
    <?php $_telCli = ConsultaPedidos::normalizarTelefono((string)$telRaw); if ($_telCli !== null): ?>
    <a class="pd-vercliente" href="<?= BASE_URL ?>/AdminClientes/telefono/<?= $_telCli ?>"><i class="fas fa-address-book" aria-hidden="true"></i> Ver cliente</a>
    <?php endif; ?>
    <div class="pd-resumen">
      <span class="status-tag status-<?= htmlspecialchars($estadoSafe) ?> js-modal-status"><?= ucfirst(str_replace('_',' ', htmlspecialchars($estadoSafe))) ?></span>
      <?= pedido_club_html($pedido) ?>
      <strong class="pd-total">$<?= number_format($precioTotal,0,',','.') ?></strong>
    </div>
    <div class="pd-nav">
      <button type="button" class="mh-nav-btn js-prev-pedido"><i class="fas fa-chevron-left" aria-hidden="true"></i> Anterior</button>
      <span class="js-pedido-pager mh-pager"></span>
      <button type="button" class="mh-nav-btn js-next-pedido">Siguiente <i class="fas fa-chevron-right" aria-hidden="true"></i></button>
    </div>
  </div>

  <?php if ($telLimpio !== ''): ?>
  <div class="pd-acciones">
    <button type="button" class="pd-accion pd-accion--wa js-wa-open"
            data-telefono="<?= htmlspecialchars($telRaw) ?>"
            data-nombre="<?= htmlspecialchars($pedido['nombre'] ?? '') ?>"
            data-apellidos="<?= htmlspecialchars($pedido['apellidos'] ?? '') ?>"
            data-producto="<?= htmlspecialchars($pedido['producto_nombre'] ?? '') ?>"
            data-cantidad="<?= htmlspecialchars((string)$cantidadTotal) ?>"
            data-precio="<?= htmlspecialchars('$'.number_format($precioTotal,0,',','.')) ?>"
            data-municipio="<?= htmlspecialchars($pedido['municipio'] ?? '') ?>"
            data-departamento="<?= htmlspecialchars($pedido['departamento'] ?? '') ?>"
            data-estado="<?= htmlspecialchars($estadoSafe) ?>"
            data-tipo-entrega="<?= htmlspecialchars($pedido['tipo_entrega'] ?? '') ?>"
            data-riesgo="<?= !empty($riesgo) ? htmlspecialchars(DropiOrden::riesgoEtiqueta($riesgo)) : '' ?>">
      <i class="fab fa-whatsapp" aria-hidden="true"></i> WhatsApp
    </button>
    <a class="pd-accion pd-accion--tel" href="tel:+<?= htmlspecialchars($telLimpio) ?>" aria-label="Llamar a <?= htmlspecialchars($nombreCompleto) ?>"><i class="fas fa-phone" aria-hidden="true"></i> Llamar</a>
  </div>
  <?php endif; ?>

  <!-- CUERPO -->
  <div class="pedido-modal-scroll pd-cuerpo">

    <?php $riesgo = $riesgo ?? null; if ($riesgo): ?>
    <div class="admin-alert-error" role="alert">
      <div class="admin-alert-title"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> Cliente con devolución anterior</div>
      <?= htmlspecialchars(DropiOrden::riesgoEtiqueta($riesgo)) ?>.
      Confírmalo por WhatsApp antes de despachar: si se devuelve, el flete de regreso lo pagas tú.
    </div>
    <?php endif; ?>

    <?php $_porSalir = empty($pedido['dropi_order_id']) && in_array($estadoActual, ['nuevo', 'contactado', 'confirmado'], true); ?>
    <?php if ($_porSalir && $telLimpio !== ''): ?>
    <!-- ¿POSITIVO O NEGATIVO?: lo llena funciones.js con el historial del teléfono en Dropi -->
    <div class="pd-card pd-cliente js-cliente-dropi" data-id="<?= (int)$pedido['id'] ?>" data-nivel="cargando" role="status">
      <span class="pd-cliente__icono" aria-hidden="true"><i class="fas fa-user js-cliente-icono"></i></span>
      <div class="pd-cliente__txt">
        <strong class="pd-cliente__titulo js-cliente-nivel">Revisando al cliente…</strong>
        <span class="pd-cliente__nota js-cliente-texto">Consultando su historial en Dropi</span>
      </div>
      <div class="pd-cliente__datos js-cliente-datos">
        <div class="pd-cliente__barra" aria-hidden="true"><span class="js-cliente-barra-si"></span><span class="js-cliente-barra-no"></span></div>
        <span class="pd-cliente__dato"><i class="fas fa-check" aria-hidden="true"></i> Recibe <strong class="js-cliente-recibe">–</strong></span>
        <span class="pd-cliente__dato pd-cliente__dato--no"><i class="fas fa-rotate-left" aria-hidden="true"></i> Devuelve <strong class="js-cliente-devuelve">–</strong></span>
      </div>
    </div>
    <?php endif; ?>

    <!-- PRODUCTO (en los del club va de primero: suelen ser varios) -->
    <?php
      $_esClub = ($pedido['canal'] ?? '') === 'club';
      $_varios = $pedido['productos_n'] > 1;
      ob_start();
    ?>
    <section class="pd-sec" aria-labelledby="pdProd<?= (int)$pedido['id'] ?>">
      <h3 class="pd-sec__titulo" id="pdProd<?= (int)$pedido['id'] ?>"><?= $_varios ? 'Productos' : 'Producto' ?></h3>
      <div class="pd-card">
        <?php if ($_varios): foreach ((new Pedido())->items((int)$pedido['id']) as $_it): ?>
        <div class="pd-prod">
          <?php if ($_it['foto'] !== ''): ?>
            <img class="pd-prod__foto" src="<?= htmlspecialchars($_it['foto']) ?>" alt="" loading="lazy">
          <?php else: ?>
            <span class="pd-prod__foto pd-prod__foto--vacia" aria-hidden="true"><i class="fas fa-image"></i></span>
          <?php endif; ?>
          <div class="pd-prod__txt">
            <span class="pd-fila__vl"><?= htmlspecialchars($_it['nombre']) ?></span>
            <span class="pd-fila__lb">$<?= number_format((float)$_it['precio'],0,',','.') ?><?= $_it['color'] !== '' ? ' · ' . htmlspecialchars($_it['color']) : '' ?></span>
          </div>
          <span class="pd-prod__cant pd-prod__cant--n" aria-label="<?= (int)$_it['cantidad'] ?> <?= $_it['cantidad'] > 1 ? 'unidades' : 'unidad' ?>"><strong><?= (int)$_it['cantidad'] ?></strong></span>
        </div>
        <?php endforeach; else: ?>
        <?php
          // Foto del producto (la principal), resuelta igual que en el listado de Productos
          $_fotoRaw = trim((string)(((new Producto())->obtenerPorId((int)($pedido['producto_id'] ?? 0)) ?: [])['imagen_principal'] ?? ''));
          $_foto = '';
          if ($_fotoRaw !== '') {
            if (preg_match('#^https?://#i', $_fotoRaw) || $_fotoRaw[0] === '/') $_foto = $_fotoRaw;
            elseif (stripos($_fotoRaw, 'uploads/') !== false || stripos($_fotoRaw, 'public/') !== false) $_foto = BASE_URL . '/' . ltrim($_fotoRaw, '/');
            else $_foto = BASE_URL . '/public/uploads/productos/' . $_fotoRaw;
          }
        ?>
        <div class="pd-prod">
          <?php if ($_foto !== ''): ?>
            <img class="pd-prod__foto" src="<?= htmlspecialchars($_foto) ?>" alt="" loading="lazy"
                 onerror="this.outerHTML='&lt;span class=&quot;pd-prod__foto pd-prod__foto--vacia&quot;&gt;&lt;i class=&quot;fas fa-image&quot;&gt;&lt;/i&gt;&lt;/span&gt;'">
          <?php else: ?>
            <span class="pd-prod__foto pd-prod__foto--vacia" aria-hidden="true"><i class="fas fa-image"></i></span>
          <?php endif; ?>
          <div class="pd-prod__txt">
            <span class="pd-fila__vl"><?= htmlspecialchars($pedido['producto_nombre'] ?? 'Producto') ?></span>
            <?php if (!empty($pedido['color'])): ?><span class="pd-fila__lb">Color: <span class="js-color-valor"><?= htmlspecialchars($pedido['color']) ?></span></span><?php endif; ?>
          </div>
          <span class="pd-prod__cant" aria-label="<?= $cantidadTotal ?> <?= $cantidadTotal > 1 ? 'unidades' : 'unidad' ?>"><strong><?= $cantidadTotal ?></strong><?= $cantidadTotal > 1 ? 'unidades' : 'unidad' ?></span>
        </div>
        <?php
          // «Cambiar color»: misma cantidad, otros colores; solo sin orden en Dropi.
          $coloresProd = (new ProductoColor())->obtenerActivosPorProducto((int)($pedido['producto_id'] ?? 0));
          $coloresPed  = [];
          foreach ((new PedidoColor())->obtenerPorPedido((int)($pedido['id'] ?? 0)) as $_c) $coloresPed[$_c['color']] = (int)$_c['cantidad'];
        ?>
        <?php if (count($coloresProd) > 1 && empty($pedido['dropi_order_id'])): ?>
        <details class="pd-colores">
          <summary class="pd-colores__resumen">
            <i class="fas fa-palette pd-colores__icono" aria-hidden="true"></i>
            <span class="pd-colores__titulo">Cambiar color</span>
            <i class="fas fa-chevron-down pd-dropi__chev" aria-hidden="true"></i>
          </summary>
          <form class="js-colores-form pd-colores__form" data-total="<?= (int)$cantidadTotal ?>">
            <input type="hidden" name="id" value="<?= (int)$pedido['id'] ?>">
            <?php if ((int)$cantidadTotal === 1): // Una unidad: se toca el color y ya ?>
            <div class="pd-colores__opciones" role="radiogroup" aria-label="Color del pedido">
              <?php foreach ($coloresProd as $_col): ?>
              <label class="pd-color">
                <input type="radio" name="color_unico" value="<?= htmlspecialchars($_col) ?>"<?= !empty($coloresPed[$_col]) ? ' checked' : '' ?>>
                <span><i class="fas fa-check" aria-hidden="true"></i><?= htmlspecialchars($_col) ?></span>
              </label>
              <?php endforeach; ?>
            </div>
            <?php else: // Varias: se reparten las unidades ?>
            <div class="pd-colores__lista">
              <?php foreach ($coloresProd as $_col): $_colSafe = htmlspecialchars($_col); ?>
              <div class="pd-colores__fila">
                <span class="pd-colores__nombre"><?= $_colSafe ?></span>
                <span class="pd-cant">
                  <button type="button" class="js-color-paso" data-paso="-1" aria-label="Quitar una de <?= $_colSafe ?>"><i class="fas fa-minus" aria-hidden="true"></i></button>
                  <input type="number" inputmode="numeric" name="colores[<?= $_colSafe ?>]" min="0" max="<?= (int)$cantidadTotal ?>"
                         value="<?= (int)($coloresPed[$_col] ?? 0) ?>" aria-label="Unidades de <?= $_colSafe ?>">
                  <button type="button" class="js-color-paso" data-paso="1" aria-label="Agregar una de <?= $_colSafe ?>"><i class="fas fa-plus" aria-hidden="true"></i></button>
                </span>
              </div>
              <?php endforeach; ?>
            </div>
            <?php endif; ?>
            <div class="pd-colores__pie">
              <small class="pd-colores__msg js-colores-msg" role="status">El precio no cambia.</small>
              <button type="submit" class="btn-primary pd-colores__guardar">Guardar color</button>
            </div>
          </form>
        </details>
        <?php endif; ?>
        <?php endif; ?>
        <?php if ($_esClub && $descuentoTotal > 0): ?>
        <div class="pd-fila">
          <div class="pd-fila__txt pd-fila__txt--linea"><span class="pd-fila__lb">Subtotal</span><span class="pd-fila__vl">$<?= number_format($precioTotal + $descuentoTotal,0,',','.') ?></span></div>
        </div>
        <div class="pd-fila">
          <div class="pd-fila__txt pd-fila__txt--linea"><span class="pd-fila__lb">Regalo del club</span><span class="pd-fila__vl">−$<?= number_format($descuentoTotal,0,',','.') ?></span></div>
        </div>
        <?php endif; ?>
        <div class="pd-fila">
          <div class="pd-fila__txt pd-fila__txt--linea"><span class="pd-fila__lb">Total cobrado</span><span class="pd-fila__vl">$<?= number_format($precioTotal,0,',','.') ?></span></div>
        </div>
      </div>
    </section>
    <?php $_seccionProductos = ob_get_clean(); if ($_esClub) echo $_seccionProductos; ?>

    <!-- ESTADO: pasos que se guardan al tocar -->
    <section class="pd-sec" aria-labelledby="pdEstado<?= (int)$pedido['id'] ?>">
      <h3 class="pd-sec__titulo" id="pdEstado<?= (int)$pedido['id'] ?>">¿En qué va? · se guarda al tocar</h3>
      <div class="pd-card pd-card--pasos">
        <ol class="pd-pasos">
          <?php $i = 0; foreach ($_pasos as $val => $txt):
            $clase = ($_idxEstado === false) ? '' : ($i < $_idxEstado ? ' is-hecho' : ($i === $_idxEstado ? ' is-actual' : '')); ?>
          <li class="pd-paso<?= $clase ?>">
            <button type="button" class="pd-paso__btn js-pd-paso" data-estado="<?= $val ?>" aria-pressed="<?= $i === $_idxEstado ? 'true' : 'false' ?>">
              <span class="pd-paso__punto" aria-hidden="true"></span><?= $txt ?>
            </button>
          </li>
          <?php $i++; endforeach; ?>
        </ol>
        <button type="button" class="pd-cancelar js-pd-paso<?= $estadoSafe === 'cancelado' ? ' is-actual' : '' ?>" data-estado="cancelado" aria-pressed="<?= $estadoSafe === 'cancelado' ? 'true' : 'false' ?>">
          <?= $estadoSafe === 'cancelado' ? 'Pedido cancelado · toca un paso para reactivarlo' : 'Cancelar pedido' ?>
        </button>
        <?= pedido_devuelto_html($pedido) ?>

        <!-- El formulario de siempre: los pasos lo llenan y lo envían -->
        <form action="<?= BASE_URL ?>/AdminPedidos/cambiarEstado" method="POST" class="status-form js-estado-form pd-form-estado" hidden>
          <?= csrf_field() ?>
          <input type="hidden" name="id"   value="<?= htmlspecialchars($pedido['id'] ?? '') ?>">
          <input type="hidden" name="ajax" value="1">
          <select name="estado" class="pd-select-estado" aria-label="Estado del pedido">
            <?php foreach ($estadosPosibles as $est): ?>
              <option value="<?= htmlspecialchars($est) ?>" <?= $estadoSafe===$est?'selected':'' ?>><?= ucfirst(str_replace('_',' ', htmlspecialchars($est))) ?></option>
            <?php endforeach; ?>
          </select>
          <button type="submit">Guardar estado</button>
        </form>
      </div>
    </section>

    <!-- CLIENTE Y ENTREGA: cada dato se copia aparte -->
    <section class="pd-sec" aria-labelledby="pdCliente<?= (int)$pedido['id'] ?>">
      <h3 class="pd-sec__titulo" id="pdCliente<?= (int)$pedido['id'] ?>">Cliente</h3>
      <div class="pd-card">
        <div class="pd-fila">
          <div class="pd-fila__txt"><span class="pd-fila__lb">Nombre</span><span class="pd-fila__vl"><?= htmlspecialchars($pedido['nombre'] ?? '-') ?></span></div>
          <?= $_copiar((string)($pedido['nombre'] ?? ''), 'nombre') ?>
        </div>
        <?php if (trim((string)($pedido['apellidos'] ?? '')) !== ''): ?>
        <div class="pd-fila">
          <div class="pd-fila__txt"><span class="pd-fila__lb">Apellido</span><span class="pd-fila__vl"><?= htmlspecialchars($pedido['apellidos']) ?></span></div>
          <?= $_copiar((string)$pedido['apellidos'], 'apellido') ?>
        </div>
        <?php endif; ?>
        <div class="pd-fila phone-edit-wrap">
          <div class="pd-fila__txt">
            <span class="pd-fila__lb">Teléfono</span>
            <span class="pd-fila__vl phone-display"><?= htmlspecialchars($telRaw ?: '-') ?></span>
            <form class="phone-edit-form" style="display:none">
              <?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= (int)($pedido['id']??0) ?>">
              <input type="tel" name="telefono" value="<?= htmlspecialchars($pedido['telefono']??'') ?>" class="phone-edit-input" placeholder="3001234567" aria-label="Teléfono nuevo">
              <button type="submit" class="btn-save-inline">Guardar</button>
              <button type="button" class="btn-cancel-inline" aria-label="Cancelar">×</button>
            </form>
          </div>
          <button type="button" class="pd-copiar btn-edit-field" aria-label="Editar teléfono" title="Editar"><i class="fas fa-pencil-alt" aria-hidden="true"></i></button>
          <?= $_copiar((string)$telRaw, 'teléfono') ?>
        </div>
        <div class="pd-fila">
          <div class="pd-fila__txt"><span class="pd-fila__lb">Municipio</span><span class="pd-fila__vl"><?= htmlspecialchars($pedido['municipio'] ?? '-') ?></span></div>
        </div>
        <div class="pd-fila">
          <div class="pd-fila__txt"><span class="pd-fila__lb">Departamento</span><span class="pd-fila__vl"><?= htmlspecialchars($pedido['departamento'] ?? '-') ?></span></div>
        </div>
        <?php if ($_entrega !== ''): ?>
        <div class="pd-fila">
          <div class="pd-fila__txt"><span class="pd-fila__lb">Entrega</span><span class="pd-fila__vl"><?= htmlspecialchars($_entrega) ?></span></div>
        </div>
        <?php endif; ?>
        <?php if (!empty($pedido['direccion'])): ?>
        <div class="pd-fila">
          <div class="pd-fila__txt"><span class="pd-fila__lb">Dirección</span><span class="pd-fila__vl"><?= htmlspecialchars($pedido['direccion']) ?></span></div>
          <?= $_copiar((string)$pedido['direccion'], 'dirección') ?>
        </div>
        <?php endif; ?>
        <?php if (!empty($pedido['nota_entrega'])): ?>
        <div class="pd-fila">
          <div class="pd-fila__txt"><span class="pd-fila__lb">Nota para el mensajero</span><span class="pd-fila__vl"><?= htmlspecialchars($pedido['nota_entrega']) ?></span></div>
          <?= $_copiar((string)$pedido['nota_entrega'], 'nota para el mensajero') ?>
        </div>
        <?php endif; ?>
      </div>
    </section>

    <?php if (!$_esClub) echo $_seccionProductos; ?>


    <!-- ENVÍO EN DROPI: transportadora y oficina elegidas a mano -->
    <?php
      $_prodDropi = (int)((new Producto())->obtenerPorId((int)($pedido['producto_id'] ?? 0))['dropi_product_id'] ?? 0);
      $_esOficina = ($pedido['tipo_entrega'] ?? '') === 'oficina';
      $_transElegida = trim((string)($pedido['dropi_transportadora'] ?? ''));
      $_ofiElegida = trim((string)($pedido['dropi_oficina'] ?? ''));
    ?>
    <?php if ($_prodDropi > 0 && empty($pedido['dropi_order_id'])):
      // Plegado; se abre solo si falta escoger la oficina y el pedido aún no sale.
      $_abrirDropi = $_esOficina && $_ofiElegida === '' && in_array($estadoActual, ['nuevo', 'contactado', 'confirmado'], true); ?>
    <details class="pd-card pd-dropi"<?= $_abrirDropi ? ' open' : '' ?>>
      <summary class="pd-dropi__resumen">
        <span class="pd-dropi__titulo">Envío en Dropi</span>
        <span class="pd-dropi__precio js-env-precio" role="status"><?= $_transElegida !== '' ? htmlspecialchars($_transElegida) : 'Automática' ?></span>
        <i class="fas fa-chevron-down pd-dropi__chev" aria-hidden="true"></i>
      </summary>
      <form class="js-envio-dropi envio-dropi" data-id="<?= (int)$pedido['id'] ?>" data-oficina="<?= $_esOficina ? '1' : '0' ?>"
            data-cotizar="<?= $_porSalir ? '1' : '0' ?>">
        <div class="envio-dropi__fila">
          <label class="envio-dropi__label" for="envTrans<?= (int)$pedido['id'] ?>">Transportadora</label>
          <div class="envio-dropi__control">
            <select id="envTrans<?= (int)$pedido['id'] ?>" name="transportadora_id" class="form-input js-env-trans" data-actual="<?= (int)($pedido['dropi_transportadora_id'] ?? 0) ?>">
              <option value="0"><?= $_esOficina ? 'Automática (Interrapidísimo, por ser a oficina)' : 'Automática (la escoge Dropi)' ?></option>
              <?php if ($_transElegida !== ''): ?>
                <option value="<?= (int)$pedido['dropi_transportadora_id'] ?>" selected><?= htmlspecialchars($_transElegida) ?></option>
              <?php endif; ?>
            </select>
            <button type="button" class="btn-primary btn-primary--sm btn-primary--soft js-env-cotizar"><i class="fas fa-calculator" aria-hidden="true"></i> Cotizar precios</button>
          </div>
          <div class="envio-dropi__cotizacion js-env-cotizacion" hidden></div>
        </div>
        <?php if ($_esOficina): ?>
        <div class="envio-dropi__fila">
          <label class="envio-dropi__label" for="envOfi<?= (int)$pedido['id'] ?>">Oficina en <?= htmlspecialchars((string)($pedido['municipio'] ?? '')) ?></label>
          <input id="envOfi<?= (int)$pedido['id'] ?>" type="text" name="oficina" class="form-input js-env-oficina" maxlength="150"
                 value="<?= htmlspecialchars($_ofiElegida) ?>" placeholder="Pega la oficina tal como sale en Dropi" list="envOfiLista<?= (int)$pedido['id'] ?>" autocomplete="off">
          <datalist id="envOfiLista<?= (int)$pedido['id'] ?>" class="js-env-oficinas-lista"></datalist>
          <div class="envio-dropi__chips js-env-chips"></div>
          <small class="envio-dropi__ayuda">Cópiala de la lista de Dropi (orden manual → dirección «RECLAMA EN OFICINA»), p. ej. <code>PTO/BARRANQUILLA/ATLA/COL/CL 110 25 07 R O</code>. Se recuerda para este municipio: si tiene 2 o más, los pedidos a oficina de aquí esperan a que elijas cuál antes de ir a Dropi.</small>
        </div>
        <?php endif; ?>
        <div class="envio-dropi__acciones">
          <button type="submit" class="btn-primary btn-primary--sm">Guardar envío</button>
          <small class="envio-dropi__msg js-env-msg" role="status"></small>
        </div>
        <div class="js-env-enviar" data-dropi-badge></div>
      </form>
    </details>
    <?php elseif ($_porSalir): ?>
    <div class="pd-card pd-dropi pd-dropi--fijo">
      <p class="pd-dropi__titulo">Envío en Dropi</p>
      <p class="envio-dropi__resumen">Este producto no está unido a uno de Dropi: por eso no se puede cotizar el envío.</p>
    </div>
    <?php elseif (!empty($pedido['dropi_order_id'])):
      $_ordenCancelada = ($pedido['dropi_estado'] ?? '') === 'cancelado';
      // Mientras no haya salido, la orden se puede cancelar en Dropi y volver a hacer desde aquí.
      $_seRehace = $_ordenCancelada || (in_array($estadoActual, ['nuevo', 'contactado', 'confirmado', 'cancelado'], true) && ($pedido['dropi_estado'] ?? '') !== 'devolucion'); ?>
    <div class="pd-card pd-dropi pd-dropi--fijo">
      <p class="pd-dropi__titulo">Orden Dropi #<?= (int)$pedido['dropi_order_id'] ?><?= $_ordenCancelada ? ' · cancelada' : '' ?></p>
      <?php if ($_transElegida !== '' || $_ofiElegida !== ''): ?>
      <p class="envio-dropi__resumen">
        <?= $_transElegida !== '' ? 'Va por ' . htmlspecialchars($_transElegida) : 'Transportadora automática' ?>
        <?= $_ofiElegida !== '' ? ' · oficina ' . htmlspecialchars($_ofiElegida) : '' ?>
      </p>
      <?php endif; ?>
      <?php if ($_seRehace): ?>
      <p class="envio-dropi__ayuda"><?= $_ordenCancelada
        ? 'Vuelve a hacerlo: podrás corregir lo que haga falta, y al tocar «Confirmado» se crea una orden nueva.'
        : '¿Algo quedó mal? Cancela primero la orden en Dropi y luego toca el botón: podrás corregir el pedido y confirmarlo otra vez.' ?></p>
      <?= dropi_rehacer_boton((int)$pedido['id'], $_ordenCancelada ? 'Volver a hacer el pedido' : 'Ya la cancelé en Dropi') ?>
      <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- FINANCIERO -->
    <div class="modal-finance-strip pd-solo-pc">
      <div class="modal-finance-kpi">
        <span class="modal-finance-kpi__label">Total cobrado</span>
        <strong class="modal-finance-kpi__value">$<?= number_format($precioTotal,0,',','.') ?></strong>
      </div>
      <div class="modal-finance-divider"></div>
      <div class="modal-finance-kpi">
        <span class="modal-finance-kpi__label">Utilidad</span>
        <strong class="modal-finance-kpi__value modal-finance-kpi__value--profit">
          $<?= number_format($utilidadTotal,0,',','.') ?>
        </strong>
      </div>
      <?php if ($costoEnvio > 0): ?>
      <div class="modal-finance-divider"></div>
      <div class="modal-finance-kpi">
        <span class="modal-finance-kpi__label">Costo envío</span>
        <strong class="modal-finance-kpi__value modal-finance-kpi__value--muted">
          $<?= number_format($costoEnvio,0,',','.') ?>
        </strong>
      </div>
      <?php endif; ?>
    </div>

  </div>
</div>

