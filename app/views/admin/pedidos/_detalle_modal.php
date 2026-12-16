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

<div class="pedido-modal-wrap" data-pedido-id="<?= htmlspecialchars($pedido['id'] ?? '') ?>">

  <!-- HEADER -->
  <div class="modal-header">
    <div class="mh-top">
      <div class="mh-id">
        <h2 id="pedidoModalTitle">Pedido <span>#<?= htmlspecialchars($pedido['id'] ?? '') ?></span></h2>
        <span class="status-tag status-<?= htmlspecialchars($estadoSafe) ?> js-modal-status">
          <?= ucfirst(str_replace('_',' ', htmlspecialchars($estadoSafe))) ?>
        </span>
      </div>
      <?php if ($_fechaFmt): ?>
        <p class="mh-date"><?= htmlspecialchars($_fechaFmt) ?></p>
      <?php endif; ?>
    </div>
    <div class="mh-actions">
      <button type="button" class="mh-nav-btn js-prev-pedido"><i class="fas fa-chevron-left"></i> Anterior</button>
      <span class="js-pedido-pager mh-pager"></span>
      <button type="button" class="mh-nav-btn js-next-pedido">Siguiente <i class="fas fa-chevron-right"></i></button>
      <?php if ($telLimpio !== ''): ?>
      <!-- Celular: llamar de un toque (en el PC no se muestra) -->
      <a class="mh-tel-btn" href="tel:+<?= htmlspecialchars($telLimpio) ?>" aria-label="Llamar a <?= htmlspecialchars($nombreCompleto) ?>"><i class="fas fa-phone" aria-hidden="true"></i> Llamar</a>
      <button type="button" class="mh-wa-btn js-wa-open"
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
        <i class="fab fa-whatsapp"></i> WhatsApp
      </button>
      <?php endif; ?>
    </div>
  </div>

  <!-- BODY -->
  <div class="pedido-modal-scroll">

    <?php $riesgo = $riesgo ?? null; if ($riesgo): ?>
    <div class="admin-alert-error" role="alert" style="margin:var(--sp-4) var(--sp-5) 0;">
      <div class="admin-alert-title"><i class="fas fa-triangle-exclamation" aria-hidden="true"></i> Cliente con devolución anterior</div>
      <?= htmlspecialchars(DropiOrden::riesgoEtiqueta($riesgo)) ?>.
      Confírmalo por WhatsApp antes de despachar: si se devuelve, el flete de regreso lo pagas tú.
    </div>
    <?php endif; ?>

    <!-- ESTADO Y PRODUCTO -->
    <div class="modal-section">
      <p class="modal-section__head">Estado y producto</p>
      <div class="mii-grid">

        <!-- Cambiar estado — full width -->
        <div class="mii mii--full">
          <div class="mii__icon"><i class="fas fa-tag"></i></div>
          <div class="mii__body">
            <span class="mii__label">Cambiar estado</span>
            <form action="<?= BASE_URL ?>/AdminPedidos/cambiarEstado" method="POST"
                  class="status-form js-estado-form mif-form">
              <?= csrf_field() ?>
              <input type="hidden" name="id"   value="<?= htmlspecialchars($pedido['id'] ?? '') ?>">
              <input type="hidden" name="ajax" value="1">
              <select name="estado" class="form-select-sm">
                <?php foreach ($estadosPosibles as $est): ?>
                  <option value="<?= htmlspecialchars($est) ?>" <?= $estadoSafe===$est?'selected':'' ?>>
                    <?= ucfirst(str_replace('_',' ', htmlspecialchars($est))) ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <button type="submit" class="btn-save-status btn-save-status--sm" title="Guardar estado" aria-label="Guardar estado"><i class="fas fa-check" aria-hidden="true"></i><span class="btn-save-status__txt">Guardar estado</span></button>
            </form>
          </div>
        </div>

        <!-- Producto -->
        <div class="mii">
          <div class="mii__icon"><i class="fas fa-shopping-bag"></i></div>
          <div class="mii__body">
            <span class="mii__label">Producto</span>
            <span class="mii__value">
              <?= htmlspecialchars($pedido['producto_nombre'] ?? '-') ?>
              <?php /* En el celular cantidad y color van aquí, en la misma línea (ver .mii--solo-pc) */ ?>
              <span class="mii__extra">· <?= $cantidadTotal ?> <?= $cantidadTotal > 1 ? 'uds' : 'ud' ?><?= !empty($pedido['color']) ? ' · ' . htmlspecialchars($pedido['color']) : '' ?></span>
              <button class="mii__copy js-copy" data-copy="<?= htmlspecialchars($pedido['producto_nombre'] ?? '') ?>" title="Copiar"><i class="fas fa-copy"></i></button>
            </span>
          </div>
        </div>

        <!-- Cantidad -->
        <div class="mii mii--solo-pc">
          <div class="mii__icon"><i class="fas fa-layer-group"></i></div>
          <div class="mii__body">
            <span class="mii__label">Cantidad</span>
            <span class="mii__value"><?= $cantidadTotal ?> <?= $cantidadTotal > 1 ? 'uds' : 'ud' ?></span>
          </div>
        </div>

        <?php if (!empty($pedido['color'])): ?>
        <div class="mii mii--solo-pc">
          <div class="mii__icon"><i class="fas fa-palette"></i></div>
          <div class="mii__body">
            <span class="mii__label">Color</span>
            <span class="mii__value js-color-valor"><?= htmlspecialchars($pedido['color']) ?></span>
          </div>
        </div>
        <?php endif; ?>

        <?php
          // «Cambiar color»: misma cantidad, otros colores; solo sin orden en Dropi.
          $coloresProd = (new ProductoColor())->obtenerActivosPorProducto((int)($pedido['producto_id'] ?? 0));
          $coloresPed  = [];
          foreach ((new PedidoColor())->obtenerPorPedido((int)($pedido['id'] ?? 0)) as $_c) $coloresPed[$_c['color']] = (int)$_c['cantidad'];
        ?>
        <?php if (count($coloresProd) > 1 && empty($pedido['dropi_order_id'])): ?>
        <details class="mii-colores">
          <summary><i class="fas fa-palette" aria-hidden="true"></i> Cambiar color</summary>
          <form class="js-colores-form mii-colores__form" data-total="<?= (int)$cantidadTotal ?>">
            <input type="hidden" name="id" value="<?= (int)$pedido['id'] ?>">
            <?php foreach ($coloresProd as $_col): ?>
              <label class="mii-colores__fila">
                <span><?= htmlspecialchars($_col) ?></span>
                <input type="number" name="colores[<?= htmlspecialchars($_col) ?>]" min="0" max="<?= (int)$cantidadTotal ?>"
                       value="<?= (int)($coloresPed[$_col] ?? 0) ?>" class="form-input">
              </label>
            <?php endforeach; ?>
            <small class="mii-colores__ayuda">Las unidades deben sumar <?= (int)$cantidadTotal ?>. El precio no cambia.</small>
            <button type="submit" class="btn-primary btn-primary--sm">Guardar colores</button>
            <small class="mii-colores__msg" role="status"></small>
          </form>
        </details>
        <?php endif; ?>

      </div>
    </div>

    <!-- CLIENTE -->
    <div class="modal-section">
      <p class="modal-section__head">Cliente</p>
      <div class="mii-grid">

        <div class="mii">
          <div class="mii__icon"><i class="fas fa-user"></i></div>
          <div class="mii__body">
            <span class="mii__label">Nombre</span>
            <span class="mii__value">
              <?= htmlspecialchars($nombreCompleto) ?>
              <button class="mii__copy js-copy" data-copy="<?= htmlspecialchars($nombreCompleto) ?>" title="Copiar"><i class="fas fa-copy"></i></button>
            </span>
          </div>
        </div>

        <div class="mii">
          <div class="mii__icon"><i class="fas fa-phone"></i></div>
          <div class="mii__body phone-edit-wrap">
            <span class="mii__label">Teléfono</span>
            <span class="mii__value">
              <span class="phone-display"><?= htmlspecialchars($telRaw ?: '-') ?></span>
              <button class="mii__copy js-copy" data-copy="<?= htmlspecialchars($telRaw) ?>" title="Copiar"><i class="fas fa-copy"></i></button>
              <button type="button" class="btn-edit-field" title="Editar"><i class="fas fa-pencil-alt"></i></button>
            </span>
            <form class="phone-edit-form" style="display:none">
              <?= csrf_field() ?>
              <input type="hidden" name="id" value="<?= (int)($pedido['id']??0) ?>">
              <input type="tel" name="telefono" value="<?= htmlspecialchars($pedido['telefono']??'') ?>"
                     class="phone-edit-input" placeholder="3001234567">
              <button type="submit"  class="btn-save-inline">Guardar</button>
              <button type="button"  class="btn-cancel-inline">×</button>
            </form>
          </div>
        </div>

        <div class="mii">
          <div class="mii__icon"><i class="fas fa-map-marker-alt"></i></div>
          <div class="mii__body">
            <span class="mii__label">Municipio</span>
            <span class="mii__value">
              <?= htmlspecialchars($pedido['municipio'] ?? '-') ?>
              <?php if (!empty($pedido['municipio'])): ?>
              <button class="mii__copy js-copy" data-copy="<?= htmlspecialchars($ubicacionTexto) ?>" title="Copiar ciudad, depto"><i class="fas fa-copy"></i></button>
              <?php endif; ?>
            </span>
          </div>
        </div>

        <div class="mii">
          <div class="mii__icon"><i class="fas fa-map"></i></div>
          <div class="mii__body">
            <span class="mii__label">Departamento</span>
            <span class="mii__value"><?= htmlspecialchars($pedido['departamento'] ?? '-') ?></span>
          </div>
        </div>

      </div>
    </div>

    <!-- ENVÍO -->
    <?php if (!empty($pedido['tipo_entrega']) || !empty($pedido['direccion']) || !empty($pedido['nota_entrega'])): ?>
    <div class="modal-section">
      <p class="modal-section__head">Envío</p>
      <div class="mii-grid">

        <?php if (!empty($pedido['tipo_entrega'])): ?>
        <div class="mii">
          <div class="mii__icon"><i class="fas fa-truck"></i></div>
          <div class="mii__body">
            <span class="mii__label">Tipo entrega</span>
            <span class="mii__value"><?= ucfirst(htmlspecialchars($pedido['tipo_entrega'])) ?></span>
          </div>
        </div>
        <?php endif; ?>

        <?php if (!empty($pedido['direccion'])): ?>
        <div class="mii mii--full">
          <div class="mii__icon"><i class="fas fa-location-dot"></i></div>
          <div class="mii__body">
            <span class="mii__label">Dirección</span>
            <span class="mii__value">
              <?= htmlspecialchars($pedido['direccion']) ?>
              <button class="mii__copy js-copy" data-copy="<?= htmlspecialchars($pedido['direccion']) ?>" title="Copiar"><i class="fas fa-copy"></i></button>
            </span>
          </div>
        </div>
        <?php endif; ?>

        <?php if (!empty($pedido['nota_entrega'])): ?>
        <div class="mii mii--full">
          <div class="mii__icon"><i class="fas fa-note-sticky"></i></div>
          <div class="mii__body">
            <span class="mii__label">Nota mensajero</span>
            <span class="mii__value"><?= htmlspecialchars($pedido['nota_entrega']) ?></span>
          </div>
        </div>
        <?php endif; ?>

      </div>
    </div>
    <?php endif; ?>

    <!-- ENVÍO EN DROPI: transportadora y oficina elegidas a mano -->
    <?php
      $_prodDropi = (int)((new Producto())->obtenerPorId((int)($pedido['producto_id'] ?? 0))['dropi_product_id'] ?? 0);
      $_esOficina = ($pedido['tipo_entrega'] ?? '') === 'oficina';
      $_transElegida = trim((string)($pedido['dropi_transportadora'] ?? ''));
      $_ofiElegida = trim((string)($pedido['dropi_oficina'] ?? ''));
    ?>
    <?php if ($_prodDropi > 0 && empty($pedido['dropi_order_id'])): ?>
    <div class="modal-section">
      <p class="modal-section__head">Envío en Dropi</p>
      <form class="js-envio-dropi envio-dropi" data-id="<?= (int)$pedido['id'] ?>" data-oficina="<?= $_esOficina ? '1' : '0' ?>"
            data-cotizar="<?= in_array($estadoActual, ['nuevo', 'contactado', 'confirmado'], true) ? '1' : '0' ?>">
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
    </div>
    <?php elseif (!empty($pedido['dropi_order_id']) && ($_transElegida !== '' || $_ofiElegida !== '')): ?>
    <div class="modal-section">
      <p class="modal-section__head">Envío en Dropi</p>
      <p class="envio-dropi__resumen">
        <?= $_transElegida !== '' ? 'Va por ' . htmlspecialchars($_transElegida) : 'Transportadora automática' ?>
        <?= $_ofiElegida !== '' ? ' · oficina ' . htmlspecialchars($_ofiElegida) : '' ?>
      </p>
    </div>
    <?php endif; ?>

    <!-- FINANCIERO -->
    <div class="modal-finance-strip">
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

