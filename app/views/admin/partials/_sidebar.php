<?php
$usuarioNombre = $usuarioNombre ?? 'Admin';
$usuarioEmail  = $usuarioEmail  ?? 'admin@tuempresa.com';

$currentPath = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if (strpos($currentPath, '/AdminProductos/') !== false) {
    $activeNav = 'productos';
} elseif (strpos($currentPath, '/AdminPedidos/') !== false) {
    $activeNav = 'pedidos';
} elseif (strpos($currentPath, '/AdminEstadisticas/') !== false) {
    $activeNav = 'estadisticas';
} elseif (strpos($currentPath, '/AdminPlantillasWa/') !== false) {
    $activeNav = 'plantillas';
} elseif (strpos($currentPath, '/AdminClientes/') !== false) {
    $activeNav = 'clientes';
} elseif (strpos($currentPath, '/AdminBandeja/') !== false) {
    $activeNav = 'bandeja';
} elseif (strpos($currentPath, '/AdminVendedoras/') !== false) {
    $activeNav = 'vendedoras';
} elseif (strpos($currentPath, '/AdminClub/') !== false) {
    $activeNav = 'club';
} elseif (strpos($currentPath, '/AdminPerfil/') !== false) {
    $activeNav = 'perfil';
} elseif (strpos($currentPath, '/AdminConfiguracion/') !== false) {
    $activeNav = 'configuracion';
} else {
    $activeNav = '';
}

// Globito de "Seguimiento": cuántos clientes faltan por avisar (si la consulta falla, simplemente no sale).
$porAvisarMenu = 0;
try { $porAvisarMenu = (new DropiOrden(false))->contarPorAvisar(); } catch (\Throwable $e) {}
// Globito de "Bandeja": chats de WhatsApp con mensajes sin leer (una consulta; si falla, no sale).
$chatsSinLeerMenu = WhatsappBandeja::chatsSinLeer();

// Barra de abajo (celular y tableta, < 992 px): la app. El editor de landing tiene su propia barra
// fija abajo (Anterior · Guardar · Siguiente), así que ahí no se pinta y sigue el menú ☰.
$mostrarBarraApp = strpos($currentPath, '/AdminLanding/') === false;
if ($activeNav === 'pedidos') {
    $barraActiva = (($_GET['vista'] ?? '') === 'pedidos') ? 'pedidos' : 'inicio';
} elseif ($activeNav === 'plantillas') {
    $barraActiva = 'avisar';
} elseif ($activeNav === 'productos') {
    $barraActiva = 'productos';
} else {
    $barraActiva = 'mas';
}
$bnItem = function (string $clave) use ($barraActiva): string {
    return $barraActiva === $clave ? ' is-active" aria-current="page' : '';
};
?>

<aside class="material-sidebar">

    <!-- Logo -->
    <div class="sidebar-logo">
        <span class="sidebar-logo__icon"><i class="fas fa-store"></i></span>
        <span class="sidebar-logo__name">FEDORA<strong>MFB</strong></span>
    </div>

    <!-- Nav -->
    <nav class="sidebar-nav" aria-label="Menú principal">

        <span class="sidebar-section-label">Menú</span>

        <a href="<?= BASE_URL ?>/AdminPedidos/index" class="<?= $activeNav === 'pedidos' ? 'active' : '' ?>">
            <i class="fas fa-box"></i>
            <span>Dashboard</span>
        </a>

        <a href="<?= BASE_URL ?>/AdminProductos/index" class="<?= $activeNav === 'productos' ? 'active' : '' ?>">
            <i class="fas fa-shopping-bag"></i>
            <span>Productos</span>
        </a>

        <a href="<?= BASE_URL ?>/AdminEstadisticas/index" class="<?= $activeNav === 'estadisticas' ? 'active' : '' ?>">
            <i class="fas fa-chart-simple"></i>
            <span>Estadísticas</span>
        </a>

        <span class="sidebar-section-label">Herramientas</span>

        <a href="<?= BASE_URL ?>/AdminPlantillasWa/index" class="<?= $activeNav === 'plantillas' ? 'active' : '' ?>">
            <i class="fab fa-whatsapp"></i>
            <span>Seguimiento</span>
            <span class="sidebar-badge" data-seg-badge title="Clientes que faltan por avisar"<?= $porAvisarMenu > 0 ? '' : ' hidden' ?>><?= (int)$porAvisarMenu ?></span>
        </a>

        <a href="<?= BASE_URL ?>/AdminBandeja/index" class="<?= $activeNav === 'bandeja' ? 'active' : '' ?>">
            <i class="fas fa-comments"></i>
            <span>Bandeja</span>
            <span class="sidebar-badge" data-bdj-badge title="Chats con mensajes sin leer"<?= $chatsSinLeerMenu > 0 ? '' : ' hidden' ?>><?= (int)$chatsSinLeerMenu ?></span>
        </a>

        <a href="<?= BASE_URL ?>/AdminClientes/index" class="<?= $activeNav === 'clientes' ? 'active' : '' ?>">
            <i class="fas fa-address-book"></i>
            <span>Clientes</span>
        </a>

        <a href="<?= BASE_URL ?>/AdminVendedoras/index" class="<?= $activeNav === 'vendedoras' ? 'active' : '' ?>">
            <i class="fas fa-hand-holding-dollar"></i>
            <span>Vendedoras</span>
        </a>

        <a href="<?= BASE_URL ?>/AdminClub/index" class="<?= $activeNav === 'club' ? 'active' : '' ?>">
            <i class="fas fa-gift"></i>
            <span>Club de clientes</span>
        </a>

        <a href="<?= BASE_URL ?>/AdminPerfil/index" class="<?= $activeNav === 'perfil' ? 'active' : '' ?>">
            <i class="fas fa-user-circle"></i>
            <span>Mi Perfil</span>
        </a>

        <a href="<?= BASE_URL ?>/AdminConfiguracion/index" class="<?= $activeNav === 'configuracion' ? 'active' : '' ?>">
            <i class="fas fa-sliders"></i>
            <span>Configuración</span>
        </a>

        <a href="<?= BASE_URL ?>/Auth/logout" class="sidebar-nav__logout js-logout" id="logoutLink">
            <i class="fas fa-sign-out-alt"></i>
            <span>Cerrar sesión</span>
        </a>

    </nav>

