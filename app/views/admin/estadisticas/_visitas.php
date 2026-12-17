<?php
/**
 * «Últimas visitas»: pestañas según hasta dónde llegó cada persona, tabla corta y páginas. La usan la página y
 * AdminEstadisticas/visitas, que devuelve solo esto para cambiar de pestaña o de página sin recargar.
 *
 * Recibe $visitas (grupo, conteo, pagina, paginas, por_pagina, filas) y $filtrosVisitas (lo elegido arriba:
 * dias, producto, entorno, canal, heat), que viaja en cada enlace.
 */
$h = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

$enlace = static function (string $grupo, int $pag = 1) use ($filtrosVisitas): string {
    $q = array_filter($filtrosVisitas + ['grupo' => $grupo === 'todas' ? '' : $grupo, 'pag' => $pag > 1 ? $pag : 0]);
    return BASE_URL . '/AdminEstadisticas/index?' . http_build_query($q) . '#panelVisitas';
};
$limpiar = static fn($v) => $v === null || $v === ''
    ? ''
    : str_replace(['-', '_'], ' ', preg_replace('/^\d+-/', '', (string)$v));
$duracion = static fn(int $s) => $s < 60 ? $s . ' s' : floor($s / 60) . ' min ' . ($s % 60) . ' s';

$hoyDia  = date('Y-m-d');
$ayerDia = date('Y-m-d', strtotime('-1 day'));
$fuentes = ['facebook' => 'Facebook', 'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'google' => 'Google', 'whatsapp' => 'WhatsApp', 'directo' => 'Directo'];

$equipos = ['movil' => 'Celular', 'tablet' => 'Tableta', 'escritorio' => 'Computador'];

$total   = (int)($visitas['conteo'][$visitas['grupo']] ?? 0);
$primera = ($visitas['pagina'] - 1) * $visitas['por_pagina'] + 1;
$ultima  = min($total, $visitas['pagina'] * $visitas['por_pagina']);
?>
<nav class="range-btns vis-tabs" aria-label="Filtrar las visitas">
    <?php foreach (LandingAnalytics::GRUPOS_VISITA as $clave => [$nombre]): ?>
        <a class="range-btn<?= $visitas['grupo'] === $clave ? ' is-active' : '' ?>" href="<?= $h($enlace($clave)) ?>"
           data-visitas-link data-foco="tab-<?= $h($clave) ?>"<?= $visitas['grupo'] === $clave ? ' aria-current="true"' : '' ?>>
            <?= $h($nombre) ?> <span class="vis-tabs__n"><?= number_format((int)($visitas['conteo'][$clave] ?? 0), 0, ',', '.') ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<?php if (empty($visitas['filas'])): ?>
    <p class="stats-empty"><?= $visitas['grupo'] === 'todas' ? 'Sin visitas en este periodo.' : 'No hay visitas de este tipo en el periodo.' ?></p>
<?php else: ?>
    <table class="vis-tabla">
        <thead><tr><th>Cuándo</th><th>Hasta dónde llegó</th><th>Tiempo en la página</th><th>Desde dónde</th></tr></thead>
        <tbody>
        <?php foreach ($visitas['filas'] as $s):
            $paso    = (int)$s['paso_max'];
            $pedido  = (int)($s['pedido_id'] ?? 0);
            $grupo   = ($pedido || $paso >= 7) ? 'pidieron' : ($paso >= 5 ? 'medias' : ($paso >= 3 ? 'interes' : 'miraron'));
            $cuando  = strtotime((string)$s['creado_en']);
            $dia     = date('Y-m-d', $cuando);
            $campo   = $limpiar($s['campo_max']);
            $seccion = $limpiar($s['seccion_max']);
            if ($pedido)                            $detalle = 'Pedido #' . $pedido;
            elseif ($grupo === 'medias' && $campo)  $detalle = 'Último campo: ' . $campo;
            else                                    $detalle = $seccion ? 'Vio hasta: ' . $seccion : '';
            // En el celular, los nombres como los ve el dueño
            if ($pedido)                            $detalleMovil = $detalle;
            elseif ($grupo === 'medias' && $campo)  $detalleMovil = 'Hasta: ' . LandingAnalytics::nombreCampo($campo);
            else                                    $detalleMovil = $seccion ? 'Vio hasta: ' . LandingAnalytics::nombreSeccion($seccion) : '';
        ?>
            <tr>
                <td class="vis-cuando">
                    <strong><?= $dia === $hoyDia ? 'Hoy' : ($dia === $ayerDia ? 'Ayer' : date('d/m', $cuando)) ?></strong>
                    <small><?= date('g:i a', $cuando) ?></small>
                </td>
                <td class="vis-llego">
                    <?php /* Solo en el celular: estado corto en color, como en Avisar */ ?>
                    <span class="seg-est vis-est vis-est--<?= $grupo ?>"><span class="seg-est__p" aria-hidden="true"></span><?= ['pidieron' => 'Pidió', 'medias' => 'Dejó a medias', 'interes' => 'Se interesó', 'miraron' => 'Solo miró'][$grupo] ?></span>
                    <span class="status-tag vis-tag--<?= $grupo ?>"><?= $h(LandingAnalytics::PASOS[$paso] ?? '—') ?></span>
                    <?php if ($detalle !== ''): ?><small><span class="hdr-pc"><?= $h($detalle) ?></span><span class="hdr-movil"><?= $h($detalleMovil) ?></span></small><?php endif; ?>
                </td>
                <td class="vis-tiempo">
                    <strong><?= $duracion((int)$s['duracion_seg']) ?></strong>
                    <small>bajó el <?= (int)$s['scroll_max'] ?>%</small>
                </td>
                <td class="vis-desde">
                    <strong><?= $h($fuentes[strtolower((string)$s['fuente'])] ?? (ucfirst((string)$s['fuente']) ?: '—')) ?></strong>
                    <small><?= $h(implode(' · ', array_filter([$equipos[$s['dispositivo']] ?? (string)$s['dispositivo'], (string)$s['navegador']]))) ?></small>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>

    <div class="vis-pager">
        <span><?= number_format($primera, 0, ',', '.') ?>–<?= number_format($ultima, 0, ',', '.') ?> de <?= number_format($total, 0, ',', '.') ?></span>
        <?php if ($visitas['paginas'] > 1): ?>
            <?php if ($visitas['pagina'] > 1): ?>
                <a class="vis-pager__btn" href="<?= $h($enlace($visitas['grupo'], $visitas['pagina'] - 1)) ?>" data-visitas-link data-foco="nuevas">‹ Más nuevas</a>
            <?php else: ?>
                <span class="vis-pager__btn is-off">‹ Más nuevas</span>
            <?php endif; ?>
            <?php if ($visitas['pagina'] < $visitas['paginas']): ?>
                <a class="vis-pager__btn" href="<?= $h($enlace($visitas['grupo'], $visitas['pagina'] + 1)) ?>" data-visitas-link data-foco="antiguas">Más antiguas ›</a>
            <?php else: ?>
                <span class="vis-pager__btn is-off">Más antiguas ›</span>
            <?php endif; ?>
        <?php endif; ?>
    </div>
<?php endif; ?>
