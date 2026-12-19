<?php

/**
 * Club de clientes: la tienda privada de quienes ya recibieron un pedido.
 *
 * Reglas del dueño:
 *  - Todos los productos salen de UN solo proveedor de Dropi, para que un pedido sea un solo envío.
 *  - Regalo: un monto por pedido más otro por cada artículo extra, con tope de extras. Los montos viven en
 *    app_settings y se editan en el panel: nunca escritos en el código que cobra.
 *  - La puerta es un enlace personal (club_accesos.token), sin usuario ni contraseña. El regalo vence a los
 *    N días de creado el enlace; después de usarlo o de vencerse el cliente sigue entrando con precios normales.
 */
class Club extends Model
{
    /** La tienda ya crea pedidos: el dueño puede encender el club. En false, no se puede encender. */
    public const TIENDA_LISTA = true;

    private const REGLAS = [
        // clave => [valor por defecto, mínimo, máximo]
        'regalo'    => [10000, 0, 500000],
        'extra'     => [5000, 0, 500000],
        'extra_max' => [2, 0, 20],
        'dias'      => [20, 1, 365],
        'aviso'     => [10000, 0, 1000000],
    ];

    /** Productos de Dropi por página en el buscador del panel. */
    private const POR_PAGINA = 12;

    /** Estados de un enlace, en el orden de los filtros del panel. */
    public const FILTROS = ['todos', 'sin_abrir', 'abierto', 'usado', 'vencido', 'apagado'];

    private static bool $listo = false;
    private AppSettings $ajustes;

    public function __construct()
    {
        parent::__construct();
        $this->ajustes = new AppSettings();
        $this->crearTablas();
    }

