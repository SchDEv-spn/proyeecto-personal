<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>Admin - Importar de Dropi</title>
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
    $errores    = $errores    ?? [];
    $q          = $q          ?? '';
    $resultados = $resultados ?? null;
    $conectado  = $conectado  ?? false;

    $usuarioNombre = $_SESSION['usuario_nombre'] ?? 'Admin';
    $usuarioEmail  = $_SESSION['usuario_email']  ?? 'admin@tuempresa.com';
?>

<div class="sidebar-overlay" aria-hidden="true"></div>

<div class="app-shell">

    <?php require __DIR__ . '/../partials/_sidebar.php'; ?>

    <main class="material-main">
        <?php
            $pageTitle    = 'Importar de Dropi';
            $pageSubtitle = 'Busca un producto de tu Dropi y crea el tuyo con sus datos';
            $showRangeFilter = false;
            $showSearch      = false;
            $headerCtas = [[
                'href'  => BASE_URL . '/AdminProductos/index',
                'label' => 'Volver',
                'class' => 'btn-detail',
                'icon'  => 'fa-arrow-left',
            ]];
            require __DIR__ . '/../partials/_header.php';
        ?>

        <section class="material-content">

            <?= alert_error($errores) ?>

            <?php if (!$conectado): ?>
            <!-- ═══════════════════════════════════════════
                 SIN CONEXIÓN: la misma de Seguimiento
            ═══════════════════════════════════════════ -->
            <div class="panel" style="margin-bottom:var(--sp-5)">
                <div class="panel__head">
                    <h2><i class="fas fa-plug" aria-hidden="true"></i> Conexión con Dropi</h2>
                </div>
                <div class="panel__body">
                    <p class="help" style="margin:0 0 var(--sp-3)">
                        Para buscar en Dropi hay que conectar tu cuenta una vez. Es la misma conexión
                        que actualiza las guías en Seguimiento: si ya la hiciste allá, aquí también sirve.
                    </p>
                    <a href="<?= BASE_URL ?>/AdminDropiMcp/conectar" class="btn-primary">
                        <i class="fas fa-bolt"></i> Conectar Dropi
                    </a>
                </div>
            </div>
            <?php else: ?>

            <!-- ═══════════════════════════════════════════
                 BUSCAR EN DROPI (MCP, solo lectura)
            ═══════════════════════════════════════════ -->
            <div class="panel" style="margin-bottom:var(--sp-5)">
                <div class="panel__head">
                    <h2><i class="fas fa-magnifying-glass" aria-hidden="true"></i> Buscar en Dropi</h2>
                    <span class="chip"><i class="fas fa-circle-check"></i> Conectado</span>
                </div>
                <div class="panel__body">
                    <form action="<?= BASE_URL ?>/AdminProductos/importarDropi" method="GET" class="dropi-buscar">
                        <label for="q" class="sr-only">Nombre del producto</label>
                        <input type="search" id="q" name="q" class="form-input" required autofocus
                               value="<?= htmlspecialchars($q) ?>" placeholder="Escribe una palabra del nombre, ej: bolso">
                        <button type="submit" class="btn-primary"><i class="fas fa-search"></i> Buscar</button>
                    </form>
                    <small class="help">Busca la palabra tal cual dentro del nombre del producto en Dropi. Mejor una sola palabra.</small>
                    <form action="<?= BASE_URL ?>/AdminProductos/buscarDropi" method="POST" class="dropi-buscar dropi-buscar--id">
                        <?= csrf_field() ?>
                        <label for="dropi_product_id" class="sr-only">ID del producto en Dropi</label>
                        <input type="text" id="dropi_product_id" name="dropi_product_id" class="form-input" required
                               inputmode="numeric" placeholder="O pega el ID del producto (o su enlace de Dropi)">
                        <button type="submit" class="btn-detail"><i class="fas fa-hashtag"></i> Traer por ID</button>
                    </form>
                    <small class="help">El ID sale en el enlace del producto en Dropi. Puede tardar unos segundos: Dropi no deja buscar por ID directo y hay que recorrer el catálogo.</small>
                </div>
            </div>

            <?php if (is_array($resultados)): ?>
                <?php if (!$resultados): ?>
                    <div class="panel"><div class="panel__body">
                        <p class="help" style="margin:0">Dropi no encontró productos con «<?= htmlspecialchars($q) ?>». Prueba con otra palabra.</p>
                    </div></div>
                <?php else: ?>
                    <div class="dropi-res">
                    <?php foreach ($resultados as $p): ?>
                        <article class="dropi-res__item panel">
                            <div class="dropi-res__foto">
                                <?php if ($p['foto'] !== ''): ?>
                                    <img src="<?= htmlspecialchars($p['foto']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer">
                                <?php else: ?>
                                    <i class="fas fa-image" aria-hidden="true"></i>
                                <?php endif; ?>
                            </div>
                            <div class="dropi-res__body">
                                <h3 class="dropi-res__nombre"><?= htmlspecialchars($p['nombre']) ?></h3>
                                <p class="dropi-res__datos">
                                    ID <?= (int)$p['id'] ?>
                                    <?php if ($p['costo'] > 0): ?> · Te cuesta <b>$<?= number_format($p['costo'], 0, ',', '.') ?></b><?php endif; ?>
                                    <?php if ($p['sugerido'] > 0): ?> · Sugerido $<?= number_format($p['sugerido'], 0, ',', '.') ?><?php endif; ?>
                                    <?php if ($p['stock'] !== null): ?> · Stock <?= (int)$p['stock'] ?><?php endif; ?>
                                </p>
                                <?php if ($p['variaciones']): ?>
                                    <p class="dropi-res__datos"><?= count($p['variaciones']) ?> variante(s):
                                        <?= htmlspecialchars(implode(', ', array_map(fn($v) => $v['etiqueta'] . ($v['stock'] === 0 ? ' (sin stock)' : ''), $p['variaciones']))) ?></p>
                                <?php endif; ?>
                                <?php if ($p['descripcion'] !== ''): ?>
                                    <p class="dropi-res__desc"><?= htmlspecialchars(mb_strimwidth($p['descripcion'], 0, 180, '…')) ?></p>
                                <?php endif; ?>
                                <form action="<?= BASE_URL ?>/AdminProductos/buscarDropi" method="POST">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="dropi_product_id" value="<?= (int)$p['id'] ?>">
                                    <input type="hidden" name="q" value="<?= htmlspecialchars($q) ?>">
                                    <button type="submit" class="btn-primary btn-primary--sm"><i class="fas fa-plus"></i> Crear producto con esto</button>
                                </form>
                                <details class="dropi-res__crudo">
                                    <summary>Ver todo lo que trajo Dropi</summary>
                                    <pre><?= htmlspecialchars(mb_substr(json_encode($p['crudo'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 6000)) ?></pre>
                                </details>
                            </div>
                        </article>
                    <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php endif; ?>
            <?php endif; ?>

        </section>
    </main>

</div>

</body>
</html>
