<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="UTF-8">
    <title>Club de clientes</title>
<?php include __DIR__ . '/../partials/_head_app.php'; ?>
<?php include __DIR__ . '/../partials/_head_fonts.php'; ?>
    <link rel="stylesheet" href="<?= asset_url('public/css/admin-unified.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
</head>

<body>
<?php
    $usuarioNombre = $_SESSION['usuario_nombre'] ?? 'Admin';
    $usuarioEmail  = $_SESSION['usuario_email']  ?? '';
?>

<div class="sidebar-overlay" aria-hidden="true"></div>

<div class="app-shell">

    <?php require __DIR__ . '/../partials/_sidebar.php'; ?>

    <main class="material-main">
        <?php
            $pageTitle    = 'Club de clientes';
            $pageSubtitle = 'La tienda de quienes ya te compraron';
            $showRangeFilter = false;
            $showSearch      = false;
            $headerCtas = [];
            require __DIR__ . '/../partials/_header.php';
        ?>

        <section class="material-content club">
            <div id="clubAvisos" aria-live="polite"><?= alert_success($ok ?? '') ?><?= alert_error($errores ?? [], 'No se pudo') ?></div>
            <div id="clubContenido" class="club__contenido" data-dropi="<?= BASE_URL ?>/AdminClub/dropi"><?php require __DIR__ . '/_contenido.php'; ?></div>
        </section>
    </main>
</div>

<script src="<?= asset_url('public/js/admin-club.js') ?>"></script>
<script src="<?= asset_url('public/js/modal-a11y.js') ?>"></script>
</body>

</html>
