<?php
$usuarioNombre   = $usuarioNombre ?? 'Admin';
$pageTitle       = $pageTitle ?? "¡Hola, {$usuarioNombre}!";
$pageSubtitle    = $pageSubtitle ?? 'Revisa y gestiona los pedidos de hoy';

$showRangeFilter = $showRangeFilter ?? true;
$showSearch      = $showSearch ?? true;

$searchInputId = $searchInputId ?? 'searchPedidos';
$searchPlaceholder = $searchPlaceholder ?? 'Buscar por cliente, teléfono, ciudad, producto, estado, ID...';

$headerCtas = $headerCtas ?? [];
if (!empty($headerCta) && empty($headerCtas)) {
    $headerCtas = [$headerCta];
}
?>

<script>
window.__CSRF__ = '<?= htmlspecialchars(csrf_token(), ENT_QUOTES) ?>';
window.BASE_URL = '<?= BASE_URL ?>';
// Buscadores que filtran mientras se escribe ([data-buscador]): la lupa no recarga la página. Vacío, pone el cursor
// en el campo; con texto, en el celular esconde el teclado para ver los resultados.
document.addEventListener('submit', function (e) {
    if (!e.target.hasAttribute('data-buscador')) return;
    e.preventDefault();
    var campo = e.target.querySelector('input');
    if (!campo.value.trim()) campo.focus();
    else if (window.matchMedia('(pointer: coarse)').matches) campo.blur();
});
</script>

<header class="material-header">
    <div class="header-greeting header-greeting--with-menu">
        <button class="btn-menu" id="btnMenu" aria-label="Abrir menú" aria-expanded="false">
            <i class="fas fa-bars"></i>
        </button>

        <div>
            <?php if (!empty($pageTitleMovil)): /* título corto para el celular (la barra de abajo ya dice dónde estás) */ ?>
            <h1><span class="hdr-pc"><?= htmlspecialchars($pageTitle) ?></span><span class="hdr-movil"><?= htmlspecialchars($pageTitleMovil) ?></span></h1>
            <p><span class="hdr-pc"><?= htmlspecialchars($pageSubtitle) ?></span><span class="hdr-movil"><?= htmlspecialchars($pageSubtitleMovil ?? $pageSubtitle) ?></span></p>
            <?php else: ?>
            <h1><?= htmlspecialchars($pageTitle) ?></h1>
            <p><?= htmlspecialchars($pageSubtitle) ?></p>
            <?php endif; ?>
        </div>
    </div>

    <div class="header-actions">

        <?php if ($showRangeFilter): ?>
            <div class="range-filter" data-range-filter>
                <button class="range-btn" id="rangeBtn" type="button" aria-expanded="false">
                    <i class="fa-regular fa-calendar"></i>
                    <span class="range-btn__label" id="rangeLabel">Este mes</span>
                    <i class="fa-solid fa-chevron-down range-btn__chev"></i>
                </button>

                <div class="range-menu" id="rangeMenu" role="menu" hidden>
                    <button type="button" class="range-item" data-range="today" role="menuitem">Hoy</button>
                    <button type="button" class="range-item" data-range="yesterday" role="menuitem">Ayer</button>
                    <button type="button" class="range-item" data-range="week" role="menuitem">Esta semana</button>
                    <button type="button" class="range-item is-active" data-range="month" role="menuitem">Este mes</button>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($showSearch): ?>
            <form class="buscador" data-buscador role="search">
                <input
                    id="<?= htmlspecialchars($searchInputId) ?>"
                    type="search"
                    placeholder="<?= htmlspecialchars($searchPlaceholder) ?>"
                    aria-label="<?= htmlspecialchars($searchPlaceholder) ?>"
                    autocomplete="off"
                >
                <button type="submit" class="buscador__btn" aria-label="Buscar"><i class="fas fa-search" aria-hidden="true"></i></button>
            </form>
        <?php endif; ?>

        <!-- Usuario -->
        <div class="header-user" id="headerUser">
            <img class="header-user__avatar"
                 src="<?= BASE_URL ?>/public/img/admi/1.jpg"
                 alt="<?= htmlspecialchars($usuarioNombre) ?>">
            <div class="header-user__info">
                <strong><?= htmlspecialchars($usuarioNombre) ?></strong>
                <small><?= htmlspecialchars($usuarioEmail ?? '') ?></small>
            </div>
        </div>

        <!-- Campana de notificaciones -->
        <div class="notif-wrap" id="notifWrap">
            <button class="notif-bell" id="notifBell" type="button"
                    aria-label="Notificaciones" aria-expanded="false"
                    aria-controls="notifDropdown">
                <i class="fas fa-bell"></i>
                <span class="notif-badge" id="notifBadge" aria-live="polite"></span>
            </button>

            <div class="notif-dropdown" id="notifDropdown" aria-hidden="true" hidden>
                <div class="notif-dropdown-head">
                    <span>Notificaciones</span>
                    <button class="notif-clear" id="notifClear" type="button">Marcar leídas</button>
                </div>
                <ul class="notif-list" id="notifList" role="list">
                    <li class="notif-item-empty">Sin notificaciones nuevas.</li>
                </ul>
                <a href="<?= BASE_URL ?>/AdminPedidos/index" class="notif-dropdown-foot">
                    Ver todos los pedidos →
                </a>
            </div>
        </div>

        <?php if (!empty($headerCtas)): ?>
            <?php foreach ($headerCtas as $cta): ?>
                <?php
                $href    = $cta['href']    ?? '#';
                $label   = $cta['label']   ?? '';
                $class   = $cta['class']   ?? 'btn-detail';
                $icon    = $cta['icon']    ?? '';
                $target  = $cta['target']  ?? '';
                $rel     = $cta['rel']     ?? '';
                $onclick = $cta['onclick'] ?? '';
                ?>
                <a href="<?= htmlspecialchars($href) ?>"
                   class="<?= htmlspecialchars($class) ?>"
                   <?= $target  ? 'target="' . htmlspecialchars($target)  . '"' : '' ?>
                   <?= $rel     ? 'rel="'    . htmlspecialchars($rel)     . '"' : '' ?>
                   <?= $onclick ? 'onclick="' . htmlspecialchars($onclick) . '"' : '' ?>>
                    <?php if ($icon): ?>
                        <i class="fas <?= htmlspecialchars($icon) ?>" aria-hidden="true"></i>
                    <?php endif; ?>
                    <?= htmlspecialchars($label) ?>
                </a>
            <?php endforeach; ?>
        <?php endif; ?>

    </div>
</header>

<?php require __DIR__ . '/_avisos_hoja.php'; /* hoja de la campana en el celular */ ?>
