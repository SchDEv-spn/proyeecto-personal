<?php

class Pedido extends Model
{
    private static bool $columnasListas = false;

    public function __construct()
    {
        parent::__construct();
        $this->asegurarColumnasNuevas();
    }

    /**
     * Columnas añadidas después del CREATE original de pedidos. Mismo
     * patrón que LandingConfig::asegurarColumnasNuevas() — el ALTER en
     * try/catch traga el 1060 (columna duplicada) si ya existe, así que un
     * deploy no revienta aunque la migración de producción no se haya
     * corrido todavía a mano.
     */
    private function asegurarColumnasNuevas(): void
    {
        if (self::$columnasListas) return;
        self::$columnasListas = true;

        $cols = [
            'numero_guia'           => 'VARCHAR(50) NULL',
            'notificado_oficina_at' => 'TIMESTAMP NULL',
            // Envío en Dropi elegido a mano (null = automático).
            'dropi_transportadora_id' => 'INT NULL',
            'dropi_transportadora'    => 'VARCHAR(80) NULL',
            'dropi_oficina'           => 'VARCHAR(150) NULL',
            // Último estado que dijo Dropi de su orden (ver DropiPedidosSync).
            'dropi_estado'            => 'VARCHAR(20) NULL',
            // Órdenes canceladas en Dropi que este pedido ya soltó para volver a hacerse (ver soltarOrdenDropi).
            'dropi_ordenes_viejas'    => 'VARCHAR(255) NULL',
            // 'club' = hecho en la tienda del Club de clientes, con qué enlace. NULL = la landing.
            'canal'                   => 'VARCHAR(20) NULL',
            'club_acceso_id'          => 'INT NULL',
        ];
        foreach ($cols as $col => $def) {
            try {
                $this->db->exec("ALTER TABLE pedidos ADD COLUMN {$col} {$def}");
            } catch (\PDOException $e) {
                // 42S21 / 1060 = Duplicate column name → ya existe, nada que hacer.
            }
        }

        // Las líneas de un pedido con varios productos (club). Los de la landing no tienen: les basta producto_id.
        $this->db->exec("
            CREATE TABLE IF NOT EXISTS pedido_items (
                id               INT AUTO_INCREMENT PRIMARY KEY,
                pedido_id        INT NOT NULL,
                producto_id      INT NOT NULL,
                nombre           VARCHAR(255) NOT NULL,
                color            VARCHAR(50) NOT NULL DEFAULT '',
                cantidad         INT NOT NULL,
                precio           DECIMAL(12,2) NOT NULL,
                precio_proveedor DECIMAL(12,2) NOT NULL DEFAULT 0,
                foto             VARCHAR(255) NOT NULL DEFAULT '',
                KEY idx_pedido (pedido_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");
    }

    /** Trabaja sobre la conexión de otro modelo, para que el pedido entre en su misma transacción. */
    public function conConexion(PDO $db): self
    {
        $this->db = $db;
        return $this;
    }

    /* ─────────────────────────────  Pedidos con varios productos  ───────────────────────────── */

    /** @param array $items  [['producto' => id, 'nombre', 'color', 'cantidad', 'precio', 'precio_proveedor', 'foto'], …] */
    public function guardarItems(int $pedidoId, array $items): void
    {
        $ins = $this->db->prepare('INSERT INTO pedido_items (pedido_id, producto_id, nombre, color, cantidad, precio, precio_proveedor, foto) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        foreach ($items as $i) {
            $foto = (string)$i['foto'];
            $ins->execute([$pedidoId, $i['producto'], mb_substr($i['nombre'], 0, 255), mb_substr($i['color'], 0, 50), $i['cantidad'], $i['precio'], $i['precio_proveedor'], mb_strlen($foto) <= 255 ? $foto : '']);
        }
    }

    public function items(int $pedidoId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM pedido_items WHERE pedido_id = ? ORDER BY id');
        $stmt->execute([$pedidoId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** «Cepillo y 1 producto más»: cómo se nombra en una línea lo que trae un pedido. */
    public static function nombreProductos(string $principal, int $productos): string
    {
        if ($productos < 2) return $principal;
        return $principal . ' y ' . ($productos - 1) . ($productos === 2 ? ' producto más' : ' productos más');
    }

    /** Columnas del producto en los listados (p = pedidos, pr = productos). Las completa conProductos(). */
    private const PRODUCTO_SQL = "pr.nombre AS producto_principal,
                    pr.costo_envio AS producto_costo_envio,
                    (SELECT COUNT(DISTINCT i.producto_id) FROM pedido_items i WHERE i.pedido_id = p.id) AS productos_n,
                    (SELECT GROUP_CONCAT(DISTINCT i.nombre SEPARATOR ', ') FROM pedido_items i WHERE i.pedido_id = p.id) AS productos_todos";

    /** Agrega producto_nombre, que es lo que usan los mensajes, el CSV y el detalle. */
    private static function conProductos(array $p): array
    {
        $p['productos_n'] = max(1, (int)$p['productos_n']);
        $p['producto_nombre'] = self::nombreProductos((string)$p['producto_principal'], $p['productos_n']);
        return $p;
    }

    /** ¿Ha entrado algún pedido del club? (para mostrar su filtro) */
    public function hayDelClub(): bool
    {
        return (bool)$this->db->query("SELECT 1 FROM pedidos WHERE canal = 'club' LIMIT 1")->fetchColumn();
    }

    public function crearConId(array $data): int
    {
        $nombre       = trim((string)($data['nombre'] ?? ''));
        $apellidos    = trim((string)($data['apellidos'] ?? ''));
        $telefono     = trim((string)($data['telefono'] ?? ''));
        $color        = trim((string)($data['color'] ?? ''));
        $departamento = trim((string)($data['departamento'] ?? ''));
        $municipio    = trim((string)($data['municipio'] ?? ''));
        $tipoEntrega  = trim((string)($data['tipo_entrega'] ?? ''));
        $direccion    = $data['direccion'] ?? null;

        $productoId      = (int)($data['producto_id'] ?? 0);
        $precioVenta     = (float)($data['precio_venta'] ?? 0);
        $precioProveedor = (float)($data['precio_proveedor'] ?? 0);

        $cantidadTotal = (int)($data['cantidad_total'] ?? 1);
        if ($cantidadTotal < 1) $cantidadTotal = 1;
        if ($cantidadTotal > 20) $cantidadTotal = 20;

        $utilidadUnit = isset($data['utilidad'])
            ? (float)$data['utilidad']
            : ($precioVenta - $precioProveedor);

        // Totales fallback (si el controller no los manda). Usa los descuentos
        // reales del producto, no valores fijos.
        $subtotal       = $precioVenta * $cantidadTotal;
        $precioTotal    = total_con_descuento(
            $cantidadTotal,
            $precioVenta,
            (int)($data['descuento_2da'] ?? 15),
            (int)($data['descuento_3ra'] ?? 20),
            (int)($data['descuento_multicantidad_activo'] ?? 1)
        );
        $descuentoTotal = max(0, $subtotal - $precioTotal);

        // Nota: aquí NO incluimos envío porque pedidos no tiene costo_envio.
        // El controller sí lo calcula y lo manda en utilidad_total (recomendado).
        $utilidadTotal = $precioTotal - ($precioProveedor * $cantidadTotal);

        // Si vienen desde controller, respetarlos
        if (isset($data['precio_total']))    $precioTotal = (float)$data['precio_total'];
        if (isset($data['descuento_total'])) $descuentoTotal = (float)$data['descuento_total'];
        if (isset($data['utilidad_total']))  $utilidadTotal = (float)$data['utilidad_total'];

        $estado = trim((string)($data['estado'] ?? 'nuevo'));
        if ($estado === '') $estado = 'nuevo';

        if ($tipoEntrega !== 'domicilio') {
            $direccion = null;
        } else {
            $direccion = trim((string)$direccion);
            if ($direccion === '') $direccion = null;
        }

        if ($color !== '') {
            $color = mb_substr($color, 0, 50);
        }

        $notaEntrega = isset($data['nota_entrega']) ? trim((string)$data['nota_entrega']) : null;
        if ($notaEntrega === '') $notaEntrega = null;

        // Atribución de Facebook — sin esto un pedido no se puede unir a un
        // anuncio ni reenviar a la Conversions API (ver AUDITORIA.md C3).
        $fbclid = trim((string)($data['fbclid'] ?? ''));
        $fbp    = trim((string)($data['fbp']    ?? ''));
        $fbc    = trim((string)($data['fbc']    ?? ''));

        $sql = "INSERT INTO pedidos
            (nombre, apellidos, telefono, color, cantidad_total, departamento, municipio, tipo_entrega, direccion, nota_entrega,
             producto_id, precio_venta, precio_proveedor, utilidad, descuento_total, precio_total, utilidad_total, estado,
             fbclid, fbp, fbc, canal, club_acceso_id)
            VALUES
            (:nombre, :apellidos, :telefono, :color, :cantidad_total, :departamento, :municipio, :tipo_entrega, :direccion, :nota_entrega,
             :producto_id, :precio_venta, :precio_proveedor, :utilidad, :descuento_total, :precio_total, :utilidad_total, :estado,
             :fbclid, :fbp, :fbc, :canal, :club_acceso_id)";

        $stmt = $this->db->prepare($sql);

        $ok = $stmt->execute([
            ':nombre'           => $nombre,
            ':apellidos'        => $apellidos,
            ':telefono'         => $telefono,
            ':color'            => $color,
            ':cantidad_total'   => $cantidadTotal,
            ':departamento'     => $departamento,
            ':municipio'        => $municipio,
            ':tipo_entrega'     => $tipoEntrega,
            ':direccion'        => $direccion,
            ':nota_entrega'     => $notaEntrega,
            ':producto_id'      => $productoId,
            ':precio_venta'     => $precioVenta,
            ':precio_proveedor' => $precioProveedor,
            ':utilidad'         => $utilidadUnit,
            ':descuento_total'  => $descuentoTotal,
            ':precio_total'     => $precioTotal,
            ':utilidad_total'   => $utilidadTotal,
            ':estado'           => $estado,
            ':fbclid'           => $fbclid !== '' ? $fbclid : null,
            ':fbp'              => $fbp    !== '' ? $fbp    : null,
            ':fbc'              => $fbc    !== '' ? $fbc    : null,
            ':canal'            => $data['canal'] ?? null,
            ':club_acceso_id'   => $data['club_acceso_id'] ?? null,
        ]);

        if (!$ok) return 0;
        return (int)$this->db->lastInsertId();
    }

    public function crear($data): bool
    {
        return $this->crearConId((array)$data) > 0;
    }

    public function obtenerTodos($limit = 200): array
    {
        $sql = "SELECT
                    p.*,
                    " . self::PRODUCTO_SQL . "
                FROM pedidos p
                INNER JOIN productos pr ON p.producto_id = pr.id
                ORDER BY p.created_at DESC
                LIMIT :limite";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':limite', (int)$limit, PDO::PARAM_INT);
        $stmt->execute();
        return array_map([self::class, 'conProductos'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function obtenerPorRango(string $inicio, string $fin, int $limit = 300): array
    {
        $sql = "SELECT
                p.*,
                    " . self::PRODUCTO_SQL . "
            FROM pedidos p
            INNER JOIN productos pr ON p.producto_id = pr.id
            WHERE p.created_at >= :inicio
              AND p.created_at <  :fin
            ORDER BY p.created_at DESC
            LIMIT :limite";

        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':inicio', $inicio, PDO::PARAM_STR);
        $stmt->bindValue(':fin',    $fin,    PDO::PARAM_STR);
        $stmt->bindValue(':limite', (int)$limit, PDO::PARAM_INT);
        $stmt->execute();

        return array_map([self::class, 'conProductos'], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }


    public function obtenerPorId($id): ?array
    {
        $sql = "SELECT
                    p.*,
                    " . self::PRODUCTO_SQL . "
                FROM pedidos p
                INNER JOIN productos pr ON p.producto_id = pr.id
                WHERE p.id = :id
                LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => (int)$id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? self::conProductos($row) : null;
    }

    /**
     * Los últimos pedidos para la campana del panel (nombre, producto, total y hace cuántos segundos llegó).
     * hace_seg lo calcula la base con su propio reloj: así no depende de la zona horaria de PHP.
     */
    public function ultimosParaCampana(int $limite = 15): array
    {
        $stmt = $this->db->prepare("SELECT p.id, p.nombre, p.apellidos, p.municipio, p.cantidad_total, p.precio_total, p.estado,
                   TIMESTAMPDIFF(SECOND, p.created_at, NOW()) AS hace_seg,
                   pr.nombre AS producto, (SELECT COUNT(DISTINCT i.producto_id) FROM pedido_items i WHERE i.pedido_id = p.id) AS productos_n
            FROM pedidos p
            LEFT JOIN productos pr ON pr.id = p.producto_id
            ORDER BY p.created_at DESC, p.id DESC
            LIMIT :limite");
        $stmt->bindValue(":limite", max(1, min(50, $limite)), PDO::PARAM_INT);
        $stmt->execute();
        return array_map(static function (array $p): array {
            $p['producto'] = self::nombreProductos((string)$p['producto'], (int)$p['productos_n']);
            return $p;
        }, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** Cuántos pedidos llegaron en los últimos 30 días (tarjeta de Productos en el celular). */
    public function contarUltimos30Dias(): int
    {
        return (int)$this->db->query("SELECT COUNT(*) FROM pedidos WHERE created_at >= (NOW() - INTERVAL 1 MONTH)")->fetchColumn();
    }

    public function actualizarEstado($id, $estado): bool
    {
        $sql = "UPDATE pedidos SET estado = :estado WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':estado' => (string)$estado,
            ':id'     => (int)$id,
        ]);
    }

    /**
     * Se llama al enviar un WhatsApp desde el picker de Pedidos. Si la pestaña usada es un estado real del
     * pipeline, el pedido pasa a ese estado — ya no hace falta cambiarlo
     * aparte. "recordatorio_oficina" no es un estado real, así que no
     * toca el estado del pedido, solo puede traer una guía nueva.
     * Guarda la guía si se escribió una, y si el estado es 'en_oficina'
     * marca (o refresca) el momento en que se le avisó al cliente — de ahí
     * se calculan los días de espera para el recordatorio.
     */
    public function registrarEnvioWa(int $id, string $estado, ?string $guia): bool
    {
        $estadosReales = ['nuevo', 'contactado', 'confirmado', 'enviado', 'en_oficina', 'entregado', 'cancelado'];

        $sets   = [];
        $params = [':id' => $id];

        if (in_array($estado, $estadosReales, true)) {
            $sets[] = 'estado = :estado';
            $params[':estado'] = $estado;
        }
        if ($guia !== null && $guia !== '') {
            $sets[] = 'numero_guia = :guia';
            $params[':guia'] = $guia;
        }
        if ($estado === 'en_oficina') {
            $sets[] = 'notificado_oficina_at = NOW()';
        }

        if (empty($sets)) return true; // nada que actualizar (p.ej. recordatorio sin guía)

        $sql = 'UPDATE pedidos SET ' . implode(', ', $sets) . ' WHERE id = :id';
        return $this->db->prepare($sql)->execute($params);
    }

    public function actualizarTelefono(int $id, string $telefono): bool
    {
        $sql = "UPDATE pedidos SET telefono = :telefono WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':telefono' => $telefono,
            ':id'       => $id,
        ]);
    }

    /**
     * Cambia los colores de un pedido (p. ej. la clienta pide negro en vez de café)
     * sin tocar la cantidad ni el precio. Solo mientras no tenga orden en Dropi:
     * una orden ya creada allá no se cambia desde aquí.
     * @param array<string,int> $items  color => cantidad
     */
    public function cambiarColores(int $pedidoId, array $items): array
    {
        $p = $this->obtenerPorId($pedidoId);
        if (!$p) return ['ok' => false, 'error' => 'El pedido no existe.'];
        if (!empty($p['dropi_order_id'])) return ['ok' => false, 'error' => 'Este pedido ya tiene orden en Dropi: cámbialo allá.'];
        if ($p['productos_n'] > 1) return ['ok' => false, 'error' => 'Este pedido trae varios productos: el color no se cambia desde aquí.'];

        $items = array_filter(array_map('intval', $items), fn($q) => $q > 0);
        $total = array_sum($items);
        if ($total !== (int)$p['cantidad_total']) {
            return ['ok' => false, 'error' => 'Las unidades deben sumar ' . (int)$p['cantidad_total'] . ' (van ' . $total . ').'];
        }
        $partes = [];
        foreach ($items as $c => $q) $partes[] = $c . ' x' . $q;
        $resumen = mb_substr(implode(', ', $partes), 0, 50);

        $this->db->beginTransaction();
        try {
            $this->syncColoresPedido($pedidoId, $items);
            // Si es del club, sus líneas también: mismo producto y precio, otros colores.
            if ($linea = $this->items($pedidoId)[0] ?? null) {
                $this->db->prepare('DELETE FROM pedido_items WHERE pedido_id = ?')->execute([$pedidoId]);
                $lineas = [];
                foreach ($items as $c => $q) $lineas[] = ['producto' => $linea['producto_id'], 'color' => (string)$c, 'cantidad' => $q] + $linea;
                $this->guardarItems($pedidoId, $lineas);
            }
            $this->db->prepare('UPDATE pedidos SET color = :c WHERE id = :id')->execute([':c' => $resumen, ':id' => $pedidoId]);
            $this->db->commit();
        } catch (\Throwable $e) {
            $this->db->rollBack();
            return ['ok' => false, 'error' => 'No se pudo guardar el cambio.'];
        }
        return ['ok' => true, 'color' => $resumen];
    }

    public function syncColoresPedido(int $pedidoId, array $items): void
    {
        if ($pedidoId <= 0) return;

        $this->db->prepare("DELETE FROM pedido_colores WHERE pedido_id = :pid")
            ->execute([':pid' => $pedidoId]);

        $ins = $this->db->prepare(
            "INSERT INTO pedido_colores (pedido_id, color, cantidad)
             VALUES (:pid, :color, :cantidad)"
        );

        foreach ($items as $color => $cantidad) {
            $color = trim((string)$color);
            $cantidad = (int)$cantidad;

            if ($color === '' || $cantidad <= 0) continue;

            $ins->execute([
                ':pid'      => $pedidoId,
                ':color'    => mb_substr($color, 0, 50),
                ':cantidad' => $cantidad,
            ]);
        }
    }
    /**
     * Verifica si ya existe un pedido para el mismo teléfono + producto
     * dentro de los últimos $minutos minutos.
     * Úsalo en el controlador antes de guardar para evitar duplicados.
     */
    public function contarNuevos(): int {
        return (int)$this->db
            ->query("SELECT COUNT(*) FROM pedidos WHERE estado = 'nuevo'")
            ->fetchColumn();
    }

    public function existePedidoReciente(string $telefono, int $productoId, int $minutos = 15): bool
    {
        $sql = "SELECT COUNT(*) FROM pedidos
            WHERE telefono    = :telefono
              AND producto_id = :producto_id
              AND created_at  >= NOW() - INTERVAL :minutos MINUTE";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':telefono'    => trim($telefono),
            ':producto_id' => $productoId,
            ':minutos'     => $minutos,
        ]);

        return (int)$stmt->fetchColumn() > 0;
    }

    /**
     * Reclama el derecho a sincronizar este pedido con Dropi. Es un UPDATE
     * condicional (no un SELECT + IF en PHP) a propósito: dos peticiones
     * casi simultáneas (doble clic, reintento de red) sí pueden llegar
     * aquí a la vez, y solo una debe ganar la carrera.
     */
    public function reclamarSincronizacionDropi(int $id): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE pedidos SET dropi_syncing = 1
             WHERE id = :id AND dropi_order_id IS NULL AND dropi_syncing = 0"
        );
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;
    }

    public function liberarSincronizacionDropi(int $id): void
    {
        $stmt = $this->db->prepare("UPDATE pedidos SET dropi_syncing = 0 WHERE id = :id");
        $stmt->execute([':id' => $id]);
    }

    /** Transportadora y oficina elegidas para la orden de Dropi (solo si aún no se creó). */
    public function guardarEnvioDropi(int $id, ?int $transportadoraId, ?string $transportadora, ?string $oficina): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE pedidos SET dropi_transportadora_id = :tid, dropi_transportadora = :tn, dropi_oficina = :of
             WHERE id = :id AND dropi_order_id IS NULL"
        );
        $stmt->execute([
            ':tid' => $transportadoraId ?: null,
            ':tn'  => $transportadoraId ? mb_substr((string)$transportadora, 0, 80) : null,
            ':of'  => ($oficina !== null && trim($oficina) !== '') ? mb_substr(trim($oficina), 0, 150) : null,
            ':id'  => $id,
        ]);
        return true;
    }

    /**
     * Suelta la orden de Dropi (ya cancelada allá) para poder corregir el pedido y mandarlo otra vez. El número viejo
     * queda anotado: sin eso, la próxima actualización lo volvería a amarrar por el teléfono y cancelaría el pedido.
     * Solo si sigue teniendo esa misma orden, así un doble clic no suelta la nueva.
     */
    public function soltarOrdenDropi(int $id, int $dropiOrderId, string $estado): bool
    {
        $stmt = $this->db->prepare(
            "UPDATE pedidos SET dropi_ordenes_viejas = CONCAT_WS(',', NULLIF(dropi_ordenes_viejas, ''), dropi_order_id),
                    dropi_order_id = NULL, dropi_estado = NULL, dropi_sync_error = NULL, numero_guia = NULL, estado = :estado
             WHERE id = :id AND dropi_order_id = :oid AND dropi_syncing = 0"
        );
        $stmt->execute([':estado' => $estado, ':id' => $id, ':oid' => $dropiOrderId]);
        return $stmt->rowCount() > 0;
    }

    /** @return string[] números de las órdenes que el pedido ya soltó */
    public static function ordenesViejas(array $pedido): array
    {
        return array_values(array_filter(explode(',', (string)($pedido['dropi_ordenes_viejas'] ?? ''))));
    }

    /** @return array<string, true> las de todos los pedidos, por número */
    public function todasLasOrdenesViejas(): array
    {
        $filas = $this->db->query("SELECT dropi_ordenes_viejas FROM pedidos WHERE dropi_ordenes_viejas <> ''")->fetchAll(PDO::FETCH_ASSOC);
        return array_fill_keys(array_merge([], ...array_map([self::class, 'ordenesViejas'], $filas)), true);
    }

    /** ¿Esa orden de Dropi ya es de otro pedido? */
    public function ordenEsDeOtro(int $dropiOrderId, int $id): bool
    {
        $stmt = $this->db->prepare('SELECT 1 FROM pedidos WHERE dropi_order_id = ? AND id <> ? LIMIT 1');
        $stmt->execute([$dropiOrderId, $id]);
        return (bool)$stmt->fetchColumn();
    }

    public function guardarDropiResultado(int $id, ?int $dropiOrderId, ?string $error): bool
    {
        $sql = "UPDATE pedidos SET dropi_order_id = :oid, dropi_sync_error = :err WHERE id = :id";
        $stmt = $this->db->prepare($sql);
        return $stmt->execute([
            ':oid' => $dropiOrderId,
            ':err' => $error !== null ? mb_substr($error, 0, 255) : null,
            ':id'  => $id,
        ]);
    }

    /**
     * Total histórico de pedidos de un producto (sin límite de fecha).
     * Se usa antes de eliminar un producto: la FK fk_pedidos_producto es
     * RESTRICT, así que si hay pedidos el DELETE fallaría igual, pero
     * conviene avisarlo antes con un mensaje claro en vez de dejar que
     * reviente la excepción de MySQL.
     */
    public function contarPorProducto(int $productoId): int
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM pedidos WHERE producto_id = :producto_id");
        $stmt->execute([':producto_id' => $productoId]);
        return (int)$stmt->fetchColumn();
    }

    public function contarPedidosRecientes(int $productoId, int $dias = 30): int
    {
        $sql = "SELECT COUNT(*) FROM pedidos
                WHERE producto_id = :producto_id
                  AND created_at >= NOW() - INTERVAL :dias DAY";

        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':producto_id' => $productoId,
            ':dias'        => $dias,
        ]);

        return (int)$stmt->fetchColumn();
    }
}
