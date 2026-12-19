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

    /** Desde cuántas unidades un pedido se avisa como grande. */
    private const UNIDADES_GRANDE = 3;

    /**
     * Lo que recibe el service worker (sw.js) ya descifrado. Sin desplegar, Android muestra el título y el
     * primer renglón; los demás salen al desplegar. El color del marco de la foto dice qué pedido es:
     * coral = ya devolvió, lila = club, amarillo = grande, verde = normal.
     *
     * @param array $d       además de los datos del pedido: 'colores' (color => unidades) y 'tipo_entrega'
     * @param array $cliente lo que devuelve cliente(): ['texto' => string, 'alerta' => bool]
     */
    public static function contenidoPedido(array $d, array $cliente = []): array
    {
        $id = (int)($d['pedido_id'] ?? 0);
        $cant = max(1, (int)($d['cantidad'] ?? 1));
        $items = (array)($d['items'] ?? []);
        $varios = count(array_unique(array_column($items, 'producto_id'))) > 1;
        $unidades = $cant > 1 && !$varios ? ' ×' . $cant : '';   // «Cepillo y 1 producto más» ya lo dice
        $producto = self::recortar((string)($d['producto'] ?? ''), 60) . $unidades;
        $valor = self::dinero((float)($d['precio_total'] ?? 0));

        $tipo = !empty($cliente['alerta']) ? 'alerta' : (!empty($d['club']) ? 'club' : ($cant >= self::UNIDADES_GRANDE ? 'grande' : 'normal'));
        $titulo = ['alerta' => 'Confirma antes · ' . $valor, 'club' => 'Club · ' . $valor][$tipo] ?? $valor . ' · ' . $producto;

        $municipio = trim((string)($d['municipio'] ?? ''));
        $lineas = [self::recortar(trim((string)($d['nombre'] ?? '')) . ($municipio !== '' ? ' · ' . $municipio : ''), 80)];
        if ($tipo === 'alerta' || $tipo === 'club') $lineas[] = $producto;   // su título no lo lleva
        $entrega = ['oficina' => 'Recoge en oficina', 'domicilio' => 'A domicilio'][(string)($d['tipo_entrega'] ?? '')] ?? '';
        $lineas[] = implode(' · ', array_filter([$varios ? '' : self::colores($d), $entrega]));
        $lineas[] = (string)($cliente['texto'] ?? '');

        $base = BASE_URL . '/AdminPedidos/index?vista=pedidos&rango=semana&pedido=' . $id;
        $foto = (string)($d['imagen'] ?? '');
        $globo = $tipo === 'alerta' ? '!' : ($cant > 1 ? '×' . min(99, $cant) : '');
        return [
            'tipo'   => 'pedido',
            'id'     => $id,
            'titulo' => $titulo,
            'cuerpo' => implode("\n", array_filter($lineas, static fn($l) => $l !== '')),
            'icono'  => AvisoFoto::url($foto, $tipo, $globo) ?: self::fotoUrl($foto),
            'url'    => $base,
            'urlWa'  => $base . '&wa=1',
        ];
    }

    /** «Vinotinto» o «Vinotinto ×2, Negro»; '' si el producto no tiene colores. */
    private static function colores(array $d): string
    {
        $colores = [];
        foreach ((array)($d['colores'] ?? []) as $c => $n) $colores[(string)$c] = (int)$n;
        foreach ((array)($d['items'] ?? []) as $i) {
            $c = trim((string)($i['color'] ?? ''));
            if ($c !== '') $colores[$c] = ($colores[$c] ?? 0) + (int)($i['cantidad'] ?? 1);
        }
        if (count($colores) === 1) return self::recortar((string)array_key_first($colores), 40);
        $partes = [];
        foreach ($colores as $c => $n) $partes[] = $c . ($n > 1 ? ' ×' . $n : '');
        return self::recortar(implode(', ', $partes), 40);
    }

    /**
     * Qué tan buen cliente es: primero sus devoluciones de aquí (las mismas del aviso de Telegram) y, si no hay,
     * lo que diga Dropi. Si Dropi no contesta pronto, el aviso sale sin ese renglón.
     */
    private static function cliente(string $telefono, bool $preguntarDropi): array
    {
        if ($telefono === '') return [];
        try {
            $r = (new DropiOrden(false))->riesgoPorTelefonos([$telefono])[DropiOrden::sufijo($telefono)] ?? null;
            if ($r) {
                $n = (int)$r['devoluciones'];
                return ['alerta' => true, 'texto' => $n > 0 ? 'Ya devolvió ' . $n . ($n === 1 ? ' vez' : ' veces') : 'Marcado como cliente en riesgo'];
            }
            if (!$preguntarDropi || !EnvioDropi::conectado()) return [];
            $c = (new EnvioDropi(4))->cliente($telefono);
            if (empty($c['ok'])) return [];
            return ['alerta' => $c['nivel'] === 'negativo',
                    'texto'  => $c['titulo'] . (isset($c['recibe']) ? ' · recibe ' . round($c['recibe']) . ' %' : '')];
        } catch (\Throwable $e) {
            error_log('[Push] historial del cliente: ' . $e->getMessage());
            return [];
        }
    }

    /** La foto del color pedido, si ese color tiene; si no, la del producto. */
    private static function fotoDelPedido(array $d): string
    {
        $foto = (string)($d['imagen'] ?? '');
        $color = (string)(array_key_first((array)($d['colores'] ?? [])) ?? '');
        if ($color === '' || empty($d['producto_id'])) return $foto;
        try {
            return (string)((new ProductoColor())->obtenerFotosPorProducto((int)$d['producto_id'])[$color] ?? $foto);
        } catch (\Throwable $e) {
            return $foto;
        }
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
            register_shutdown_function(static function () use ($d) {
                // Dropi y la foto tardan: solo se hacen si el cliente ya tiene su respuesta. Cerrarla no es
                // posible en todos los servidores; ahí no se le pregunta a Dropi.
                $libre = self::cerrarRespuesta();
                try {
                    $d['imagen'] = self::fotoDelPedido($d);
                    $contenido = self::contenidoPedido($d, self::cliente((string)($d['telefono'] ?? ''), $libre));
                } catch (\Throwable $e) {
                    error_log('[Push] no se pudo armar el aviso: ' . $e->getMessage());
                    return;
                }
                self::mandarATodos($contenido);
            });
        } catch (\Throwable $e) {
            error_log('[Push] no se pudo programar el aviso: ' . $e->getMessage());
        }
    }

    /** Se cierra la conexión con el cliente y lo que sigue corre sin que nadie espere. Devuelve si de verdad se cerró. */
    private static function cerrarRespuesta(): bool
    {
        try {
            ignore_user_abort(true);
            @set_time_limit(60);
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            while (ob_get_level() > 0) @ob_end_flush();
            @flush();
            if (function_exists('fastcgi_finish_request')) return (bool)fastcgi_finish_request();
            if (function_exists('litespeed_finish_request')) return (bool)litespeed_finish_request();
        } catch (\Throwable $e) {
            error_log('[Push] no se pudo cerrar la respuesta: ' . $e->getMessage());
        }
        return false;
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
