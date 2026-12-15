<?php

/**
 * Crea en Dropi la orden de un pedido de la landing, por el conector MCP
 * (create_order), con la conexión OAuth de Seguimiento. Reemplaza la API de
 * integración, que nunca se tuvo.
 *
 * Regla del dueño (2026-12-14): antes de crear la orden se consulta la huella
 * del comprador en Dropi (get_customer_fingerprint_profile). Si entrega MÁS
 * del 50 % de sus pedidos, o si Dropi no tiene datos suyos, se envía. Si
 * entrega el 50 % o menos, el pedido queda RETENIDO: primero se le pide el
 * pago del envío (plantilla «Pago del envío por adelantado») y luego el admin
 * lo manda con «Enviar a Dropi igual».
 *
 * Seguridad: nunca dos órdenes para el mismo pedido. El candado y el
 * dropi_order_id los maneja AdminPedidosController::sincronizarDropi(); aquí,
 * si un intento anterior falló sin saber si Dropi creó la orden, primero se
 * busca en list_orders antes de volver a crear.
 */
class EnvioDropi
{
    /** Por debajo o igual de esto se retiene (porcentaje de entregas). */
    public const UMBRAL_ENTREGAS = 50.0;

    /** Prefijo con que se guarda en dropi_sync_error un pedido retenido. */
    public const PREFIJO_RETENIDO = 'RETENIDO: ';

    /** Prefijo de un error en que no se sabe si la orden quedó creada. */
    public const PREFIJO_DUDA = 'VERIFICAR: ';

    private DropiMcpCliente $mcp;

    public static function conectado(): bool
    {
        return (new DropiMcpAuth())->conectado();
    }

