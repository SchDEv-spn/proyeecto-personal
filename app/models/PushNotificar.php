<?php

/**
 * Arma y manda los avisos al celular (ver WebPush y PushSuscripcion).
 *
 *  - pedidoNuevo(): lo llama la landing al guardar un pedido. NUNCA retrasa ni rompe la compra:
 *    se manda después de contestarle al cliente y cualquier fallo solo queda en el log.
 *  - prueba(): el botón «Enviar aviso de prueba» de la campana, a ese celular y con el resultado a la vista.
 *
 * El contenido del aviso (nombre, municipio, total) viaja cifrado: solo el celular lo lee.
 */
class PushNotificar
{
    /** «$ 189.900» */
    private static function dinero(float $v): string
    {
        return '$ ' . number_format($v, 0, ',', '.');
    }

    private static function recortar(string $t, int $max): string
    {
        $t = trim(preg_replace('/\s+/u', ' ', $t));
        return mb_strlen($t) > $max ? rtrim(mb_substr($t, 0, $max - 1)) . '…' : $t;
    }

    /** Foto del producto como dirección dentro del sitio (el aviso la resuelve contra el dominio). */
    public static function fotoUrl(string $raw): string
    {
        $raw = trim($raw);
        if ($raw === '') return '';
        if (preg_match('#^https?://#i', $raw) || $raw[0] === '/') return $raw;
        if (stripos($raw, 'uploads/') !== false || stripos($raw, 'public/') !== false) return BASE_URL . '/' . ltrim($raw, '/');
        return BASE_URL . '/public/uploads/productos/' . $raw;
    }

    /** Lo que recibe el service worker (sw.js) ya descifrado. */
    public static function contenidoPedido(array $d): array
    {
        $id = (int)($d['pedido_id'] ?? 0);
        $cant = (int)($d['cantidad'] ?? 1);
        $producto = self::recortar((string)($d['producto'] ?? ''), 60);
        if (count(array_unique(array_column($d['items'] ?? [], 'producto_id'))) > 1) $cant = 1;   // «Cepillo y 1 producto más» ya lo dice
        $lugar = self::recortar(trim((string)($d['nombre'] ?? '')) . ((($d['municipio'] ?? '') !== '') ? ' · ' . $d['municipio'] : ''), 80);
        $base = BASE_URL . '/AdminPedidos/index?vista=pedidos&rango=semana&pedido=' . $id;
        return [
            'tipo'   => 'pedido',
            'id'     => $id,
            'titulo' => (!empty($d['club']) ? 'Pedido del Club · ' : 'Nuevo pedido · ') . self::dinero((float)($d['precio_total'] ?? 0)),
            'cuerpo' => $lugar . "\n" . $producto . ($cant > 1 ? ' ×' . $cant : ''),
            'icono'  => self::fotoUrl((string)($d['imagen'] ?? '')),
            'url'    => $base,
            'urlWa'  => $base . '&wa=1',
        ];
    }

    public static function contenidoPrueba(): array
    {
        return [
            'tipo'   => 'prueba',
            'id'     => 0,
            'titulo' => 'Aviso de prueba',
            'cuerpo' => 'Los avisos funcionan. Así te llega cada pedido nuevo.',
            'icono'  => '',
            'url'    => BASE_URL . '/AdminPedidos/index',
            'urlWa'  => '',
        ];
    }

    /**
     * Avisa a todos los celulares activados que entró un pedido, DESPUÉS de contestarle al cliente.
     * En local no manda nada (no hay que despertar un celular real por un pedido de prueba);
     * PUSH_FORZAR_LOCAL=1 en el entorno lo permite para las pruebas.
     */
    public static function pedidoNuevo(array $d): void
    {
        try {
            if (function_exists('es_entorno_local') && es_entorno_local() && getenv('PUSH_FORZAR_LOCAL') !== '1') return;
            if ((int)($d['pedido_id'] ?? 0) <= 0) return;
            $contenido = self::contenidoPedido($d);
            register_shutdown_function(static function () use ($contenido) {
                self::cerrarRespuesta();
                self::mandarATodos($contenido);
            });
        } catch (\Throwable $e) {
            error_log('[Push] no se pudo programar el aviso: ' . $e->getMessage());
        }
    }

    /** El cliente ya tiene su respuesta: se cierra la conexión y lo que sigue corre sin que nadie espere. */
    private static function cerrarRespuesta(): void
    {
        try {
            ignore_user_abort(true);
            @set_time_limit(30);
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            while (ob_get_level() > 0) @ob_end_flush();
            @flush();
            if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
            elseif (function_exists('litespeed_finish_request')) litespeed_finish_request();
        } catch (\Throwable $e) {
            error_log('[Push] no se pudo cerrar la respuesta: ' . $e->getMessage());
        }
    }

    private static function mandarATodos(array $contenido): void
    {
        try {
            if (!WebPush::disponible()) {
                error_log('[Push] este servidor no tiene openssl para cifrar los avisos');
                return;
            }
            $modelo = new PushSuscripcion();
            $subs = $modelo->todas();
            if (!$subs) return;
            $res = WebPush::enviar($subs, json_encode($contenido, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            self::aplicarResultados($modelo, $subs, $res);
        } catch (\Throwable $e) {
            error_log('[Push] error al avisar: ' . $e->getMessage());
        }
    }

    /** Borra los celulares que ya no existen (404/410), anota los que respondieron bien y deja en el log los errores. */
    private static function aplicarResultados(PushSuscripcion $modelo, array $subs, array $res): void
    {
        $ok = [];
        foreach ($res as $k => $r) {
            $id = (int)($subs[$k]['id'] ?? 0);
            if ($r['estado'] === 'ok') $ok[] = $id;
            elseif ($r['estado'] === 'caducada' && $id > 0) $modelo->eliminarPorId($id);
            else error_log('[Push] aviso no entregado (http ' . $r['http'] . '): ' . $r['detalle']);
        }
        $modelo->marcarOk($ok);
    }

    /**
     * Aviso de prueba a un solo celular.
     * @return array{estado:string,http:int,detalle:string}  estado: ok | caducada | error
     */
    public static function prueba(string $endpoint): array
    {
        $modelo = new PushSuscripcion();
        $sub = $modelo->porEndpoint($endpoint);
        if (!$sub) return ['estado' => 'caducada', 'http' => 0, 'detalle' => 'este celular no está activado'];
        if (!WebPush::disponible()) return ['estado' => 'error', 'http' => 0, 'detalle' => 'el servidor no puede cifrar avisos'];
        $res = WebPush::enviar([$sub], json_encode(self::contenidoPrueba(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        self::aplicarResultados($modelo, [$sub], $res);
        return $res[0] ?? ['estado' => 'error', 'http' => 0, 'detalle' => 'sin respuesta'];
    }
}
