<?php

/**
 * El cuadrito de la foto del aviso al celular: la foto del producto con un marco del color del pedido
 * y un globito con las unidades. Es lo único del aviso que dibuja el panel; lo demás lo dibuja Android.
 *
 * Se guarda en uploads/avisos y se reutiliza: solo depende de la foto, el color y el globito, así que
 * no lleva ningún dato del cliente.
 */
class AvisoFoto
{
    private const LADO = 192;
    private const FINO = 4;   // se dibuja 4 veces más grande y se reduce, para que los bordes salgan suaves

    /** Colores del panel (admin-unified.css): [marco, fondo del globito]. */
    private const COLORES = [
        'normal' => ['CFEBD8', '0E4B39'],
        'alerta' => ['FF6A4D', '8F2A14'],
        'grande' => ['FFB627', '6B4300'],
        'club'   => ['DCD6F7', '3F2F8A'],
    ];

    /** Dirección del cuadrito, o '' si no se pudo dibujar (el aviso usa entonces la foto tal cual). */
    public static function url(string $foto, string $tipo, string $globo = ''): string
    {
        try {
            $origen = self::archivo($foto);
            if ($origen === '' || !function_exists('imagettftext')) return '';
            $nombre = 'aviso_' . substr(sha1($origen . filemtime($origen) . $tipo . $globo . 'v1'), 0, 20) . '.png';
            $destino = dir_subidas('avisos') . $nombre;
            if (!is_file($destino) && !self::dibujar($origen, $destino, $tipo, $globo)) return '';
            return BASE_URL . '/public/uploads/avisos/' . $nombre;
        } catch (\Throwable $e) {
            error_log('[Push] foto del aviso: ' . $e->getMessage());
            return '';
        }
    }

    /** El archivo de la foto en el disco, o '' si está en otro sitio o no existe. */
    private static function archivo(string $foto): string
    {
        $foto = trim(explode('?', $foto)[0]);
        if ($foto === '' || strpos($foto, '..') !== false) return '';
        if (preg_match('#uploads/([^/]+)/(.+)$#i', $foto, $m)) [$carpeta, $nombre] = [$m[1], $m[2]];
        elseif (strpos($foto, '/') === false) [$carpeta, $nombre] = ['productos', $foto];
        else return '';
        $f = dir_subidas($carpeta) . $nombre;
        return is_file($f) ? $f : '';
    }

    private static function dibujar(string $origen, string $destino, string $tipo, string $globo): bool
    {
        $info = @getimagesize($origen);
        if (!$info || $info[0] * $info[1] > 25000000) return false;   // evita agotar la memoria
        $img = @imagecreatefromstring((string)file_get_contents($origen));
        if (!$img) return false;

        [$marco, $tinta] = self::COLORES[$tipo] ?? self::COLORES['normal'];
        $l = self::LADO * self::FINO;
        $k = $l / 56;   // medidas de la maqueta, hecha a 56 px

        $lienzo = imagecreatetruecolor($l, $l);
        imagealphablending($lienzo, false);
        $nada = imagecolorallocatealpha($lienzo, 0, 0, 0, 127);
        imagefill($lienzo, 0, 0, $nada);
        self::redondo($lienzo, 0, 0, $l, $l, 14 * $k, self::color($lienzo, $marco));

        // La foto, recortada al centro, dentro del marco y con sus esquinas del color del marco
        $borde = (int)round(4 * $k);
        $lado = $l - 2 * $borde;
        $min = min($info[0], $info[1]);
        $f = imagecreatetruecolor($lado, $lado);
        imagefill($f, 0, 0, imagecolorallocate($f, 255, 255, 255));
        imagecopyresampled($f, $img, 0, 0, intdiv($info[0] - $min, 2), intdiv($info[1] - $min, 2), $lado, $lado, $min, $min);
        $r = (int)round(10 * $k);
        for ($y = 0; $y < $lado; $y++) {
            $dy = $y < $r ? $r - $y : ($y >= $lado - $r ? $y - ($lado - $r - 1) : 0);
            $x = $dy > 0 ? $r - (int)floor(sqrt(max(0, $r * $r - $dy * $dy))) : 0;
            if ($lado > 2 * $x) imagecopy($lienzo, $f, $borde + $x, $borde + $y, $x, $y, $lado - 2 * $x, 1);
        }

        if ($globo !== '') {
            $letra = dirname(__DIR__) . '/fonts/globo.ttf';
            $pt = 12 * $k * 0.75;
            $c = imagettfbbox($pt, 0, $letra, $globo);
            if (!$c) return false;
            $alto = 22 * $k;
            $ancho = max(24 * $k, $c[2] - $c[0] + 12 * $k);
            $x2 = $l - 2 * $k; $y2 = $l - 2 * $k; $x1 = $x2 - $ancho; $y1 = $y2 - $alto;
            self::redondo($lienzo, $x1, $y1, $x2, $y2, $alto / 2, self::color($lienzo, 'FFFFFF'));
            $b = 2 * $k;
            self::redondo($lienzo, $x1 + $b, $y1 + $b, $x2 - $b, $y2 - $b, $alto / 2 - $b, self::color($lienzo, $tinta));
            imagealphablending($lienzo, true);
            imagettftext($lienzo, $pt, 0, (int)round(($x1 + $x2 - $c[0] - $c[2]) / 2), (int)round(($y1 + $y2 - $c[1] - $c[7]) / 2),
                self::color($lienzo, 'FFFFFF'), $letra, $globo);
        }

        $fin = imagecreatetruecolor(self::LADO, self::LADO);
        imagealphablending($fin, false);
        imagesavealpha($fin, true);
        imagecopyresampled($fin, $lienzo, 0, 0, 0, 0, self::LADO, self::LADO, $l, $l);

        // Se escribe aparte y se renombra: dos pedidos a la vez no dejan una imagen a medias
        $tmp = $destino . '.' . bin2hex(random_bytes(4));
        if (!imagepng($fin, $tmp, 7)) return false;
        return rename($tmp, $destino) || is_file($destino);
    }

    private static function color($img, string $hex): int
    {
        return imagecolorallocate($img, hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2)));
    }

    private static function redondo($img, float $x1, float $y1, float $x2, float $y2, float $r, int $color): void
    {
        [$x1, $y1, $x2, $y2, $r] = array_map(static fn($n) => (int)round($n), [$x1, $y1, $x2 - 1, $y2 - 1, $r]);
        imagefilledrectangle($img, $x1 + $r, $y1, $x2 - $r, $y2, $color);
        imagefilledrectangle($img, $x1, $y1 + $r, $x2, $y2 - $r, $color);
        foreach ([[$x1 + $r, $y1 + $r], [$x2 - $r, $y1 + $r], [$x1 + $r, $y2 - $r], [$x2 - $r, $y2 - $r]] as [$cx, $cy]) {
            imagefilledellipse($img, $cx, $cy, 2 * $r, 2 * $r, $color);
        }
    }
}
