<?php

/**
 * Órdenes de Dropi traídas de su exportación a Excel (ver DropiImport): UNA fila
 * por orden (clave: el ID de Dropi) y sus líneas de producto en otra tabla. Es la
 * base de Seguimiento — qué pedidos hay que avisar, cuáles esperan en la oficina,
 * cuáles tienen novedad — y quedan guardadas para consultar el historial y, más
 * adelante, alimentar el dashboard (trae valor, costo, flete, comisión, ganancia).
 *
 * Lo que la vendedora hace (avisar al cliente) no cambia el estado de la orden:
 * el estado sale siempre de Dropi. Cada aviso queda en su propia marca de tiempo
 * (aviso_*_at), así una orden sabe qué mensajes ya recibió su cliente.
 */
class DropiOrden extends Model
{
    /** Vistas de Seguimiento. */
    public const VISTAS = ['por_avisar', 'esperando', 'novedad', 'en_camino', 'entregados', 'devoluciones', 'todas'];

    /** Mensaje (plantilla de Seguimiento) → columna donde se anota que ya se envió. */
    public const COLUMNA_AVISO = [
        'enviado'              => 'aviso_enviado_at',
        'en_reparto'           => 'aviso_reparto_at',
        'en_oficina'           => 'aviso_oficina_at',
        'recordatorio_oficina' => 'aviso_recordatorio_at',
        'ultimo_aviso_oficina' => 'aviso_ultimo_at',
        'novedad'              => 'aviso_novedad_at',
        'entregado'            => 'aviso_entregado_at',
    ];

    /** Estados en los que la orden ya no tiene entrega pendiente: una novedad ahí no se atiende. */
    private const ESTADOS_CERRADOS = ['entregado', 'cancelado', 'devolucion'];

    /** Días en oficina desde los que toca cada recordatorio. */
    public const DIAS_RECORDATORIO = 2;
    public const DIAS_ULTIMO_AVISO = 4;

    /**
     * Interrapidísimo devuelve el paquete a los 5 días hábiles de que llega a la
     * oficina. La fecha que se le da al cliente es 4 días hábiles después de la llegada:
     * un día de margen, porque la llegada que registra Dropi puede estar corrida hasta
     * un día. No se cuentan festivos (así el plazo, si algo, se queda corto y no largo).
     */
    private const DIAS_HABILES_PLAZO = 4;

    /** Por qué se devolvió un pedido, tal como se muestra. */
    public const CAUSAS_DEVOLUCION = [
        'no_recogio'    => 'No recogió en la oficina',
        'pago'          => 'No tenía el dinero',
        'direccion'     => 'No se encontró la dirección',
        'contacto'      => 'No contestó',
        'coordinar'     => 'No coordinó la entrega',
        'recoger'       => 'No fue a la bodega',
        'rechazo'       => 'Rechazó el pedido',
        'indeterminada' => 'Causa sin determinar',
    ];

    /** Novedad que se anota cuando el MCP ve el estatus NOVEDAD pero no trae el motivo (solo el Excel lo trae). */
    public const NOVEDAD_SIN_DETALLE = 'Novedad reportada por la transportadora (el motivo llega con el Excel)';

    /** Tipos de novedad y cómo se llaman en pantalla. */
    public const NOVEDAD_ETIQUETAS = [
        'direccion' => 'Dirección',
        'contacto'  => 'Sin contacto',
        'coordinar' => 'Coordinar entrega',
        'pago'      => 'Pago',
        'recoger'   => 'Recoger en bodega',
        'rechazo'   => 'Rechazo',
        'otra'      => 'Otra',
    ];

    /** Transportadoras que trae Dropi (clave_color del nombre) → cómo se nombra al cliente y dónde rastrea su guía. */
    private const TRANSPORTADORAS = [
        'interrapidisimo' => ['Interrapidísimo', 'https://siguetuenvio.interrapidisimo.com/'],
        'envia'           => ['Envia', 'https://envia.co/'],
        'coordinadora'    => ['Coordinadora', 'https://coordinadora.com/rastreo/rastreo-de-guia/'],
    ];

    /** Una orden que no aparece en las últimas importaciones se da por "sin actualizar". */
    private const DIAS_SIN_ACTUALIZAR = 3;

    private static bool $listo = false;

    /**
     * @param bool $crearTablas  false en rutas que no deben tocar el esquema (el pedido de la
     *        landing solo consulta el riesgo del cliente: si las tablas no existen todavía,
     *        las consultas lo toleran y devuelven vacío).
     */
    public function __construct(bool $crearTablas = true)
    {
        parent::__construct();
        if ($crearTablas) $this->crearTablas();
    }