    /**
     * @param array $pedido   fila de pedidos (nombre, apellidos, telefono, departamento,
     *                        municipio, tipo_entrega, direccion, nota_entrega, cantidad_total,
     *                        precio_total, dropi_sync_error, created_at)
     * @param int   $dropiProductId
     * @param array $lineas   [['variation_id' => ?int, 'quantity' => int], …] (una por color)
     * @param bool  $forzar   true = no mirar el riesgo (el admin ya decidió enviarlo)
     * @return array{ok: bool, dropi_order_id: ?int, error: ?string, retenido?: bool, riesgo?: array}
     */
    public function enviar(array $pedido, int $dropiProductId, array $lineas, bool $forzar = false): array
    {
        $t = (new DropiMcpAuth())->tokenVigente();
        if (empty($t['ok'])) return $this->fallo($t['error'] ?? 'Dropi no está conectado: conéctalo en Seguimiento.');
        $this->mcp = new DropiMcpCliente($t['token']);

        $telefono = preg_replace('/\D+/', '', (string)($pedido['telefono'] ?? ''));
        if (strlen($telefono) === 12 && str_starts_with($telefono, '57')) $telefono = substr($telefono, 2);

        // 1) Si un intento anterior quedó en duda, ¿Dropi sí la creó?
        if (str_starts_with((string)($pedido['dropi_sync_error'] ?? ''), self::PREFIJO_DUDA)) {
            $ya = $this->buscarOrdenExistente($pedido, $telefono);
            if ($ya) return ['ok' => true, 'dropi_order_id' => $ya, 'error' => null];
        }

        // 2) Riesgo del comprador.
        $riesgo = $this->riesgo($telefono);
        if (!$forzar && !empty($riesgo['fallo'])) return $this->fallo($riesgo['fallo'] . '. Intenta de nuevo.');
        if (!$forzar && $riesgo['con_datos'] && $riesgo['entregas'] <= self::UMBRAL_ENTREGAS) {
            return [
                'ok' => false, 'dropi_order_id' => null, 'retenido' => true, 'riesgo' => $riesgo,
                'error' => self::PREFIJO_RETENIDO . $riesgo['texto'],
            ];
        }

        // 3) Destino tal como Dropi lo conoce.
        $destino = $this->destino((string)($pedido['departamento'] ?? ''), (string)($pedido['municipio'] ?? ''));
        if (!$destino['ok']) return $this->fallo($destino['error']);

        // 4) La orden.
        $cantidad = max(1, (int)($pedido['cantidad_total'] ?? 1));
        $precioUnidad = round((float)($pedido['precio_total'] ?? 0) / $cantidad, 2);

        $productos = [];
        foreach ($lineas as $l) {
            $item = ['id' => $dropiProductId, 'price' => $precioUnidad, 'quantity' => max(1, (int)$l['quantity'])];
            if (!empty($l['variation_id'])) $item['variation_id'] = (int)$l['variation_id'];
            $productos[] = $item;
        }

        $nombre    = trim((string)($pedido['nombre'] ?? ''));
        $apellidos = trim((string)($pedido['apellidos'] ?? ''));
        if ($apellidos === '' && str_contains($nombre, ' ')) {
            [$nombre, $apellidos] = explode(' ', $nombre, 2);
        }

        $args = [
            'name'          => $nombre,
            'surname'       => $apellidos !== '' ? $apellidos : '.',
            'phone'         => $telefono,
            'state'         => $destino['departamento'],
            'city'          => $destino['ciudad'],
            'rate_type'     => 'CON RECAUDO',
            'products'      => $productos,
            'shop_order_id' => (string)($pedido['id'] ?? ''),
        ];
        if (!empty($destino['zip'])) $args['zip_code'] = $destino['zip'];

        $nota = trim((string)($pedido['nota_entrega'] ?? ''));
        if (($pedido['tipo_entrega'] ?? '') === 'oficina') {
            $args['dir'] = 'Recoge en oficina de Interrapidísimo - ' . $destino['ciudad'];
            $inter = $this->transportadora('INTER');
            if ($inter) $args['distribution_company_id'] = $inter;
            // Las notas de Dropi las lee el proveedor, no el mensajero.
            $notaProveedor = 'Entrega en oficina de Interrapidísimo.';
        } else {
            $args['dir'] = trim((string)($pedido['direccion'] ?? '')) ?: ('Centro - ' . $destino['ciudad']);
            // La «nota al mensajero» (p. ej. «frente a la iglesia») va pegada a la dirección:
            // las notas de la orden de Dropi son para el proveedor y no salen en la guía.
            if ($nota !== '' && mb_stripos($args['dir'], $nota) === false) {
                $args['dir'] = mb_substr($args['dir'] . ' (Ref: ' . $nota . ')', 0, 250);
            }
        }
        if (!empty($notaProveedor)) $args['notes'] = $notaProveedor;

        $r = $this->mcp->llamar('create_order', $args);
        if (!$r['ok']) {
            // Dropi respondió con un rechazo explícito: no se creó nada.
            if (str_starts_with((string)$r['error'], 'Dropi rechazó')) return $this->fallo($r['error']);
            // Cualquier otro fallo (red, tiempo): la orden pudo quedar creada.
            return $this->fallo(self::PREFIJO_DUDA . 'no se supo si Dropi creó la orden (' . mb_substr((string)$r['error'], 0, 120)
                . '). Antes de reintentar se revisa en Dropi.');
        }

        $id = self::idDeOrden((array)($r['datos'] ?? []));
        if (!$id) {
            return $this->fallo(self::PREFIJO_DUDA . 'Dropi respondió pero sin número de orden. Revisa en Dropi.');
        }
        return ['ok' => true, 'dropi_order_id' => $id, 'error' => null, 'riesgo' => $riesgo];
    }

    /**
     * Huella del comprador. Dropi da delivery_probability y return_probability sobre
     * todas sus órdenes (incluidas las en curso). Ambas en 0, o «no se encontró», = sin datos.
     * @return array{con_datos: bool, entregas: float, devoluciones: float, etiqueta: string, texto: string}
     */
    public function riesgo(string $telefono): array
    {
        $sin = ['con_datos' => false, 'entregas' => 0.0, 'devoluciones' => 0.0, 'etiqueta' => '', 'texto' => 'Sin historial en Dropi'];
        if ($telefono === '') return $sin;

        $r = $this->mcp->llamar('get_customer_fingerprint_profile', ['phone' => $telefono]);
        if (!$r['ok']) {
            // «No se encontró huella» puede llegar como error: no es riesgo. Cualquier
            // otro fallo sí detiene el envío: sin saber el riesgo no se manda nada.
            if (stripos((string)$r['error'], 'no se encontr') !== false) return $sin;
            return $sin + ['fallo' => 'No se pudo consultar el historial del cliente en Dropi: ' . mb_substr((string)$r['error'], 0, 120)];
        }
        $texto = json_encode($r['datos'] ?? [], JSON_UNESCAPED_UNICODE);
        if (stripos((string)$texto, 'no se encontr') !== false) return $sin;
        $d = self::aplanar((array)($r['datos'] ?? []));
        $ent = self::porcentaje($d['delivery_probability'] ?? null);
        $dev = self::porcentaje($d['return_probability'] ?? null);
        if ($ent === null && $dev === null) return $sin;
        $ent = (float)$ent; $dev = (float)$dev;
        if ($ent <= 0 && $dev <= 0) return $sin;

        $etiqueta = trim((string)($d['risk_label'] ?? ''));
        return [
            'con_datos'    => true,
            'entregas'     => $ent,
            'devoluciones' => $dev,
            'etiqueta'     => $etiqueta,
            'texto'        => 'Entrega ' . self::fmt($ent) . ' % · Devuelve ' . self::fmt($dev) . ' %' . ($etiqueta !== '' ? ' · ' . $etiqueta : ''),
        ];
    }