    private function crearTablas(): void
    {
        if (self::$listo) return;
        self::$listo = true;

        Producto::asegurarColumnasClub($this->db);
        $this->db->exec("
            CREATE TABLE IF NOT EXISTS club_accesos (
                id                     INT AUTO_INCREMENT PRIMARY KEY,
                token                  VARCHAR(64)  NOT NULL,
                telefono               VARCHAR(20)  NOT NULL,
                nombre                 VARCHAR(150) NOT NULL DEFAULT '',
                dropi_orden_id         INT NULL,
                creado_at              DATETIME NOT NULL,
                vence_at               DATETIME NOT NULL,
                visto_at               DATETIME NULL,
                veces_visto            INT NOT NULL DEFAULT 0,
                cupon_usado_pedido_id  INT NULL,
                cupon_usado_at         DATETIME NULL,
                activo                 TINYINT(1) NOT NULL DEFAULT 1,
                apagado_at             DATETIME NULL,
                carrito                TEXT NULL,
                entrega                TEXT NULL,
                UNIQUE KEY uq_token (token),
                KEY idx_telefono (telefono),
                KEY idx_orden (dropi_orden_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");
    }

    /* ─────────────────────────────  Reglas  ───────────────────────────── */

    /** @return array{regalo:int, extra:int, extra_max:int, dias:int, aviso:int} */
    public function reglas(): array
    {
        $r = [];
        foreach (self::REGLAS as $k => [$defecto, $min, $max]) {
            $v = $this->ajustes->get('club_' . $k);
            $r[$k] = ($v === null || !is_numeric($v)) ? $defecto : max($min, min($max, (int)$v));
        }
        return $r;
    }

    /**
     * Guarda las reglas que vienen del formulario (montos con puntos de miles).
     * @throws InvalidArgumentException si un campo está vacío o fuera de rango (y entonces no guarda ninguno)
     */
    public function guardarReglas(array $post): void
    {
        $nombres = ['regalo' => 'El regalo por pedido', 'extra' => 'El regalo por artículo extra', 'extra_max' => 'Los extras que dan regalo',
                    'dias' => 'Los días para usarlo', 'aviso' => 'El aviso de poca ganancia'];
        $nuevas = [];
        foreach (self::REGLAS as $k => [, $min, $max]) {
            $v = str_replace(['.', ' ', '$'], '', trim((string)($post[$k] ?? '')));
            if (!ctype_digit($v) || strlen($v) > 9 || (int)$v < $min || (int)$v > $max) {
                throw new InvalidArgumentException($nombres[$k] . ' debe ser un número entre ' . number_format($min, 0, ',', '.') . ' y ' . number_format($max, 0, ',', '.') . '.');
            }
            $nuevas[$k] = (int)$v;
        }
        foreach ($nuevas as $k => $v) $this->ajustes->set('club_' . $k, (string)$v);
    }

    /** Cuánto se descuenta a un pedido de N artículos (suma de las cantidades del carrito). */
    public static function descuento(int $articulos, array $reglas): int
    {
        if ($articulos < 1) return 0;
        return $reglas['regalo'] + $reglas['extra'] * min($articulos - 1, $reglas['extra_max']);
    }

    public function encendido(): bool
    {
        return self::TIENDA_LISTA && $this->ajustes->get('club_activo') === '1';
    }

    /** @throws InvalidArgumentException si todavía no se puede encender */
    public function encender(bool $si): void
    {
        if ($si) {
            if (!self::TIENDA_LISTA) throw new InvalidArgumentException('La tienda del club todavía se está construyendo: se podrá encender cuando esté lista.');
            if ($this->proveedor()['id'] <= 0) throw new InvalidArgumentException('Primero elige el proveedor del club, en Productos.');
            if (!$this->visibles()) throw new InvalidArgumentException('Primero muestra al menos un producto, en Productos.');
        }
        $this->ajustes->set('club_activo', $si ? '1' : '0');
    }

    /* ─────────────────────────────  Proveedor  ───────────────────────────── */

    /** El proveedor del club (0 = sin elegir) y el nombre que le puso el dueño (Dropi solo da el número). */
    public function proveedor(): array
    {
        return ['id' => (int)$this->ajustes->get('club_proveedor_id', '0'), 'nombre' => (string)$this->ajustes->get('club_proveedor_nombre', '')];
    }

    /**
     * Al escoger otro proveedor se le pregunta a Dropi: sirve para saber que existe y, de paso, para
     * ponérselo a los productos tuyos que son de él y todavía no lo tenían.
     */
    public function guardarProveedor(int $id, string $nombre, ?DropiCatalogo $cat = null): void
    {
        if ($id <= 0 || $id > 999999999) throw new InvalidArgumentException('Elige el proveedor del club.');
        if ($id !== $this->proveedor()['id']) {
            $cat = $cat ?? new DropiCatalogo();
            $r = $cat->conectado() ? $cat->buscar('', 100, $id) : ['ok' => false, 'error' => 'Conecta Dropi primero, en Productos, «Importar de Dropi».'];
            if (empty($r['productos']) && !isset($this->proveedoresConocidos()[$id])) {
                throw new InvalidArgumentException($r['ok'] ? 'Dropi no encontró productos del proveedor ' . $id . '.' : ($r['error'] ?? 'Dropi no respondió.'));
            }
            $stmt = $this->db->prepare('UPDATE productos SET dropi_proveedor_id = ? WHERE dropi_product_id = ? AND dropi_proveedor_id IS NULL');
            foreach ($r['productos'] ?? [] as $p) $stmt->execute([$id, $p['id']]);
        }
        $this->ajustes->set('club_proveedor_id', (string)$id);
        $this->ajustes->set('club_proveedor_nombre', mb_substr(trim($nombre), 0, 60));
    }

    /** Proveedores que aparecen en tus productos: [id => cuántos productos]. */
    public function proveedoresConocidos(): array
    {
        return array_map('intval', $this->db->query(
            'SELECT dropi_proveedor_id, COUNT(*) FROM productos WHERE dropi_proveedor_id IS NOT NULL GROUP BY dropi_proveedor_id ORDER BY COUNT(*) DESC, dropi_proveedor_id'
        )->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /**
     * Lo que se busca en Dropi desde el club: el número de un proveedor o una palabra del nombre de un producto.
     * @return array{q:string, texto:string, proveedor:int, desde:int, siguiente:int, productos:array, mas:bool, error:string, conectado:bool}
     */
    public function buscarEnDropi(string $q, int $proveedor = 0, int $desde = 0, ?DropiCatalogo $cat = null): array
    {
        $cat   = $cat ?? new DropiCatalogo();
        $q     = mb_substr(trim($q), 0, 60);
        $texto = $q;
        if ($proveedor <= 0 && preg_match('/^\d{1,9}$/', $q) && (int)$q > 0) {
            $proveedor = (int)$q;
            $texto = '';
        }
        $desde = max(0, min(5000, $desde));
        $out = ['q' => $q, 'texto' => $texto, 'proveedor' => $proveedor, 'desde' => $desde, 'siguiente' => $desde + self::POR_PAGINA,
                'productos' => [], 'mas' => false, 'error' => '', 'conectado' => $cat->conectado()];
        if (!$out['conectado']) return $out;

        $r = $cat->buscar($texto, self::POR_PAGINA, $proveedor, $desde);
        if (!$r['ok']) return ['error' => $r['error'] ?? 'Dropi no respondió.'] + $out;

        $mios = array_flip(array_map('intval', $this->db->query('SELECT dropi_product_id FROM productos WHERE dropi_product_id IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN)));
        foreach ($r['productos'] as $p) $out['productos'][] = $p + ['mio' => isset($mios[$p['id']])];
        $out['mas'] = $r['mas'] && $desde < 5000;
        return $out;
    }

    /** El proveedor de un producto escrito a mano (cuando Dropi no lo entrega). */
    public function ponerProveedor(int $productoId, int $proveedorId): bool
    {
        if ($productoId <= 0 || $proveedorId <= 0 || $proveedorId > 2147483647) return false;
        $stmt = $this->db->prepare('UPDATE productos SET dropi_proveedor_id = ? WHERE id = ? AND dropi_product_id IS NOT NULL');
        $stmt->execute([$proveedorId, $productoId]);
        return $stmt->rowCount() > 0;
    }

    /* ─────────────────────────────  Productos  ───────────────────────────── */

    /**
     * Los productos repartidos como los muestra el panel.
     * @return array{club: array, otros: array, sin: array} club = del proveedor elegido, visibles primero y en su orden
     */
    public function productos(): array
    {
        $prov   = $this->proveedor()['id'];
        $reglas = $this->reglas();
        $un     = self::descuento(1, $reglas); // el peor caso: pedirlo solo carga el regalo completo
        $out    = ['club' => [], 'otros' => [], 'sin' => []];

        $filas = $this->db->query(
            'SELECT id, nombre, imagen_principal, precio_venta, precio_proveedor, costo_envio, activo,
                    dropi_product_id, dropi_proveedor_id, club_activo, club_orden
             FROM productos ORDER BY club_activo DESC, club_orden, id'
        )->fetchAll(PDO::FETCH_ASSOC);

        foreach ($filas as $p) {
            $p['id']           = (int)$p['id'];
            $p['club_activo']  = (int)$p['club_activo'] === 1;
            $p['proveedor']    = (int)$p['dropi_proveedor_id'];
            $p['costo']        = (float)$p['precio_proveedor'] + (float)$p['costo_envio'];
            $p['ganancia']     = (float)$p['precio_venta'] - $p['costo'];
            $p['con_regalo']   = $p['ganancia'] - $un;
            $p['poca']         = $p['con_regalo'] < $reglas['aviso'];
            $p['falta_costo']  = (float)$p['precio_proveedor'] <= 0 || (float)$p['costo_envio'] <= 0;
            if ($p['proveedor'] <= 0) $out['sin'][] = $p;
            elseif ($p['proveedor'] === $prov) $out['club'][] = $p;
            else $out['otros'][] = $p;
        }
        return $out;
    }

    /** Ids de los productos que se ven en la tienda, en su orden. */
    public function visibles(): array
    {
        $stmt = $this->db->prepare('SELECT id FROM productos WHERE club_activo = 1 AND dropi_proveedor_id = ? ORDER BY club_orden, id');
        $stmt->execute([$this->proveedor()['id']]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    public function esDelClub(int $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM productos WHERE id = ? AND dropi_proveedor_id = ?');
        $stmt->execute([$id, $this->proveedor()['id']]);
        return (bool)$stmt->fetchColumn();
    }

    /** Muestra u oculta un producto. Al mostrarlo queda de último. */
    public function mostrar(int $id, bool $si): bool
    {
        $orden = $this->visibles();
        if ($si) {
            if (in_array($id, $orden, true)) return true;
            if (!$this->esDelClub($id)) return false;
            $orden[] = $id;
            $this->db->prepare('UPDATE productos SET club_activo = 1 WHERE id = ?')->execute([$id]);
        } else {
            $this->db->prepare('UPDATE productos SET club_activo = 0 WHERE id = ?')->execute([$id]);
            $orden = array_values(array_diff($orden, [$id]));
        }
        $this->guardarOrden($orden);
        return true;
    }

    /** Sube (-1) o baja (+1) un producto visible una posición. */
    public function mover(int $id, int $paso): void
    {
        $orden = $this->visibles();
        $i = array_search($id, $orden, true);
        if ($i === false) return;
        $j = $i + ($paso < 0 ? -1 : 1);
        if (!isset($orden[$j])) return;
        [$orden[$i], $orden[$j]] = [$orden[$j], $orden[$i]];
        $this->guardarOrden($orden);
    }

    private function guardarOrden(array $ids): void
    {
        $stmt = $this->db->prepare('UPDATE productos SET club_orden = ? WHERE id = ?');
        foreach ($ids as $i => $id) $stmt->execute([$i + 1, $id]);
    }

    /**
     * Busca en Dropi el proveedor de los productos que no lo tienen. El conector no busca por id, así que prueba
     * con el nombre que Dropi usa en las órdenes y con el de la ficha, completo y sus primeras palabras.
     * Con tope de tiempo: si no alcanza, se vuelve a tocar el botón y sigue con los que falten.
     *
     * @return array{ok: bool, puestos: int, faltan: int, error?: string}
     */
    public function traerProveedores(?DropiCatalogo $cat = null, float $segundos = 25): array
    {
        $cat = $cat ?? new DropiCatalogo();
        if (!$cat->conectado()) return ['ok' => false, 'puestos' => 0, 'faltan' => 0, 'error' => 'Conecta Dropi primero, en Productos, «Importar de Dropi».'];

        new DropiOrden(); // crea dropi_productos si falta
        $filas = $this->db->query(
            'SELECT p.id, p.nombre, p.dropi_product_id, d.dropi_nombre
             FROM productos p LEFT JOIN dropi_productos d ON d.dropi_product_id = p.dropi_product_id
             WHERE p.dropi_proveedor_id IS NULL AND p.dropi_product_id IS NOT NULL ORDER BY p.club_revisado_at IS NOT NULL, p.club_revisado_at, p.id'
        )->fetchAll(PDO::FETCH_ASSOC);

        $inicio = microtime(true);
        $puestos = 0;
        $revisado = $this->db->prepare('UPDATE productos SET club_revisado_at = NOW() WHERE id = ?');
        foreach ($filas as $p) {
            if (microtime(true) - $inicio > $segundos) break;
            foreach (self::textosDeBusqueda((string)$p['dropi_nombre'], (string)$p['nombre']) as $texto) {
                $r = $cat->buscar($texto, 100);
                if (!$r['ok']) return ['ok' => false, 'puestos' => $puestos, 'faltan' => count($filas) - $puestos, 'error' => $r['error'] ?? 'Dropi no respondió.'];
                foreach ($r['productos'] as $d) {
                    if ($d['id'] === (int)$p['dropi_product_id'] && $d['proveedor_id'] > 0) {
                        if ($this->ponerProveedor((int)$p['id'], $d['proveedor_id'])) $puestos++;
                        break 2;
                    }
                }
                if (microtime(true) - $inicio > $segundos) break;
            }
            $revisado->execute([$p['id']]);
        }
        return ['ok' => true, 'puestos' => $puestos, 'faltan' => count($filas) - $puestos];
    }

    /** @return string[] */
    public static function textosDeBusqueda(string ...$nombres): array
    {
        $textos = [];
        foreach ($nombres as $n) {
            $n = trim(preg_replace('/\s+/u', ' ', $n));
            if ($n === '') continue;
            $palabras = explode(' ', $n);
            $textos[] = $n;
            if (count($palabras) > 2) $textos[] = implode(' ', array_slice($palabras, 0, 2));
        }
        return array_values(array_unique($textos));
    }

    /* ─────────────────────────────  Enlaces de los clientes  ───────────────────────────── */

    /** El estado de un enlace en SQL, en orden de importancia. */
    private const ESTADO_SQL = "CASE
        WHEN activo = 0 THEN 'apagado'
        WHEN cupon_usado_pedido_id IS NOT NULL THEN 'usado'
        WHEN vence_at < :ahora THEN 'vencido'
        WHEN visto_at IS NOT NULL THEN 'abierto'
        ELSE 'sin_abrir' END";

    /** Cuántos enlaces hay en cada estado (siempre todas las claves de FILTROS). */
    public function conteo(): array
    {
        $stmt = $this->db->prepare('SELECT ' . self::ESTADO_SQL . ' AS e, COUNT(*) FROM club_accesos GROUP BY e');
        $stmt->execute([':ahora' => date('Y-m-d H:i:s')]);
        $porEstado = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        $out = array_fill_keys(self::FILTROS, 0);
        foreach ($porEstado as $e => $n) $out[$e] = (int)$n;
        $out['todos'] = array_sum(array_map('intval', $porEstado));
        return $out;
    }

    /** @return array{filas: array, total: int} los más nuevos primero */
    public function accesos(string $filtro = 'todos', string $buscar = '', int $cuantos = 30): array
    {
        $donde = [];
        $p = [':ahora' => date('Y-m-d H:i:s')];
        if ($filtro !== 'todos' && in_array($filtro, self::FILTROS, true)) {
            $donde[] = 'x.estado = :estado';
            $p[':estado'] = $filtro;
        }
        $buscar = trim($buscar);
        if ($buscar !== '') {
            $like = static fn(string $t): string => '%' . addcslashes($t, '%_\\') . '%';
            $digitos = preg_replace('/\D+/', '', $buscar);
            if ($digitos !== '' && preg_match('/^[\d\s+().-]+$/', $buscar)) {
                // Pegado con +57 delante: en la tabla van los 10 dígitos.
                $donde[] = 'x.telefono LIKE :q';
                $p[':q'] = $like(strlen($digitos) > 10 ? substr($digitos, -10) : $digitos);
            } else {
                $donde[] = 'x.nombre LIKE :q';
                $p[':q'] = $like($buscar);
            }
        }
        $sub = 'FROM (SELECT a.*, ' . self::ESTADO_SQL . ' AS estado FROM club_accesos a) x' . ($donde ? ' WHERE ' . implode(' AND ', $donde) : '');

        $stmt = $this->db->prepare('SELECT COUNT(*) ' . $sub);
        $stmt->execute($p);
        $total = (int)$stmt->fetchColumn();

        $stmt = $this->db->prepare('SELECT x.* ' . $sub . ' ORDER BY x.creado_at DESC, x.id DESC LIMIT ' . max(1, min(1000, $cuantos)));
        $stmt->execute($p);
        return ['filas' => $stmt->fetchAll(PDO::FETCH_ASSOC), 'total' => $total];
    }

    /** La dirección pública de la que cuelgan los enlaces: baseEnlace() + token. */
    public static function baseEnlace(): string
    {
        $host = preg_replace('/[^A-Za-z0-9\.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
        return (es_entorno_local() ? 'http' : 'https') . '://' . $host . BASE_URL . '/club/';
    }

    /**
     * El enlace que le toca a cada orden de Dropi, para ponerlo en el mensaje «Pedir foto». Aquí NO se guarda
     * nada: el token sale siempre igual para la misma orden, y el acceso se crea cuando el mensaje se envía
     * (registrarEnvio). Así, mirar la lista no llena el club de enlaces que nadie recibió.
     *
     * No hay enlace si el club está apagado, la orden no está entregada, el dueño le apagó el suyo a ese
     * cliente, o esta orden ya gastó su regalo (usado o vencido).
     *
     * @param array $ordenes  filas de dropi_ordenes (id, estado, telefono)
     * @return array<int, array{token:string, vence_at:string}>  por id de la orden
     */
    public function enlacesDe(array $ordenes): array
    {
        if (!$this->encendido()) return [];
        $tels = [];
        foreach ($ordenes as $o) {
            $tel = self::telefono10((string)$o['telefono']);
            if ($o['estado'] === 'entregado' && $tel !== '') $tels[(int)$o['id']] = $tel;
        }
        $secreto = $tels ? $this->secreto() : '';
        if ($secreto === '') return [];

        $unicos = array_values(array_unique($tels));
        $marcas = static fn(array $a): string => implode(',', array_fill(0, count($a), '?'));
        $stmt = $this->db->prepare('SELECT * FROM club_accesos WHERE dropi_orden_id IN (' . $marcas($tels) . ') OR telefono IN (' . $marcas($unicos) . ') ORDER BY id');
        $stmt->execute([...array_keys($tels), ...$unicos]);
        $deOrden = $ultimo = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $a) {
            if ($a['dropi_orden_id'] !== null) $deOrden[(int)$a['dropi_orden_id']] = $a;
            $ultimo[$a['telefono']] = $a;
        }

        $ahora = date('Y-m-d H:i:s');
        $vence = date('Y-m-d 23:59:59', strtotime('+' . $this->reglas()['dias'] . ' days'));   // el último día cuenta completo
        $out = [];
        foreach ($tels as $id => $tel) {
            $propio = $deOrden[$id] ?? null;
            if (!(int)(($propio ?? $ultimo[$tel] ?? ['activo' => 1])['activo'])) continue;
            if ($propio && ($propio['cupon_usado_pedido_id'] !== null || $propio['vence_at'] < $ahora)) continue;
            $out[$id] = $propio
                ? ['token' => $propio['token'], 'vence_at' => $propio['vence_at']]
                : ['token' => substr(hash_hmac('sha256', 'club|' . $id, $secreto), 0, 32), 'vence_at' => $vence];
        }
        return $out;
    }

    /**
     * El mensaje con el enlace de esta orden se envió: se abre su acceso. Solo un regalo vivo por teléfono: los
     * anteriores sin usar vencen ahora (ese cliente sigue entrando por ellos, pero sin regalo).
     * Repetirlo no crea otro ni alarga la fecha.
     */
    public function registrarEnvio(array $orden): bool
    {
        $enlace = $this->enlacesDe([$orden])[(int)$orden['id']] ?? null;
        if (!$enlace) return false;

        $ahora = date('Y-m-d H:i:s');
        $tel   = self::telefono10((string)$orden['telefono']);
        $this->db->prepare('UPDATE club_accesos SET vence_at = ? WHERE telefono = ? AND token <> ? AND cupon_usado_pedido_id IS NULL AND vence_at > ?')
            ->execute([date('Y-m-d H:i:s', time() - 1), $tel, $enlace['token'], $ahora]);
        return $this->db->prepare('INSERT INTO club_accesos (token, telefono, nombre, dropi_orden_id, creado_at, vence_at) VALUES (?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE id = id')
            ->execute([$enlace['token'], $tel, mb_substr(trim($orden['nombre'] . ' ' . $orden['apellidos']), 0, 150), (int)$orden['id'], $ahora, $enlace['vence_at']]);
    }

    /** Los 10 dígitos del teléfono, o '' si no alcanza. */
    private static function telefono10(string $telefono): string
    {
        $d = (string)preg_replace('/\D+/', '', $telefono);
        return strlen($d) >= 10 ? substr($d, -10) : '';
    }

    /** Con lo que se firman los tokens, para que nadie los pueda adivinar. Se crea una sola vez. */
    private function secreto(): string
    {
        $s = (string)$this->ajustes->get('club_secreto', '');
        if ($s !== '') return $s;
        // INSERT IGNORE: si dos pantallas llegan a la vez, las dos se quedan con el primero.
        $this->db->prepare('INSERT IGNORE INTO app_settings (`key`, `value`) VALUES (?, ?)')->execute(['club_secreto', bin2hex(random_bytes(32))]);
        return (string)$this->ajustes->get('club_secreto', '');
    }

    /** Apaga o vuelve a encender el enlace de un cliente. */
    public function activarAcceso(int $id, bool $si): bool
    {
        $stmt = $this->db->prepare('UPDATE club_accesos SET activo = ?, apagado_at = ? WHERE id = ?');
        $stmt->execute([$si ? 1 : 0, $si ? null : date('Y-m-d H:i:s'), $id]);
        return $stmt->rowCount() > 0;
    }

    /** Del enlace al pedido (las ventas y la ganancia llegan con los pedidos del club). */
    public const PERIODOS = ['7' => '7 días', '30' => '30 días', 'mes' => 'Este mes', 'todo' => 'Todo'];

    /**
     * Pestaña «Resultados». El dinero y los estados salen de DashboardDropi: son los mismos números del canal «Club» en
     * «Ventas reales». Las tarjetas y lo más pedido cuentan los pedidos hechos en el período; el embudo, los enlaces enviados
     * en el período y hasta dónde llegó cada uno.
     */
    public function resultados(string $p): array
    {
        $hoy = new DateTime('now', new DateTimeZone('America/Bogota'));
        $periodo = in_array($p, ['7', '30'], true)
            ? DashboardDropi::periodo('personalizado', (clone $hoy)->modify('-' . ((int)$p - 1) . ' days')->format('Y-m-d'), $hoy->format('Y-m-d'))
            : DashboardDropi::periodo($p === 'mes' ? 'mes' : 'siempre');
        $rango = [$periodo['inicio']->format('Y-m-d H:i:s'), $periodo['fin']->format('Y-m-d H:i:s')];
        $ordenes = (new DashboardDropi())->delClub($periodo['inicio'], $periodo['fin']);

        $leer = function (string $sql) use ($rango): array {
            $stmt = $this->db->prepare($sql);
            $stmt->execute($rango);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        };

        $r = ['vendido' => 0.0, 'ganancia' => 0.0, 'fletes' => 0.0, 'regalos' => 0.0, 'entregados' => 0, 'art_entregados' => 0,
              'pedidos' => 0, 'articulos' => 0, 'top' => [], 'embudo' => ['enviados' => 0, 'abiertos' => 0, 'pidieron' => 0, 'recibieron' => 0]];

        $pidio = $recibio = [];   // enlace => true
        foreach ($leer("SELECT id, club_acceso_id, cantidad_total, descuento_total FROM pedidos WHERE canal = 'club' AND created_at >= ? AND created_at < ?") as $f) {
            $o = $ordenes[(int)$f['id']] ?? null;
            if (!$o) continue;
            $pidio[(int)$f['club_acceso_id']] = true;
            if ($o['estado'] === 'devolucion') $r['fletes'] += $o['flete_devolucion'];
            if ($o['estado'] === 'cancelado') continue;
            $r['pedidos']++;
            $r['articulos'] += (int)$f['cantidad_total'];
            if ($o['estado'] !== 'entregado') continue;
            $recibio[(int)$f['club_acceso_id']] = true;
            $r['entregados']++;
            $r['art_entregados'] += (int)$f['cantidad_total'];
            $r['vendido']  += $o['valor'];
            $r['ganancia'] += (float)$o['esperado'];
            $r['regalos']  += (float)$f['descuento_total'];
        }
        $r['ganancia'] -= $r['fletes'];

        foreach ($leer('SELECT id, visto_at FROM club_accesos WHERE creado_at >= ? AND creado_at < ?') as $a) {
            $pidioEste = isset($pidio[(int)$a['id']]);
            $r['embudo']['enviados']++;
            $r['embudo']['abiertos']   += (int)($a['visto_at'] !== null || $pidioEste);
            $r['embudo']['pidieron']   += (int)$pidioEste;
            $r['embudo']['recibieron'] += (int)isset($recibio[(int)$a['id']]);
        }

        foreach ($leer("
            SELECT i.pedido_id, i.producto_id, i.nombre, i.cantidad, COALESCE(NULLIF(pr.imagen_principal, ''), i.foto) AS foto
            FROM pedido_items i JOIN pedidos p ON p.id = i.pedido_id LEFT JOIN productos pr ON pr.id = i.producto_id
            WHERE p.canal = 'club' AND p.created_at >= ? AND p.created_at < ? ORDER BY i.id") as $i) {
            if (($ordenes[(int)$i['pedido_id']]['estado'] ?? 'cancelado') === 'cancelado') continue;
            $t = &$r['top'][(int)$i['producto_id']];
            $t = ['nombre' => $i['nombre'], 'foto' => $i['foto'], 'cantidad' => ($t['cantidad'] ?? 0) + (int)$i['cantidad']];
            unset($t);
        }
        usort($r['top'], static fn($a, $b) => $b['cantidad'] <=> $a['cantidad']);
        $r['top'] = array_slice($r['top'], 0, 5);

        $r['hay'] = (bool)$this->db->query('SELECT 1 FROM club_accesos LIMIT 1')->fetchColumn();
        return $r;
    }
}
