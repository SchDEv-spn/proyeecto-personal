<?php
/**
 * Ayudas de la bandeja, compartidas por la página y por los pedazos que se repintan (refrescar).
 * Usa nombres propios ($esc, $bUrl…) para no chocar con variables del menú lateral.
 */
$filtro     = $filtro ?? 'todas';
$q          = $q ?? '';
$contadores = $contadores ?? ['todas' => 0, 'sin_responder' => 0, 'cerradas' => 0];
$chats      = $chats ?? [];
$conv       = $conv ?? null;
$waListo    = $waListo ?? false;

$esc = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

/** Dirección de la bandeja conservando filtro y búsqueda. */
$bUrl = static function (array $cambios = []) use ($filtro, $q): string {
    $p = array_merge(['filtro' => $filtro, 'q' => $q], $cambios);
    $p = array_filter($p, static fn($v, $k) => $v !== '' && $v !== null && !($k === 'filtro' && $v === 'todas'), ARRAY_FILTER_USE_BOTH);
    return BASE_URL . '/AdminBandeja/index' . ($p ? '?' . http_build_query($p) : '');
};

$bIniciales = static function (string $nombre): string {
    $p = preg_split('/\s+/', trim(preg_replace('/[^\p{L}\s]/u', ' ', $nombre)), -1, PREG_SPLIT_NO_EMPTY);
    if (!$p) return '#';
    return mb_strtoupper(mb_substr($p[0], 0, 1) . (isset($p[1]) ? mb_substr($p[1], 0, 1) : ''), 'UTF-8');
};

/** «9:41 a. m.» hoy, «Ayer», o «22 dic». */
$bHoraLista = static function (?string $f): string {
    if (!$f || !($t = strtotime($f))) return '';
    if (date('Y-m-d', $t) === date('Y-m-d')) return date('g:i', $t) . (date('a', $t) === 'am' ? ' a. m.' : ' p. m.');
    if (date('Y-m-d', $t) === date('Y-m-d', strtotime('-1 day'))) return 'Ayer';
    $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    return (int)date('j', $t) . ' ' . $meses[(int)date('n', $t) - 1];
};
$bHora = static function (?string $f): string {
    if (!$f || !($t = strtotime($f))) return '';
    return date('g:i', $t) . (date('a', $t) === 'am' ? ' a. m.' : ' p. m.');
};
$bDia = static function (?string $f): string {
    if (!$f || !($t = strtotime($f))) return '';
    if (date('Y-m-d', $t) === date('Y-m-d')) return 'Hoy';
    if (date('Y-m-d', $t) === date('Y-m-d', strtotime('-1 day'))) return 'Ayer';
    $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    return (int)date('j', $t) . ' de ' . $meses[(int)date('n', $t) - 1] . (date('Y', $t) !== date('Y') ? ' de ' . date('Y', $t) : '');
};

/** «Ventana abierta · 18 h» / «Ventana cerrada». */
$bVentana = static function (int $seg): array {
    if ($seg <= 0) return ['cerrada', 'Ventana cerrada'];
    $h = intdiv($seg, 3600);
    return ['abierta', 'Ventana abierta · ' . ($h >= 1 ? $h . ' h' : max(1, intdiv($seg, 60)) . ' min')];
};

$bNivelTxt = ['confiable' => 'Confiable', 'nuevo' => 'Nuevo', 'riesgo' => 'Riesgo'];