    /** @return array{ok: bool, ciudad?: string, departamento?: string, zip?: string, error?: string} */
    private function destino(string $departamento, string $municipio): array
    {
        if ($municipio === '') return ['ok' => false, 'error' => 'El pedido no tiene municipio.'];

        // Dropi guarda los nombres sin tilde (MEDELLIN) y su búsqueda es literal:
        // se busca con el nombre tal cual y sin tildes, y se juntan los resultados.
        $candidatos = [];
        $vistos = [];
        $errorBusqueda = '';
        foreach (array_unique([$municipio, self::sinTildes($municipio)]) as $q) {
            $r = $this->mcp->llamar('search_cities', ['name' => $q]);
            if (!$r['ok']) { $errorBusqueda = (string)$r['error']; continue; }
            foreach (self::lista((array)($r['datos'] ?? [])) as $c) {
                $c['name'] = (string)($c['name'] ?? ($c['nombre'] ?? ($c['city_name'] ?? ($c['city'] ?? ''))));
                $c['department_id'] = $c['department_id'] ?? ($c['state_id'] ?? ($c['departamento_id'] ?? 0));
                $clave = ($c['id'] ?? '') . '|' . $c['name'];
                if ($c['name'] === '' || isset($vistos[$clave])) continue;
                $vistos[$clave] = true;
                $candidatos[] = $c;
            }
        }
        if (!$candidatos && $errorBusqueda !== '') return ['ok' => false, 'error' => 'No se pudo buscar el municipio en Dropi: ' . $errorBusqueda];

        $buscado = self::norm($municipio);
        $iguales = [];
        foreach ($candidatos as $c) {
            if (self::norm($c['name']) === $buscado) $iguales[] = $c;
        }
        // Sin coincidencia exacta: «Medellín» vs «MEDELLIN (ANT)» y parecidos.
        if (!$iguales) {
            foreach ($candidatos as $c) {
                $n = self::norm($c['name']);
                if ($n !== '' && (str_starts_with($n, $buscado . ' ') || str_starts_with($buscado, $n . ' '))) $iguales[] = $c;
            }
        }
        if (!$iguales) {
            $vio = array_slice(array_column($candidatos, 'name'), 0, 4);
            return ['ok' => false, 'error' => "Dropi no tiene el municipio «{$municipio}» con ese nombre. Dropi devolvió: "
                . ($vio ? implode(', ', $vio) : 'nada') . '.'];
        }

        // Departamentos de Dropi: para elegir entre municipios con el mismo nombre
        // y para mandar el departamento con el nombre que Dropi usa.
        $deps = [];
        $rd = $this->mcp->llamar('list_departments', []);
        if ($rd['ok']) {
            foreach (self::lista((array)($rd['datos'] ?? [])) as $d) {
                if (isset($d['id'])) $deps[(int)$d['id']] = (string)($d['name'] ?? '');
            }
        }

        $elegida = null;
        if (count($iguales) === 1) {
            $elegida = $iguales[0];
        } else {
            foreach ($iguales as $c) {
                $dep = $deps[(int)($c['department_id'] ?? 0)] ?? '';
                if ($dep !== '' && self::mismoDepartamento($dep, $departamento)) { $elegida = $c; break; }
            }
        }
        if (!$elegida) return ['ok' => false, 'error' => "Hay varios «{$municipio}» en Dropi y no se pudo saber cuál: créalo a mano en Dropi."];

        $depDropi = $deps[(int)($elegida['department_id'] ?? 0)] ?? '';
        return [
            'ok'           => true,
            'ciudad'       => (string)$elegida['name'],
            'departamento' => $depDropi !== '' ? $depDropi : $departamento,
            'zip'          => trim((string)($elegida['zip_code'] ?? '')),
        ];
    }