</aside>

<?php if ($mostrarBarraApp): ?>
<nav class="bottom-nav" aria-label="Menú principal">
    <a href="<?= BASE_URL ?>/AdminPedidos/index" class="bn-item<?= $bnItem('inicio') ?>">
        <span class="bn-ico"><i class="fas fa-house" aria-hidden="true"></i></span>
        <span class="bn-txt">Inicio</span>
    </a>
    <a href="<?= BASE_URL ?>/AdminPedidos/index?vista=pedidos&amp;rango=semana" class="bn-item<?= $bnItem('pedidos') ?>">
        <span class="bn-ico"><i class="fas fa-box" aria-hidden="true"></i></span>
        <span class="bn-txt">Pedidos</span>
    </a>
    <a href="<?= BASE_URL ?>/AdminPlantillasWa/index?vista=auto" class="bn-item<?= $bnItem('avisar') ?>">
        <span class="bn-ico"><i class="fab fa-whatsapp" aria-hidden="true"></i></span>
        <span class="bn-txt">Avisar</span>
        <span class="bn-globo" data-seg-badge title="Clientes que faltan por avisar"<?= $porAvisarMenu > 0 ? '' : ' hidden' ?>><?= (int)$porAvisarMenu ?></span>
    </a>
    <a href="<?= BASE_URL ?>/AdminProductos/index" class="bn-item<?= $bnItem('productos') ?>">
        <span class="bn-ico"><i class="fas fa-bag-shopping" aria-hidden="true"></i></span>
        <span class="bn-txt">Productos</span>
    </a>
    <button type="button" class="bn-item<?= $barraActiva === 'mas' ? ' is-active' : '' ?>" id="bnMas" aria-expanded="false" aria-controls="masSheet">
        <span class="bn-ico"><i class="fas fa-grip" aria-hidden="true"></i></span>
        <span class="bn-txt">Más</span>
    </button>
</nav>

