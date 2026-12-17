<?php
/** Hoja de filtros de Estadísticas en el celular (la abre el botón redondo de la cabecera). Mismos filtros del PC. */
$listaProductos = [0 => 'Todos'];
foreach ($productos as $p) $listaProductos[(int)$p['id']] = (string)($p['nombre'] ?? ('#' . $p['id']));

$opciones = [
    'producto' => ['Producto', $producto_id, $listaProductos],
    'canal'    => ['De dónde llegan', $canal, ['' => 'Todos', 'facebook' => 'Facebook', 'tiktok' => 'TikTok', 'otros' => 'Directo']],
    'entorno'  => ['Qué visitas contar', $entorno, ['produccion' => 'Reales', 'local' => 'De prueba']],
];
?>
<div class="mas-sheet est-filtros" id="estFiltros" aria-hidden="true">
    <div class="mas-sheet__fondo" data-est-cerrar></div>
    <form class="mas-sheet__panel" role="dialog" aria-modal="true" aria-labelledby="estFiltrosTitulo" method="get" action="<?= BASE_URL ?>/AdminEstadisticas/index">
        <span class="mas-sheet__asa" aria-hidden="true"></span>
        <div class="mas-sheet__cab">
            <h2 id="estFiltrosTitulo">Filtrar</h2>
            <button type="button" class="mas-sheet__cerrar" data-est-cerrar aria-label="Cerrar"><i class="fas fa-xmark" aria-hidden="true"></i></button>
        </div>
        <input type="hidden" name="dias" value="<?= (int)$dias ?>">
        <?php if ($heat_opcion !== '4s'): ?><input type="hidden" name="heat" value="<?= htmlspecialchars($heat_opcion) ?>"><?php endif; ?>
        <?php foreach ($opciones as $nombre => [$titulo, $elegido, $lista]): ?>
            <fieldset class="est-op">
                <legend><?= $titulo ?></legend>
                <div>
                    <?php foreach ($lista as $valor => $texto): ?>
                        <label><input type="radio" name="<?= $nombre ?>" value="<?= htmlspecialchars((string)$valor) ?>"<?= (string)$valor === (string)$elegido ? ' checked' : '' ?>><span><?= htmlspecialchars($texto) ?></span></label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
        <?php endforeach; ?>
        <div class="est-filtros__pie">
            <a href="<?= htmlspecialchars($filtroUrl(['producto' => 0, 'canal' => '', 'entorno' => ''])) ?>">Limpiar</a>
            <button type="submit">Ver resultados</button>
        </div>
    </form>
</div>
<script>
// Se cierra con la X, tocando el fondo, con Escape o con el botón atrás del celular (como la hoja «Más»)
(function () {
    var hoja = document.getElementById('estFiltros'), btn = document.querySelector('.est-filtro-btn');
    if (!hoja || !btn) return;
    var abierta = false;
    btn.setAttribute('role', 'button');
    btn.setAttribute('aria-controls', 'estFiltros');
    btn.setAttribute('aria-label', 'Filtrar por producto y canal');
    <?php if ($producto_id > 0 || $canal !== '' || $entorno === 'local'): ?>btn.classList.add('tiene-filtros');<?php endif; ?>

    function cerrar(desdeHistorial) {
        if (!abierta) return;
        abierta = false;
        hoja.classList.remove('is-open');
        hoja.setAttribute('aria-hidden', 'true');
        document.documentElement.classList.remove('mas-abierta');
        btn.focus({ preventScroll: true });
        if (!desdeHistorial && history.state && history.state.estFiltros) history.back();
    }
    btn.addEventListener('click', function (e) {
        e.preventDefault();
        if (abierta) return;
        abierta = true;
        hoja.classList.add('is-open');
        hoja.setAttribute('aria-hidden', 'false');
        document.documentElement.classList.add('mas-abierta');
        try { history.pushState({ estFiltros: true }, ''); } catch (err) {}
        hoja.querySelector('.mas-sheet__cerrar').focus({ preventScroll: true });
    });
    Array.prototype.forEach.call(hoja.querySelectorAll('[data-est-cerrar]'), function (el) {
        el.addEventListener('click', function () { cerrar(); });
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') cerrar(); });
    window.addEventListener('popstate', function () { cerrar(true); });
    window.addEventListener('pageshow', function (e) { if (e.persisted) cerrar(true); });
})();
</script>
