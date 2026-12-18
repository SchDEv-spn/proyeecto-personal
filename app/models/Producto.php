<?php

class Producto extends Model
{
    public function obtenerTodos(): array
    {
        $sql = "SELECT * FROM productos ORDER BY id DESC";
        $stmt = $this->db->query($sql);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function obtenerPorId(int $id): ?array
    {
        $sql = "SELECT * FROM productos WHERE id = :id LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    /**
     * Primer producto activo. Sirve de destino por defecto cuando se entra a la
     * raíz del sitio sin indicar producto.
     */
    public function obtenerPrimeroActivo(): ?array
    {
        $sql = "SELECT * FROM productos WHERE activo = 1 ORDER BY id ASC LIMIT 1";
        $stmt = $this->db->query($sql);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function obtenerPorSlug(string $slug): ?array
    {
        $sql = "SELECT * FROM productos WHERE slug = :slug LIMIT 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':slug' => $slug]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public function crear(array $data): bool
    {
        $sql = "INSERT INTO productos
                (nombre, slug, precio_venta, precio_regular, precio_proveedor, costo_envio,
                 descuento_2da, descuento_3ra, descuento_multicantidad_activo,
                 imagen_principal, activo)
                VALUES
                (:nombre, :slug, :precio_venta, :precio_regular, :precio_proveedor, :costo_envio,
                 :descuento_2da, :descuento_3ra, :descuento_multicantidad_activo,
                 :imagen_principal, :activo)";
        $stmt = $this->db->prepare($sql);

        return $stmt->execute([
            ':nombre'           => $data['nombre'],
            ':slug'             => $data['slug'] ?? null,
            ':precio_venta'     => $data['precio_venta'],
            ':precio_regular'   => $data['precio_regular'] ?? 0,
            ':precio_proveedor' => $data['precio_proveedor'],
            ':costo_envio'      => $data['costo_envio'] ?? 0,

            ':descuento_2da'    => $data['descuento_2da'] ?? 15,
            ':descuento_3ra'    => $data['descuento_3ra'] ?? 20,
            ':descuento_multicantidad_activo' => $data['descuento_multicantidad_activo'] ?? 1,

            ':imagen_principal' => $data['imagen_principal'] ?? null,
            ':activo'           => $data['activo'] ?? 1,
        ]);
    }

    public function crearConId(array $data): int
    {
        $sql = "INSERT INTO productos
                (nombre, slug, precio_venta, precio_regular, precio_proveedor, costo_envio,
                 descuento_2da, descuento_3ra, descuento_multicantidad_activo,
                 imagen_principal, activo)
                VALUES
                (:nombre, :slug, :precio_venta, :precio_regular, :precio_proveedor, :costo_envio,
                 :descuento_2da, :descuento_3ra, :descuento_multicantidad_activo,
                 :imagen_principal, :activo)";
        $stmt = $this->db->prepare($sql);

        $ok = $stmt->execute([
            ':nombre'           => $data['nombre'],
            ':slug'             => $data['slug'] ?? null,
            ':precio_venta'     => $data['precio_venta'],
            ':precio_regular'   => $data['precio_regular'] ?? 0,
            ':precio_proveedor' => $data['precio_proveedor'],
            ':costo_envio'      => $data['costo_envio'] ?? 0,

            ':descuento_2da'    => $data['descuento_2da'] ?? 15,
            ':descuento_3ra'    => $data['descuento_3ra'] ?? 20,
            ':descuento_multicantidad_activo' => $data['descuento_multicantidad_activo'] ?? 1,

            ':imagen_principal' => $data['imagen_principal'] ?? null,
            ':activo'           => $data['activo'] ?? 1,
        ]);

        if (!$ok) return 0;
        return (int)$this->db->lastInsertId();
    }

    /**
     * Elimina el producto junto con su landing. producto_colores se borra
     * solo (FK fk_pcol_producto es CASCADE); landing_config no tiene FK,
     * así que se borra a mano. Todo en una transacción para no dejar la
     * landing borrada si el producto no se pudo eliminar (por ejemplo,
     * fk_pedidos_producto es RESTRICT y bloquea el DELETE si ya tiene
     * pedidos).
     */
    public function eliminar(int $id): bool
    {
        $this->db->beginTransaction();
        try {
            $this->db->prepare("DELETE FROM landing_config WHERE producto_id = :id")
                     ->execute([':id' => $id]);

            $stmt = $this->db->prepare("DELETE FROM productos WHERE id = :id");
            $ok = $stmt->execute([':id' => $id]);

            $this->db->commit();
            return $ok && $stmt->rowCount() > 0;
        } catch (PDOException $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Descripción del producto: la lee la IA de textos de la landing.
     * La columna se crea sola la primera vez (mismo patrón que ContactoManual).
     */
    public function guardarDescripcion(int $id, string $texto): bool
    {
        $this->asegurarDescripcion();
        $stmt = $this->db->prepare('UPDATE productos SET descripcion = :d WHERE id = :id');
        return $stmt->execute([':d' => mb_substr(trim($texto), 0, 4000), ':id' => $id]);
    }

    private function asegurarDescripcion(): void
    {
        static $lista = false;
        if ($lista) return;
        $cols = array_column($this->db->query('SHOW COLUMNS FROM productos')->fetchAll(PDO::FETCH_ASSOC), 'Field');
        if (!in_array('descripcion', $cols, true)) {
            $this->db->exec('ALTER TABLE productos ADD COLUMN descripcion TEXT NULL');
        }
        $lista = true;
    }

    public function actualizar(int $id, array $data): bool
    {
        $sql = "UPDATE productos
                SET nombre           = :nombre,
                    slug             = :slug,
                    precio_venta     = :precio_venta,
                    precio_regular   = :precio_regular,
                    precio_proveedor = :precio_proveedor,
                    costo_envio      = :costo_envio,
                    descuento_2da    = :descuento_2da,
                    descuento_3ra    = :descuento_3ra,
                    descuento_multicantidad_activo = :descuento_multicantidad_activo,
                    imagen_principal = :imagen_principal,
                    activo           = :activo
                WHERE id = :id";
        $stmt = $this->db->prepare($sql);

        return $stmt->execute([
            ':id'               => $id,
            ':nombre'           => $data['nombre'],
            ':slug'             => $data['slug'] ?? null,
            ':precio_venta'     => $data['precio_venta'],
            ':precio_regular'   => $data['precio_regular'] ?? 0,
            ':precio_proveedor' => $data['precio_proveedor'],
            ':costo_envio'      => $data['costo_envio'] ?? 0,

            ':descuento_2da'    => $data['descuento_2da'] ?? 15,
            ':descuento_3ra'    => $data['descuento_3ra'] ?? 20,
            ':descuento_multicantidad_activo' => $data['descuento_multicantidad_activo'] ?? 1,

            ':imagen_principal' => $data['imagen_principal'] ?? null,
            ':activo'           => $data['activo'] ?? 1,
        ]);
    }

    // =========================
    // COLORES POR PRODUCTO
    // =========================

    public function getColoresByProducto(int $productoId): array
    {
        $sql = "SELECT color
                FROM producto_colores
                WHERE producto_id = :pid AND activo = 1
                ORDER BY id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':pid' => $productoId]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
    }

    /**
     * Colores del producto con su foto, en el orden en que se escribieron:
     * [['color' => 'Negro', 'foto' => '/…/col_1.jpg' | ''], …].
     */
    public function getColoresConFoto(int $productoId): array
    {
        return ProductoColor::conColumnaFoto($this->db, function () use ($productoId) {
            $stmt = $this->db->prepare(
                "SELECT color, foto
                 FROM producto_colores
                 WHERE producto_id = :pid AND activo = 1
                 ORDER BY id ASC"
            );
            $stmt->execute([':pid' => $productoId]);

            $out = [];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $out[] = ['color' => (string)$r['color'], 'foto' => (string)($r['foto'] ?? '')];
            }
            return $out;
        });
    }

    /**
     * Reemplaza los colores del producto. Cada elemento de $colores es el
     * nombre (texto) o ['color' => nombre, 'foto' => url]: la foto viaja con su
     * color en cada guardado, porque aquí se borra y se vuelve a crear todo y de
     * otro modo se perdería. Todo en una transacción: si algo falla a la mitad no
     * quedan colores a medias.
     */
    public function syncColoresProducto(int $productoId, array $colores): void
    {
        $filas = [];
        foreach ($colores as $c) {
            $nombre = mb_substr(trim((string)(is_array($c) ? ($c['color'] ?? '') : $c)), 0, 50);
            if ($nombre === '') continue;
            $foto = is_array($c) ? mb_substr(trim((string)($c['foto'] ?? '')), 0, 255) : '';
            $filas[] = [$nombre, $foto];
        }

        ProductoColor::conColumnaFoto($this->db, function () use ($productoId, $filas) {
            $this->db->beginTransaction();
            try {
                $this->db->prepare("DELETE FROM producto_colores WHERE producto_id = :pid")
                         ->execute([':pid' => $productoId]);

                if ($filas) {
                    $ins = $this->db->prepare(
                        "INSERT INTO producto_colores (producto_id, color, foto, activo)
                         VALUES (:pid, :color, :foto, 1)"
                    );
                    foreach ($filas as [$nombre, $foto]) {
                        $ins->execute([':pid' => $productoId, ':color' => $nombre, ':foto' => $foto !== '' ? $foto : null]);
                    }
                }
                $this->db->commit();
            } catch (\Throwable $t) {
                if ($this->db->inTransaction()) $this->db->rollBack();
                throw $t;
            }
        });
    }

    public function colorExisteParaProducto(int $productoId, string $color): bool
    {
        $sql = "SELECT COUNT(*) FROM producto_colores
                WHERE producto_id = :pid AND color = :color AND activo = 1";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':pid' => $productoId, ':color' => $color]);
        return ((int)$stmt->fetchColumn()) > 0;
    }

    // =========================
    // INTEGRACIÓN DROPI
    // =========================

    /**
     * Liga el producto con el de Dropi. El proveedor llega al importar; si se cambia a otro producto de Dropi
     * sin saber su proveedor, el anterior se borra (el club no debe mostrar uno de otra bodega).
     */
    public function guardarDropiProductId(int $id, ?int $dropiProductId, ?int $proveedorId = null): bool
    {
        self::asegurarColumnasClub($this->db);
        $stmt = $this->db->prepare(
            "UPDATE productos
             SET dropi_proveedor_id = IF(:prov IS NOT NULL, :prov2, IF(dropi_product_id <=> :did, dropi_proveedor_id, NULL)),
                 dropi_product_id = :did2
             WHERE id = :id"
        );
        return $stmt->execute([
            ':prov'  => $proveedorId,
            ':prov2' => $proveedorId,
            ':did'   => $dropiProductId,
            ':did2'  => $dropiProductId,
            ':id'    => $id,
        ]);
    }

    /** Columnas del Club de clientes: se crean solas la primera vez (mismo patrón que la descripción). */
    public static function asegurarColumnasClub(PDO $db): void
    {
        static $lista = false;
        if ($lista) return;
        $nuevas = [
            'dropi_proveedor_id' => 'INT NULL',
            'club_activo'        => 'TINYINT(1) NOT NULL DEFAULT 0',
            'club_orden'         => 'INT NOT NULL DEFAULT 0',
            'club_revisado_at'   => 'DATETIME NULL',
        ];
        $cols = array_column($db->query('SHOW COLUMNS FROM productos')->fetchAll(PDO::FETCH_ASSOC), 'Field');
        foreach ($nuevas as $col => $def) {
            if (in_array($col, $cols, true)) continue;
            try {
                $db->exec("ALTER TABLE productos ADD COLUMN {$col} {$def}");
            } catch (PDOException $e) {
                // 1060 = la acaba de crear otra petición
                if ((int)($e->errorInfo[1] ?? 0) !== 1060) throw $e;
            }
        }
        $lista = true;
    }

    /**
     * Colores del producto con su variation_id de Dropi (NULL si el producto
     * es SIMPLE en Dropi o ese color todavía no se mapeó).
     */
    public function obtenerColoresConVariacionDropi(int $productoId): array
    {
        $sql = "SELECT color, dropi_variation_id
                FROM producto_colores
                WHERE producto_id = :pid AND activo = 1
                ORDER BY id ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':pid' => $productoId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    /**
     * $variaciones: ['Negro' => 123, 'Azul' => null, ...]. Actualiza por
     * nombre de color en vez de reinsertar, para no chocar con
     * syncColoresProducto (que borra y recrea las filas de color).
     */
    public function guardarVariacionesDropi(int $productoId, array $variaciones): void
    {
        $upd = $this->db->prepare(
            "UPDATE producto_colores SET dropi_variation_id = :vid
             WHERE producto_id = :pid AND color = :color"
        );

        foreach ($variaciones as $color => $variationId) {
            $color = trim((string)$color);
            if ($color === '') continue;

            $vid = ($variationId !== null && $variationId !== '') ? (int)$variationId : null;

            $upd->execute([
                ':vid'   => $vid,
                ':pid'   => $productoId,
                ':color' => $color,
            ]);
        }
    }
}