    /** Id de la transportadora cuyo nombre contiene $texto (p. ej. INTER → Interrapidísimo). */
    private function transportadora(string $texto): ?int
    {
        $r = $this->mcp->llamar('list_carriers', []);
        if (!$r['ok']) return null;
        foreach (self::lista((array)($r['datos'] ?? [])) as $c) {
            if (isset($c['id']) && stripos(self::norm((string)($c['name'] ?? '')), strtolower($texto)) !== false) return (int)$c['id'];
        }
        return null;
    }

    /** Orden ya creada para este pedido (por shop_order_id o por teléfono), últimos 3 días. */
    private function buscarOrdenExistente(array $pedido, string $telefono): ?int
    {
        $desde = date('Y-m-d', strtotime((string)($pedido['created_at'] ?? 'now')) - 86400);
        $nombre = trim((string)($pedido['nombre'] ?? '') . ' ' . (string)($pedido['apellidos'] ?? ''));
        $r = $this->mcp->llamar('list_orders', ['from' => $desde, 'text_to_search' => $nombre, 'result_number' => 50]);
        if (!$r['ok']) return null;
        foreach (self::lista((array)($r['datos'] ?? [])) as $o) {
            $shop = (string)($o['shop_order_id'] ?? '');
            $tel  = preg_replace('/\D+/', '', (string)($o['customer_phone'] ?? ($o['phone'] ?? '')));
            if (($shop !== '' && $shop === (string)($pedido['id'] ?? '')) || ($telefono !== '' && str_ends_with($tel, $telefono))) {
                $id = self::idDeOrden($o);
                if ($id) return $id;
            }
        }
        return null;
    }

    private function fallo(string $error): array
    {
        // dropi_sync_error es VARCHAR(255).
        return ['ok' => false, 'dropi_order_id' => null, 'error' => mb_substr($error, 0, 250)];
    }

    // ── utilidades ─────────────────────────────────────────────────────────

    private static function idDeOrden(array $d): ?int
    {
        $d = self::aplanar($d);
        foreach (['order_id', 'id', 'orderId'] as $k) {
            if (isset($d[$k]) && preg_match('/\d+/', (string)$d[$k], $m)) return (int)$m[0];
        }
        return null;
    }

    /** Si la respuesta viene envuelta ({order: {...}} / {data: {...}}), saca el objeto. */
    private static function aplanar(array $d): array
    {
        foreach (['order', 'data', 'profile', 'result', 'objects'] as $k) {
            if (isset($d[$k]) && is_array($d[$k]) && array_keys($d[$k]) !== range(0, count($d[$k]) - 1)) return $d[$k] + $d;
        }
        return $d;
    }

    /** La primera lista de objetos dentro de la respuesta. */
    private static function lista(array $d): array
    {
        if ($d && array_keys($d) === range(0, count($d) - 1)) return array_values(array_filter($d, 'is_array'));
        foreach ($d as $v) {
            if (is_array($v)) {
                $l = self::lista($v);
                if ($l) return $l;
            }
        }
        return [];
    }

    /** "45.5" o "45,5 %" → 45.5 (Dropi lo da de 0 a 100). */
    private static function porcentaje($v): ?float
    {
        if ($v === null || $v === '' || $v === 'null') return null;
        $n = (float)str_replace(',', '.', preg_replace('/[^\d.,]/', '', (string)$v));
        return $n;
    }

    private static function fmt(float $n): string
    {
        return rtrim(rtrim(number_format($n, 1, ',', ''), '0'), ',');
    }

    private static function sinTildes(string $s): string
    {
        return strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U']);
    }

    private static function norm(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        $s = preg_replace('/\(.*?\)/', '', $s);
        return trim(preg_replace('/[^a-z0-9]+/', ' ', $s));
    }

    private static function mismoDepartamento(string $a, string $b): bool
    {
        $a = self::norm($a); $b = self::norm($b);
        if ($a === $b) return true;
        // «Bogotá D.C.» / «Cundinamarca», «Valle» / «Valle del Cauca», etc.
        return $a !== '' && $b !== '' && (str_starts_with($a, $b) || str_starts_with($b, $a));
    }
}
