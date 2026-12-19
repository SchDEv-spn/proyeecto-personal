<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>Admin - Productos</title>
<?php include __DIR__ . '/../partials/_head_app.php'; ?>
<?php include __DIR__ . '/../partials/_head_fonts.php'; ?>
    <link rel="stylesheet" href="<?= asset_url('public/css/admin-unified.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <link rel="stylesheet" href="<?= BASE_URL ?>/public/vendor/dataTables.dataTables.min.css">
</head>

<body>
    <?php
    $productos = $productos ?? [];
    $success   = $success ?? '';

    $usuarioNombre = $_SESSION['usuario_nombre'] ?? 'Admin';
    $usuarioEmail  = $_SESSION['usuario_email'] ?? 'admin@tuempresa.com';

    // KPIs
    $totalProductos = count($productos);
    $activosCount = 0;
    $utilidadAcum = 0.0;

    foreach ($productos as $p) {
        $precioVenta     = (float)($p['precio_venta'] ?? 0);
        $precioProveedor = (float)($p['precio_proveedor'] ?? 0);
        $utilidad        = $precioVenta - $precioProveedor;

        $utilidadAcum += $utilidad;
        if (!empty($p['activo'])) $activosCount++;
    }

    $clubCount      = count(array_filter($productos, static fn($p) => $p['solo_club']));
    $inactivosCount = $totalProductos - $activosCount - $clubCount;
    $utilidadProm   = $totalProductos > 0 ? ($utilidadAcum / $totalProductos) : 0.0;

    // ✅ AJUSTA ESTO a tu carpeta real de imágenes (si guardas solo el nombre del archivo)
    $UPLOADS_BASE = BASE_URL . '/public/uploads/productos/';
    ?>

    <div class="sidebar-overlay" aria-hidden="true"></div>

    <div class="app-shell">

        <?php require __DIR__ . '/../partials/_sidebar.php'; ?>

        <main class="material-main">
            <?php
            // ====== Header variables (para el partial) ======
            $pageTitle = 'Productos';
            $pageSubtitle = 'Gestiona los productos, sus precios y sus landings';

            $showRangeFilter = false;
            $showSearch = true;

            // ✅ mantener searchProductos
            $searchInputId = 'searchProductos';
            $searchPlaceholder = 'Buscar producto…';

            // ✅ CTAs del header (2 botones)
            $headerCtas = [
                [
                    'href'  => BASE_URL . '/AdminProductos/crear',
                    'label' => 'Crear producto',
                    'class' => 'btn-primary',
                    'icon'  => 'fas fa-plus',
                ],
                [
                    'href'  => BASE_URL . '/AdminProductos/importarDropi',
                    'label' => 'Importar de Dropi',
                    'class' => 'btn-detail',
                    'icon'  => 'fas fa-cloud-arrow-down',
                ],
            ];

            require __DIR__ . '/../partials/_header.php';
            ?>

            <section class="material-content">

                <?= alert_success($success) ?>

                <!-- Celular: 4 tarjetas como «Para hoy» (las 3 primeras filtran la lista) -->
                <div class="hoy__grid prod-kpis-cel">
                    <button type="button" class="hoy-card hoy-card--lilac" data-prod-filtro="">
                        <span class="hoy-card__label">Productos</span>
                        <strong class="hoy-card__num"><?= number_format($totalProductos, 0, ',', '.') ?></strong>
                    </button>
                    <button type="button" class="hoy-card hoy-card--mint" data-prod-filtro="activo">
                        <span class="hoy-card__label">Activos</span>
                        <strong class="hoy-card__num"><?= number_format($activosCount, 0, ',', '.') ?></strong>
                    </button>
                    <button type="button" class="hoy-card hoy-card--coral" data-prod-filtro="inactivo">
                        <span class="hoy-card__label">Inactivos</span>
                        <strong class="hoy-card__num"><?= number_format($inactivosCount, 0, ',', '.') ?></strong>
                    </button>
                    <a class="hoy-card hoy-card--sky" href="<?= BASE_URL ?>/AdminPedidos/index?vista=pedidos&amp;rango=mes">
                        <span class="hoy-card__label">Pedidos · 30 días</span>
                        <strong class="hoy-card__num"><?= number_format((int)($pedidos30 ?? 0), 0, ',', '.') ?></strong>
                    </a>
                </div>

                <!-- KPIs (PC) -->
                <div class="stats-grid stats-grid--4col prod-kpis-pc">
                    <div class="stat-card glow-green">
                        <div class="stat-info">
                            <small>Productos Totales</small>
                            <h2><?= number_format($totalProductos, 0, ',', '.') ?></h2>
                            <span class="target">Inventario registrado</span>
                        </div>
                        <i class="fas fa-boxes-stacked stat-icon"></i>
                    </div>

                    <div class="stat-card glow-blue">
                        <div class="stat-info">
                            <small>Activos</small>
                            <h2><?= number_format($activosCount, 0, ',', '.') ?></h2>
                            <span class="target">Visibles al público</span>
                        </div>
                        <i class="fas fa-circle-check stat-icon"></i>
                    </div>

                    <div class="stat-card glow-red">
                        <div class="stat-info">
                            <small>Inactivos</small>
                            <h2><?= number_format($inactivosCount, 0, ',', '.') ?></h2>
                            <span class="target pending">Ocultos / pausados</span>
                        </div>
                        <i class="fas fa-circle-xmark stat-icon"></i>
                    </div>

                    <div class="stat-card glow-purple">
                        <div class="stat-info">
                            <small>Utilidad Promedio (unitaria)</small>
                            <h2>$<?= number_format($utilidadProm, 0, ',', '.') ?></h2>
                            <span class="target">Promedio por producto</span>
                        </div>
                        <i class="fas fa-chart-line stat-icon"></i>
                    </div>
                </div>

                <!-- Tabla productos -->
                <?php if (empty($productos)): ?>
                    <div class="empty-state">
                        <p>No hay productos creados todavía.</p>
                    </div>
                <?php else: ?>
                    <div class="table-container">
                        <div class="table-header">
                            <h2>Listado de productos</h2>
                            <div class="range-btns<?= $clubCount ? ' con-club' : '' ?>" id="filtroEstadoProductos" role="group" aria-label="Filtrar por estado">
                                <button type="button" class="range-btn is-active" data-estado="" aria-pressed="true">Todos <?= number_format($totalProductos, 0, ',', '.') ?></button>
                                <button type="button" class="range-btn" data-estado="activo" aria-pressed="false">Activos <?= number_format($activosCount, 0, ',', '.') ?></button>
                                <button type="button" class="range-btn" data-estado="inactivo" aria-pressed="false">Inactivos <?= number_format($inactivosCount, 0, ',', '.') ?></button>
                                <?php if ($clubCount): ?><button type="button" class="range-btn" data-estado="club" aria-pressed="false">Club <?= number_format($clubCount, 0, ',', '.') ?></button><?php endif; ?>
                            </div>
                        </div>
                        <!-- En celulares angostos el buscador de arriba se esconde: aquí queda a mano -->
                        <form class="buscador prod-buscar-cel" data-buscador role="search">
                            <input type="search" id="searchProductosCel" placeholder="Buscar producto…" aria-label="Buscar producto" autocomplete="off" enterkeyhint="search">
                            <button type="submit" class="buscador__btn" aria-label="Buscar"><i class="fas fa-search" aria-hidden="true"></i></button>
                        </form>
                        <div class="dt-table-wrap">
                            <table id="tablaProductos" class="pedidos-dt" style="width:100%">
                                <thead>
                                    <tr>
                                        <th>Producto</th>
                                        <th>Precio</th>
                                        <th>Utilidad</th>
                                        <th>Estado</th>
                                        <th><span class="vh">Acciones</span></th>
                                        <th>Grupo</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($productos as $p):
                                    $precioVenta     = (float)($p['precio_venta'] ?? 0);
                                    $precioProveedor = (float)($p['precio_proveedor'] ?? 0);
                                    $utilidad        = $precioVenta - $precioProveedor;
                                    $slug            = $p['slug'] ?? '';
                                    $activo          = !empty($p['activo']);
                                    $soloClub        = $p['solo_club'];
                                    $landingUrl      = $slug !== ''
                                        ? BASE_URL . '/producto/' . urlencode($slug)
                                        : BASE_URL . '/Landing/index?producto_id=' . urlencode($p['id']);
                                    $landingUrlAbs   = 'https://' . ($_SERVER['HTTP_HOST'] ?? '') . $landingUrl;

                                    $nombreConfirm = htmlspecialchars(addslashes($p['nombre'] ?? ''), ENT_QUOTES, 'UTF-8');
                                    $nombre        = htmlspecialchars($p['nombre'] ?? '', ENT_QUOTES, 'UTF-8');
                                    $idProd        = (int)($p['id'] ?? 0);
                                    $margen        = $precioVenta > 0 ? (int)round($utilidad / $precioVenta * 100) : null;

                                    $imgRaw = trim((string)($p['imagen_principal'] ?? ''));
                                    $imgSrc = '';
                                    if ($imgRaw !== '') {
                                        if (preg_match('#^https?://#i', $imgRaw)) {
                                            $imgSrc = $imgRaw;
                                        } elseif ($imgRaw[0] === '/') {
                                            $imgSrc = $imgRaw;
                                        } elseif (stripos($imgRaw, 'uploads/') !== false || stripos($imgRaw, 'public/') !== false) {
                                            $imgSrc = BASE_URL . '/' . ltrim($imgRaw, '/');
                                        } else {
                                            $imgSrc = $UPLOADS_BASE . $imgRaw;
                                        }
                                    }
                                ?>
                                    <tr>
                                        <td data-order="<?= $nombre ?>">
                                            <div class="prod-celda">
                                                <?php if ($imgSrc !== ''): ?>
                                                    <img src="<?= htmlspecialchars($imgSrc) ?>"
                                                         alt=""
                                                         loading="lazy"
                                                         class="prod-thumb"
                                                         onerror="this.outerHTML='&lt;span class=&quot;prod-thumb prod-thumb--empty&quot;&gt;&lt;i class=&quot;fas fa-image&quot;&gt;&lt;/i&gt;&lt;/span&gt;'">
                                                <?php else: ?>
                                                    <span class="prod-thumb prod-thumb--empty"><i class="fas fa-image"></i></span>
                                                <?php endif; ?>
                                                <span class="prod-celda__texto">
                                                    <strong><?= $nombre ?></strong>
                                                    <?php if ($activo && $p['en_club']): ?><span class="club-tag"><i class="fas fa-gift" aria-hidden="true"></i>También en el club</span><?php endif; ?>
                                                    <?php if ($slug !== '' && !$soloClub): ?>
                                                        <small class="dt-cell-sub">/<?= htmlspecialchars($slug) ?></small>
                                                    <?php endif; ?>
                                                </span>
                                            </div>
                                        </td>

                                        <td data-order="<?= $precioVenta ?>">
                                            <span class="prod-precio">$<?= number_format($precioVenta, 0, ',', '.') ?></span>
                                            <small class="dt-cell-sub">proveedor $<?= number_format($precioProveedor, 0, ',', '.') ?></small>
                                        </td>

                                        <td data-order="<?= $utilidad ?>">
                                            <span class="profit-tag<?= $utilidad < 0 ? ' profit-tag--mal' : '' ?>">$<?= number_format($utilidad, 0, ',', '.') ?></span>
                                            <?php if ($margen !== null): ?>
                                                <span class="prod-margen<?= $utilidad < 0 ? ' prod-margen--mal' : '' ?>" title="Utilidad sobre el precio de venta"><?= $margen ?>&nbsp;%</span>
                                            <?php endif; ?>
                                        </td>

                                        <?php $bien = $soloClub ? $p['en_club'] : $activo; ?>
                                        <td data-search="<?= $soloClub ? 'club' : ($activo ? 'activo' : 'inactivo') ?>" data-order="<?= $bien ? 1 : 0 ?>">
                                            <span class="prod-estado<?= $bien ? '' : ' prod-estado--no' ?>"><?= $soloClub ? ($bien ? 'A la vista' : 'Oculto') : ($bien ? 'Activo' : 'Inactivo') ?></span>
                                        </td>

                                        <td>
                                            <div class="prod-acciones">
                                                <?php if ($soloClub): ?>
                                                <a href="<?= BASE_URL ?>/AdminClub/index?tab=productos&amp;medios=<?= $idProd ?>"
                                                   class="prod-btn prod-btn--principal"
                                                   aria-label="Fotos, video y descripción de <?= $nombre ?>">
                                                    <i class="far fa-image" aria-hidden="true"></i>
                                                    <span class="solo-ancho">Fotos y texto</span><span class="solo-cel">Fotos</span>
                                                </a>
                                                <?php else: ?>
                                                <a href="<?= BASE_URL ?>/AdminLanding/index?producto_id=<?= $idProd ?>"
                                                   class="prod-btn prod-btn--principal"
                                                   aria-label="Editar página de <?= $nombre ?>">
                                                    <i class="fas fa-layer-group" aria-hidden="true"></i>
                                                    <span class="solo-ancho">Editar página</span><span class="solo-cel">Página</span>
                                                </a>
                                                <?php endif; ?>
                                                <a href="<?= BASE_URL ?>/AdminProductos/editar?id=<?= $idProd ?>"
                                                   class="prod-btn"
                                                   aria-label="Producto: editar <?= $nombre ?>"><span class="solo-ancho">Producto</span><span class="solo-cel">Editar</span></a>
                                                <?php if ($activo): /* apagada, el enlace no le abre a nadie */ ?>
                                                <button type="button"
                                                        class="prod-ico js-copy"
                                                        data-copy="<?= htmlspecialchars($landingUrlAbs) ?>"
                                                        title="Copiar el enlace para anuncios"
                                                        aria-label="Copiar el enlace para anuncios de <?= $nombre ?>">
                                                    <i class="fas fa-link" aria-hidden="true"></i><span class="solo-cel">Copiar link</span>
                                                </button>
                                                <?php endif; ?>
                                                <?php if (!$soloClub): ?>
                                                <a href="<?= htmlspecialchars($landingUrl) ?>"
                                                   target="_blank" rel="noopener"
                                                   class="prod-ico"
                                                   title="<?= $activo ? 'Ver la página' : 'Ver la página (apagada: solo la ves tú)' ?>"
                                                   aria-label="Ver la página de <?= $nombre ?>">
                                                    <i class="fas fa-up-right-from-square" aria-hidden="true"></i>
                                                </a>
                                                <?php elseif ($p['en_club']): ?>
                                                <a href="<?= BASE_URL ?>/club/vista/producto/<?= $idProd ?>" target="_blank" rel="noopener" class="prod-ico"
                                                   title="Verlo en la tienda del club" aria-label="Ver en la tienda del club: <?= $nombre ?>">
                                                    <i class="fas fa-up-right-from-square" aria-hidden="true"></i>
                                                </a>
                                                <?php endif; ?>
                                                <button type="button"
                                                        class="prod-ico prod-mas"
                                                        popovertarget="prodMas<?= $idProd ?>"
                                                        title="Más opciones"
                                                        aria-label="Más opciones de <?= $nombre ?>">
                                                    <i class="fas fa-ellipsis" aria-hidden="true"></i>
                                                </button>
                                                <div id="prodMas<?= $idProd ?>" class="prod-menu" popover>
                                                    <?php if ($soloClub): ?><a class="prod-menu__ir" href="<?= BASE_URL ?>/AdminLanding/index?producto_id=<?= $idProd ?>"><i class="fas fa-layer-group" aria-hidden="true"></i><span>Editar su página<small>Hoy está apagada</small></span></a><?php endif; ?>
                                                    <form method="POST"
                                                          action="<?= BASE_URL ?>/AdminProductos/eliminar"
                                                          onsubmit="return confirm('¿Eliminar &quot;<?= $nombreConfirm ?>&quot;? Esto borra también su landing. Esta acción no se puede deshacer.');">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="id" value="<?= $idProd ?>">
                                                        <button type="submit" class="prod-menu__borrar">
                                                            <i class="fas fa-trash" aria-hidden="true"></i>
                                                            <span>Eliminar producto<small>Borra también su página</small></span>
                                                        </button>
                                                    </form>
                                                </div>
                                            </div>
                                        </td>
                                        <td><?= $soloClub ? 1 : 0 ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                <?php endif; ?>

            </section>
        </main>
    </div>

    <!-- jQuery (requerido por DataTables CDN) -->
    <script src="<?= BASE_URL ?>/public/vendor/jquery-3.7.1.slim.min.js"></script>
    <!-- DataTables -->
    <script src="<?= BASE_URL ?>/public/vendor/dataTables.min.js"></script>
    <script src="<?= asset_url('public/js/modal-a11y.js') ?>"></script>
    <script src="<?= asset_url('public/js/funciones.js') ?>"></script>
    <script>
    (function () {
        if (!document.getElementById('tablaProductos')) return;

        // El título de cada grupo, delante de su primera fila. Si no hay productos solo del club, no hay títulos.
        var hayClub = !!document.querySelector('#filtroEstadoProductos [data-estado="club"]');
        function grupos() {
            if (!hayClub) return;
            var api = this.api(), antes = null, cuantos = [0, 0];
            api.column(5, { search: 'applied' }).data().each(function (g) { cuantos[+g]++; });
            api.rows({ page: 'current' }).every(function () {
                var g = +this.data()[5], tr, td, t, n;
                if (g === antes) return;
                antes = g;
                tr = document.createElement('tr'); td = document.createElement('td'); t = document.createElement('h3'); n = document.createElement('small');
                tr.className = 'prod-grupo';
                td.colSpan = 5;
                t.textContent = (g ? 'Club de clientes' : 'Tus productos') + ' ';
                n.textContent = cuantos[g];
                t.appendChild(n);
                td.appendChild(t);
                if (g) {
                    var a = document.createElement('a');
                    a.href = '<?= BASE_URL ?>/AdminClub/index';
                    a.textContent = 'Abrir el club';
                    td.appendChild(a);
                }
                tr.appendChild(td);
                this.node().parentNode.insertBefore(tr, this.node());
            });
        }

        var table = new DataTable('#tablaProductos', {
            pageLength: 25,
            autoWidth: false,
            order: [[0, 'asc']],
            orderFixed: [5, 'asc'],   // primero los tuyos, después los del club; dentro de cada grupo, el orden elegido
            columnDefs: [
                { orderable: false, targets: [4] },
                { visible: false, searchable: false, targets: [5] }
            ],
            drawCallback: grupos,
            language: {
                search: '', searchPlaceholder: 'Buscar…',
                info: '_TOTAL_ productos', infoEmpty: 'Sin productos',
                infoFiltered: '(de _MAX_)',
                zeroRecords: 'Ningún producto coincide. Prueba con otro nombre o cambia el filtro.',
                emptyTable: 'Sin productos registrados.',
                paginate: { first:'«', last:'»', next:'›', previous:'‹' }
            },
            dom: 't<"dt-bottom"ip>'
        });

        ['searchProductos', 'searchProductosCel'].forEach(function (id) {
            var caja = document.getElementById(id);
            if (!caja) return;
            caja.addEventListener('input', function () {
                table.search(this.value).draw();
            });
        });

        // Filtro Todos / Activos / Inactivos (búsqueda exacta sobre la columna Estado)
        var filtro = document.getElementById('filtroEstadoProductos');
        if (filtro) {
            filtro.addEventListener('click', function (e) {
                var boton = e.target.closest('.range-btn');
                if (!boton) return;
                filtro.querySelectorAll('.range-btn').forEach(function (b) {
                    var esteEs = b === boton;
                    b.classList.toggle('is-active', esteEs);
                    b.setAttribute('aria-pressed', esteEs ? 'true' : 'false');
                });
                var estado = boton.dataset.estado;
                table.column(3).search(estado ? '^' + estado + '$' : '', { regex: true, smart: false }).draw();
            });
        }
        // Celular: las tarjetas Productos / Activos / Inactivos hacen lo mismo que las pestañas
        document.querySelectorAll('[data-prod-filtro]').forEach(function (t) {
            t.addEventListener('click', function () {
                var b = filtro && filtro.querySelector('.range-btn[data-estado="' + t.dataset.prodFiltro + '"]');
                if (b) { b.click(); b.scrollIntoView({ behavior: 'smooth', block: 'start' }); }
            });
        });

        // Menú «⋯»: se abre pegado a su botón y lo sigue al desplazar la página
        function colocar(menu) {
            var boton = document.querySelector('[popovertarget="' + menu.id + '"]');
            if (!boton) return;
            var r = boton.getBoundingClientRect();
            var arriba = r.bottom + 6 + menu.offsetHeight > window.innerHeight;
            menu.style.top = (arriba ? r.top - 6 - menu.offsetHeight : r.bottom + 6) + 'px';
            menu.style.left = Math.max(8, r.right - menu.offsetWidth) + 'px';
        }
        document.getElementById('tablaProductos').addEventListener('click', function (e) {
            var boton = e.target.closest('.prod-mas');
            if (!boton) return;
            var menu = document.getElementById(boton.getAttribute('popovertarget'));
            if (!menu || !menu.togglePopover) return;
            e.preventDefault(); // se abre desde aquí para colocarlo antes de que se pinte
            menu.togglePopover();
            if (menu.matches(':popover-open')) colocar(menu);
        });
        function recolocar() {
            document.querySelectorAll('.prod-menu').forEach(function (menu) {
                if (menu.togglePopover && menu.matches(':popover-open')) colocar(menu);
            });
        }
        window.addEventListener('scroll', recolocar, { capture: true, passive: true });
        window.addEventListener('resize', recolocar);
    })();
    </script>
</body>

</html>