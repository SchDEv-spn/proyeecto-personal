<?php
/**
 * Cabeza de las pantallas del club y lo que comparten: $pesos, $e, $ico, $foto, $fecha. La cierra _pie.php.
 * Espera $titulo. El contenido va dentro de <main id="club">, que es lo que club.js cambia sin recargar.
 */
$e     = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$pesos = static fn(int $n) => '$' . number_format($n, 0, ',', '.');
$articulos = static fn(int $n) => $n . ($n === 1 ? ' artículo' : ' artículos');
$fecha = static function (string $f): string {
    $meses = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    return (int)date('j', strtotime($f)) . ' de ' . $meses[(int)date('n', strtotime($f))];
};
$ico = static function (string $cual): string {
    $d = [
        'ok'      => '<path d="M5 12l5 5 9-10"/>',
        'atras'   => '<path d="M15 5l-7 7 7 7"/>',
        'mas'     => '<path d="M12 5v14M5 12h14"/>',
        'regalo'  => '<rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13M19 12v7a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2v-7"/><path d="M7.5 8a2.5 2.5 0 0 1 0-5C11 3 12 8 12 8s1-5 4.5-5a2.5 2.5 0 0 1 0 5"/>',
        'camion'  => '<path d="M3 6h11v10H3zM14 9h4l3 3v4h-7"/><circle cx="7" cy="17.5" r="1.8"/><circle cx="17" cy="17.5" r="1.8"/>',
        'billete' => '<rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/>',
        'escudo'  => '<path d="M12 3l8 3v6c0 4.5-3.4 8-8 9-4.6-1-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
        'chat'    => '<path d="M4 20l1.3-4A8 8 0 1 1 8 18.7z"/>',
        'play'    => '<path d="M8 5v14l11-7z" fill="currentColor" stroke="none"/>',
        'foto'    => '<rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="10" r="1.6"/><path d="M21 16l-5-5-8 8"/>',
    ];
    return '<svg class="ico" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $d[$cual] . '</svg>';
};
$foto = static function (string $url, string $alt, bool $pronto = false) use ($e, $ico): string {
    if ($url === '') return '<span class="foto foto--no">' . $ico('foto') . '</span>';
    return '<img class="foto" src="' . $e($url) . '" alt="' . $e($alt) . '"' . ($pronto ? '' : ' loading="lazy"') . ' decoding="async">';
};
$vivo     = $a['regalo'] === 'vivo' && $reglas['regalo'] + ($reglas['extra_max'] > 0 ? $reglas['extra'] : 0) > 0;
// El precio de un producto. Manda lo que de verdad paga si lo agrega ahora: el regalo completo si es el primero,
// el descuento por artículo extra si ya lleva algo, o el precio normal si ya no hay más descuento.
// $ya = ya está en el pedido y aquí no se ofrece otro; $otro = ya está y se ofrece llevar otro.
$precio = static function (int $normal, bool $ya = false, bool $otro = false) use ($pesos, $ico, $cuentas): string {
    if ($ya && $cuentas['descuento'] > 0 && $cuentas['articulos'] > 1) { // el descuento es de todo el pedido: no se reparte por producto
        return '<p class="precio precio--ya"><strong>' . $pesos($normal) . '</strong><span>Tu descuento ya está en el pedido</span></p>';
    }
    $ahorra = min($normal, $ya ? $cuentas['descuento'] : $cuentas['proximo']);
    $titulo = $otro ? 'Si llevas otro, te sale en' : ($cuentas['articulos'] > 0 && !$ya ? 'Si lo agregas, te sale en' : 'Con tu regalo pagas');
    if ($ahorra <= 0) return '<p class="precio"><strong>' . $pesos($normal) . '</strong></p>';
    return '<p class="precio precio--regalo"><span class="precio__tit">' . $ico('regalo') . $titulo . '</span>'
         . '<strong>' . $pesos($normal - $ahorra) . '</strong>'
         . '<span class="precio__antes"><span class="oculto">Precio normal: </span><s>' . $pesos($normal) . '</s> <b>Ahorras ' . $pesos($ahorra) . '</b></span></p>';
};
$host     = preg_replace('/[^A-Za-z0-9\.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
$sitio    = (es_entorno_local() ? 'http://' : 'https://') . $host;
$ogTitulo = $vivo && $reglas['regalo'] > 0 ? 'Tienes ' . $pesos($reglas['regalo']) . ' de regalo' : 'Tienda exclusiva para clientes';
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title><?= $e($titulo) ?></title>
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <meta name="theme-color" content="#0d0d0f">
    <meta property="og:title" content="<?= $e($ogTitulo) ?>">
    <meta property="og:description" content="Entra a tu tienda exclusiva para clientes. Envío gratis y pagas al recibir.">
    <meta property="og:image" content="<?= $e($sitio . asset_url('public/img/club-og.jpg')) ?>">
    <meta property="og:type" content="website">
    <link rel="icon" href="<?= asset_url('public/img/club-logo.webp') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700&display=swap">
    <link rel="stylesheet" href="<?= asset_url('public/css/club.css') ?>">
</head>
<body>
<?php if ($a['vista']): ?>
    <p class="vista">Vista previa · así la ve un cliente <a href="<?= BASE_URL ?>/AdminClub/index">Volver al panel</a></p>
<?php endif; ?>
<main id="club">
