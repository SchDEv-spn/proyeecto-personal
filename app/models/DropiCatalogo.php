<?php

/**
 * Catálogo de Dropi a través de su conector MCP (list_products), para
 * "Importar de Dropi" en Productos. Reemplaza la API de integración, que
 * nunca se tuvo: usa la misma conexión OAuth de Seguimiento (DropiMcpAuth).
 *
 * El MCP no tiene "traer un producto por id": se busca por nombre o por
 * proveedor (supplier_id) y se elige de la lista. La forma exacta de cada producto no está documentada,
 * así que normalizar() prueba los nombres de campo más comunes y guarda el
 * producto tal cual llegó en 'crudo' para poder revisarlo en pantalla.
 */
class DropiCatalogo
{
    /** CDN donde Dropi guarda las fotos cuando llegan como ruta relativa. */
    private const CDN_FOTOS = 'https://d39ru7awumhhs2.cloudfront.net/';

    public function conectado(): bool
    {
        return (new DropiMcpAuth())->conectado();
    }

    /**
     * Busca productos por nombre (texto literal dentro del nombre), por proveedor o por ambos.
     * 'mas' dice si puede haber otra página después de esta.
     * @return array{ok:bool, productos?:array, mas?:bool, error?:string}
     */
    public function buscar(string $texto, int $cuantos = 24, int $proveedor = 0, int $desde = 0): array
    {
        $args = ['page_size' => max(1, min(100, $cuantos)), 'start_data' => max(0, $desde), 'get_stock' => true];
        if (trim($texto) !== '') $args['search'] = trim($texto);
        if ($proveedor > 0) $args['supplier_id'] = $proveedor;

        $r = $this->llamar($args);
        if (!$r['ok']) return $r;

        $productos = [];
        foreach ($r['lista'] as $raw) {
            $n = self::normalizar($raw);
            // Por si Dropi no respetara el filtro: un producto de otro proveedor nunca puede colarse aquí.
            if ($proveedor > 0 && $n['proveedor_id'] !== $proveedor) continue;
            if ($n['id'] > 0 && $n['nombre'] !== '') $productos[] = $n;
        }
        return ['ok' => true, 'productos' => $productos, 'mas' => count($r['lista']) >= $args['page_size']];
    }

    /**
     * Un producto por su id: se busca con el mismo texto con que se encontró
     * y, si no aparece, se recorre el catálogo por páginas (solo el del proveedor, si se conoce).
     * @return array{ok:bool, producto?:array, error?:string}
     */
    public function porId(int $id, string $texto = '', int $proveedor = 0): array
    {
        if ($id <= 0) return ['ok' => false, 'error' => 'Producto de Dropi no válido.'];

        if (trim($texto) !== '') {
            $r = $this->buscar($texto, 100, $proveedor);
            if (!$r['ok']) return $r;
            foreach ($r['productos'] as $p) if ($p['id'] === $id) return ['ok' => true, 'producto' => $p];
        }

        // El MCP no busca por id: se recorre el catálogo por páginas de 100,
        // con tope de 40 páginas o 25 segundos, lo que llegue primero.
        $inicio = microtime(true);
        for ($pag = 0; $pag < 40 && microtime(true) - $inicio < 25; $pag++) {
            $r = $this->llamar(['page_size' => 100, 'start_data' => $pag * 100, 'get_stock' => true] + ($proveedor > 0 ? ['supplier_id' => $proveedor] : []));
            if (!$r['ok']) return $r;
            if (!$r['lista']) break;
            foreach ($r['lista'] as $raw) {
                $p = self::normalizar($raw);
                if ($p['id'] === $id) return ['ok' => true, 'producto' => $p];
            }
        }
        return ['ok' => false, 'error' => 'No encontré el producto ' . $id . ' en el catálogo que entrega Dropi. Búscalo por una palabra de su nombre.'];
    }

