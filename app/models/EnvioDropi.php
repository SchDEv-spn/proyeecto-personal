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

    /** Prefijo de un pedido a oficina que espera a que se elija cuál oficina. */
    public const PREFIJO_OFICINA = 'OFICINA: ';

    /** Marca, al final del error de oficina, que el admin ya había autorizado el envío. */
    public const MARCA_AUTORIZADO = ' (ya autorizado)';

    /** app_settings: oficinas conocidas por municipio y caché de transportadoras. */
    private const CLAVE_OFICINAS = 'dropi_oficinas';
    private const CLAVE_TRANSPORTADORAS = 'dropi_transportadoras_cache';

    /** Municipios que Dropi llama distinto: nombre en la tienda (pasado por norm()) → como lo escribe Dropi. */
    private const ALIAS_CIUDAD = [
        'agustin codazzi'       => 'codazzi',
        'ansermanuevo'          => 'anserma nuevo',
        'cartagena de indias'   => 'cartagena',
        'chibolo'               => 'chivolo',
        'donmatias'             => 'don matias',
        'el penol'              => 'peñol',
        'el socorro'            => 'socorro',
        'isnos'                 => 'san jose de isnos',
        'patia'                 => 'el bordo',
        'santa fe de antioquia' => 'santafe de antioquia',
        'valle del guamuez'     => 'la hormiga',
    ];

    private DropiMcpCliente $mcp;
    private string $errorConexion = 'Dropi no está conectado: conéctalo en Seguimiento.';
    private int $limite;

    /** @param int $limite segundos que se espera cada respuesta de Dropi (el aviso al celular espera poco) */
    public function __construct(int $limite = 60)
    {
        $this->limite = $limite;
    }

    public static function conectado(): bool
    {
        return (new DropiMcpAuth())->conectado();
    }

    /**
     * @param array $pedido   fila de pedidos (nombre, apellidos, telefono, departamento,
     *                        municipio, tipo_entrega, direccion, nota_entrega, cantidad_total,
     *                        precio_total, dropi_sync_error, created_at)
     * @param int   $dropiProductId
     * @param array $lineas   [['variation_id' => ?int, 'quantity' => int], …] (una por color). Si el pedido trae varios
     *                        productos, cada línea dice además el suyo y su precio: 'id' y 'price' (ver repartir())
     * @param bool  $forzar   true = no mirar el riesgo (el admin ya decidió enviarlo)
     * @return array{ok: bool, dropi_order_id: ?int, error: ?string, retenido?: bool, riesgo?: array}
     */
    public function enviar(array $pedido, int $dropiProductId, array $lineas, bool $forzar = false): array
    {
        // 0) A oficina en un municipio con varias oficinas: no se adivina cuál.
        $esOficina = ($pedido['tipo_entrega'] ?? '') === 'oficina';
        $oficina = trim((string)($pedido['dropi_oficina'] ?? ''));
        if ($esOficina && $oficina === '') {
            $conocidas = self::oficinasDe((string)($pedido['municipio'] ?? ''));
            if (count($conocidas) >= 2) {
                return [
                    'ok' => false, 'dropi_order_id' => null, 'falta_oficina' => true,
                    'error' => self::PREFIJO_OFICINA . ($pedido['municipio'] ?? '') . ' tiene ' . count($conocidas)
                        . ' oficinas: elige a cuál va en «Envío en Dropi» del pedido.' . ($forzar ? self::MARCA_AUTORIZADO : ''),
                ];
            }
        }

        if (!$this->conectar()) return $this->fallo($this->errorConexion);

        $telefono = self::telefonoNacional((string)($pedido['telefono'] ?? ''));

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
            $item = ['id' => $l['id'] ?? $dropiProductId, 'price' => $l['price'] ?? $precioUnidad, 'quantity' => max(1, (int)$l['quantity'])];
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
            'shop_order_id' => self::referencia($pedido),
        ];
        if (!empty($destino['zip'])) $args['zip_code'] = $destino['zip'];

        // Transportadora: la que el admin eligió en el pedido; si no, a oficina va
        // por Interrapidísimo y a domicilio la escoge Dropi.
        $transId = (int)($pedido['dropi_transportadora_id'] ?? 0);
        $transNombre = trim((string)($pedido['dropi_transportadora'] ?? ''));
        if ($transId > 0) {
            $args['distribution_company_id'] = $transId;
        } elseif ($esOficina) {
            $inter = $this->transportadora('INTER');
            if ($inter) $args['distribution_company_id'] = $inter;
            $transNombre = '';
        }

        $nota = trim((string)($pedido['nota_entrega'] ?? ''));
        if ($esOficina) {
            $empresa = $transNombre !== '' ? self::nombreBonito($transNombre) : 'Interrapidísimo';
            // Igual que en la orden manual de Dropi: la dirección es «RECLAMA EN OFICINA»
            // y la oficina va con el texto exacto de su lista (p. ej.
            // «PTO/BARRANQUILLA/ATLA/COL/CL 110 25 07 R O»), que el admin copia de Dropi.
            $args['dir'] = mb_substr('RECLAMA EN OFICINA' . ($oficina !== '' ? ' - ' . $oficina : ''), 0, 250);
            // Las notas de Dropi las lee el proveedor, no el mensajero.
            $notaProveedor = 'Entrega en oficina de ' . $empresa . ($oficina !== '' ? ' (' . $oficina . ')' : '') . '.';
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
        if (in_array((string)$id, Pedido::ordenesViejas($pedido), true)) {
            return $this->fallo('Dropi devolvió la misma orden cancelada (#' . $id . ') en vez de crear una nueva: créala a mano en Dropi.');
        }
        return ['ok' => true, 'dropi_order_id' => $id, 'error' => null, 'riesgo' => $riesgo];
    }

    /** Nuestro número de pedido en la orden. Al volver a hacerlo lleva -2, -3…: no es la misma orden que se canceló. */
    private static function referencia(array $pedido): string
    {
        $veces = count(Pedido::ordenesViejas($pedido));
        return (string)($pedido['id'] ?? '') . ($veces > 0 ? '-' . ($veces + 1) : '');
    }

    /** Cómo está la orden en Dropi ahora mismo. @return array{ok: bool, estatus?: string, guia?: string, error?: string} */
    public function estatusOrden(int $dropiOrderId): array
    {
        if (!$this->conectar()) return ['ok' => false, 'error' => $this->errorConexion];
        $r = $this->mcp->llamar('get_order', ['id' => (string)$dropiOrderId]);
        if (!$r['ok']) return ['ok' => false, 'error' => (string)$r['error']];
        $d = (array)($r['datos'] ?? []);
        if (!isset($d['status']) && is_array($d['order'] ?? null)) $d = $d['order'];
        $estatus = is_string($d['status'] ?? null) ? trim($d['status']) : '';
        if ($estatus === '') return ['ok' => false, 'error' => 'Dropi no dijo el estado de la orden.'];
        return ['ok' => true, 'estatus' => $estatus, 'guia' => is_scalar($d['tracking_code'] ?? null) ? (string)$d['tracking_code'] : ''];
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
        if ($ent === null && $dev === null) {
            error_log('[Dropi] historial del cliente sin porcentajes; campos: ' . implode(', ', array_keys($d)));
            return $sin;
        }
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

    /**
     * ¿Cliente positivo o negativo? Para mostrarlo al abrir el pedido, con la misma regla con que se retiene
     * el envío (UMBRAL_ENTREGAS). Con pocas entregas pero ninguna devolución (lo demás va en camino) no se le
     * llama negativo: queda por verificar.
     * @return array{ok: bool, nivel?: string, titulo?: string, texto?: string, recibe?: float, devuelve?: float, error?: string}
     */
    public function cliente(string $telefono): array
    {
        $telefono = self::telefonoNacional($telefono);
        if ($telefono === '') return ['ok' => false, 'error' => 'El pedido no tiene teléfono.'];
        if (!$this->conectar()) return ['ok' => false, 'error' => $this->errorConexion];
        $r = $this->riesgo($telefono);
        if (!empty($r['fallo'])) return ['ok' => false, 'error' => $r['fallo']];
        if (!$r['con_datos']) {
            [$nivel, $titulo] = ['sin_datos', 'Cliente sin historial'];
        } elseif ($r['entregas'] > self::UMBRAL_ENTREGAS) {
            [$nivel, $titulo] = ['positivo', 'Cliente positivo'];
        } elseif ($r['devoluciones'] > 0) {
            [$nivel, $titulo] = ['negativo', 'Cliente negativo'];
        } else {
            [$nivel, $titulo] = ['verificar', 'Cliente por verificar'];
        }
        if (!$r['con_datos']) {
            return ['ok' => true, 'nivel' => $nivel, 'titulo' => $titulo, 'texto' => 'Dropi aún no tiene entregas ni devoluciones de este número.'];
        }
        return ['ok' => true, 'nivel' => $nivel, 'titulo' => $titulo,
                'texto' => 'Según Dropi' . ($r['etiqueta'] !== '' ? ' · ' . $r['etiqueta'] : ''),
                'recibe' => round($r['entregas'], 1), 'devuelve' => round($r['devoluciones'], 1)];
    }

    /** Solo dígitos y sin el 57 del país, como lo espera Dropi. */
    private static function telefonoNacional(string $telefono): string
    {
        $telefono = preg_replace('/\D+/', '', $telefono);
        return strlen($telefono) === 12 && str_starts_with($telefono, '57') ? substr($telefono, 2) : $telefono;
    }

    /** @return array{ok: bool, ciudad?: string, departamento?: string, zip?: string, error?: string} */
    private function destino(string $departamento, string $municipio): array
    {
        if ($municipio === '') return ['ok' => false, 'error' => 'El pedido no tiene municipio.'];

        // Dropi guarda los nombres sin tilde (MEDELLIN) y su búsqueda es literal:
        // se busca con el nombre tal cual, sin tildes y con el que le da Dropi si es
        // otro («Cartagena de Indias» allá es «CARTAGENA»), y se juntan los resultados.
        $alias = self::ALIAS_CIUDAD[self::norm($municipio)] ?? '';
        $candidatos = [];
        $vistos = [];
        $errorBusqueda = '';
        foreach (array_unique(array_filter([$municipio, self::sinTildes($municipio), $alias, str_replace('ñ', 'n', $alias)])) as $q) {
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
        $porAlias = false;
        if (!$iguales && $alias !== '') {
            foreach ($candidatos as $c) {
                if (self::norm($c['name']) === self::norm($alias)) $iguales[] = $c;
            }
            $porAlias = (bool)$iguales;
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
        // Con otro nombre, aunque haya uno solo, tiene que ser del mismo departamento.
        if (count($iguales) === 1 && (!$porAlias || !$deps)) {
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
            'id'           => (int)($elegida['id'] ?? 0),
            'dane'         => trim((string)($elegida['cod_dane'] ?? ($elegida['dane_code'] ?? ''))),
        ];
    }

    private function conectar(): bool
    {
        if (isset($this->mcp)) return true;
        $t = (new DropiMcpAuth())->tokenVigente();
        if (empty($t['ok'])) {
            if (!empty($t['error'])) $this->errorConexion = (string)$t['error'];
            return false;
        }
        $this->mcp = new DropiMcpCliente($t['token'], DropiMcpAuth::SERVER_URL, $this->limite);
        return true;
    }

    /** Id de la transportadora cuyo nombre contiene $texto (p. ej. INTER → Interrapidísimo). */
    private function transportadora(string $texto): ?int
    {
        foreach ($this->transportadoras() as $c) {
            if (stripos(self::norm($c['nombre']), strtolower($texto)) !== false) return $c['id'];
        }
        return null;
    }

    /**
     * Transportadoras de Dropi [['id' => int, 'nombre' => string], …], guardadas un día
     * en app_settings para no preguntar cada vez.
     */
    public function transportadoras(bool $refrescar = false): array
    {
        $ajustes = new AppSettings();
        $cache = json_decode((string)$ajustes->get(self::CLAVE_TRANSPORTADORAS, ''), true);
        if (!$refrescar && is_array($cache) && !empty($cache['lista']) && (time() - (int)($cache['at'] ?? 0)) < 86400) {
            return $cache['lista'];
        }
        if (!$this->conectar()) return is_array($cache) ? (array)($cache['lista'] ?? []) : [];
        $r = $this->mcp->llamar('list_carriers', []);
        if (!$r['ok']) return is_array($cache) ? (array)($cache['lista'] ?? []) : [];
        $lista = [];
        foreach (self::lista((array)($r['datos'] ?? [])) as $c) {
            $nombre = trim((string)($c['name'] ?? ($c['nombre'] ?? '')));
            if (!isset($c['id']) || $nombre === '') continue;
            $lista[] = ['id' => (int)$c['id'], 'nombre' => self::nombreBonito($nombre)];
        }
        if ($lista) $ajustes->set(self::CLAVE_TRANSPORTADORAS, json_encode(['at' => time(), 'lista' => $lista], JSON_UNESCAPED_UNICODE));
        return $lista;
    }

    /**
     * Precio del envío por transportadora (quote_shipping) para este pedido.
     * @return array{ok: bool, opciones?: array, error?: string, crudo?: mixed}
     */
    public function cotizar(array $pedido, int $dropiProductId, array $lineas): array
    {
        if (!$this->conectar()) return ['ok' => false, 'error' => $this->errorConexion];
        $destino = $this->destino((string)($pedido['departamento'] ?? ''), (string)($pedido['municipio'] ?? ''));
        if (!$destino['ok']) return ['ok' => false, 'error' => $destino['error']];
        if ($destino['id'] <= 0 || $destino['dane'] === '') {
            return ['ok' => false, 'error' => 'Dropi no dio el código del municipio para cotizar.'];
        }

        $cantidad = max(1, (int)($pedido['cantidad_total'] ?? 1));
        $precioUnidad = (int)round((float)($pedido['precio_total'] ?? 0) / $cantidad);
        $productos = [];
        foreach ($lineas as $l) {
            $item = ['id' => $l['id'] ?? $dropiProductId, 'type' => !empty($l['variation_id']) ? 'VARIABLE' : 'SIMPLE',
                     'quantity' => max(1, (int)$l['quantity']), 'price' => (int)round($l['price'] ?? $precioUnidad)];
            if (!empty($l['variation_id'])) $item['variation_id'] = (int)$l['variation_id'];
            $productos[] = $item;
        }

        $r = $this->mcp->llamar('quote_shipping', [
            'destination_city' => ['id' => $destino['id'], 'dane_code' => $destino['dane'], 'zip_code' => $destino['zip'] !== '' ? $destino['zip'] : null],
            'products'         => $productos,
            'cash_on_delivery' => true,
        ]);
        if (!$r['ok']) return ['ok' => false, 'error' => 'Dropi no pudo cotizar: ' . mb_substr((string)$r['error'], 0, 160)];

        $nombres = [];
        foreach ($this->transportadoras() as $c) $nombres[$c['id']] = $c['nombre'];

        $opciones = [];
        foreach (self::lista((array)($r['datos'] ?? [])) as $o) {
            $id = (int)self::buscar($o, ['distribution_company_id', 'carrier_id', 'company_id', 'transportadora_id', 'distribution_company', 'carrier', 'id'], 'id');
            $nombre = trim((string)self::buscar($o, ['distribution_company_name', 'carrier_name', 'carrier', 'company', 'transportadora', 'name', 'nombre']));
            if ($nombre === '' && $id > 0) $nombre = $nombres[$id] ?? '';
            if ($id <= 0 && $nombre !== '') {
                foreach ($nombres as $cid => $cn) if (self::norm($cn) === self::norm($nombre)) { $id = $cid; break; }
            }
            $costo = self::buscar($o, ['shipping_cost', 'total_shipping_cost', 'cost', 'price', 'total', 'valor']);
            if ($nombre === '' && $costo === null) continue;
            $opciones[] = [
                'id'       => $id,
                'nombre'   => $nombre !== '' ? self::nombreBonito($nombre) : 'Transportadora ' . $id,
                'costo'    => $costo !== null ? self::pesos((string)$costo) : null,
                'servicio' => trim((string)self::buscar($o, ['service', 'servicio'])),
                'trayecto' => trim((string)self::buscar($o, ['trajectory', 'trayecto'])),
            ];
        }
        usort($opciones, fn($a, $b) => ($a['costo'] ?? PHP_INT_MAX) <=> ($b['costo'] ?? PHP_INT_MAX));
        if (!$opciones) {
            error_log('[Dropi] cotización sin opciones: ' . mb_substr((string)json_encode($r['datos'] ?? null, JSON_UNESCAPED_UNICODE), 0, 600));
            return ['ok' => false, 'error' => 'Dropi respondió, pero sin precios de envío para ' . $destino['ciudad'] . '.', 'crudo' => $r['datos'] ?? null];
        }
        return ['ok' => true, 'opciones' => $opciones, 'ciudad' => $destino['ciudad']];
    }

    // ── oficinas conocidas por municipio ─────────────────────────────────────

    /** Oficinas que el admin ya escribió para este municipio. */
    public static function oficinasDe(string $municipio): array
    {
        $todas = json_decode((string)(new AppSettings())->get(self::CLAVE_OFICINAS, ''), true);
        $clave = self::norm($municipio);
        return ($clave !== '' && is_array($todas) && isset($todas[$clave])) ? array_values((array)$todas[$clave]) : [];
    }

    public static function recordarOficina(string $municipio, string $oficina): void
    {
        self::cambiarOficinas($municipio, function (array $l) use ($oficina) {
            foreach ($l as $o) if (self::norm($o) === self::norm($oficina)) return $l;
            $l[] = $oficina;
            return $l;
        });
    }

    public static function olvidarOficina(string $municipio, string $oficina): void
    {
        self::cambiarOficinas($municipio, fn(array $l) => array_values(array_filter($l, fn($o) => self::norm($o) !== self::norm($oficina))));
    }

    private static function cambiarOficinas(string $municipio, callable $cambio): void
    {
        $clave = self::norm($municipio);
        if ($clave === '') return;
        $ajustes = new AppSettings();
        $todas = json_decode((string)$ajustes->get(self::CLAVE_OFICINAS, ''), true);
        if (!is_array($todas)) $todas = [];
        $lista = array_slice($cambio((array)($todas[$clave] ?? [])), 0, 30);
        if ($lista) $todas[$clave] = $lista; else unset($todas[$clave]);
        $ajustes->set(self::CLAVE_OFICINAS, json_encode($todas, JSON_UNESCAPED_UNICODE));
    }

    /**
     * Reparte el descuento entre las líneas de un pedido con varios productos, en proporción a su precio: Dropi le cobra
     * al cliente la suma de las líneas, y tiene que dar exactamente el total que él vio. Cuando sobran unos pesos que no
     * se dejan repartir en pesos enteros (todas las líneas con varias unidades), van como centavos en una línea.
     *
     * @param array $lineas  con 'price' (por unidad, sin descuento) y 'quantity'
     */
    public static function repartir(array $lineas, int $total): array
    {
        $subtotal = array_sum(array_map(static fn($l) => $l['price'] * $l['quantity'], $lineas));
        if ($subtotal <= 0) return $lineas;
        $resto = $total;
        foreach ($lineas as &$l) {
            $l['price'] = (int)floor($l['price'] * $total / $subtotal);
            $resto -= $l['price'] * $l['quantity'];
        }
        unset($l);

        $orden = array_keys($lineas);
        usort($orden, static fn($a, $b) => $lineas[$b]['quantity'] <=> $lineas[$a]['quantity']);
        foreach ($orden as $k) {   // de la que tiene más unidades a la que tiene menos: con una de 1 siempre queda exacto
            $mas = intdiv($resto, $lineas[$k]['quantity']);
            $lineas[$k]['price'] += $mas;
            $resto -= $mas * $lineas[$k]['quantity'];
        }
        if ($resto > 0) $lineas[$k]['price'] = round($lineas[$k]['price'] + $resto / $lineas[$k]['quantity'], 2);
        return $lineas;
    }

    /** Orden ya creada para este pedido (por shop_order_id o por teléfono), últimos 3 días. */
    private function buscarOrdenExistente(array $pedido, string $telefono): ?int
    {
        $desde = date('Y-m-d', strtotime((string)($pedido['created_at'] ?? 'now')) - 86400);
        $nombre = trim((string)($pedido['nombre'] ?? '') . ' ' . (string)($pedido['apellidos'] ?? ''));
        $r = $this->mcp->llamar('list_orders', ['from' => $desde, 'text_to_search' => $nombre, 'result_number' => 50]);
        if (!$r['ok']) return null;
        $viejas = Pedido::ordenesViejas($pedido);
        foreach (self::lista((array)($r['datos'] ?? [])) as $o) {
            $shop = (string)($o['shop_order_id'] ?? '');
            $tel  = preg_replace('/\D+/', '', (string)($o['customer_phone'] ?? ($o['phone'] ?? '')));
            if (($shop !== '' && $shop === self::referencia($pedido)) || ($telefono !== '' && str_ends_with($tel, $telefono))) {
                $id = self::idDeOrden($o);
                if (in_array((string)$id, $viejas, true)) continue; // la que se canceló para volver a hacerla
                // Un cliente del club puede tener varios pedidos seguidos: la orden de otro no es la de este.
                if ($id && !(new Pedido())->ordenEsDeOtro($id, (int)($pedido['id'] ?? 0))) return $id;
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

    /** "12500.5", "12.500", "$ 12.500,00" → pesos enteros: un punto o coma con 3 cifras detrás separa miles. */
    private static function pesos(string $v): int
    {
        $v = preg_replace('/[^\d.,]/', '', $v);
        $v = preg_replace('/[.,](?=\d{3}(?:[.,]|$))/', '', $v);
        return (int)round((float)str_replace(',', '.', $v));
    }

    private static function fmt(float $n): string
    {
        return rtrim(rtrim(number_format($n, 1, ',', ''), '0'), ',');
    }

    /**
     * Primer valor escalar bajo alguna de esas claves. Si la clave trae un objeto
     * (p. ej. carrier: {id, name}), se toma su campo $sub. También mira un nivel adentro.
     */
    private static function buscar(array $o, array $claves, string $sub = 'name')
    {
        foreach ($claves as $k) {
            if (!isset($o[$k])) continue;
            if (is_scalar($o[$k]) && $o[$k] !== '') return $o[$k];
            if (is_array($o[$k]) && isset($o[$k][$sub]) && is_scalar($o[$k][$sub])) return $o[$k][$sub];
        }
        foreach ($o as $v) {
            if (is_array($v) && $v && array_keys($v) !== range(0, count($v) - 1)) {
                foreach ($claves as $k) {
                    if (isset($v[$k]) && is_scalar($v[$k]) && $v[$k] !== '') return $v[$k];
                }
            }
        }
        return null;
    }

    /** «INTERRAPIDISIMO» → «Interrapidisimo». */
    private static function nombreBonito(string $s): string
    {
        return mb_strtoupper($s) === $s ? mb_convert_case(mb_strtolower($s), MB_CASE_TITLE) : $s;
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
