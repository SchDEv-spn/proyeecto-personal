<?php

/**
 * La tienda del Club de clientes vista por el cliente: su acceso, su carrito, a dónde se le envía y las cuentas.
 * (Lo que maneja el dueño en el panel está en Club.)
 *
 * El carrito y la entrega viven en el servidor, en la fila del acceso: la tienda funciona con el JavaScript apagado
 * y lo que el cliente dejó a medias sigue ahí cuando vuelve a abrir su enlace desde WhatsApp. Los precios y el regalo
 * se calculan siempre aquí; del navegador solo llegan qué producto, qué color y cuántos.
 */
class ClubTienda extends Model
{
    public const MAX_POR_LINEA = 5;
    public const MAX_ARTICULOS = 20;
    /** Freno por si un enlace cae en malas manos: más de esto en un día se atiende por WhatsApp. */
    private const MAX_PEDIDOS_DIA = 5;

    private Club $club;
    private ?array $productos = null;
    private static ?array $ubicaciones = null;

    public function __construct()
    {
        parent::__construct();
        $this->club = new Club();   // crea las tablas si faltan
    }

    /* ─────────────────────────────  La puerta  ───────────────────────────── */

    /** El acceso de un enlace, o null si no existe, está apagado o el club está cerrado (no se dice cuál). */
    public function acceso(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $token) || !$this->club->encendido()) return null;
        $stmt = $this->db->prepare('SELECT * FROM club_accesos WHERE token = ? AND activo = 1');
        $stmt->execute([$token]);
        $a = $stmt->fetch(PDO::FETCH_ASSOC);
        return $a ? $this->armar($a) : null;
    }

    private function armar(array $a): array
    {
        $a['id']      = (int)$a['id'];
        $a['vista']   = false;
        $a['carrito'] = json_decode((string)$a['carrito'], true) ?: [];
        $a['entrega'] = json_decode((string)$a['entrega'], true) ?: $this->entregaConocida($a);
        $a['regalo']  = $a['cupon_usado_pedido_id'] !== null ? 'usado' : ($a['vence_at'] < date('Y-m-d H:i:s') ? 'vencido' : 'vivo');
        return $a;
    }

    /** El acceso de mentira con el que el dueño mira la tienda desde el panel (vive en su sesión). */
    public function accesoVista(array $guardado): array
    {
        return [
            'id' => 0, 'vista' => true, 'nombre' => 'Laura Gómez', 'telefono' => '3001234567', 'regalo' => 'vivo',
            'vence_at' => date('Y-m-d 23:59:59', strtotime('+' . $this->club->reglas()['dias'] . ' days')),
            'carrito'  => $guardado['carrito'] ?? [],
            'entrega'  => $guardado['entrega'] ?? ['nombre' => 'Laura Gómez', 'departamento' => 'Cauca', 'municipio' => 'Popayán', 'tipo_entrega' => 'domicilio', 'direccion' => 'Calle 5 # 10-20, frente a la escuela'],
        ];
    }

    public function registrarVisita(int $id): void
    {
        $this->db->prepare('UPDATE club_accesos SET visto_at = COALESCE(visto_at, ?), veces_visto = veces_visto + 1 WHERE id = ?')
            ->execute([date('Y-m-d H:i:s'), $id]);
    }

    /** Guarda una de las dos cosas que el cliente deja a medias. */
    public function guardar(int $id, string $que, array $valor): void
    {
        if (!in_array($que, ['carrito', 'entrega'], true)) throw new InvalidArgumentException($que);
        $this->db->prepare("UPDATE club_accesos SET {$que} = ? WHERE id = ?")->execute([json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), $id]);
    }

    /* ─────────────────────────────  Productos  ───────────────────────────── */

    /** Los productos a la vista, en su orden: id => datos para pintar. */
    public function productos(): array
    {
        if ($this->productos !== null) return $this->productos;
        $this->productos = [];
        $ids = $this->club->visibles();
        if (!$ids) return [];

        $marcas = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $this->db->prepare("SELECT * FROM productos WHERE id IN ({$marcas})");
        $stmt->execute($ids);
        $filas = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $p) $filas[(int)$p['id']] = $p;

        $stmt = $this->db->prepare("SELECT producto_id, color, foto FROM producto_colores WHERE activo = 1 AND producto_id IN ({$marcas}) ORDER BY id");
        $stmt->execute($ids);
        $colores = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $nombre = trim((string)$c['color']);
            if ($nombre !== '') $colores[(int)$c['producto_id']][$nombre] = self::urlFoto($c['foto']);
        }

        foreach ($ids as $id) {
            if (!isset($filas[$id]) || (float)$filas[$id]['precio_venta'] <= 0) continue;
            $p = $filas[$id];
            $this->productos[$id] = [
                'id'          => $id,
                'nombre'      => (string)$p['nombre'],
                'precio'      => (int)round((float)$p['precio_venta']),
                'foto'        => self::urlFoto($p['imagen_principal']),
                'colores'     => $colores[$id] ?? [],   // nombre => foto ('' si no tiene)
                'descripcion' => trim((string)($p['descripcion'] ?? '')),
            ];
        }
        return $this->productos;
    }

    /**
     * Lo que se ve de un producto, en orden: la foto principal, el video del club, las fotos del club, las de cada color
     * y, mientras no pasen de 8, las de la galería de su landing. Sin repetidas.
     * @return array<int, array{url: string, video: bool, portada: string, segundos: int}>
     */
    public function fotos(int $id): array
    {
        $p = $this->productos()[$id] ?? null;
        if (!$p) return [];
        $club  = (new ClubMedios())->de($id);
        $video = $club[ClubMedios::VIDEO] ?? null;
        unset($club[ClubMedios::VIDEO]);
        $fotos = array_unique(array_filter(array_merge([$p['foto']], array_column($club, 'url'), array_values($p['colores']))));
        $tope  = max(8, min(12, count($fotos)));
        $stmt = $this->db->prepare('SELECT * FROM landing_config WHERE producto_id = ? LIMIT 1');
        $stmt->execute([$id]);
        $cfg = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
        for ($i = 1; $i <= 8; $i++) $fotos[] = self::urlFoto($cfg['gallery_' . $i . '_path'] ?? '');
        $fotos = array_slice(array_values(array_unique(array_filter($fotos))), 0, $tope);
        $out = array_map(static fn($f) => ['url' => $f, 'video' => false, 'portada' => '', 'segundos' => 0], $fotos);
        if ($video) array_splice($out, $p['foto'] !== '' ? 1 : 0, 0, [['video' => true, 'portada' => $video['portada'] ?: $p['foto']] + $video]);
        return $out;
    }

    private static function urlFoto(?string $ruta): string
    {
        $ruta = trim((string)$ruta);
        if ($ruta === '' || es_video($ruta)) return '';
        if (preg_match('#^(https?://|/)#i', $ruta)) return $ruta;
        return BASE_URL . (preg_match('#uploads/|public/#i', $ruta) ? '/' : '/public/uploads/productos/') . $ruta;
    }

    /* ─────────────────────────────  Carrito  ───────────────────────────── */

    private static function clave(int $producto, string $color): string
    {
        return $producto . '-' . substr(md5($color), 0, 8);
    }

    /**
     * Agrega un producto (uno). Si ya estaba en ese color, suma otro solo cuando $van (los que decía la pantalla que
     * llevaba de ese producto) sigue siendo cierto: así se puede llevar otro igual, pero tocar dos veces no pide dos.
     * @throws InvalidArgumentException con el mensaje para el cliente
     */
    public function agregar(array $carrito, int $producto, string $color, int $van = 0): array
    {
        $p = $this->productos()[$producto] ?? null;
        if (!$p) throw new InvalidArgumentException('Ese producto ya no está disponible.');
        $nombres = array_keys($p['colores']);
        $color = trim($color);
        if (!$nombres) $color = '';
        elseif (count($nombres) === 1) $color = (string)$nombres[0];
        elseif (!in_array($color, array_map('strval', $nombres), true)) throw new InvalidArgumentException('Elige el color.');

        $clave = self::clave($producto, $color);
        $lleva = array_sum(array_map(static fn($l) => (int)$l['p'] === $producto && ($color === '' || isset($p['colores'][$l['c']])) ? $l['n'] : 0, $carrito));
        if (isset($carrito[$clave]) && $lleva !== $van) return $carrito;
        if (($carrito[$clave]['n'] ?? 0) >= self::MAX_POR_LINEA) throw new InvalidArgumentException('Puedes llevar hasta ' . self::MAX_POR_LINEA . ($color !== '' ? ' de cada color.' : ' de este producto.'));
        if (array_sum(array_column($carrito, 'n')) >= self::MAX_ARTICULOS) throw new InvalidArgumentException('Tu pedido ya tiene ' . self::MAX_ARTICULOS . ' artículos, el máximo.');
        $carrito[$clave] = ['p' => $producto, 'c' => $color, 'n' => ($carrito[$clave]['n'] ?? 0) + 1];
        return $carrito;
    }

    /** Deja una línea en la cantidad pedida (0 = la quita). */
    public function cambiar(array $carrito, string $clave, int $n): array
    {
        if (!isset($carrito[$clave])) return $carrito;
        if ($n <= 0) { unset($carrito[$clave]); return $carrito; }
        $otros = array_sum(array_column($carrito, 'n')) - $carrito[$clave]['n'];
        $carrito[$clave]['n'] = max(1, min($n, self::MAX_POR_LINEA, self::MAX_ARTICULOS - $otros));
        return $carrito;
    }

    /**
     * Las cuentas del pedido. Las líneas de productos o colores que ya no se venden no cuentan (y se avisan en 'quitados').
     * @return array{lineas: array, quitados: int, articulos: int, subtotal: int, base: int, extra: int, extras: int, descuento: int, total: int, proximo: int}
     *         proximo = cuánto más se descuenta al agregar otro artículo (0 si ya no)
     */
    public function cuentas(array $acceso): array
    {
        $r = ['lineas' => [], 'quitados' => 0, 'articulos' => 0, 'subtotal' => 0, 'base' => 0, 'extra' => 0, 'extras' => 0, 'descuento' => 0, 'total' => 0, 'proximo' => 0];
        foreach ($acceso['carrito'] as $clave => $l) {
            $p = $this->productos()[(int)($l['p'] ?? 0)] ?? null;
            $color = (string)($l['c'] ?? '');
            $n = max(1, min(self::MAX_POR_LINEA, (int)($l['n'] ?? 1)));
            if (!$p || ($color === '' ? (bool)$p['colores'] : !isset($p['colores'][$color]))) { $r['quitados']++; continue; }
            $r['lineas'][$clave] = [
                'producto' => $p['id'], 'nombre' => $p['nombre'], 'color' => $color, 'cantidad' => $n, 'precio' => $p['precio'],
                'foto' => ($color !== '' ? $p['colores'][$color] : '') ?: $p['foto'],
            ];
            $r['articulos'] += $n;
            $r['subtotal']  += $p['precio'] * $n;
        }
        if ($acceso['regalo'] === 'vivo') {
            $reglas = $this->club->reglas();
            if ($r['articulos'] > 0) {
                $r['extras']    = min($r['articulos'] - 1, $reglas['extra_max']);
                $r['descuento'] = min($r['subtotal'], Club::descuento($r['articulos'], $reglas));
                $r['base']      = min($r['descuento'], $reglas['regalo']);
                $r['extra']     = $r['descuento'] - $r['base'];
            }
            $r['proximo'] = Club::descuento($r['articulos'] + 1, $reglas) - Club::descuento($r['articulos'], $reglas);
        }
        $r['total'] = $r['subtotal'] - $r['descuento'];
        return $r;
    }

    /* ─────────────────────────────  El pedido  ───────────────────────────── */

    /**
     * Crea el pedido con lo que hay en el carrito, gasta el regalo y vacía el carrito: todo o nada.
     * La fila del acceso queda bloqueada mientras tanto, así que dos toques seguidos dan un solo pedido (el segundo
     * encuentra el carrito vacío y recibe el que ya se creó).
     *
     * @param int $totalVisto  el total que decía el botón: si ya no es ese (venció el regalo, cambió un precio) no se pide
     * @return array{id: int, nuevo: bool}
     * @throws InvalidArgumentException con el mensaje para el cliente
     */
    public function pedir(int $accesoId, int $totalVisto): array
    {
        $pedidos = new Pedido();   // antes de la transacción: crea columnas y tablas si faltan, y eso la cerraría
        $pedidos->conConexion($this->db);
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare('SELECT * FROM club_accesos WHERE id = ? AND activo = 1 FOR UPDATE');
            $stmt->execute([$accesoId]);
            $fila = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$fila) throw new InvalidArgumentException('Este enlace ya no está disponible. Escríbenos por WhatsApp.');
            $a = $this->armar($fila);
            $c = $this->cuentas($a);

            if (!$c['lineas']) {
                $ya = $this->ultimoPedido($accesoId);
                if (!$ya) throw new InvalidArgumentException('Tu pedido está vacío.');
                $this->db->rollBack();
                return ['id' => (int)$ya['id'], 'nuevo' => false];
            }
            if ($c['total'] !== $totalVisto) throw new InvalidArgumentException('El total de tu pedido cambió. Revísalo y vuelve a confirmar.');
            if (self::faltaEntrega($a['entrega'])) throw new InvalidArgumentException('Nos falta un dato para enviarte el pedido.');
            $stmt = $this->db->prepare('SELECT COUNT(*) FROM pedidos WHERE club_acceso_id = ? AND created_at >= NOW() - INTERVAL 1 DAY');
            $stmt->execute([$accesoId]);
            if ((int)$stmt->fetchColumn() >= self::MAX_PEDIDOS_DIA) throw new InvalidArgumentException('Ya tienes varios pedidos de hoy. Escríbenos por WhatsApp y te ayudamos con este.');

            $id = $pedidos->crearConId($this->datosPedido($a, $c, $lineas));
            if ($id <= 0) throw new RuntimeException('el pedido no se guardó');
            $pedidos->guardarItems($id, $lineas);
            // Un solo producto: sus colores van donde los busca el envío a Dropi, igual que en la landing.
            if (count(array_unique(array_column($lineas, 'producto'))) === 1) $pedidos->syncColoresPedido($id, array_filter(array_column($lineas, 'cantidad', 'color'), static fn($k) => $k !== '', ARRAY_FILTER_USE_KEY));
            if ($c['descuento'] > 0) {
                $this->db->prepare('UPDATE club_accesos SET cupon_usado_pedido_id = ?, cupon_usado_at = ? WHERE id = ?')->execute([$id, date('Y-m-d H:i:s'), $accesoId]);
            }
            $this->db->prepare('UPDATE club_accesos SET carrito = NULL WHERE id = ?')->execute([$accesoId]);
            $this->db->commit();
            return ['id' => $id, 'nuevo' => true];
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * La fila de `pedidos` y, en $lineas, sus productos con el costo.
     * El producto de la fila es el primero. Los precios por unidad son el promedio: así «precio × unidades» y
     * «costo × unidades», que es como calculan los reportes, dan el valor real aunque haya varios productos.
     */
    private function datosPedido(array $a, array $c, ?array &$lineas): array
    {
        $ids  = array_values(array_unique(array_column($c['lineas'], 'producto')));
        $stmt = $this->db->prepare('SELECT id, precio_proveedor, costo_envio FROM productos WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
        $stmt->execute($ids);
        $costos = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), null, 'id');

        $lineas = [];
        $proveedor = 0.0;
        $colores = [];
        foreach ($c['lineas'] as $l) {
            $l['precio_proveedor'] = (float)($costos[$l['producto']]['precio_proveedor'] ?? 0);
            $proveedor += $l['precio_proveedor'] * $l['cantidad'];
            if ($l['color'] !== '') $colores[] = $l['color'] . ' x' . $l['cantidad'];
            $lineas[] = $l;
        }
        $envio = max(array_map(static fn($x) => (float)$x['costo_envio'], $costos) ?: [0]);   // un solo envío
        $n = $c['articulos'];
        [$nombre, $apellidos] = partir_nombre_completo($a['entrega']['nombre']);

        return [
            'nombre' => $nombre, 'apellidos' => $apellidos, 'telefono' => $a['telefono'],
            'departamento' => $a['entrega']['departamento'], 'municipio' => $a['entrega']['municipio'],
            'tipo_entrega' => $a['entrega']['tipo_entrega'], 'direccion' => $a['entrega']['direccion'] ?? null,
            'producto_id' => $ids[0], 'cantidad_total' => $n, 'color' => count($ids) === 1 ? implode(', ', $colores) : '',
            'precio_venta' => round($c['subtotal'] / $n, 2), 'precio_proveedor' => round($proveedor / $n, 2),
            'descuento_total' => $c['descuento'], 'precio_total' => $c['total'], 'utilidad_total' => $c['total'] - $proveedor - $envio,
            'canal' => 'club', 'club_acceso_id' => (int)$a['id'],
        ];
    }

    /** El último pedido hecho con este enlace en las últimas 24 horas, con sus 'items'. */
    public function ultimoPedido(int $accesoId): ?array
    {
        $pedidos = new Pedido();   // primero: asegura la columna club_acceso_id
        $stmt = $this->db->prepare('SELECT id FROM pedidos WHERE club_acceso_id = ? AND created_at >= NOW() - INTERVAL 1 DAY ORDER BY id DESC LIMIT 1');
        $stmt->execute([$accesoId]);
        $id = (int)$stmt->fetchColumn();
        if ($id <= 0) return null;
        $p = $pedidos->obtenerPorId($id);
        if ($p) $p['items'] = $pedidos->items($id);
        return $p;
    }

    /** El WhatsApp de la tienda: el que más se usa en las landings ('' si no hay). */
    public function whatsapp(): string
    {
        $n = (string)$this->db->query("SELECT wa_phone FROM landing_config WHERE wa_phone <> '' GROUP BY wa_phone ORDER BY COUNT(*) DESC LIMIT 1")->fetchColumn();
        $n = (string)preg_replace('/\D+/', '', $n);
        return strlen($n) === 10 ? '57' . $n : $n;
    }

    public function reglas(): array
    {
        return $this->club->reglas();
    }

    /* ─────────────────────────────  A dónde se envía  ───────────────────────────── */

    /** Departamento => municipios, la misma lista del formulario de la landing. */
    public static function ubicaciones(): array
    {
        return self::$ubicaciones ??= require __DIR__ . '/../data/colombia.php';
    }

    /**
     * Lo que ya sabemos del cliente: el municipio y la forma de entrega de la orden que recibió y, si alguna vez pidió
     * por la landing a ese mismo municipio, la dirección que escribió (Dropi no la trae).
     */
    private function entregaConocida(array $a): array
    {
        $e = ['nombre' => mb_convert_case(trim((string)$a['nombre']), MB_CASE_TITLE, 'UTF-8'), 'departamento' => '', 'municipio' => '', 'tipo_entrega' => '', 'direccion' => ''];
        if ($a['dropi_orden_id'] !== null) {
            $stmt = $this->db->prepare('SELECT departamento, municipio, tipo_entrega FROM dropi_ordenes WHERE id = ?');
            $stmt->execute([$a['dropi_orden_id']]);
            if ($o = $stmt->fetch(PDO::FETCH_ASSOC)) $e = array_merge($e, array_map('strval', $o));
        }
        $stmt = $this->db->prepare('SELECT departamento, municipio, tipo_entrega, direccion FROM pedidos WHERE RIGHT(telefono, 10) = ? ORDER BY id DESC LIMIT 5');
        $stmt->execute([$a['telefono']]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $p) {
            if ($e['municipio'] === '') $e = array_merge($e, ['departamento' => $p['departamento'], 'municipio' => $p['municipio']]);
            if ($p['departamento'] !== $e['departamento'] || $p['municipio'] !== $e['municipio']) continue;
            if ($e['tipo_entrega'] === '') $e['tipo_entrega'] = (string)$p['tipo_entrega'];
            if ($e['direccion'] === '') $e['direccion'] = trim((string)$p['direccion']);
        }
        // Un municipio que no está en la lista no se puede dejar escogido: que lo elija.
        if (!in_array($e['municipio'], self::ubicaciones()[$e['departamento']] ?? [], true)) $e['municipio'] = '';
        if (!isset(self::ubicaciones()[$e['departamento']])) $e['departamento'] = '';
        if (!in_array($e['tipo_entrega'], ['domicilio', 'oficina'], true)) $e['tipo_entrega'] = '';
        return $e;
    }

    /** Lo que llegó del formulario, recortado. Los campos que no vienen se quedan como estaban. */
    public static function entregaDe(array $post, array $actual): array
    {
        foreach (['nombre' => 150, 'departamento' => 100, 'municipio' => 100, 'tipo_entrega' => 20, 'direccion' => 255] as $k => $max) {
            if (isset($post[$k]) && is_string($post[$k])) $actual[$k] = mb_substr(trim((string)preg_replace('/\s+/u', ' ', $post[$k])), 0, $max);
        }
        return $actual;
    }

    /** @return array<string,string> campo => qué falta (vacío = se puede enviar) */
    public static function faltaEntrega(array $e): array
    {
        $falta = [];
        // Nombre y apellido: dos palabras con letras, como en la landing (la transportadora los pide para entregar).
        if (preg_match_all('/\p{L}{2,}/u', (string)($e['nombre'] ?? '')) < 2) $falta['nombre'] = 'Escribe tu nombre y tu apellido.';
        $dep = (string)($e['departamento'] ?? '');
        if (!isset(self::ubicaciones()[$dep])) $falta['departamento'] = 'Escoge tu departamento.';
        if (!in_array($e['municipio'] ?? '', self::ubicaciones()[$dep] ?? [], true)) $falta['municipio'] = 'Escoge tu municipio.';
        $tipo = $e['tipo_entrega'] ?? '';
        if (!in_array($tipo, ['domicilio', 'oficina'], true)) $falta['tipo_entrega'] = 'Elige cómo quieres recibirlo.';
        if ($tipo === 'domicilio' && mb_strlen((string)($e['direccion'] ?? '')) < 5) $falta['direccion'] = 'Escribe la dirección de tu casa.';
        return $falta;
    }
}