    /** @return array{ok:bool, lista?:array, error?:string} */
    private function llamar(array $args): array
    {
        $t = (new DropiMcpAuth())->tokenVigente();
        if (empty($t['ok'])) return ['ok' => false, 'error' => $t['error'] ?? 'Dropi no está conectado.'];

        $r = (new DropiMcpCliente($t['token']))->llamar('list_products', $args);
        if (!$r['ok']) return $r;
        return ['ok' => true, 'lista' => self::buscarLista((array)($r['datos'] ?? []))];
    }

    /** La primera lista de productos dentro de la respuesta, esté donde esté. */
    private static function buscarLista(array $datos): array
    {
        if ($datos && array_keys($datos) === range(0, count($datos) - 1)) {
            $primero = $datos[0] ?? null;
            if (is_array($primero) && (isset($primero['name']) || isset($primero['id']))) return $datos;
        }
        foreach (['products', 'productos', 'items', 'data', 'objects', 'results'] as $k) {
            if (isset($datos[$k]) && is_array($datos[$k])) {
                $l = self::buscarLista($datos[$k]);
                if ($l) return $l;
            }
        }
        foreach ($datos as $v) {
            if (is_array($v)) {
                $l = self::buscarLista($v);
                if ($l) return $l;
            }
        }
        return [];
    }

