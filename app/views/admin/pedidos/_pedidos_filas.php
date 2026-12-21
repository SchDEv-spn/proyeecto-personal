<?php
/**
 * Las filas de la tabla "Pedidos Recientes". La página las incluye y, al cambiar de rango sin recargar,
 * el controlador las devuelve dentro de un JSON. Variables: $pedidos y $riesgos.
 */
$estadosPosibles = ['nuevo', 'contactado', 'confirmado', 'enviado', 'en_oficina', 'entregado', 'cancelado'];
$_meses    = ['ene','feb','mar','abr','may','jun','jul','ago','sep','oct','nov','dic'];
$_tzBogota = new DateTimeZone('America/Bogota');
?>
<?php foreach ($pedidos as $p): ?>
<?php
    $telRaw    = $p['telefono'] ?? '';
    $telLimpio = preg_replace('/\D+/', '', $telRaw);
    if ($telLimpio !== '') {
        if (strpos($telLimpio, '00') === 0) $telLimpio = substr($telLimpio, 2);
        if (strpos($telLimpio, '57') !== 0) {
            if (strlen($telLimpio) === 11 && $telLimpio[0] === '0') $telLimpio = substr($telLimpio, 1);
            $telLimpio = '57' . $telLimpio;
        }
    }
    $estadoActual  = $p['estado'] ?? 'nuevo';
    $cantidadTotal = max(1, (int)($p['cantidad_total'] ?? 1));
    $precioUnit    = (float)($p['precio_venta'] ?? 0);
    $precioProvUnit= (float)($p['precio_proveedor'] ?? 0);
    $precioTotal   = isset($p['precio_total']) ? (float)$p['precio_total'] : ($precioUnit * $cantidadTotal);
    $costoEnvio    = (float)($p['costo_envio'] ?? $p['producto_costo_envio'] ?? 0);
    $costoTotal    = ($precioProvUnit * $cantidadTotal) + $costoEnvio;
    $utilidadTotal = is_finite($precioTotal - $costoTotal) ? $precioTotal - $costoTotal : 0.0;
    $tsCreado      = !empty($p['created_at']) ? strtotime($p['created_at']) : 0;
    $createdFmt    = '';
    if ($tsCreado) {
        $_dtC = (new DateTime('@' . $tsCreado))->setTimezone($_tzBogota);
        $createdFmt = $_dtC->format('j') . ' ' . $_meses[(int)$_dtC->format('n') - 1] . ' ' . $_dtC->format('Y');
    }
    $nombreCompleto = trim(($p['nombre'] ?? '') . ' ' . ($p['apellidos'] ?? ''));
    $partes    = preg_split('/\s+/u', $nombreCompleto, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $iniciales = '';
    foreach (array_slice($partes, 0, 2) as $parte) $iniciales .= mb_strtoupper(mb_substr($parte, 0, 1, 'UTF-8'), 'UTF-8');
    $fechaCorta = '';
    if ($tsCreado) {
        $fechaCorta = $_dtC->format('j') . ' ' . $_meses[(int)$_dtC->format('n') - 1];
        if ($_dtC->format('Y') !== (new DateTime('now', $_tzBogota))->format('Y')) $fechaCorta .= ' ' . $_dtC->format('Y');
    }
    $estadoTexto  = ucfirst(str_replace('_', ' ', $estadoActual));
    $dropiOrderId = $p['dropi_order_id'] ?? null;
    $dropiError   = $p['dropi_sync_error'] ?? null;
?>
    <tr data-pedido-id="<?= htmlspecialchars($p['id'] ?? '') ?>"
        data-estado="<?= htmlspecialchars($estadoActual) ?>"
        data-canal="<?= htmlspecialchars($p['canal'] ?? '') ?>"
        data-ts="<?= htmlspecialchars($p['updated_at'] ?? ($p['created_at'] ?? '')) ?>"
        data-created-ts="<?= $tsCreado ?>">

        <td data-order="<?= $tsCreado ?>">
            <span class="dt-cell-date"<?= $createdFmt ? ' title="' . $createdFmt . '"' : '' ?>><?= $fechaCorta ?: '—' ?></span>
        </td>

        <td>
            <div class="ped-cli">
                <span class="ped-av" data-ini="<?= htmlspecialchars($iniciales !== '' ? $iniciales : '?') ?>" aria-hidden="true"></span>
                <span class="ped-cli__texto">
                    <strong><?= htmlspecialchars($nombreCompleto) ?><?= pedido_club_html($p) ?></strong>
                    <small class="dt-cell-sub"><?= htmlspecialchars($p['municipio'] ?? '') ?><?= !empty($p['departamento']) ? ', ' . htmlspecialchars($p['departamento']) : '' ?></small>
                    <?= riesgo_cliente_chip(($riesgos ?? [])[DropiOrden::sufijo((string)$telRaw)] ?? null) ?>
                    <?php if ($telLimpio !== ''): ?>
                        <!-- Solo para el buscador: el teléfono tal como se guardó y en dígitos (con y sin 57), para encontrarlo escriba como lo escriba -->
                        <span hidden><?= htmlspecialchars($telRaw . ' ' . $telLimpio . ' ' . preg_replace('/^57/', '', $telLimpio)) ?></span>
                    <?php endif; ?>
                </span>
            </div>
        </td>

        <!-- data-search: con varios productos se encuentra por cualquiera, aunque solo se lea el primero -->
        <td data-search="<?= htmlspecialchars(($p['productos_todos'] ?: $p['producto_nombre']) . ' ' . $p['color']) ?>">
            <span class="ped-producto"><?= htmlspecialchars($p['producto_principal'] ?? '') ?></span>
            <small class="dt-cell-sub"><?= trim(Pedido::nombreProductos('', $p['productos_n'])) ?><?= $p['productos_n'] > 1 ? ' · ' : '' ?><?= $cantidadTotal ?> <?= $cantidadTotal > 1 ? 'uds' : 'ud' ?><?= !empty($p['color']) ? ' · ' . htmlspecialchars($p['color']) : '' ?></small>
        </td>

        <!-- data-search: sin él, buscar «confirmado» encontraría todas las filas (las opciones van en la celda) -->
        <td data-search="<?= htmlspecialchars($estadoTexto) ?>">
            <form action="<?= BASE_URL ?>/AdminPedidos/cambiarEstado" method="POST" class="status-form dt-status-form ped-estado">
                <?= csrf_field() ?>
                <input type="hidden" name="id" value="<?= htmlspecialchars($p['id'] ?? '') ?>">
                <select name="estado" class="form-select-sm" aria-label="Estado del pedido de <?= htmlspecialchars($nombreCompleto) ?>">
                    <?php foreach ($estadosPosibles as $est): ?>
                        <option value="<?= htmlspecialchars($est) ?>" <?= $estadoActual === $est ? 'selected' : '' ?>>
                            <?= ucfirst(str_replace('_', ' ', htmlspecialchars($est))) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn-save-status btn-save-status--sm" title="Guardar estado"><i class="fas fa-check"></i></button>
            </form>
            <?= pedido_devuelto_html($p) ?>
            <div class="dropi-badge" data-dropi-badge><?= dropi_badge_html((int)($p['id'] ?? 0), $dropiOrderId, $dropiError, $p['dropi_estado'] ?? null) ?></div>
        </td>

        <td>
            <div class="dt-actions ped-acciones">
                <?php if ($telLimpio !== ''): ?>
                    <button type="button" class="ped-btn ped-btn--wa js-wa-open"
                            title="Escribir por WhatsApp"
                            aria-label="Escribir por WhatsApp a <?= htmlspecialchars($nombreCompleto) ?>"
                            data-id="<?= htmlspecialchars((string)($p['id'] ?? '')) ?>"
                            data-telefono="<?= htmlspecialchars($telRaw) ?>"
                            data-nombre="<?= htmlspecialchars($p['nombre'] ?? '') ?>"
                            data-apellidos="<?= htmlspecialchars($p['apellidos'] ?? '') ?>"
                            data-producto="<?= htmlspecialchars($p['producto_nombre'] ?? '') ?>"
                            data-cantidad="<?= htmlspecialchars((string)$cantidadTotal) ?>"
                            data-precio="<?= htmlspecialchars('$' . number_format($precioTotal, 0, ',', '.')) ?>"
                            data-municipio="<?= htmlspecialchars($p['municipio'] ?? '') ?>"
                            data-departamento="<?= htmlspecialchars($p['departamento'] ?? '') ?>"
                            data-estado="<?= htmlspecialchars($estadoActual) ?>"
                            data-tipo-entrega="<?= htmlspecialchars($p['tipo_entrega'] ?? '') ?>"
                            data-numero-guia="<?= htmlspecialchars($p['numero_guia'] ?? '') ?>"
                            <?php $riesgoFila = ($riesgos ?? [])[DropiOrden::sufijo((string)$telRaw)] ?? null; ?>
                            data-riesgo="<?= $riesgoFila ? htmlspecialchars(DropiOrden::riesgoEtiqueta($riesgoFila)) : '' ?>">
                        <i class="fab fa-whatsapp" aria-hidden="true"></i> <span>Escribir</span>
                    </button>
                <?php endif; ?>
                <a href="<?= BASE_URL ?>/AdminPedidos/detalle?id=<?= htmlspecialchars($p['id'] ?? '') ?>"
                   class="ped-btn js-ver-detalle"
                   data-id="<?= htmlspecialchars($p['id'] ?? '') ?>"
                   aria-label="Ver detalle del pedido #<?= htmlspecialchars($p['id'] ?? '') ?>">Ver</a>
            </div>
        </td>
    </tr>
<?php endforeach; ?>