<div class="mas-sheet" id="masSheet" aria-hidden="true">
    <div class="mas-sheet__fondo" data-mas-cerrar></div>
    <div class="mas-sheet__panel" role="dialog" aria-modal="true" aria-labelledby="masTitulo">
        <span class="mas-sheet__asa" aria-hidden="true"></span>
        <div class="mas-sheet__cab">
            <h2 id="masTitulo">Más</h2>
            <button type="button" class="mas-sheet__cerrar" data-mas-cerrar aria-label="Cerrar"><i class="fas fa-xmark" aria-hidden="true"></i></button>
        </div>
        <div class="mas-sheet__grid">
            <a href="<?= BASE_URL ?>/AdminEstadisticas/index" class="mas-tile<?= $activeNav === 'estadisticas' ? ' is-active' : '' ?>">
                <span class="mas-tile__ico mas-tile__ico--sky"><i class="fas fa-chart-simple" aria-hidden="true"></i></span>Estadísticas
            </a>
            <a href="<?= BASE_URL ?>/AdminVendedoras/index" class="mas-tile<?= $activeNav === 'vendedoras' ? ' is-active' : '' ?>">
                <span class="mas-tile__ico mas-tile__ico--sun"><i class="fas fa-hand-holding-dollar" aria-hidden="true"></i></span>Vendedoras
            </a>
            <a href="<?= BASE_URL ?>/AdminPlantillasWa/importarDropi" class="mas-tile">
                <span class="mas-tile__ico mas-tile__ico--mint"><i class="fas fa-file-import" aria-hidden="true"></i></span>Importar Excel de Dropi
            </a>
            <a href="<?= BASE_URL ?>/AdminBandeja/index" class="mas-tile mas-tile--ancha<?= $activeNav === 'bandeja' ? ' is-active' : '' ?>">
                <span class="mas-tile__ico mas-tile__ico--sky"><i class="fas fa-comments" aria-hidden="true"></i></span>
                <span class="mas-tile__txt">Bandeja<small>Los chats de WhatsApp</small></span>
                <span class="bn-globo bdj-mas-globo" data-bdj-badge title="Chats con mensajes sin leer"<?= $chatsSinLeerMenu > 0 ? '' : ' hidden' ?>><?= (int)$chatsSinLeerMenu ?></span>
                <i class="fas fa-chevron-right mas-sheet__flecha" aria-hidden="true"></i>
            </a>
            <a href="<?= BASE_URL ?>/AdminClientes/index" class="mas-tile mas-tile--ancha<?= $activeNav === 'clientes' ? ' is-active' : '' ?>">
                <span class="mas-tile__ico mas-tile__ico--mint"><i class="fas fa-address-book" aria-hidden="true"></i></span>
                <span class="mas-tile__txt">Clientes<small>Su historial, notas y etiquetas</small></span>
                <i class="fas fa-chevron-right mas-sheet__flecha" aria-hidden="true"></i>
            </a>
            <a href="<?= BASE_URL ?>/AdminClub/index" class="mas-tile mas-tile--ancha<?= $activeNav === 'club' ? ' is-active' : '' ?>">
                <span class="mas-tile__ico mas-tile__ico--peach"><i class="fas fa-gift" aria-hidden="true"></i></span>
                <span class="mas-tile__txt">Club de clientes<small>La tienda de quienes ya te compraron</small></span>
                <i class="fas fa-chevron-right mas-sheet__flecha" aria-hidden="true"></i>
            </a>
        </div>
        <div class="mas-sheet__lista">
            <a href="<?= BASE_URL ?>/AdminPerfil/index"><i class="fas fa-user-circle" aria-hidden="true"></i><span>Mi perfil</span><i class="fas fa-chevron-right mas-sheet__flecha" aria-hidden="true"></i></a>
            <a href="<?= BASE_URL ?>/AdminConfiguracion/index"><i class="fas fa-sliders" aria-hidden="true"></i><span>Configuración</span><i class="fas fa-chevron-right mas-sheet__flecha" aria-hidden="true"></i></a>
            <a href="<?= BASE_URL ?>/AdminPlantillasWa/index#segEmparejar"><i class="fas fa-link" aria-hidden="true"></i><span>Emparejar productos de Dropi</span><i class="fas fa-chevron-right mas-sheet__flecha" aria-hidden="true"></i></a>
        </div>
        <a href="<?= BASE_URL ?>/Auth/logout" class="mas-sheet__salir js-logout">Cerrar sesión</a>
    </div>
</div>
<?php endif; ?>

<script>
// Al cerrar sesión, vaciar la caché del navegador: puede contener vistas del
// panel con datos de clientes.
(function () {
    if (!('caches' in window)) return;

    // Hay dos enlaces de salir: el del menú lateral (PC) y el de la hoja «Más» (celular).
    Array.prototype.forEach.call(document.querySelectorAll('.js-logout'), function (link) {
        link.addEventListener('click', function (e) {
            e.preventDefault();
            var href = link.href;
            var done = false;
            var go = function () { if (!done) { done = true; window.location.href = href; } };

            setTimeout(go, 700); // no dejar al usuario esperando si algo falla
            caches.keys()
                .then(function (keys) { return Promise.all(keys.map(function (k) { return caches.delete(k); })); })
                .then(go)
                .catch(go);
        });
    });
})();

// Hoja «Más» de la barra de abajo: sube desde abajo; se cierra con la X, tocando el fondo,
// con Escape o con el botón atrás del celular (por eso deja una entrada en el historial).
(function () {
    var btn = document.getElementById('bnMas');
    var hoja = document.getElementById('masSheet');
    if (!btn || !hoja) return;
    var abierta = false;

    function abrir() {
        if (abierta) return;
        abierta = true;
        hoja.classList.add('is-open');
        hoja.setAttribute('aria-hidden', 'false');
        btn.setAttribute('aria-expanded', 'true');
        document.documentElement.classList.add('mas-abierta');
        try { history.pushState({ masSheet: true }, ''); } catch (e) {}
        var primero = hoja.querySelector('.mas-tile');
        if (primero) primero.focus({ preventScroll: true });
    }
    function cerrar(desdeHistorial) {
        if (!abierta) return;
        abierta = false;
        hoja.classList.remove('is-open');
        hoja.setAttribute('aria-hidden', 'true');
        btn.setAttribute('aria-expanded', 'false');
        document.documentElement.classList.remove('mas-abierta');
        btn.focus({ preventScroll: true });
        if (!desdeHistorial && history.state && history.state.masSheet) history.back();
    }

    btn.addEventListener('click', function () { if (abierta) cerrar(); else abrir(); });
    Array.prototype.forEach.call(hoja.querySelectorAll('[data-mas-cerrar]'), function (el) {
        el.addEventListener('click', function () { cerrar(); });
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') cerrar(); });
    window.addEventListener('popstate', function () { cerrar(true); });
    // Al volver atrás desde la sección elegida, el navegador puede restaurar la página tal cual
    // (con la hoja abierta): cerrarla.
    window.addEventListener('pageshow', function (e) { if (e.persisted) cerrar(true); });
})();
</script>