    /**
     * Lleva un producto de Dropi (del MCP o de la API vieja) a una forma fija.
     * @return array{id:int, nombre:string, costo:float, sugerido:float, descripcion:string,
     *               foto:string, stock:?int, proveedor_id:int, variaciones:array, crudo:array}
     */
    public static function normalizar(array $p): array
    {
        $num = function (...$claves) use ($p): float {
            foreach ($claves as $k) if (isset($p[$k]) && is_numeric($p[$k])) return (float)$p[$k];
            return 0.0;
        };

        // Stock: un número directo o la suma de las bodegas.
        $stock = null;
        foreach (['stock', 'total_stock', 'stock_total', 'quantity'] as $k) {
            if (isset($p[$k]) && is_numeric($p[$k])) { $stock = (int)$p[$k]; break; }
        }
        if ($stock === null) {
            foreach (['warehouse_product', 'warehouses', 'stocks'] as $k) {
                if (!empty($p[$k]) && is_array($p[$k])) {
                    $stock = 0;
                    foreach ($p[$k] as $w) $stock += (int)($w['stock'] ?? ($w['quantity'] ?? 0));
                    break;
                }
            }
        }

        $variaciones = [];
        foreach ((array)($p['variations'] ?? ($p['variaciones'] ?? [])) as $v) {
            if (!is_array($v) || !isset($v['id'])) continue;
            $partes = [];
            $attrs = $v['attribute_values'] ?? ($v['attributes'] ?? []);
            if (is_array($attrs)) {
                foreach ($attrs as $a) {
                    $valor = is_array($a) ? ($a['value'] ?? ($a['name'] ?? '')) : $a;
                    $valor = trim((string)$valor);
                    // Dropi manda los colores en mayúsculas (AZUL): en la landing van como «Azul».
                    if ($valor !== '' && $valor === mb_strtoupper($valor)) $valor = mb_convert_case(mb_strtolower($valor), MB_CASE_TITLE);
                    if ($valor !== '') $partes[] = $valor;
                }
            } elseif (is_string($attrs) && trim($attrs) !== '') {
                $partes[] = trim($attrs);
            }
            if (!$partes && !empty($v['name'])) $partes[] = trim((string)$v['name']);
            $variaciones[] = [
                'id'       => (int)$v['id'],
                'etiqueta' => trim(implode(' / ', $partes)),
                'stock'    => isset($v['stock']) && is_numeric($v['stock']) ? (int)$v['stock'] : null,
                'sugerido' => isset($v['suggested_price']) && is_numeric($v['suggested_price']) ? (float)$v['suggested_price'] : 0.0,
            ];
        }

        // Con variantes, el stock del producto viene en 0 aunque las variantes
        // tengan unidades, y el precio sugerido viene solo en cada variante.
        $stockVar = array_filter(array_column($variaciones, 'stock'), 'is_int');
        if ($stockVar && !$stock) $stock = array_sum($stockVar);
        $sugerido = $num('suggested_price', 'precio_sugerido');
        if ($sugerido <= 0 && $variaciones) $sugerido = max(array_column($variaciones, 'sugerido'));

        $desc = self::textoDescripcion($p);
        $desc = trim(preg_replace("/\n{3,}/", "\n\n", html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>', '</li>'], "\n", $desc)), ENT_QUOTES, 'UTF-8')));

        // Nombre sin el SKU que los proveedores le pegan al final («… Z03-601»).
        $nombre = trim((string)($p['name'] ?? ($p['title'] ?? ($p['nombre'] ?? ''))));
        $sku = trim((string)($p['sku'] ?? ''));
        if ($sku !== '') $nombre = trim(preg_replace('/[\s\-–]*' . preg_quote($sku, '/') . '$/iu', '', $nombre)) ?: $nombre;
        $nombre = mb_strtoupper(mb_substr($nombre, 0, 1)) . mb_substr($nombre, 1);

        return [
            'id'          => (int)($p['id'] ?? ($p['product_id'] ?? 0)),
            'nombre'      => $nombre,
            'costo'       => $num('sale_price', 'price', 'cost', 'precio'),
            'sugerido'    => $sugerido,
            'descripcion' => mb_substr($desc, 0, 4000),
            'foto'        => self::foto($p),
            'stock'       => $stock,
            'proveedor_id'=> (int)$num('supplier_id', 'user_id') ?: (int)($p['user']['id'] ?? 0),
            'variaciones' => $variaciones,
            'crudo'       => $p,
        ];
    }

    /**
     * La descripción con el nombre de campo que traiga: primero los conocidos y,
     * si no, cualquier campo de texto cuyo nombre suene a descripción o detalle,
     * aunque venga anidado (p. ej. product.details.description).
     */
    private static function textoDescripcion(array $p, int $nivel = 0): string
    {
        foreach (['description', 'descripcion', 'long_description', 'short_description', 'details', 'detail'] as $k) {
            if (isset($p[$k]) && is_string($p[$k]) && trim($p[$k]) !== '') return $p[$k];
        }
        foreach ($p as $k => $v) {
            if (is_string($v) && is_string($k) && preg_match('/descrip|detal|detail|caracter|about/i', $k) && mb_strlen(trim(strip_tags($v))) >= 15) return $v;
        }
        if ($nivel < 2) {
            foreach ($p as $k => $v) {
                if (is_array($v) && !in_array($k, ['variations', 'variaciones', 'photos', 'gallery', 'images'], true)) {
                    $t = self::textoDescripcion($v, $nivel + 1);
                    if ($t !== '') return $t;
                }
            }
        }
        return '';
    }

    private static function foto(array $p): string
    {
        $candidatos = [];
        foreach (['photos', 'gallery', 'images', 'fotos'] as $k) {
            if (!empty($p[$k]) && is_array($p[$k])) { $candidatos[] = reset($p[$k]); break; }
        }
        foreach (['image', 'photo', 'main_image', 'image_url', 'url_image', 'thumbnail', 'foto'] as $k) {
            if (!empty($p[$k])) $candidatos[] = $p[$k];
        }
        foreach ($candidatos as $c) {
            if (is_array($c)) $c = $c['urlS3'] ?? ($c['url'] ?? ($c['image'] ?? ($c['path'] ?? '')));
            $c = trim((string)$c);
            if ($c === '') continue;
            if (preg_match('#^https?://#i', $c)) return $c;
            if (preg_match('#^[\w./-]+\.(jpe?g|png|webp|gif)$#i', $c)) return self::CDN_FOTOS . ltrim($c, '/');
        }
        return '';
    }
}
