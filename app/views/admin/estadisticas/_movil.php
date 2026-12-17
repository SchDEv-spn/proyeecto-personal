<?php
/**
 * Estadísticas en el celular (fase 4): cuatro pestañas (Resumen, Recorrido, Origen y Visitas); cada tarjeta lleva
 * su gráfico y debajo la explicación en palabras. Usa los mismos datos que la vista de PC y solo se ve por debajo
 * de 600 px (ver «Estadísticas en el celular» en admin-unified.css). El análisis con IA (Resumen) y «Últimas
 * visitas» (Visitas) son los mismos paneles del PC: el CSS los muestra según la pestaña.
 *
 * Los errores de la página y el estado del píxel quedan solo en el PC, a pedido del dueño.
 */
$h   = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$num = static fn($n) => number_format((float)$n, 0, ',', '.');
$pct = static fn($n) => number_format((float)$n, 1, ',', '.') . ' %';
$de  = static fn(int $n, string $uno, string $varios) => $num($n) . ' ' . ($n === 1 ? $uno : $varios);

$nVisitas = (int)($resumen['sesiones'] ?? 0);
$nPedidos = (int)($resumen['pedidos'] ?? 0);

/** Barra con su nombre y su cifra. $extra y $alerta son opcionales. */
$barra = static function (string $nombre, string $cifra, float $ancho, string $extra = '', string $alerta = '', bool $buena = false) use ($h): string {
    return '<div class="est-barra"><div class="est-barra__txt"><span>' . $h($nombre) . '</span><span class="est-barra__cifra">'
        . ($alerta !== '' ? '<em>' . $h($alerta) . '</em> ' : '')
        . '<strong>' . $h($cifra) . '</strong>' . ($extra !== '' ? ' · ' . $h($extra) : '') . '</span></div>'
        . '<div class="est-barra__pista" aria-hidden="true"><span class="' . ($buena ? 'is-buena' : '') . '" style="width:'
        . max(0, min(100, round($ancho, 1))) . '%"></span></div></div>';
};

/** La respuesta en grande y una línea que la aclara. */
$explica = static function (string $respuesta, string $aclara = '') use ($h): string {
    return '<div class="est-explica"><p class="est-explica__r">' . $h($respuesta) . '</p>'
        . ($aclara !== '' ? '<p class="est-explica__d">' . $h($aclara) . '</p>' : '') . '</div>';
};

/** Con pocos datos no se saca ninguna conclusión. */
$pocas = static function (int $n, int $minimo) use ($explica, $dias, $de): string {
    return $explica(
        'Todavía hay pocas visitas para saberlo',
        ($n === 1 ? 'Va ' : 'Van ') . $de($n, 'visita', 'visitas') . '; desde ' . $minimo . ' se empieza a ver un patrón.'
            . ($dias < 30 ? ' Prueba con más días.' : '')
    );
};

/** «el miércoles 16/12» */
$diaLargo = static function (string $fecha): string {
    $t = strtotime($fecha);
    return 'el ' . ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'][(int)date('w', $t)] . ' ' . date('j/m', $t);
};

// ── Filtros puestos (para avisar que no se está viendo todo) ──
$filtrosPuestos = [];
if ($producto_id > 0) {
    $nombreProducto = '#' . $producto_id;
    foreach ($productos as $p) {
        if ((int)$p['id'] === $producto_id) $nombreProducto = (string)($p['nombre'] ?? $nombreProducto);
    }
    $filtrosPuestos[] = $nombreProducto;
}
if ($canal !== '')        $filtrosPuestos[] = ['facebook' => 'Facebook', 'tiktok' => 'TikTok', 'otros' => 'Directo'][$canal] ?? $canal;
if ($entorno === 'local') $filtrosPuestos[] = 'De prueba';

