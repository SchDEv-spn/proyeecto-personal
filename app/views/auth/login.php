<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <title>Acceso al panel</title>
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="manifest" href="<?= BASE_URL ?>/public/manifest.php">
  <meta name="theme-color" content="#0E4B39">
  <?php include __DIR__ . '/../admin/partials/_head_fonts.php'; ?>
  <link rel="stylesheet" href="<?= asset_url('public/css/login.css') ?>">
  <script>if('serviceWorker' in navigator) navigator.serviceWorker.register('<?= BASE_URL ?>/sw.js');</script>
</head>

<body class="login-body">

<?php
$errores = $errores ?? [];
$old     = $old     ?? [];
?>

<main class="login-shell">
  <section class="login-card" aria-label="Formulario de inicio de sesión">

    <header class="login-header">
      <div class="login-brand">
        <span class="brand-pill">
          <span class="dot"></span>
          FEDORA ULTIMATE
        </span>
      </div>

      <h1>Iniciar sesión</h1>
      <p><?= !empty($vieneDeAviso) ? 'Entra para ver el pedido.' : 'Ingresa tus credenciales para acceder al panel de administración.' ?></p>
    </header>

    <?= alert_error($errores ?? []) ?>

    <form action="<?= BASE_URL ?>/Auth/procesar" method="POST" class="login-form" autocomplete="on">
      <?= csrf_field() ?>

      <div class="admin-form-group">
        <label for="email">Correo electrónico</label>
        <div class="input-wrap">
          <span class="input-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg></span>
          <input
            type="email"
            id="email"
            name="email"
            value="<?= htmlspecialchars($old['email'] ?? '') ?>"
            placeholder="correo@dominio.com"
            autocomplete="email"
            required
          >
        </div>
      </div>

      <div class="admin-form-group">
        <label for="password">Contraseña</label>
        <div class="input-wrap">
          <span class="input-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg></span>
          <input
            type="password"
            id="password"
            name="password"
            placeholder="••••••••"
            autocomplete="current-password"
            required
          >
        </div>
      </div>

      <label class="login-recordar">
        <input type="checkbox" name="recordar" value="1" checked>
        <span>
          <b>Mantener sesión iniciada en este dispositivo</b>
          <small>Por 90 días. Desmárcalo si este no es tu equipo.</small>
        </span>
      </label>

      <div class="admin-form-actions">
        <button type="submit" class="btn-estado btn-estado--full">
          Entrar
        </button>
      </div>

      <div class="login-footer">
        <small>Acceso restringido. Si no tienes permisos, contacta al administrador.</small>
      </div>

    </form>
  </section>
</main>

</body>
</html>
