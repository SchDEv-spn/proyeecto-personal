<?php
/* Metas comunes del panel para que se comporte como app al instalarlo en la pantalla de inicio
   del celular: pantalla completa (manifest standalone + metas de iPhone), ícono, color de la barra
   del sistema y el service worker. viewport-fit=cover deja usar env(safe-area-inset-*) para que la
   barra de abajo no quede debajo de la raya del iPhone. */
?>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <link rel="manifest" href="<?= BASE_URL ?>/public/manifest.php">
    <meta name="theme-color" content="#0E4B39">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="default">
    <meta name="apple-mobile-web-app-title" content="Promociones">
    <link rel="apple-touch-icon" href="<?= BASE_URL ?>/public/icons/tienda-192.png">
    <script>if('serviceWorker' in navigator) navigator.serviceWorker.register('<?= BASE_URL ?>/sw.js');</script>