$comparado = $dias === 1 ? 'que ayer' : 'que antes';
$cambio = static function (string $clave) use ($tendencias, $comparado): array {
    $t = $tendencias[$clave] ?? null;
    if (!$t || ($t['pct'] ?? null) === null) return ['', 'sin comparación'];
    if (($t['dir'] ?? 'flat') === 'flat')    return ['', 'igual ' . $comparado];
    $p = (float)$t['pct'];
    return [$p > 0 ? 'sube' : 'baja', ($p > 0 ? '↑ ' : '↓ ') . number_format(abs($p), 0, ',', '.') . ' % ' . ($p > 0 ? 'más ' : 'menos ') . $comparado];
};
?>
<div class="est-movil" id="estMovil">

    <nav class="est-periodo" aria-label="Periodo">
        <?php foreach ([1 => 'Hoy', 7 => '7 días', 15 => '15 días', 30 => '30 días', 90 => '90 días'] as $d => $lbl): ?>
            <a href="<?= $h($filtroUrl(['dias' => $d])) ?>" class="<?= $dias === $d ? 'is-active' : '' ?>"<?= $dias === $d ? ' aria-current="page"' : '' ?>><?= $lbl ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if ($filtrosPuestos): ?>
        <p class="est-viendo">
            <span>Viendo solo: <strong><?= $h(implode(' · ', $filtrosPuestos)) ?></strong></span>
            <a href="<?= $h($filtroUrl(['producto' => 0, 'canal' => '', 'entorno' => ''])) ?>">Quitar</a>
        </p>
    <?php endif; ?>

    <div class="est-tabs" role="tablist" aria-label="Qué ver">
        <?php foreach (['resumen' => 'Resumen', 'recorrido' => 'Recorrido', 'origen' => 'Origen', 'visitas' => 'Visitas'] as $k => $lbl): ?>
            <button type="button" role="tab" id="estTab-<?= $k ?>" data-est-tab="<?= $k ?>" aria-selected="<?= $k === 'resumen' ? 'true' : 'false' ?>"
                    aria-controls="<?= $k === 'visitas' ? 'panelVisitas' : 'est-' . $k ?>"><?= $lbl ?></button>
        <?php endforeach; ?>
    </div>

    <!-- ══ Resumen ══ -->
    <div class="est-vista" id="est-resumen" role="tabpanel" aria-labelledby="estTab-resumen">
        <div class="est-kpis">
            <?php foreach ([
                ['Visitas',  $num($nVisitas), $cambio('sesiones')],
                ['Pedidos',  $num($nPedidos), $cambio('pedidos')],
                ['Compran',  $pct($resumen['conversion'] ?? 0), ['', 'de los que entran']],
                ['Ingresos', '$ ' . $num($resumen['ingresos'] ?? 0), $cambio('ingresos')],
            ] as [$rotulo, $cifra, [$sentido, $texto]]): ?>
                <div class="est-kpi">
                    <small><?= $rotulo ?></small>
                    <strong<?= strlen($cifra) > 9 ? ' class="is-larga"' : '' ?>><?= $h($cifra) ?></strong>
                    <span<?= $sentido !== '' ? ' class="is-' . $sentido . '"' : '' ?>><?= $h($texto) ?></span>
                </div>
            <?php endforeach; ?>
        </div>

        <?php
        // Los pedidos sin rastreo no cuentan arriba: sin esta línea, el número no cuadraría con el de «Pedidos»
        $faltan = max(0, (int)($pedidos_reales ?? 0) - $nPedidos);
        if ($faltan > 0): ?>
            <p class="est-nota">En total hubo <?= $h($de((int)$pedidos_reales, 'pedido', 'pedidos')) ?>:
                <?= $faltan === 1 ? '1 no se pudo unir a una visita y no cuenta aquí.' : $num($faltan) . ' no se pudieron unir a una visita y no cuentan aquí.' ?></p>
        <?php endif; ?>

        <section class="est-card">
            <?php if ($dias === 1): ?>
                <?php
                $ayer  = (array)($tendencias['anterior'] ?? []);
                $vAyer = (int)($ayer['sesiones'] ?? 0);
                $pAyer = (int)($ayer['pedidos'] ?? 0);
                $tope  = max(1, $vAyer, $nVisitas);
                ?>
                <h2>Hoy y ayer</h2>
                <?= $barra('Hoy', $de($nPedidos, 'pedido', 'pedidos'), $nVisitas * 100 / $tope, $de($nVisitas, 'visita', 'visitas'), '', true) ?>
                <?= $barra('Ayer', $de($pAyer, 'pedido', 'pedidos'), $vAyer * 100 / $tope, $de($vAyer, 'visita', 'visitas')) ?>
                <?= $explica(
                    $nPedidos === 0 ? 'Hoy todavía no hay pedidos' : 'Hoy ' . ($nPedidos === 1 ? 'va 1 pedido' : 'van ' . $num($nPedidos) . ' pedidos'),
                    'El día no ha terminado: compáralo con ayer solo al final.'
                ) ?>
            <?php else:
                // Con 90 días las barras van por semana: una por día no se distinguiría en el celular
                $tramos = [];
                foreach (array_chunk($serie, $dias === 90 ? 7 : 1) as $grupo) {
                    $tramos[] = ['dia' => $grupo[0]['dia'], 'v' => array_sum(array_column($grupo, 'sesiones')), 'p' => array_sum(array_column($grupo, 'pedidos'))];
                }
                $tope   = max(array_merge([1], array_column($tramos, 'v')));
                $nt     = count($tramos);
                $cortos = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];
            ?>
                <h2>Visitas y pedidos por <?= $dias === 90 ? 'semana' : 'día' ?></h2>
                <div class="est-dias<?= $nt > 8 ? ' est-dias--muchos' : '' ?>" style="grid-template-columns:repeat(<?= max(1, $nt) ?>,minmax(0,1fr))"
                     role="img" aria-label="<?= $h($de($nVisitas, 'visita', 'visitas') . ' y ' . $de($nPedidos, 'pedido', 'pedidos') . ' en ' . $dias . ' días') ?>">
                    <?php foreach ($tramos as $t): ?>
                        <div>
                            <?php if ($nt <= 8): ?><b><?= $num($t['v']) ?></b><?php endif; ?>
                            <i style="height:<?= $t['v'] ? max(3, (int)round($t['v'] * 88 / $tope)) : 0 ?>px"></i>
                            <?php if ($nt <= 8): ?><small><?= $cortos[(int)date('w', strtotime($t['dia']))] ?></small><?php endif; ?>
                            <em class="<?= $t['p'] ? 'is-on' : '' ?>"><?= $t['p'] && $nt <= 15 ? $num($t['p']) : '' ?></em>
                        </div>
                    <?php endforeach; ?>
                </div>
                <?php if ($nt > 8): ?>
                    <p class="est-dias__pie"><span><?= date('j/m', strtotime($tramos[0]['dia'])) ?></span><span><?= date('j/m', strtotime($serie[count($serie) - 1]['dia'])) ?></span></p>
                <?php endif; ?>
                <p class="est-leyenda">Barra: visitas. Círculo verde: pedidos de <?= $dias === 90 ? 'esa semana' : 'ese día' ?>.</p>
                <?php
                $semanal = $dias === 90;
                $maxP    = max(array_merge([0], array_column($tramos, 'p')));
                $maxV    = max(array_merge([0], array_column($tramos, 'v')));
                $conMasP = array_values(array_filter($tramos, static fn($t) => $t['p'] === $maxP));
                $conMasV = array_values(array_filter($tramos, static fn($t) => $t['v'] === $maxV));
                $cuando  = static fn(array $t) => $semanal ? 'la del ' . date('j/m', strtotime($t['dia'])) : $diaLargo($t['dia']);
                $masGente = $maxV > 0 && count($conMasV) === 1
                    ? ($semanal ? 'La semana' : 'El día') . ' que más gente entró fue ' . $cuando($conMasV[0]) . ': ' . $de($maxV, 'visita', 'visitas') . '.'
                    : '';
                if ($maxP === 0)               echo $explica('No hubo pedidos en estos días', $masGente);
                elseif (count($conMasP) === 1) echo $explica(($semanal ? 'La mejor semana fue ' : 'El mejor día fue ') . $cuando($conMasP[0]) . ', con ' . $de($maxP, 'pedido', 'pedidos'), $masGente);
                else                           echo $explica(count($conMasP) . ($semanal ? ' semanas empataron como las mejores' : ' días empataron como los mejores') . ', con ' . $de($maxP, 'pedido', 'pedidos') . ' en cada ' . ($semanal ? 'una' : 'uno'), $masGente);
                ?>
            <?php endif; ?>
        </section>
    </div>

    <!-- ══ Recorrido ══ -->
    <div class="est-vista" id="est-recorrido" role="tabpanel" aria-labelledby="estTab-recorrido">
        <section class="est-card">
            <h2>¿Dónde se va la gente?</h2>
            <?php
            // Cinco de los siete pasos del embudo: los que se entienden de un vistazo
            $porPaso = array_column($embudo, 'sesiones', 'paso');
            $camino  = [1 => 'Entraron', 3 => 'Tocaron un botón de compra', 4 => 'Llegaron al formulario', 5 => 'Empezaron a llenarlo', 7 => 'Pidieron'];
            $frases  = [
                3 => ['Antes de tocar «comprar»', 'solo miraron', 'Suele ser por la foto, el precio o la confianza.'],
                4 => ['Camino al formulario', 'no llegan', 'Tocan comprar, pero no alcanzan a ver el formulario.'],
                5 => ['Al ver el formulario', 'no lo empiezan', 'Llegan al formulario y no llenan nada.'],
                7 => ['Al llenar el formulario', 'no lo terminan', 'Es gente que ya quería comprar: lo primero por arreglar.'],
            ];
            $peor = null; $previo = null;
            foreach ($camino as $paso => $nombre) {
                $n = (int)($porPaso[$paso] ?? 0);
                if ($previo !== null && $previo >= 10 && $n < $previo) {
                    $caida = ($previo - $n) / $previo;
                    if (!$peor || $caida > $peor['caida']) $peor = ['paso' => $paso, 'caida' => $caida, 'van' => $previo - $n, 'de' => $previo];
                }
                $previo = $n;
            }
            if ($nVisitas < $min_sesiones) $peor = null;

            if ($nVisitas === 0): ?>
                <p class="stats-empty">Sin visitas en este periodo.</p>
            <?php else:
                foreach ($camino as $paso => $nombre) {
                    $n = (int)($porPaso[$paso] ?? 0);
                    echo $barra($nombre, $num($n), $n * 100 / $nVisitas, '', $peor && $peor['paso'] === $paso ? 'se van ' . $num($peor['van']) : '', $paso === 7);
                }
                if ($peor) {
                    [$donde, $que, $aclara] = $frases[$peor['paso']];
                    echo $explica($donde . ': ' . $num($peor['van']) . ' de ' . $num($peor['de']) . ' ' . $que, $aclara);
                } else {
                    echo $pocas($nVisitas, $min_sesiones);
                }
            endif; ?>
        </section>

        <section class="est-card">
            <h2>¿Dónde dejan el formulario?</h2>
            <?php
            $fugas = [];
            foreach ($campos as $c) {
                $van = (int)$c['n'] - (int)$c['pedidos'];
                if ($van <= 0) continue;
                $nombre = LandingAnalytics::nombreCampo((string)$c['etiqueta']);
                $fugas[$nombre] = ($fugas[$nombre] ?? 0) + $van;   // el mismo campo puede venir con dos números
            }
            $totalFugas = array_sum($fugas);
            if (!$fugas): ?>
                <p class="stats-empty">Nadie dejó el formulario a medias en este periodo.</p>
            <?php else:
                arsort($fugas);
                foreach (array_slice($fugas, 0, 6, true) as $nombre => $van) {
                    echo $barra((string)$nombre, $num($van) . ($van === 1 ? ' se fue' : ' se fueron'), $van * 100 / $totalFugas);
                }
                $primero = (string)array_key_first($fugas);
                if ($totalFugas >= 10) {
                    echo $explica(
                        $num($fugas[$primero]) . ' de ' . $num($totalFugas) . ' se fueron después de «' . $primero . '»',
                        $primero === 'Color' ? 'Escogieron el color y no escribieron nada más.' : 'Fue lo último que llenaron antes de irse.'
                    );
                } else {
                    echo $explica('Todavía son pocas personas para saberlo', ($totalFugas === 1 ? 'Solo 1 persona lo dejó' : 'Solo ' . $num($totalFugas) . ' personas lo dejaron') . ' a medias.');
                }
            endif; ?>
        </section>

        <section class="est-card">
            <h2>¿Hasta dónde bajan?</h2>
            <?php if (!$secciones): ?>
                <p class="stats-empty">Sin datos de secciones todavía.</p>
            <?php else:
                // Nombres como los ve el dueño, no los internos. La misma sección puede venir con dos números
                // (cada producto la tiene en otro puesto): se suma, en el orden de la página.
                $porSeccion = [];
                foreach ($secciones as $s) {
                    $nombre = LandingAnalytics::nombreSeccion((string)$s['etiqueta']);
                    $porSeccion[$nombre] = ($porSeccion[$nombre] ?? 0) + (int)$s['n'];
                }
                $totalSec = (int)array_sum($porSeccion);
                // Las seis donde más gente se queda
                $mayores = $porSeccion;
                arsort($mayores);
                $top      = (string)array_key_first($mayores);
                $elegidas = array_slice($mayores, 0, 6, true);
                foreach ($porSeccion as $nombre => $n) {
                    if (isset($elegidas[$nombre])) echo $barra((string)$nombre, $num($n * 100 / $totalSec) . ' %', $n * 100 / $totalSec);
                }
                if (count($porSeccion) > 6) echo '<p class="est-leyenda">Las 6 secciones donde más gente se queda.</p>';
                if ($totalSec >= $min_sesiones) {
                    // Llegar al formulario es lo bueno: la fuga es la otra sección donde más se quedan
                    $fuga = (string)array_key_first(array_diff_key($mayores, ['Formulario' => 0]));
                    $cada = $fuga !== '' ? (int)round($totalSec / $mayores[$fuga]) : 0;
                    if ($fuga === '') {
                        echo $explica('Todos bajan hasta el formulario');
                    } else {
                        echo $explica(
                            'Donde más se quedan es en «' . $fuga . '»',
                            ($cada > 1 ? 'Más o menos 1 de cada ' . $cada . ' no pasa de ahí.' : 'La mayoría no pasa de ahí.')
                                . (isset($porSeccion['Formulario']) ? ' Hasta el formulario baja el ' . $num($porSeccion['Formulario'] * 100 / $totalSec) . ' %.' : '')
                        );
                    }
                } else {
                    echo $pocas($totalSec, $min_sesiones);
                }
            endif; ?>
        </section>
    </div>

    <!-- ══ Origen ══ -->
    <div class="est-vista" id="est-origen" role="tabpanel" aria-labelledby="estTab-origen">
        <?php
        /** Quién vende más: un ganador, un empate o todavía nadie. $filas = [[nombre, pedidos, visitas]…] */
        $quienVende = static function (array $filas, string $nadie) use ($explica, $de, $num, $min_sesiones): string {
            $maxP = max(array_merge([0], array_column($filas, 1)));
            $masV = $filas;
            usort($masV, static fn($a, $b) => $b[2] <=> $a[2]);
            if ($maxP === 0) {
                return $explica($nadie, $masV && $masV[0][2] > 0 ? 'De donde más entran es ' . $masV[0][0] . ': ' . $de($masV[0][2], 'visita', 'visitas') . '.' : '');
            }
            $gana = array_values(array_filter($filas, static fn($f) => $f[1] === $maxP));
            if (count($gana) === 2) return $explica('Van parejos: ' . $gana[0][0] . ' y ' . $gana[1][0] . ', con ' . $de($maxP, 'pedido', 'pedidos') . ' cada uno');
            if (count($gana) > 2)   return $explica('Hay ' . count($gana) . ' empatados, con ' . $de($maxP, 'pedido', 'pedidos') . ' cada uno');

            [$nombre, $p, $v] = $gana[0];
            $total = array_sum(array_column($filas, 1));
            $cien  = $v > 0 ? (int)round($p * 100 / $v) : 0;
            return $explica(
                $nombre . ' trajo ' . ($total > $p ? $num($p) . ' de ' . $num($total) . ' pedidos' : ($p === 1 ? 'el único pedido' : 'los ' . $num($p) . ' pedidos')),
                $v >= $min_sesiones
                    ? 'De cada 100 personas que entran por ahí, ' . ($cien < 1 ? 'compra menos de 1.' : ($cien === 1 ? 'compra 1.' : 'compran ' . $cien . '.'))
                    : 'Con solo ' . $de($v, 'visita', 'visitas') . ': todavía es poco para comparar.'
            );
        };
        ?>
        <section class="est-card">
            <h2>¿De dónde vienen los pedidos?</h2>
            <?php
            $cortosCanal = ['facebook' => 'Facebook', 'tiktok' => 'TikTok', 'otros' => 'Directo'];
            $filasCanal  = array_map(static fn($c) => [$cortosCanal[$c['clave']] ?? $c['titulo'], (int)$c['pedidos'], (int)$c['sesiones']], $canales);
            $totalCanal  = max(1, array_sum(array_column($filasCanal, 2)));
            foreach ($filasCanal as [$nombre, $p, $v]) echo $barra($nombre, $de($p, 'pedido', 'pedidos'), $v * 100 / $totalCanal, $de($v, 'visita', 'visitas'));
            echo $quienVende($filasCanal, 'Todavía no hay pedidos en este periodo');
            ?>
        </section>

        <?php if ($campanas): ?>
        <section class="est-card">
            <h2>¿Qué campaña vende más?</h2>
            <?php
            $filasCampana = array_map(static fn($c) => [(string)$c['etiqueta'], (int)$c['pedidos'], (int)$c['n']], $campanas);
            $totalCamp    = max(array_merge([1], array_column($filasCampana, 2)));
            $visibles     = $filasCampana;
            usort($visibles, static fn($a, $b) => [$b[1], $b[2]] <=> [$a[1], $a[2]]);
            foreach (array_slice($visibles, 0, 5) as [$nombre, $p, $v]) echo $barra($nombre, $de($p, 'pedido', 'pedidos'), $v * 100 / $totalCamp, $de($v, 'visita', 'visitas'));
            if (count($visibles) > 5) echo '<p class="est-leyenda">Las 5 mejores de ' . count($visibles) . '.</p>';
            echo $quienVende($filasCampana, 'Ninguna campaña tiene pedidos en este periodo');
            ?>
        </section>
        <?php endif; ?>

        <section class="est-card">
            <h2>¿A qué hora entran más?</h2>
            <?php
            $rejilla    = $heatmap['grid'] ?? [];
            $totalHoras = (int)($heatmap['total'] ?? 0);
            if ($totalHoras === 0): ?>
                <p class="stats-empty">Sin visitas en las últimas semanas.</p>
            <?php else:
                $franjas = [];   // [franja de 3 horas][día]
                for ($f = 0; $f < 8; $f++) for ($d = 0; $d < 7; $d++) {
                    $franjas[$f][$d] = ($rejilla[$d][$f * 3] ?? 0) + ($rejilla[$d][$f * 3 + 1] ?? 0) + ($rejilla[$d][$f * 3 + 2] ?? 0);
                }
                $topeF  = max(1, max(array_map('max', $franjas)));
                $sumas  = array_map('array_sum', $franjas);
                $mejor  = (int)array_search(max($sumas), $sumas, true);
                $rotulo = ['12 am', '3 am', '6 am', '9 am', '12 m', '3 pm', '6 pm', '9 pm'];
                $frase  = ['De 12 a 3 de la madrugada', 'De 3 a 6 de la madrugada', 'De 6 a 9 de la mañana', 'De 9 de la mañana al mediodía',
                           'Del mediodía a las 3 de la tarde', 'De 3 a 6 de la tarde', 'De 6 a 9 de la noche', 'De 9 a 12 de la noche'];
            ?>
                <div class="est-horas" role="img" aria-label="Visitas por hora y día de la semana">
                    <span></span><?php foreach (['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'] as $d): ?><small><?= $d ?></small><?php endforeach; ?>
                    <?php foreach ($franjas as $f => $porDia): ?>
                        <b><?= $rotulo[$f] ?></b><?php foreach ($porDia as $v): ?><i<?= $v ? ' style="background:rgba(14,75,57,' . round(0.12 + 0.88 * $v / $topeF, 2) . ')"' : '' ?>></i><?php endforeach; ?>
                    <?php endforeach; ?>
                </div>
                <p class="est-leyenda">Más oscuro = más visitas. <?= $h($heat_opciones[$heat_opcion][0] ?? 'Últimas 4 semanas') ?>, hora de Colombia.</p>
                <?= $totalHoras >= $min_sesiones
                    ? $explica($frase[$mejor], 'Ahí entra el ' . $num(round(max($sumas) * 100 / $totalHoras)) . ' % de la gente: buena hora para reforzar la pauta.')
                    : $explica('Todavía hay pocas visitas para saberlo', 'En esas semanas hubo ' . $de($totalHoras, 'visita', 'visitas') . '.') ?>
            <?php endif; ?>
        </section>

        <section class="est-card">
            <h2>¿Celular o computador?</h2>
            <?php if (!$dispositivos): ?>
                <p class="stats-empty">Sin datos.</p>
            <?php else:
                $equiposMov = ['movil' => 'Celular', 'tablet' => 'Tableta', 'escritorio' => 'Computador'];
                $totalEq = (int)max(1, array_sum(array_column($dispositivos, 'n')));
                foreach ($dispositivos as $eq) {
                    echo $barra($equiposMov[$eq['etiqueta']] ?? ucfirst((string)$eq['etiqueta']), $de((int)$eq['pedidos'], 'pedido', 'pedidos'), $eq['n'] * 100 / $totalEq, $de((int)$eq['n'], 'visita', 'visitas'));
                }
                $mas   = $dispositivos[0];   // vienen de más a menos visitas
                $parte = $mas['n'] / $totalEq;
                $cual  = ['movil' => 'el celular', 'tablet' => 'una tableta', 'escritorio' => 'el computador'][$mas['etiqueta']] ?? (string)$mas['etiqueta'];
                echo $totalEq < $min_sesiones
                    ? $pocas($totalEq, $min_sesiones)
                    : $explica(($parte >= .8 ? 'Casi todos entran' : ($parte > .5 ? 'La mayoría entra' : 'Lo más común es entrar')) . ' desde ' . $cual, $num($mas['n']) . ' de ' . $num($totalEq) . ' visitas.');
            endif; ?>
        </section>
    </div>
