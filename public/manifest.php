<?php
$cfg = require __DIR__ . '/../app/config/config.php';
$base = rtrim($cfg['base_url'] ?? '', '/');

header('Content-Type: application/manifest+json');
echo json_encode([
    'name'             => 'Tienda Promociones Colombia',
    'short_name'       => 'Promociones',
    'description'      => 'Panel de gestión de pedidos y productos',
    'id'               => $base . '/AdminPedidos/index',
    'start_url'        => $base . '/AdminPedidos/index',
    // Sin scope, el navegador lo toma de la carpeta del start_url (/AdminPedidos/) y al pasar a
    // Productos o Seguimiento la app instalada mostraba la barra del navegador.
    'scope'            => $base . '/',
    'display'          => 'standalone',
    'orientation'      => 'portrait',
    'background_color' => '#EAF0E8',
    'theme_color'      => '#0E4B39',
    'icons'            => [
        [
            'src'     => $base . '/public/icons/tienda-192.png',
            'sizes'   => '192x192',
            'type'    => 'image/png',
            'purpose' => 'any maskable',
        ],
        [
            'src'     => $base . '/public/icons/tienda-512.png',
            'sizes'   => '512x512',
            'type'    => 'image/png',
            'purpose' => 'any maskable',
        ],
    ],
], JSON_UNESCAPED_SLASHES);