    private function crearTablas(): void
    {
        if (self::$listo) return;
        self::$listo = true;

        $this->db->exec("
            CREATE TABLE IF NOT EXISTS dropi_ordenes (
                id                    INT AUTO_INCREMENT PRIMARY KEY,
                dropi_id              BIGINT UNSIGNED NOT NULL,
                fecha_pedido          DATETIME NULL,
                nombre                VARCHAR(150) NOT NULL DEFAULT '',
                apellidos             VARCHAR(150) NOT NULL DEFAULT '',
                telefono              VARCHAR(20)  NOT NULL DEFAULT '',
                guia                  VARCHAR(50)  NOT NULL DEFAULT '',
                transportadora        VARCHAR(40)  NOT NULL DEFAULT '',
                tipo_entrega          VARCHAR(10)  NOT NULL DEFAULT '',
                departamento          VARCHAR(100) NOT NULL DEFAULT '',
                municipio             VARCHAR(100) NOT NULL DEFAULT '',
                ubicacion_ok          TINYINT(1)   NOT NULL DEFAULT 1,
                estatus               VARCHAR(60)  NOT NULL DEFAULT '',
                estado                VARCHAR(20)  NOT NULL DEFAULT 'otro',
                estatus_desde         DATETIME NULL,
                ultimo_mov            VARCHAR(120) NOT NULL DEFAULT '',
                ultimo_mov_at         DATETIME NULL,
                novedad               VARCHAR(255) NOT NULL DEFAULT '',
                novedad_tipo          VARCHAR(20)  NOT NULL DEFAULT '',
                motivo_cancelacion    VARCHAR(255) NOT NULL DEFAULT '',
                devolucion_causa      VARCHAR(20)  NOT NULL DEFAULT '',
                devolucion_exenta     TINYINT(1)   NOT NULL DEFAULT 0,
                devolucion_nota       VARCHAR(255) NOT NULL DEFAULT '',
                producto              VARCHAR(190) NOT NULL DEFAULT '',
                cantidad              INT NOT NULL DEFAULT 1,
                valor                 DECIMAL(12,2) NOT NULL DEFAULT 0,
                costo_proveedor       DECIMAL(12,2) NOT NULL DEFAULT 0,
                flete                 DECIMAL(12,2) NOT NULL DEFAULT 0,
                flete_devolucion      DECIMAL(12,2) NOT NULL DEFAULT 0,
                comision              DECIMAL(12,2) NOT NULL DEFAULT 0,
                ganancia              DECIMAL(12,2) NULL,
                aviso_enviado_at      DATETIME NULL,
                aviso_reparto_at      DATETIME NULL,
                aviso_novedad_at      DATETIME NULL,
                aviso_oficina_at      DATETIME NULL,
                aviso_recordatorio_at DATETIME NULL,
                aviso_ultimo_at       DATETIME NULL,
                aviso_entregado_at    DATETIME NULL,
                primera_vez_at        DATETIME NOT NULL,
                visto_at              DATETIME NOT NULL,
                UNIQUE KEY uq_dropi_id (dropi_id),
                KEY idx_telefono (telefono),
                KEY idx_estado (estado),
                KEY idx_fecha (fecha_pedido)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $this->db->exec("
            CREATE TABLE IF NOT EXISTS dropi_orden_lineas (
                id               INT AUTO_INCREMENT PRIMARY KEY,
                orden_id         INT NOT NULL,
                dropi_product_id BIGINT UNSIGNED NULL,
                producto         VARCHAR(190) NOT NULL DEFAULT '',
                producto_id      INT NULL,
                variacion        VARCHAR(100) NOT NULL DEFAULT '',
                cantidad         INT NOT NULL DEFAULT 1,
                total            DECIMAL(12,2) NOT NULL DEFAULT 0,
                costo_proveedor  DECIMAL(12,2) NOT NULL DEFAULT 0,
                KEY idx_orden (orden_id),
                KEY idx_producto (producto_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $this->db->exec("
            CREATE TABLE IF NOT EXISTS dropi_productos (
                dropi_product_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
                dropi_nombre     VARCHAR(190) NOT NULL DEFAULT '',
                producto_id      INT NULL,
                sin_equivalente  TINYINT(1) NOT NULL DEFAULT 0,
                updated_at       TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $this->db->exec("
            CREATE TABLE IF NOT EXISTS clientes_riesgo (
                id        INT AUTO_INCREMENT PRIMARY KEY,
                sufijo    CHAR(8)      NOT NULL,
                telefono  VARCHAR(20)  NOT NULL DEFAULT '',
                nombre    VARCHAR(150) NOT NULL DEFAULT '',
                nota      VARCHAR(255) NOT NULL DEFAULT '',
                creado_en DATETIME     NOT NULL,
                UNIQUE KEY uq_sufijo (sufijo)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $this->db->exec("
            CREATE TABLE IF NOT EXISTS dropi_importaciones (
                id           INT AUTO_INCREMENT PRIMARY KEY,
                creado_en    DATETIME NOT NULL,
                usuario      VARCHAR(150) NOT NULL DEFAULT '',
                archivo      VARCHAR(120) NOT NULL DEFAULT '',
                ordenes      INT NOT NULL DEFAULT 0,
                nuevas       INT NOT NULL DEFAULT 0,
                actualizadas INT NOT NULL DEFAULT 0,
                sin_cambios  INT NOT NULL DEFAULT 0
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $this->agregarColumnasNuevas();
        $this->corregirGuiaGenerada();
    }

    /**
     * "Guía generada" de Dropi pasó de "Confirmado" a "Enviado" (la transportadora ya va por el paquete). Las
     * órdenes que se importaron antes siguen con el estado viejo hasta la próxima importación: aquí se pasan de una
     * vez. Idempotente (cuando no queda ninguna con el estado viejo no toca nada) y respeta los avisos ya hechos.
     */
    private function corregirGuiaGenerada(): void
    {
        try {
            $this->db->exec("
                UPDATE dropi_ordenes SET estado = 'enviado'
                WHERE estado = 'confirmado'
                  AND REPLACE(REPLACE(REPLACE(LOWER(estatus), ' ', ''), '_', ''), '-', '') = 'guiagenerada'
            ");
        } catch (\PDOException $e) {
            error_log('[DropiOrden] guía generada → enviado: ' . $e->getMessage());
        }
    }

    /**
     * Columnas que se añadieron después de crear la tabla por primera vez (en una
     * instalación que ya la tiene, CREATE TABLE IF NOT EXISTS no las agrega). Un solo
     * SHOW COLUMNS y ALTER solo de las que faltan, como ContactoManual.
     */
    private function agregarColumnasNuevas(): void
    {
        $nuevas = [
            'novedad_tipo'     => "VARCHAR(20) NOT NULL DEFAULT '' AFTER novedad",
            'aviso_reparto_at' => 'DATETIME NULL AFTER aviso_enviado_at',
            'aviso_novedad_at' => 'DATETIME NULL AFTER aviso_reparto_at',
            'devolucion_causa'  => "VARCHAR(20) NOT NULL DEFAULT ''",
            'devolucion_exenta' => 'TINYINT(1) NOT NULL DEFAULT 0',
            'devolucion_nota'   => "VARCHAR(255) NOT NULL DEFAULT ''",
            // Vendedoras (ver Vendedora): a quién se le atribuye la orden, en qué liquidación se pagó y cuánto.
            'vendedora_id'       => 'INT NULL',
            'liquidacion_id'     => 'INT NULL',
            'comision_vendedora' => 'DECIMAL(12,2) NULL',
        ];

        try {
            $existentes = array_column($this->db->query('SHOW COLUMNS FROM dropi_ordenes')->fetchAll(PDO::FETCH_ASSOC), 'Field');
        } catch (\PDOException $e) {
            return;
        }

        foreach ($nuevas as $col => $def) {
            if (in_array($col, $existentes, true)) continue;
            try {
                $this->db->exec("ALTER TABLE dropi_ordenes ADD COLUMN {$col} {$def}");
            } catch (\PDOException $e) {
                // 1060 = la columna ya existe (otra petición la acaba de añadir).
            }
        }

        // dropi_productos: "no lo tengo en mi tienda" (para que el aviso de emparejar no insista).
        try {
            $mapa = array_column($this->db->query('SHOW COLUMNS FROM dropi_productos')->fetchAll(PDO::FETCH_ASSOC), 'Field');
            if (!in_array('sin_equivalente', $mapa, true)) {
                $this->db->exec('ALTER TABLE dropi_productos ADD COLUMN sin_equivalente TINYINT(1) NOT NULL DEFAULT 0 AFTER producto_id');
            }
        } catch (\PDOException $e) {
            // la tabla se acaba de crear con la columna, o la agregó otra petición
        }
    }

    /* ─────────────────  Productos de Dropi ↔ productos de la tienda  ───────────────── */

    /**
     * Los productos de la tienda para elegir, con los activos primero.
     *
     * @return array<int, array{id: int|string, nombre: string, slug: string, activo: int|string}>
     */
    public function productosTienda(): array
    {
        return $this->db->query("SELECT id, nombre, COALESCE(slug, '') AS slug, activo FROM productos ORDER BY activo DESC, nombre")->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Cada producto de Dropi que llegó en alguna orden, con lo que se sabe de su emparejamiento:
     *  - pendiente: alguna de sus líneas no tiene producto de la tienda y el dueño no dijo "no lo tengo";
     *  - ninguno:   el dueño dijo "no lo tengo en mi tienda";
     *  - emparejado: todas sus líneas apuntan a un producto de la tienda.
     * El producto elegido sale primero de lo guardado (dropi_productos) y, si no hay fila, de las líneas.
     *
     * @return array<int, array{id: string, nombre: string, ordenes: int, estado: string, producto_id: int|null}>
     */
    private function productosDeDropiConEstado(): array
    {
        $filas = $this->db->query("
            SELECT l.dropi_product_id AS id, MAX(l.producto) AS nombre, COUNT(DISTINCT l.orden_id) AS ordenes,
                   SUM(l.producto_id IS NULL) AS lineas_sin_producto, MAX(l.producto_id) AS linea_pid,
                   MAX(m.producto_id) AS mapa_pid, MAX(COALESCE(m.sin_equivalente, 0)) AS sin_equivalente
            FROM dropi_orden_lineas l
            LEFT JOIN dropi_productos m ON m.dropi_product_id = l.dropi_product_id
            WHERE l.dropi_product_id IS NOT NULL
            GROUP BY l.dropi_product_id
            ORDER BY ordenes DESC, nombre
        ")->fetchAll(PDO::FETCH_ASSOC);

        $out = [];
        foreach ($filas as $r) {
            $ninguno = (int)$r['sin_equivalente'] === 1;
            if (!$ninguno && (int)$r['lineas_sin_producto'] > 0) {
                $estado = 'pendiente';
            } else {
                $estado = $ninguno ? 'ninguno' : 'emparejado';
            }
            $pid = $ninguno ? null : ($r['mapa_pid'] !== null ? (int)$r['mapa_pid'] : ($r['linea_pid'] !== null ? (int)$r['linea_pid'] : null));
            $out[] = [
                'id' => (string)$r['id'], 'nombre' => (string)$r['nombre'], 'ordenes' => (int)$r['ordenes'],
                'estado' => $estado, 'producto_id' => $pid,
            ];
        }
        return $out;
    }

    /**
     * Productos de Dropi que llegaron en alguna orden y todavía no se emparejan con uno de la
     * tienda (y que el dueño no marcó como "no lo tengo en mi tienda").
     *
     * @return array<int, array{id: string, nombre: string, ordenes: int}>
     */
    public function productosSinEmparejar(): array
    {
        $out = [];
        foreach ($this->productosDeDropiConEstado() as $p) {
            if ($p['estado'] === 'pendiente') $out[] = ['id' => $p['id'], 'nombre' => $p['nombre'], 'ordenes' => $p['ordenes']];
        }
        return $out;
    }

    /**
     * Los que ya se emparejaron (o se marcaron "no lo tengo en mi tienda"), con la elección actual, para poder
     * corregirla: emparejarProducto() la vuelve a aplicar a todas las órdenes. producto_id null = "no lo tengo".
     *
     * @return array<int, array{id: string, nombre: string, ordenes: int, producto_id: int|null}>
     */
    public function productosEmparejados(): array
    {
        $out = [];
        foreach ($this->productosDeDropiConEstado() as $p) {
            if ($p['estado'] !== 'pendiente') $out[] = ['id' => $p['id'], 'nombre' => $p['nombre'], 'ordenes' => $p['ordenes'], 'producto_id' => $p['producto_id']];
        }
        return $out;
    }

    /**
     * Dice a qué producto de la tienda corresponde un producto de Dropi (o que no lo tiene) y lo
     * aplica de una vez a todas las órdenes ya importadas —sus líneas y el nombre que se muestra—
     * además de guardarlo para las próximas importaciones. No toca productos.dropi_product_id:
     * con él puesto, los pedidos de la landing se enviarían solos a Dropi.
     *
     * @param int|null $productoId  producto de la tienda; null = "no lo tengo en mi tienda"
     * @return bool  false si ese producto de Dropi no tiene órdenes o el producto de la tienda no existe
     */
    public function emparejarProducto(string $dropiId, ?int $productoId): bool
    {
        $dropiId = (string)preg_replace('/\D+/', '', $dropiId);
        if ($dropiId === '') return false;

        $stmt = $this->db->prepare('SELECT COUNT(*), MAX(producto) FROM dropi_orden_lineas WHERE dropi_product_id = ?');
        $stmt->execute([$dropiId]);
        [$lineas, $nombre] = $stmt->fetch(PDO::FETCH_NUM);
        if ((int)$lineas === 0) return false;

        if ($productoId !== null) {
            $stmt = $this->db->prepare('SELECT 1 FROM productos WHERE id = ?');
            $stmt->execute([$productoId]);
            if (!$stmt->fetchColumn()) return false;
        }

        $propia = !$this->db->inTransaction();
        if ($propia) $this->db->beginTransaction();
        try {
            $this->db->prepare("
                INSERT INTO dropi_productos (dropi_product_id, dropi_nombre, producto_id, sin_equivalente)
                VALUES (:id, :nombre, :pid, :sin)
                ON DUPLICATE KEY UPDATE dropi_nombre = VALUES(dropi_nombre), producto_id = VALUES(producto_id), sin_equivalente = VALUES(sin_equivalente)
            ")->execute([':id' => $dropiId, ':nombre' => mb_substr((string)$nombre, 0, 190), ':pid' => $productoId, ':sin' => $productoId === null ? 1 : 0]);

            $this->db->prepare('UPDATE dropi_orden_lineas SET producto_id = :pid WHERE dropi_product_id = :id')
                ->execute([':pid' => $productoId, ':id' => $dropiId]);

            // El nombre que se muestra en cada orden: el de la tienda si hay emparejamiento, si no el de Dropi.
            $this->db->prepare("
                UPDATE dropi_ordenes o
                SET o.producto = COALESCE(LEFT((
                        SELECT GROUP_CONCAT(DISTINCT COALESCE(p.nombre, l.producto) SEPARATOR ' + ')
                        FROM dropi_orden_lineas l LEFT JOIN productos p ON p.id = l.producto_id
                        WHERE l.orden_id = o.id
                    ), 190), o.producto)
                WHERE o.id IN (SELECT orden_id FROM dropi_orden_lineas WHERE dropi_product_id = :id)
            ")->execute([':id' => $dropiId]);

            if ($propia) $this->db->commit();
        } catch (\Throwable $e) {
            if ($propia && $this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
        return true;
    }

    /**
     * El producto de la tienda que más se parece a uno de Dropi, o null si no hay uno claro. Compara
     * las palabras del nombre de Dropi con las del nombre Y de la dirección web de cada producto
     * ("WEIXIER TURBULAR TM" ↔ "Bolso en Cuero", cuya dirección es bolso-turbular), y solo cuentan
     * las palabras que identifican a UN producto de la tienda: "bolso", "reloj" o "cuero" sirven para
     * varios y no deciden nada. Si hay empate no se adivina. Es una sugerencia: el dueño confirma.
     *
     * @param array<int, array{id: int|string, nombre: string, slug?: string}> $tienda
     */
    public static function sugerirProducto(string $nombreDropi, array $tienda): ?int
    {
        $palabras = static function (string $texto): array {
            $out = [];
            foreach (explode(' ', self::textoPlano($texto)) as $p) {
                // "B0LSO" → "bolso": un cero dentro de una palabra casi siempre es una "o" mal escrita
                if (preg_match('/[a-z]/', $p) && strpos($p, '0') !== false) $p = str_replace('0', 'o', $p);
                if (strlen($p) >= 4 && !ctype_digit($p)) $out[$p] = true;
            }
            return array_keys($out);
        };

        $porProducto = [];
        $frecuencia  = [];
        foreach ($tienda as $p) {
            $ps = $palabras($p['nombre'] . ' ' . str_replace('-', ' ', (string)($p['slug'] ?? '')));
            $porProducto[(int)$p['id']] = $ps;
            foreach ($ps as $w) $frecuencia[$w] = ($frecuencia[$w] ?? 0) + 1;
        }

        $dropi = $palabras($nombreDropi);
        $puntos = [];
        foreach ($porProducto as $id => $ps) {
            foreach (array_intersect($dropi, $ps) as $w) {
                if ($frecuencia[$w] === 1) $puntos[$id] = ($puntos[$id] ?? 0) + 1;
            }
        }
        if (!$puntos) return null;

        arsort($puntos);
        $valores = array_values($puntos);
        if (count($valores) > 1 && $valores[0] === $valores[1]) return null;
        return (int)array_key_first($puntos);
    }

    /* ───────────────────────────  Qué mensaje toca enviar  ─────────────────────────── */

    /**
     * El mensaje que corresponde a esta orden ahora mismo, o null si no toca ninguno.
     * Necesita: estado, dias_estado (días en ese estado; en oficina, días en la
     * oficina) y las marcas aviso_*_at. Pura: no consulta nada.
     *
     * Una novedad abierta (la transportadora reportó un problema) pasa por delante de
     * todo: es lo que hace que el paquete se devuelva. Se vuelve a pedir si la novedad
     * cambia (el importador borra aviso_novedad_at cuando cambia su texto).
     *
     * Oficina: primero "ya llegó"; luego el recordatorio a partir de los 2 días y la
     * última oportunidad a partir de los 4 — contados desde que llegó, no desde que se
     * avisó (Interrapidísimo devuelve a los 5 días hábiles de la llegada) y nunca el
     * mismo día que el aviso anterior.
     *
     * En camino: si va en reparto y no se le ha dicho que hoy llega, eso; si no, la guía. La guía también se avisa
     * cuando la orden va en procesamiento o en espera de ruta (Confirmado) y ya la tiene.
     *
     * @return array{estado: string, etiqueta: string, urgente: bool}|null
     */
    public static function siguienteAviso(array $o, ?string $hoy = null): ?array
    {
        $hoy  = $hoy ?? date('Y-m-d');
        $dias = (int)($o['dias_estado'] ?? 0);
        $hay  = static fn($k) => !empty($o[$k]);
        $antesDeHoy = static fn($ts) => !empty($ts) && substr((string)$ts, 0, 10) < $hoy;

        if (trim((string)($o['novedad'] ?? '')) !== '' && !in_array($o['estado'] ?? '', self::ESTADOS_CERRADOS, true) && !$hay('aviso_novedad_at')) {
            return ['estado' => 'novedad', 'etiqueta' => 'Escribir por la novedad', 'urgente' => true];
        }

        switch ($o['estado'] ?? '') {
            case 'en_oficina':
                if (!$hay('aviso_oficina_at')) {
                    return ['estado' => 'en_oficina', 'etiqueta' => 'Avisar que ya llegó', 'urgente' => true];
                }
                $previo = max((string)($o['aviso_oficina_at'] ?? ''), (string)($o['aviso_recordatorio_at'] ?? ''));
                if ($dias >= self::DIAS_ULTIMO_AVISO && !$hay('aviso_ultimo_at') && $antesDeHoy($previo)) {
                    return ['estado' => 'ultimo_aviso_oficina', 'etiqueta' => 'Última oportunidad', 'urgente' => true];
                }
                if ($dias >= self::DIAS_RECORDATORIO && !$hay('aviso_recordatorio_at') && !$hay('aviso_ultimo_at')
                    && $antesDeHoy($o['aviso_oficina_at'] ?? null)) {
                    return ['estado' => 'recordatorio_oficina', 'etiqueta' => 'Enviar recordatorio', 'urgente' => true];
                }
                return null;

            case 'enviado':
                if (clave_color((string)($o['estatus'] ?? '')) === 'enreparto' && !$hay('aviso_reparto_at')) {
                    return ['estado' => 'en_reparto', 'etiqueta' => 'Avisar que llega hoy', 'urgente' => true];
                }
                return $hay('aviso_enviado_at') ? null
                    : ['estado' => 'enviado', 'etiqueta' => 'Notificar que salió', 'urgente' => false];

            case 'confirmado':
                // Ya tiene guía (la transportadora la generó y la orden va en procesamiento o en espera de ruta) y todavía no
                // se le ha enviado al cliente: pasa también cuando se demoró en avisar y el estatus de Dropi ya avanzó.
                return (trim((string)($o['guia'] ?? '')) !== '' && !$hay('aviso_enviado_at'))
                    ? ['estado' => 'enviado', 'etiqueta' => 'Notificar que salió', 'urgente' => false]
                    : null;

            case 'entregado':
                // Solo las recién entregadas: al cargar meses viejos no debe pedirse foto de todo.
                return (!$hay('aviso_entregado_at') && $dias <= 7)
                    ? ['estado' => 'entregado', 'etiqueta' => 'Pedir foto', 'urgente' => false]
                    : null;
        }
        return null;
    }

    /**
     * El aviso que falta según la cola de "Por avisar hoy": lo mismo que siguienteAviso(), salvo "Pedir foto" (pedirle la
     * foto a quien ya recibió es opcional y no es un aviso del envío: seguiría llenando la cola de entregadas de la semana).
     *
     * @return array{estado: string, etiqueta: string, urgente: bool}|null
     */
    public static function avisoDeCola(array $o, ?string $hoy = null): ?array
    {
        if (($o['estado'] ?? '') === 'entregado') return null;
        return self::siguienteAviso($o, $hoy);
    }

    /**
     * La misma regla de avisoDeCola() escrita en SQL: las órdenes a las que todavía les toca un mensaje del envío (guía,
     * llegada a la oficina, reparto, novedad, recordatorios). Es lo que filtra y cuenta "Por avisar hoy" y "Faltan por
     * avisar" en el servidor; si cambia una de las dos, hay que cambiar la otra (test_pendientes.php las compara orden
     * por orden). Solo cuenta las órdenes vigentes (vistas en las últimas importaciones): de las demás no se sabe en qué van.
     *
     * @param string $a      alias de dropi_ordenes en la consulta
     * @param string $vigente condición de "vigente" ya armada para ese alias ('1 = 1' si no hay corte)
     */
    private static function sqlPendiente(string $a, string $vigente): string
    {
        $cerrados = "'" . implode("', '", self::ESTADOS_CERRADOS) . "'";
        $dias     = "COALESCE(DATEDIFF(CURDATE(), DATE({$a}.estatus_desde)), 0)";
        $enReparto = "REPLACE(REPLACE(REPLACE(LOWER({$a}.estatus), ' ', ''), '_', ''), '-', '') = 'enreparto'";
        $previo   = "DATE(GREATEST({$a}.aviso_oficina_at, COALESCE({$a}.aviso_recordatorio_at, {$a}.aviso_oficina_at)))";

        return "({$vigente} AND (
            (TRIM({$a}.novedad) <> '' AND {$a}.estado NOT IN ({$cerrados}) AND {$a}.aviso_novedad_at IS NULL)
            OR ({$a}.estado = 'en_oficina' AND (
                   {$a}.aviso_oficina_at IS NULL
                OR ({$dias} >= " . self::DIAS_ULTIMO_AVISO . " AND {$a}.aviso_ultimo_at IS NULL AND {$previo} < CURDATE())
                OR ({$dias} >= " . self::DIAS_RECORDATORIO . " AND {$a}.aviso_recordatorio_at IS NULL AND {$a}.aviso_ultimo_at IS NULL AND DATE({$a}.aviso_oficina_at) < CURDATE())
            ))
            OR ({$a}.estado = 'enviado' AND ({$a}.aviso_enviado_at IS NULL OR ({$enReparto} AND {$a}.aviso_reparto_at IS NULL)))
            OR ({$a}.estado = 'confirmado' AND TRIM({$a}.guia) <> '' AND {$a}.aviso_enviado_at IS NULL)
        ))";
    }

    /**
     * Cuántas órdenes faltan por avisar (la cola de "Por avisar hoy"): el globito de "Seguimiento" en el menú, que sale
     * en todas las pantallas del panel. Dos consultas livianas; si la tabla todavía no existe devuelve 0.
     */
    public function contarPorAvisar(): int
    {
        try {
            $corte = $this->corteVigente();
            $vig   = $corte !== null ? 'o.visto_at >= ' . $this->db->quote($corte) : '1 = 1';
            return (int)$this->db->query('SELECT COUNT(*) FROM dropi_ordenes o WHERE ' . self::sqlPendiente('o', $vig))->fetchColumn();
        } catch (\PDOException $e) {
            return 0;
        }
    }

    /** Plantilla que se abre por defecto cuando no hay un aviso pendiente. */
    public static function plantillaPorDefecto(string $estado): string
    {
        // Una devolución abre "En espera de confirmación": sirve para retomar la venta si el cliente la quiere.
        return ['en_oficina' => 'en_oficina', 'enviado' => 'enviado', 'entregado' => 'entregado',
                'confirmado' => 'confirmado', 'cancelado' => 'cancelado', 'devolucion' => 'contactado'][$estado] ?? 'nuevo';
    }

    /**
     * Hasta cuándo puede recoger el cliente su pedido en la oficina, dicho como se lo
     * diría una persona: "hoy", "mañana" o "el jueves 29 de octubre". Vacío si no se
     * sabe desde cuándo está ahí.
     *
     * @param string|null $desde  cuándo llegó a la oficina (fecha de DropiOrden.estatus_desde)
     */
    public static function fechaLimite(?string $desde, ?string $hoy = null): string
    {
        if (empty($desde)) return '';

        $hoyTs = strtotime(($hoy ?? date('Y-m-d')) . ' 00:00:00');
        $limite = strtotime(substr($desde, 0, 10) . ' 00:00:00');
        if ($limite === false || $hoyTs === false) return '';

        for ($habiles = 0; $habiles < self::DIAS_HABILES_PLAZO;) {
            $limite = strtotime('+1 day', $limite);
            if ((int)date('N', $limite) < 6) $habiles++;   // lunes a viernes
        }

        $faltan = (int)round(($limite - $hoyTs) / 86400);
        if ($faltan <= 0) return 'hoy';   // ya vencido o vence hoy: que corra
        if ($faltan === 1) return 'mañana';

        $dias  = [1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves', 5 => 'viernes', 6 => 'sábado', 7 => 'domingo'];
        $meses = [1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril', 5 => 'mayo', 6 => 'junio', 7 => 'julio',
                  8 => 'agosto', 9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre'];
        return 'el ' . $dias[(int)date('N', $limite)] . ' ' . (int)date('j', $limite) . ' de ' . $meses[(int)date('n', $limite)];
    }

    /* ─────────────────────────────  Clientes con devolución  ───────────────────────────── */

    /**
     * Por qué se devolvió un pedido, deducido en el momento en que pasa a "devolución":
     * si estaba en la oficina es que no lo recogió; si tenía una novedad abierta, esa
     * es la causa (no tenía el dinero, la dirección no existía…); y si no, lo que diga
     * el texto de Dropi. Sin pistas queda "indeterminada" (el dueño puede decidir si
     * fue culpa del cliente con "no fue culpa del cliente").
     */
    public static function devolucionCausa(?string $estadoAnterior, string $novedadTipoAnterior, string $texto = ''): string
    {
        if ($estadoAnterior === 'en_oficina') return 'no_recogio';

        if (preg_match('/\b(no reclam|no recog|no retir|sin reclamar|sin recoger)/', self::textoPlano($texto))) return 'no_recogio';

        $utiles = ['pago', 'direccion', 'contacto', 'coordinar', 'recoger', 'rechazo'];
        if (in_array($novedadTipoAnterior, $utiles, true)) return $novedadTipoAnterior;

        $tipo = $texto !== '' ? self::novedadTipo($texto) : '';
        return in_array($tipo, $utiles, true) ? $tipo : 'indeterminada';
    }

    /** Últimos 8 dígitos de un teléfono: con eso se reconoce al mismo cliente aunque lo hayan escrito con +57, espacios o 0 inicial. */
    public static function sufijo(string $telefono): string
    {
        return substr((string)preg_replace('/\D+/', '', $telefono), -8);
    }

    /**
     * Qué se sabe de la reputación de estos teléfonos: devoluciones que SÍ fueron culpa
     * del cliente (las que el dueño no marcó como exentas), lo que costaron en fletes
     * de regreso y si alguien lo marcó a mano. Solo devuelve a quien tiene algo.
     *
     * @param  string[] $telefonos
     * @return array<string, array{devoluciones: int, costo: float, ultima: ?string, causa: string, manual: bool, nota: string, nivel: string}>
     *         indexado por los últimos 8 dígitos. nivel: devolvio (1 vez), reincidente (2 o más) o marcado (a mano).
     */
    public function riesgoPorTelefonos(array $telefonos): array
    {
        $sufijos = [];
        foreach ($telefonos as $t) {
            $s = self::sufijo((string)$t);
            if (strlen($s) >= 7) $sufijos[$s] = true;
        }
        if (!$sufijos) return [];

        $out = [];
        foreach (array_chunk(array_keys($sufijos), 500) as $lote) {
            $in = implode(',', array_fill(0, count($lote), '?'));

            // Una consulta que falla porque la tabla aún no existe es normal: no hay nada que mostrar.
            try {
                $stmt = $this->db->prepare("
                    SELECT RIGHT(telefono, 8) AS suf, COUNT(*) AS n, COALESCE(SUM(flete_devolucion), 0) AS costo,
                           MAX(estatus_desde) AS ultima,
                           SUBSTRING_INDEX(GROUP_CONCAT(devolucion_causa ORDER BY estatus_desde DESC SEPARATOR ','), ',', 1) AS causa
                    FROM dropi_ordenes
                    WHERE estado = 'devolucion' AND devolucion_exenta = 0 AND RIGHT(telefono, 8) IN ({$in})
                    GROUP BY RIGHT(telefono, 8)
                ");
                $stmt->execute($lote);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $out[$r['suf']] = ['devoluciones' => (int)$r['n'], 'costo' => (float)$r['costo'], 'ultima' => $r['ultima'],
                                       'causa' => (string)$r['causa'], 'manual' => false, 'nota' => ''];
                }
            } catch (\PDOException $e) {
                if ($e->getCode() !== '42S02') error_log('[DropiOrden] riesgo: ' . $e->getMessage());
            }

            try {
                $stmt = $this->db->prepare("SELECT sufijo, nota FROM clientes_riesgo WHERE sufijo IN ({$in})");
                $stmt->execute($lote);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $out[$r['sufijo']] = ($out[$r['sufijo']] ?? ['devoluciones' => 0, 'costo' => 0.0, 'ultima' => null, 'causa' => '']) + ['manual' => true, 'nota' => ''];
                    $out[$r['sufijo']]['manual'] = true;
                    $out[$r['sufijo']]['nota']   = (string)$r['nota'];
                }
            } catch (\PDOException $e) {
                if ($e->getCode() !== '42S02') error_log('[DropiOrden] riesgo manual: ' . $e->getMessage());
            }
        }

        foreach ($out as &$r) {
            $r['nivel'] = $r['manual'] ? 'marcado' : ($r['devoluciones'] >= 2 ? 'reincidente' : 'devolvio');
        }
        unset($r);
        return $out;
    }

    /** "Devolvió 1 vez · $15.000", "Reincidente: 2 devoluciones · $30.000", "Marcado a mano: nota". */
    public static function riesgoEtiqueta(array $r): string
    {
        $costo = ($r['costo'] ?? 0) > 0 ? ' · $' . number_format((float)$r['costo'], 0, ',', '.') : '';
        $n = (int)($r['devoluciones'] ?? 0);
        $nota = trim((string)($r['nota'] ?? ''));

        if (!empty($r['manual']) && $n === 0) return 'Marcado a mano' . ($nota !== '' ? ': ' . $nota : '');

        $texto = $n === 1 ? 'Devolvió 1 vez' : "Reincidente: {$n} devoluciones";
        return (!empty($r['manual']) ? 'Marcado a mano · ' : '') . $texto . $costo;
    }

    /**
     * Todos los clientes con alguna devolución (con o sin culpa) y los marcados a mano, para
     * la pantalla "Clientes con devolución", con el detalle de cada devolución.
     *
     * @return array<int, array<string, mixed>>
     */
    public function clientesRiesgo(): array
    {
        $clientes = [];

        $q = $this->db->query("
            SELECT id, dropi_id, telefono, nombre, apellidos, municipio, producto, fecha_pedido, estatus_desde,
                   flete_devolucion, valor, devolucion_causa, devolucion_exenta, devolucion_nota
            FROM dropi_ordenes WHERE estado = 'devolucion' ORDER BY estatus_desde DESC, id DESC
        ");
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $o) {
            $s = self::sufijo((string)$o['telefono']);
            // Las filas vienen de la devolución más reciente a la más vieja: la primera da el nombre y el teléfono.
            $clientes[$s] ??= ['sufijo' => $s, 'telefono' => $o['telefono'], 'nombre' => trim($o['nombre'] . ' ' . $o['apellidos']),
                               'municipio' => $o['municipio'], 'ordenes' => [], 'manual' => null];
            $clientes[$s]['ordenes'][] = $o;
        }

        foreach ($this->db->query('SELECT id, sufijo, telefono, nombre, nota, creado_en FROM clientes_riesgo')->fetchAll(PDO::FETCH_ASSOC) as $m) {
            $clientes[$m['sufijo']] ??= ['sufijo' => $m['sufijo'], 'telefono' => $m['telefono'], 'nombre' => $m['nombre'],
                                         'municipio' => '', 'ordenes' => [], 'manual' => null];
            $clientes[$m['sufijo']]['manual'] = $m;
            if ($clientes[$m['sufijo']]['nombre'] === '') $clientes[$m['sufijo']]['nombre'] = $m['nombre'];
        }

        foreach ($clientes as &$c) {
            $culpa = array_filter($c['ordenes'], static fn($o) => !(int)$o['devolucion_exenta']);
            $c['total']   = count($c['ordenes']);
            $c['culpa']   = count($culpa);
            $c['costo']   = (float)array_sum(array_column($culpa, 'flete_devolucion'));
            $c['ultima']  = $c['ordenes'] ? $c['ordenes'][0]['estatus_desde'] : null;
            $c['causas']  = array_values(array_unique(array_filter(array_column($culpa, 'devolucion_causa'))));
            $c['nivel']   = $c['manual'] ? 'marcado' : ($c['culpa'] >= 2 ? 'reincidente' : ($c['culpa'] === 1 ? 'devolvio' : 'perdonado'));
        }
        unset($c);

        $peso = ['marcado' => 0, 'reincidente' => 0, 'devolvio' => 1, 'perdonado' => 2];
        usort($clientes, static fn($a, $b) => [$peso[$a['nivel']], -(int)strtotime((string)$a['ultima'])] <=> [$peso[$b['nivel']], -(int)strtotime((string)$b['ultima'])]);
        return array_values($clientes);
    }

    /** El dueño decide si una devolución fue culpa del cliente (exenta = no lo fue) y deja una nota. */
    public function marcarDevolucion(int $ordenId, bool $exenta, string $nota = ''): bool
    {
        $stmt = $this->db->prepare("SELECT 1 FROM dropi_ordenes WHERE id = :id AND estado = 'devolucion'");
        $stmt->execute([':id' => $ordenId]);
        if (!$stmt->fetchColumn()) return false;

        return $this->db->prepare('UPDATE dropi_ordenes SET devolucion_exenta = :e, devolucion_nota = :n WHERE id = :id')
            ->execute([':e' => $exenta ? 1 : 0, ':n' => mb_substr(trim($nota), 0, 255), ':id' => $ordenId]);
    }

    /** Marca a mano a un cliente (alguien que rechazó en la puerta, que insultó…), sin necesidad de una devolución. */
    public function agregarClienteRiesgo(string $telefono, string $nombre, string $nota): bool
    {
        $digitos = (string)preg_replace('/\D+/', '', $telefono);
        if (preg_match('/^(?:00)?57(3\d{9})$/', $digitos, $m)) $digitos = $m[1];
        if (strlen($digitos) < 7) return false;

        return $this->db->prepare("
            INSERT INTO clientes_riesgo (sufijo, telefono, nombre, nota, creado_en)
            VALUES (:s, :t, :n, :nota, NOW())
            ON DUPLICATE KEY UPDATE nombre = VALUES(nombre), nota = VALUES(nota)
        ")->execute([':s' => self::sufijo($digitos), ':t' => $digitos, ':n' => mb_substr(trim($nombre), 0, 150), ':nota' => mb_substr(trim($nota), 0, 255)]);
    }

    public function quitarClienteRiesgo(int $id): bool
    {
        return $this->db->prepare('DELETE FROM clientes_riesgo WHERE id = :id')->execute([':id' => $id]);
    }

    /* ─────────────────────────────  Novedades de la transportadora  ───────────────────────────── */

    /**
     * Qué tipo de problema es una novedad, por el texto de la transportadora ("DIRECCION
     * DESTINATARIO NO EXISTE", "COORDINAR LA ENTREGA"…). Con eso el mensaje al cliente
     * pide lo que de verdad hace falta (confirmar la dirección, decir cuándo estará…).
     * El orden importa: lo del dinero y la dirección se reconoce antes que lo demás.
     *
     * @return string  una clave de NOVEDAD_ETIQUETAS, o '' si el texto está vacío
     */
    public static function novedadTipo(string $texto): string
    {
        $t = self::textoPlano($texto);
        if ($t === '') return '';

        $reglas = [
            'pago'      => '/\b(plata|dinero|efectivo|sin fondos|no tenia para|no alcanz|no cancela|recaudar|no paga)/',
            'contacto'  => '/\b(ausente|no contesta|no responde|no atiende|sin contacto|telefono|cerrad|nadie (atiende|recibe)|(cliente|destinatario) no (se encuentra|se encontraba|esta))/',
            'direccion' => '/\b(direcc|ubicar|ubicacion|no existe|incomplet|errad|nomenclatura|sin referencia|zona rural|dificil acceso)/',
            'recoger'   => '/\b(bodega|receptoria|recoger|reclamar|oficina)/',
            'coordinar' => '/\b(coordin|reprogram|agend|cita|fija fecha|fecha y hora)/',
            'rechazo'   => '/\b(rechaz|rehus|no quiere|no desea|no acept|desiste|cancel)/',
        ];
        foreach ($reglas as $tipo => $patron) {
            if (preg_match($patron, $t)) return $tipo;
        }
        return 'otra';
    }

    /**
     * Nombre y página de rastreo de la transportadora de la orden, para el mensaje al cliente.
     * Null si no es una que conozcamos: el mensaje cae entonces en el nombre según el tipo de entrega.
     *
     * @return array{nombre: string, rastreo: string}|null
     */
    public static function transportadoraInfo(string $transportadora): ?array
    {
        $k = clave_color($transportadora);
        foreach (self::TRANSPORTADORAS as $clave => [$nombre, $url]) {
            if ($k !== '' && strpos($k, $clave) !== false) return ['nombre' => $nombre, 'rastreo' => $url];
        }
        return null;
    }

    /** Minúsculas, sin tildes y con los signos convertidos en espacios: "DIRECCIÓN NO-EXISTE." → "direccion no existe". */
    private static function textoPlano(string $s): string
    {
        $s = mb_strtolower(trim($s), 'UTF-8');
        $s = strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        return trim((string)preg_replace('/[^a-z0-9]+/', ' ', $s));
    }

    /**
     * Las dos frases que arman el mensaje de novedad según el tipo: qué pasó y qué le
     * pedimos al cliente. No se supone cómo son las direcciones de la gente: se pide
     * "dirección completa y una referencia para llegar", sin ejemplos urbanos.
     *
     * @return array{motivo: string, peticion: string}
     */
    public static function novedadTextos(string $tipo, string $municipio = '', string $precio = ''): array
    {
        $cobro = $precio !== '' ? " Recuerda que pagas *{$precio}* en efectivo." : '';
        $aqui  = $municipio !== '' ? " en {$municipio}" : '';

        switch ($tipo) {
            case 'direccion':
                return ['motivo' => 'La transportadora no logró ubicar la dirección de entrega.',
                        'peticion' => '¿Nos confirmas tu dirección completa y alguna referencia para llegar hasta ti? Con eso reprogramamos la entrega.'];
            case 'contacto':
                return ['motivo' => 'La transportadora intentó entregarlo y no pudo comunicarse contigo.',
                        'peticion' => '¿Nos dices en qué horario estás disponible y si este es el mejor número para llamarte?'];
            case 'coordinar':
                return ['motivo' => 'La transportadora necesita coordinar contigo la entrega.',
                        'peticion' => '¿Qué día y a qué hora te queda bien recibirlo? Respóndenos y lo coordinamos.'];
            case 'pago':
                return ['motivo' => 'El mensajero llegó pero no se pudo completar el pago contraentrega.',
                        'peticion' => "¿Cuándo puedes recibirlo con el efectivo listo? Dinos el día y lo reprogramamos.{$cobro}"];
            case 'recoger':
                return ['motivo' => "Tu pedido quedó para recoger en la bodega u oficina de la transportadora{$aqui}.",
                        'peticion' => "Pasa a recogerlo con tu cédula o el número de guía.{$cobro} ¿Cuándo vas a poder ir?"];
            case 'rechazo':
                return ['motivo' => 'Nos reportaron que no recibiste tu pedido cuando llegó la entrega.',
                        'peticion' => "¿Nos cuentas cuál fue el motivo por el que no lo recibiste? Queremos ayudarte. Si todavía lo quieres, te lo volvemos a enviar: dinos qué día te queda bien para entregártelo.{$cobro}"];
            default:
                return ['motivo' => 'La transportadora nos reportó una novedad con la entrega.',
                        'peticion' => '¿Nos ayudas respondiendo este mensaje? Cuéntanos cuándo estás disponible y cómo te pueden ubicar mejor.'];
        }
    }

    /**
     * Los motivos entre los que se elige al escribir por una novedad cuando no se sabe cuál es (las
     * órdenes que entran por el MCP no traen el motivo), en el orden en que se usan: las dos más
     * comunes primero. Cada uno lleva su etiqueta y los dos textos del mensaje ya armados para la orden.
     *
     * @return array<int, array{tipo: string, etiqueta: string, motivo: string, peticion: string}>
     */
    public static function novedadOpciones(string $municipio = '', string $precio = ''): array
    {
        $etiquetas = [
            'direccion' => 'No encontraron la dirección',
            'rechazo'   => 'Se rehusó a recibir',
            'contacto'  => 'No contestó',
            'coordinar' => 'Coordinar entrega',
            'pago'      => 'Sin el efectivo',
            'recoger'   => 'Recoger en bodega',
            'otra'      => 'No sé el motivo',
        ];
        $out = [];
        foreach ($etiquetas as $tipo => $etiqueta) {
            $t = self::novedadTextos($tipo, $municipio, $precio);
            $out[] = ['tipo' => $tipo, 'etiqueta' => $etiqueta, 'motivo' => $t['motivo'], 'peticion' => $t['peticion']];
        }
        return $out;
    }

    /* ───────────────────────────────  Consultas  ─────────────────────────────── */

    /** Fecha desde la cual una orden sin verse en las importaciones se da por vieja (null si no hay órdenes). */
    private function corteVigente(): ?string
    {
        $ultima = $this->db->query('SELECT MAX(visto_at) FROM dropi_ordenes')->fetchColumn();
        return $ultima ? date('Y-m-d H:i:s', strtotime($ultima . ' -' . self::DIAS_SIN_ACTUALIZAR . ' days')) : null;
    }

    /**
     * Cuántas órdenes hay en cada vista (las tarjetas de Seguimiento).
     *
     * "por_avisar" cuenta todo lo que falta avisar (ver avisoDeCola) y "avisos" lo separa por tipo de aviso
     * (enviado = guía por notificar, en_reparto, en_oficina, novedad, recordatorio_oficina, ultimo_aviso_oficina).
     *
     * @return array{por_avisar: int, avisos: array<string,int>, esperando: int, piden_recordatorio: int, novedad: int, novedad_sin_motivo: int,
     *               en_camino: int, entregados: int, devoluciones: int, costo_devoluciones: float,
     *               todas: int, primera_orden: ?string}
     */
    /**
     * Flete promedio real que cobra Dropi por pedido (últimos 120 días, solo órdenes
     * con flete > 0), para sugerir el «Costo de envío (interno)» del producto.
     * Primero el de ese producto (desde 5 pedidos); si no alcanza, el de todos.
     *
     * @return array{valor: int, pedidos: int, de_producto: bool}|null  null si no hay datos
     */
    public function fletePromedio(int $productoId = 0): ?array
    {
        try {
            if ($productoId > 0) {
                $st = $this->db->prepare("
                    SELECT AVG(o.flete) AS prom, COUNT(*) AS n FROM dropi_ordenes o
                    WHERE o.flete > 0 AND o.fecha_pedido >= NOW() - INTERVAL 120 DAY
                      AND EXISTS (SELECT 1 FROM dropi_orden_lineas l WHERE l.orden_id = o.id AND l.producto_id = :pid)");
                $st->execute([':pid' => $productoId]);
                $r = $st->fetch(PDO::FETCH_ASSOC);
                if ((int)($r['n'] ?? 0) >= 5) {
                    return ['valor' => (int)(round((float)$r['prom'] / 100) * 100), 'pedidos' => (int)$r['n'], 'de_producto' => true];
                }
            }
            $r = $this->db->query("
                SELECT AVG(flete) AS prom, COUNT(*) AS n FROM dropi_ordenes
                WHERE flete > 0 AND fecha_pedido >= NOW() - INTERVAL 120 DAY")->fetch(PDO::FETCH_ASSOC);
            if ((int)($r['n'] ?? 0) >= 5) {
                return ['valor' => (int)(round((float)$r['prom'] / 100) * 100), 'pedidos' => (int)$r['n'], 'de_producto' => false];
            }
        } catch (\Throwable $e) {
            // Sin tablas de Dropi todavía: no hay sugerencia.
        }
        return null;
    }

    public function contadores(): array
    {
        $corte = $this->corteVigente();
        $vig   = $corte !== null ? 'visto_at >= ' . $this->db->quote($corte) : '1 = 1';

        $generica = $this->db->quote(self::NOVEDAD_SIN_DETALLE);
        $r = $this->db->query("
            SELECT COUNT(*) AS todas,
                   COALESCE(SUM(estado = 'en_oficina' AND aviso_oficina_at IS NOT NULL AND {$vig}), 0)  AS esperando,
                   COALESCE(SUM(novedad <> '' AND estado NOT IN ('entregado', 'cancelado', 'devolucion') AND {$vig}), 0) AS novedad,
                   COALESCE(SUM(novedad = {$generica} AND aviso_novedad_at IS NULL AND estado NOT IN ('entregado', 'cancelado', 'devolucion') AND {$vig}), 0) AS novedad_sin_motivo,
                   COALESCE(SUM(estado IN ('confirmado', 'enviado') AND {$vig}), 0)                     AS en_camino,
                   COALESCE(SUM(estado = 'entregado'), 0)                                               AS entregados,
                   COALESCE(SUM(estado = 'devolucion'), 0)                                              AS devoluciones,
                   COALESCE(SUM(CASE WHEN estado = 'devolucion' THEN flete_devolucion ELSE 0 END), 0)   AS costo_devoluciones,
                   MIN(fecha_pedido) AS primera_orden
            FROM dropi_ordenes
        ")->fetch(PDO::FETCH_ASSOC);

        // Lo que falta avisar (la cola de "Por avisar hoy"), con cuántos hay de cada tipo de aviso.
        $vigO = $corte !== null ? 'o.visto_at >= ' . $this->db->quote($corte) : '1 = 1';
        $avisos = [];
        $q = $this->db->query("
            SELECT o.estado, o.estatus, o.novedad, o.guia, o.aviso_enviado_at, o.aviso_reparto_at, o.aviso_novedad_at, o.aviso_oficina_at,
                   o.aviso_recordatorio_at, o.aviso_ultimo_at, o.aviso_entregado_at,
                   DATEDIFF(CURDATE(), DATE(o.estatus_desde)) AS dias_estado
            FROM dropi_ordenes o
            WHERE " . self::sqlPendiente('o', $vigO));
        $porAvisar = 0;
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $o) {
            $porAvisar++;
            $toca = self::avisoDeCola($o);
            if ($toca !== null) $avisos[$toca['estado']] = ($avisos[$toca['estado']] ?? 0) + 1;
        }
        // De los que esperan en la oficina, a cuántos ya les toca recordatorio o última oportunidad.
        $piden = ($avisos['recordatorio_oficina'] ?? 0) + ($avisos['ultimo_aviso_oficina'] ?? 0);

        return [
            'por_avisar'         => $porAvisar,
            'avisos'             => $avisos,
            'esperando'          => (int)$r['esperando'],
            'piden_recordatorio' => $piden,
            'novedad'            => (int)$r['novedad'],
            'novedad_sin_motivo' => (int)$r['novedad_sin_motivo'],
            'en_camino'          => (int)$r['en_camino'],
            'entregados'         => (int)$r['entregados'],
            'devoluciones'       => (int)$r['devoluciones'],
            'costo_devoluciones' => (float)$r['costo_devoluciones'],
            'clientes_riesgo'    => $this->contarClientesRiesgo(),
            'todas'              => (int)$r['todas'],
            'primera_orden'      => $r['primera_orden'],
        ];
    }

    /** Clientes distintos con una devolución que sí fue culpa suya, más los marcados a mano. */
    private function contarClientesRiesgo(): int
    {
        return (int)$this->db->query("
            SELECT COUNT(*) FROM (
                SELECT RIGHT(telefono, 8) AS s FROM dropi_ordenes WHERE estado = 'devolucion' AND devolucion_exenta = 0
                UNION
                SELECT sufijo FROM clientes_riesgo
            ) t
        ")->fetchColumn();
    }

    /**
     * Una página de órdenes de una vista, con búsqueda y rango de fechas (de pedido).
     *
     * @param array{vista?: string, buscar?: string, desde?: string, hasta?: string, estatus?: string, transportadora?: string, aviso?: string} $f
     *        aviso = 'pendiente': solo las que todavía tienen un mensaje por enviar (ver sqlPendiente)
     * @return array{total: int, filtrado: int, filas: array<int, array>, opciones: array, dias: ?array<string,int>}
     *         dias: cuántas órdenes hay cada día en la cola de avisos (null fuera de la cola)
     */
    public function listar(array $f, int $desde, int $cuantas): array
    {
        $vista = in_array($f['vista'] ?? '', self::VISTAS, true) ? $f['vista'] : 'todas';
        $corte = $this->corteVigente();
        $vig   = $corte !== null ? 'o.visto_at >= ' . $this->db->quote($corte) : '1 = 1';

        // La cola de avisos (tarjeta "Por avisar hoy" y el botón "Faltan por avisar") va por día —desde cuándo toca avisar
        // (el día en que el estatus de Dropi llegó al de ahora)—, de los más atrasados a los de hoy.
        $ordenCola = 'DATE(o.estatus_desde) ASC, o.fecha_pedido ASC, o.id ASC';

        [$base, $orden] = [
            'por_avisar' => [self::sqlPendiente('o', $vig), $ordenCola],
            'esperando'  => ["o.estado = 'en_oficina' AND o.aviso_oficina_at IS NOT NULL AND {$vig}", 'o.estatus_desde ASC, o.id ASC'],
            'novedad'    => ["o.novedad <> '' AND o.estado NOT IN ('entregado', 'cancelado', 'devolucion') AND {$vig}", 'o.ultimo_mov_at DESC, o.id DESC'],
            'en_camino'  => ["o.estado IN ('confirmado', 'enviado') AND {$vig}", 'o.fecha_pedido ASC, o.id ASC'],
            'entregados' => ["o.estado = 'entregado'", 'o.fecha_pedido DESC, o.id DESC'],
            'devoluciones' => ["o.estado = 'devolucion'", 'o.estatus_desde DESC, o.id DESC'],
            'todas'      => ['1 = 1', 'o.fecha_pedido DESC, o.id DESC'],
        ][$vista];

        $where  = [];
        $params = [];

        $terminos = preg_split('/\s+/u', trim((string)($f['buscar'] ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach (array_slice($terminos, 0, 6) as $i => $t) {
            // El ID de Dropi se compara aparte: convertirlo a texto dentro del CONCAT_WS mezcla collations.
            $where[] = "(CONCAT_WS(' ', o.nombre, o.apellidos, o.telefono, o.guia, o.producto, o.municipio, o.departamento, o.estatus) LIKE :b{$i} OR o.dropi_id = :i{$i})";
            $params[":b{$i}"] = '%' . addcslashes($t, '%_\\') . '%';
            $params[":i{$i}"] = ctype_digit($t) && strlen($t) <= 18 ? $t : '0';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($f['desde'] ?? ''))) {
            $where[] = 'o.fecha_pedido >= :desde';
            $params[':desde'] = $f['desde'] . ' 00:00:00';
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($f['hasta'] ?? ''))) {
            $where[] = 'o.fecha_pedido <= :hasta';
            $params[':hasta'] = $f['hasta'] . ' 23:59:59';
        }

        // Estatus de Dropi y transportadora: cada filtro se arma aparte para poder contar las opciones del otro sin aplicarlo.
        $estatus = trim((string)($f['estatus'] ?? ''));
        $transp  = trim((string)($f['transportadora'] ?? ''));
        $filtroEstatus = $estatus !== '' ? ['o.estatus = :estatus', [':estatus' => $estatus]] : null;
        $filtroTransp  = $transp  !== '' ? ['o.transportadora = :transp', [':transp' => $transp]] : null;
        $comunes = $base . ($where ? ' AND ' . implode(' AND ', $where) : '');

        $condicion = $comunes;
        foreach ([$filtroEstatus, $filtroTransp] as $fl) {
            if ($fl === null) continue;
            $condicion .= ' AND ' . $fl[0];
            $params += $fl[1];
        }

        // "Faltan por avisar": solo las que todavía tienen un mensaje pendiente. Se cuentan también sin ese filtro,
        // para mostrar cuántas son dentro de lo que ya se filtró.
        $pendiente = self::sqlPendiente('o', $vig);
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM dropi_ordenes o WHERE {$condicion} AND {$pendiente}");
        $stmt->execute($params);
        $faltanAvisar = (int)$stmt->fetchColumn();
        $soloPendientes = ($f['aviso'] ?? '') === 'pendiente';
        if ($soloPendientes) $condicion .= ' AND ' . $pendiente;
        $cola = $vista === 'por_avisar' || $soloPendientes;
        if ($cola) $orden = $ordenCola;

        $total = (int)$this->db->query("SELECT COUNT(*) FROM dropi_ordenes o WHERE {$base}")->fetchColumn();
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM dropi_ordenes o WHERE {$condicion}");
        $stmt->execute($params);
        $filtrado = (int)$stmt->fetchColumn();

        $stmt = $this->db->prepare("
            SELECT o.*,
                   DATEDIFF(CURDATE(), DATE(o.estatus_desde)) AS dias_estado,
                   DATEDIFF(CURDATE(), DATE(o.fecha_pedido))  AS dias_pedido,
                   " . ($corte !== null ? "(o.visto_at < " . $this->db->quote($corte) . ")" : '0') . " AS sin_actualizar
            FROM dropi_ordenes o
            WHERE {$condicion}
            ORDER BY {$orden}
            LIMIT :desde_fila, :cuantas
        ");
        foreach ($params as $k => $v) $stmt->bindValue($k, $v);
        $stmt->bindValue(':desde_fila', max(0, $desde), PDO::PARAM_INT);
        $stmt->bindValue(':cuantas', max(1, min(200, $cuantas)), PDO::PARAM_INT);
        $stmt->execute();
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Producto y variación (color) de cada orden de la página, en una sola consulta.
        $lineas = [];
        if ($filas) {
            $ids = implode(',', array_map('intval', array_column($filas, 'id')));
            // El nombre del producto de la tienda si ya se eligió cuál es; si no, el de Dropi.
            foreach ($this->db->query("
                SELECT l.orden_id, COALESCE(p.nombre, l.producto) AS producto, l.variacion, l.cantidad
                FROM dropi_orden_lineas l
                LEFT JOIN productos p ON p.id = l.producto_id
                WHERE l.orden_id IN ({$ids})
                ORDER BY l.id
            ")->fetchAll(PDO::FETCH_ASSOC) as $l) {
                $lineas[(int)$l['orden_id']][] = $l;
            }
        }
        $riesgos = $this->riesgoPorTelefonos(array_column($filas, 'telefono'));
        foreach ($filas as &$o) {
            $o['lineas'] = $lineas[(int)$o['id']] ?? [];
            $o['riesgo'] = $riesgos[self::sufijo((string)$o['telefono'])] ?? null;
        }
        unset($o);

        // En la cola: cuántas hay cada día (en toda la lista, no solo en la página), para los títulos de cada grupo.
        $dias = null;
        if ($cola) {
            $stmt = $this->db->prepare("SELECT DATE(o.estatus_desde) AS d, COUNT(*) AS n FROM dropi_ordenes o WHERE {$condicion} GROUP BY d");
            $stmt->execute($params);
            $dias = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) $dias[(string)($r['d'] ?? '')] = (int)$r['n'];
        }

        $paramsComunes = array_diff_key($params, [':estatus' => 1, ':transp' => 1]);
        // Las opciones cuentan lo que se vería al elegirlas: con "Faltan por avisar" puesto, solo las pendientes.
        $comunes .= $soloPendientes ? ' AND ' . $pendiente : '';
        $opciones = [
            'avisos'         => ['pendientes' => $faltanAvisar],
            'estatus'        => $this->opcionesDe('estatus', $comunes . ($filtroTransp ? ' AND ' . $filtroTransp[0] : ''), $paramsComunes + ($filtroTransp[1] ?? [])),
            'transportadora' => $this->opcionesDe('transportadora', $comunes . ($filtroEstatus ? ' AND ' . $filtroEstatus[0] : ''), $paramsComunes + ($filtroEstatus[1] ?? [])),
        ];

        return ['total' => $total, 'filtrado' => $filtrado, 'filas' => $filas, 'opciones' => $opciones, 'dias' => $dias];
    }

    /**
     * Valores de una columna (estatus de Dropi o transportadora) con cuántas órdenes tiene cada uno dentro
     * de la lista actual. Se calcula SIN el filtro de esa misma columna: así se ve a qué otro valor se puede
     * pasar, y la opción elegida sigue en la lista aunque ya no tenga órdenes ahí.
     *
     * @param 'estatus'|'transportadora' $columna
     * @return array<int, array{valor: string, etiqueta: string, n: int}>
     */
    private function opcionesDe(string $columna, string $condicion, array $params): array
    {
        $col = $columna === 'estatus' ? 'o.estatus' : 'o.transportadora';
        $stmt = $this->db->prepare("SELECT {$col} AS valor, COUNT(*) AS n FROM dropi_ordenes o WHERE {$condicion} AND {$col} <> '' GROUP BY {$col} ORDER BY n DESC, {$col}");
        $stmt->execute($params);

        $out = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $valor = (string)$r['valor'];
            $etiqueta = $columna === 'transportadora'
                ? (self::transportadoraInfo($valor)['nombre'] ?? null)
                : null;
            $etiqueta ??= mb_strtoupper(mb_substr($valor, 0, 1, 'UTF-8'), 'UTF-8') . mb_strtolower(mb_substr($valor, 1, null, 'UTF-8'), 'UTF-8');
            $out[] = ['valor' => $valor, 'etiqueta' => $etiqueta, 'n' => (int)$r['n']];
        }
        return $out;
    }

    public function porId(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM dropi_ordenes WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $o = $stmt->fetch(PDO::FETCH_ASSOC);
        return $o ?: null;
    }

    /* ───────────────────────────────  Avisos  ─────────────────────────────── */

    /**
     * Anota que el cliente de esta orden ya recibió un mensaje (o que la vendedora
     * lo avisó por otro medio), y guarda la guía si se escribió una nueva.
     *
     * Si el aviso es el de novedad y quien escribió eligió el motivo (porque el MCP no lo trae), ese tipo
     * queda guardado en la orden: la tarjeta lo muestra y, si luego se devuelve, la causa sale bien.
     *
     * @return bool  false si la orden no existe
     */
    public function registrarAviso(int $id, string $estado, string $guia = '', string $novedadTipo = ''): bool
    {
        if (!$this->porId($id)) return false;

        $sets = [];
        $params = [':id' => $id];
        if (isset(self::COLUMNA_AVISO[$estado])) {
            $sets[] = self::COLUMNA_AVISO[$estado] . ' = NOW()';
        }
        if ($estado === 'novedad' && isset(self::NOVEDAD_ETIQUETAS[$novedadTipo])) {
            $sets[] = 'novedad_tipo = :nt';
            $params[':nt'] = $novedadTipo;
        }
        $guia = mb_substr((string)preg_replace('/[^A-Za-z0-9\-]/', '', $guia), 0, 50);
        if ($guia !== '') {
            $sets[] = 'guia = :guia';
            $params[':guia'] = $guia;
        }
        if (!$sets) return true;

        return $this->db->prepare('UPDATE dropi_ordenes SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($params);
    }

    /**
     * "Ya avisé a todos" de un día de la cola: marca como avisadas, SIN enviar ningún mensaje, las órdenes de ese día
     * (el día desde el que toca avisarles, como en los títulos de la cola) dentro de la lista filtrada que se está viendo.
     * Cada una se marca con el aviso que le tocaba. Solo funciona sobre la cola de avisos ("Por avisar hoy" o "Faltan por
     * avisar"); en cualquier otra lista no marca nada, para que no se pueda marcar de golpe lo que no está pendiente.
     *
     * @param array{vista?: string, aviso?: string, buscar?: string, desde?: string, hasta?: string, estatus?: string, transportadora?: string} $f
     * @return int cuántas órdenes se marcaron
     */
    public function marcarAvisadosDelDia(array $f, string $dia): int
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dia)) return 0;
        if (($f['vista'] ?? '') !== 'por_avisar' && ($f['aviso'] ?? '') !== 'pendiente') return 0;

        // Primero se juntan todas (marcarlas cambia la lista y movería las páginas), después se marcan.
        $paraMarcar = [];
        for ($desde = 0; $desde < 5000; $desde += 200) {
            $pagina = $this->listar($f, $desde, 200);
            foreach ($pagina['filas'] as $o) {
                $aviso = self::avisoDeCola($o);
                if ($aviso !== null && substr((string)$o['estatus_desde'], 0, 10) === $dia) $paraMarcar[(int)$o['id']] = $aviso['estado'];
            }
            if (count($pagina['filas']) < 200) break;
        }
        $marcadas = 0;
        foreach ($paraMarcar as $id => $estado) {
            if ($this->registrarAviso($id, $estado)) $marcadas++;
        }
        return $marcadas;
    }

    /* ─────────────────────────────  Importaciones  ───────────────────────────── */

    public function registrarImportacion(string $usuario, string $archivo, int $ordenes, int $nuevas, int $actualizadas, int $sinCambios): void
    {
        $this->db->prepare("
            INSERT INTO dropi_importaciones (creado_en, usuario, archivo, ordenes, nuevas, actualizadas, sin_cambios)
            VALUES (NOW(), :u, :a, :o, :n, :ac, :s)
        ")->execute([
            ':u' => mb_substr($usuario, 0, 150), ':a' => mb_substr($archivo, 0, 120),
            ':o' => $ordenes, ':n' => $nuevas, ':ac' => $actualizadas, ':s' => $sinCambios,
        ]);
    }

    /**
     * Solo importaciones de Excel: el refresco por MCP (actualizarImportacion con
     * archivo='via-mcp', ver abajo) queda aparte — si se mezclaran acá, "Actualizar
     * ahora" del MCP taparía la fecha real del último Excel y escondería el aviso de
     * "puede estar desactualizado" aunque el Excel sí lleve días viejo.
     *
     * @return array{creado_en: string, usuario: string, archivo: string, ordenes: int, horas: int}|null
     */
    public function ultimaImportacion(): ?array
    {
        $r = $this->db->query("
            SELECT creado_en, usuario, archivo, ordenes, TIMESTAMPDIFF(HOUR, creado_en, NOW()) AS horas
            FROM dropi_importaciones WHERE archivo <> 'via-mcp' ORDER BY id DESC LIMIT 1
        ")->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    /** La contraparte de ultimaImportacion() para el refresco por MCP ("Actualizar ahora" / cron). */
    public function ultimaActualizacionMcp(): ?array
    {
        $r = $this->db->query("
            SELECT creado_en, ordenes, actualizadas, TIMESTAMPDIFF(HOUR, creado_en, NOW()) AS horas
            FROM dropi_importaciones WHERE archivo = 'via-mcp' ORDER BY id DESC LIMIT 1
        ")->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    }

    /**
     * Las órdenes de ese teléfono o guía que todavía pueden cambiar (ni entregadas ni canceladas), las más nuevas primero.
     * 'hace': segundos desde la última vez que se vieron en Dropi.
     *
     * @return array<int, array{dropi_id: string, hace: ?int}>
     */
    public function enCursoDeNumero(string $numero): array
    {
        $digitos = (string)preg_replace('/\D+/', '', $numero);
        if (strlen($digitos) < 10) return [];
        $stmt = $this->db->prepare("
            SELECT dropi_id, TIMESTAMPDIFF(SECOND, visto_at, :ahora) AS hace FROM dropi_ordenes
            WHERE (RIGHT(telefono, 10) = :tel OR guia = :guia) AND estado NOT IN ('entregado', 'cancelado')
            ORDER BY fecha_pedido DESC, id DESC LIMIT 3
        ");
        $stmt->execute([':ahora' => date('Y-m-d H:i:s'), ':tel' => ConsultaPedidos::normalizarTelefono($digitos) ?? '-', ':guia' => $digitos]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** Hace cuántos segundos terminó la última actualización en vivo (null si nunca se ha hecho). */
    public function segundosDesdeMcp(): ?int
    {
        $s = $this->db->query("
            SELECT TIMESTAMPDIFF(SECOND, creado_en, NOW()) FROM dropi_importaciones
            WHERE archivo = 'via-mcp' ORDER BY id DESC LIMIT 1
        ")->fetchColumn();
        return $s === false || $s === null ? null : (int)$s;
    }

    /**
     * Turno para actualizar desde Dropi: una sola actualización a la vez (el dueño, las vendedoras, el botón y el
     * cron pueden coincidir). Espera hasta $segundos a que termine la que esté corriendo. El turno vive en la
     * conexión de ESTE objeto: se suelta con soltarTurnoMcp() o solo, al terminar la petición.
     */
    public function tomarTurnoMcp(int $segundos): bool
    {
        $stmt = $this->db->prepare("SELECT GET_LOCK(CONCAT(DATABASE(), '.dropi_mcp'), ?)");
        $stmt->execute([$segundos]);
        return (int)$stmt->fetchColumn() === 1;
    }

    public function soltarTurnoMcp(): void
    {
        $this->db->query("SELECT RELEASE_LOCK(CONCAT(DATABASE(), '.dropi_mcp'))")->fetchColumn();
    }

    /* ─────────────────────────  Refresco rápido por MCP (cron_dropi_mcp_sync.php)  ───────────────────────── */

    /**
     * De estos IDs de Dropi, los que ya están guardados.
     *
     * @param  string[] $dropiIds
     * @return array<string,true>
     */
    public function idsExistentes(array $dropiIds): array
    {
        $out = [];
        foreach (array_chunk(array_values(array_unique(array_map('strval', $dropiIds))), 500) as $ids) {
            $stmt = $this->db->prepare('SELECT dropi_id FROM dropi_ordenes WHERE dropi_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
            $stmt->execute($ids);
            foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $id) $out[(string)$id] = true;
        }
        return $out;
    }

    /**
     * Pone al día estatus/estado/guía de UNA orden ya existente, a partir de lo que
     * trae el MCP de Dropi (list_orders / get_order). A propósito actualiza solo estos
     * tres campos: el MCP no trae novedad, último movimiento ni departamento, así que
     * tocar esos campos con datos ausentes los dejaría vacíos — siguen viniendo del
     * Excel (ver DropiImport), que es la fuente completa.
     *
     * Una orden que el sistema todavía no conoce se omite aquí: DropiMcpSync la crea
     * aparte con DropiImport::ordenDesdeMcp() + procesar().
     *
     * @return string 'actualizada'|'igual'|'omitida'
     */
    public function actualizarEstadoDesdeMcp(string $dropiId, string $estatus, string $guia): string
    {
        $stmt = $this->db->prepare('SELECT id, estatus, guia, estatus_desde, novedad FROM dropi_ordenes WHERE dropi_id = ? LIMIT 1');
        $stmt->execute([$dropiId]);
        $ex = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$ex) return 'omitida';

        $estatus = mb_substr(trim($estatus), 0, 60);
        $guia    = mb_substr(trim($guia), 0, 50);
        $cambioEstatus = $estatus !== '' && clave_color($estatus) !== clave_color((string)$ex['estatus']);
        $cambioGuia    = $guia !== '' && $guia !== (string)$ex['guia'];

        $ahora = date('Y-m-d H:i:s');
        if (!$cambioEstatus && !$cambioGuia) {
            $this->db->prepare('UPDATE dropi_ordenes SET visto_at = :v WHERE id = :id')
                ->execute([':v' => $ahora, ':id' => $ex['id']]);
            return 'igual';
        }

        $campos = [':visto' => $ahora, ':id' => $ex['id']];
        $sets = ['visto_at = :visto'];
        if ($cambioEstatus) {
            $sets[] = 'estatus = :estatus';
            $sets[] = 'estado = :estado';
            $sets[] = 'estatus_desde = :desde';
            $campos[':estatus'] = $estatus;
            $campos[':estado']  = DropiImport::estadoDesdeEstatus($estatus);
            $campos[':desde']   = $ahora;

            // El MCP dice que hay novedad pero no cuál. La tarjeta "Con novedad" y el aviso urgente
            // salen del texto de la novedad, así que sin esto una novedad nueva pasaría desapercibida
            // hasta el próximo Excel. Se deja una genérica (tipo "otra"); el Excel la reemplaza por el motivo real.
            if (clave_color($estatus) === 'novedad' && trim((string)$ex['novedad']) === '') {
                $sets[] = 'novedad = :novedad';
                $sets[] = "novedad_tipo = 'otra'";
                $sets[] = 'aviso_novedad_at = NULL';
                $campos[':novedad'] = self::NOVEDAD_SIN_DETALLE;
            } elseif (clave_color($estatus) !== 'novedad' && (string)$ex['novedad'] === self::NOVEDAD_SIN_DETALLE) {
                // Salió de NOVEDAD y seguía la genérica (nunca llegó el motivo real): ya no hay novedad abierta.
                $sets[] = "novedad = ''";
                $sets[] = "novedad_tipo = ''";
            }
        }
        if ($cambioGuia) {
            $sets[] = 'guia = :guia';
            $campos[':guia'] = $guia;
        }

        $this->db->prepare('UPDATE dropi_ordenes SET ' . implode(', ', $sets) . ' WHERE id = :id')->execute($campos);
        return 'actualizada';
    }
}