</div>
<script>
// Pestañas del celular. La elegida se recuerda al cambiar de periodo o de filtro (la página se recarga), pero
// al llegar desde otra pantalla se empieza en Resumen. Va aquí, pegado a lo que pinta, para que no parpadee.
(function () {
    var raiz = document.getElementById('estMovil').parentNode, clave = 'estTab';
    var tabs = document.querySelectorAll('[data-est-tab]');
    function ver(t) {
        raiz.setAttribute('data-est', t);
        Array.prototype.forEach.call(tabs, function (b) {
            var on = b.getAttribute('data-est-tab') === t;
            b.setAttribute('aria-selected', on ? 'true' : 'false');
            b.tabIndex = on ? 0 : -1;
        });
        try { sessionStorage.setItem(clave, t); } catch (e) {}
    }
    var inicial = 'resumen';
    try {
        var t = sessionStorage.getItem(clave);
        if (t && document.getElementById('estTab-' + t) && document.referrer.indexOf('/AdminEstadisticas') !== -1) inicial = t;
    } catch (e) {}
    if (location.hash === '#panelVisitas') inicial = 'visitas';
    ver(inicial);
    Array.prototype.forEach.call(tabs, function (b, i) {
        b.addEventListener('click', function () { ver(b.getAttribute('data-est-tab')); });
        b.addEventListener('keydown', function (e) {
            var paso = e.key === 'ArrowRight' ? 1 : (e.key === 'ArrowLeft' ? -1 : 0);
            if (!paso) return;
            var otro = tabs[(i + paso + tabs.length) % tabs.length];
            ver(otro.getAttribute('data-est-tab'));
            otro.focus();
        });
    });
})();
</script>
