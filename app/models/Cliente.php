<?php

/**
 * CRM, fase 1: una ficha por cliente. Un cliente es un teléfono (10 dígitos).
 *
 * Los pedidos de la landing, las órdenes de Dropi, las vendedoras, los clientes marcados como riesgo y los contactos
 * anotados a mano se siguen guardando donde siempre; esta tabla es un RESUMEN que se reconstruye a partir de ellos
 * (idempotente: se puede correr las veces que haga falta) y a la que se le añaden cosas que no existían: notas
 * privadas, etiquetas y el permiso para escribirle por WhatsApp.
 *
 * Reglas que conviene no romper:
 *  - El teléfono se normaliza con ConsultaPedidos::normalizarTelefono (10 dígitos que empiezan por 3). Lo que no sirve
 *    no crea cliente.
 *  - Una orden de Dropi y el pedido de la landing que la originó son UN pedido: se emparejan con
 *    DashboardDropi::emparejar, igual que el dashboard, y no se cuentan dos veces.
 *  - Las canceladas no cuentan como pedido. Una devolución que el dueño marcó como exenta (no fue culpa del cliente)
 *    cuenta como pedido, pero no como devuelta.
 *  - Nivel de riesgo (mismo criterio que la regla de EnvioDropi: «entrega el 50 % o menos → retenido»):
 *      riesgo    = marcado a mano, o con devoluciones y entregas ≤ 50 % de (entregados + devueltos)
 *      confiable = al menos una entrega y más del 50 %
 *      nuevo     = todavía sin entregas ni devoluciones
 *  - Las etiquetas AUTOMÁTICAS (origen 'auto') se recalculan en cada reconstrucción; las MANUALES nunca se tocan.
 *  - negocio_id existe desde ya por si algún día esto se vende a otros negocios; hoy todo es el negocio 1.
 */
class Cliente extends Model
{
    public const NEGOCIO = 1;

    public const NIVELES = ['confiable', 'nuevo', 'riesgo'];

    /** Etiquetas que el sistema pone solo. «Vendedora: X» se arma con el nombre de la vendedora. */
    public const ETIQUETAS_AUTO = ['Club', 'Recoge en oficina', 'Con novedad'];

    private const ESTADOS_CERRADOS = ['entregado', 'cancelado', 'devolucion'];

    private static bool $listo = false;

    /** @param bool $crearTablas false en rutas que no deben tocar el esquema. */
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
            CREATE TABLE IF NOT EXISTS clientes (
                id               INT AUTO_INCREMENT PRIMARY KEY,
                negocio_id       INT          NOT NULL DEFAULT 1,
                telefono         CHAR(10)     NOT NULL,
                nombre           VARCHAR(150) NOT NULL DEFAULT '',
                departamento     VARCHAR(100) NOT NULL DEFAULT '',
                municipio        VARCHAR(100) NOT NULL DEFAULT '',
                direccion        VARCHAR(255) NOT NULL DEFAULT '',
                vendedora_id     INT NULL,
                riesgo           VARCHAR(10)  NOT NULL DEFAULT 'nuevo',
                riesgo_manual    TINYINT(1)   NOT NULL DEFAULT 0,
                entregados       INT          NOT NULL DEFAULT 0,
                devueltos        INT          NOT NULL DEFAULT 0,
                en_curso         INT          NOT NULL DEFAULT 0,
                pedidos_total    INT          NOT NULL DEFAULT 0,
                ultimo_pedido_at DATETIME NULL,
                wa_permiso       TINYINT(1)   NOT NULL DEFAULT 0,
                wa_permiso_at    DATETIME NULL,
                creado_at        DATETIME     NOT NULL,
                actualizado_at   DATETIME     NOT NULL,
                UNIQUE KEY uq_negocio_telefono (negocio_id, telefono),
                KEY idx_riesgo (riesgo),
                KEY idx_vendedora (vendedora_id),
                KEY idx_ultimo (ultimo_pedido_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $this->db->exec("
            CREATE TABLE IF NOT EXISTS clientes_notas (
                id             INT AUTO_INCREMENT PRIMARY KEY,
                negocio_id     INT          NOT NULL DEFAULT 1,
                cliente_id     INT          NOT NULL,
                texto          TEXT         NOT NULL,
                usuario_nombre VARCHAR(150) NOT NULL DEFAULT '',
                creado_at      DATETIME     NOT NULL,
                KEY idx_cliente (cliente_id, creado_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $this->db->exec("
            CREATE TABLE IF NOT EXISTS clientes_etiquetas (
                cliente_id INT         NOT NULL,
                etiqueta   VARCHAR(40) NOT NULL,
                origen     VARCHAR(6)  NOT NULL DEFAULT 'manual',
                PRIMARY KEY (cliente_id, etiqueta),
                KEY idx_etiqueta (etiqueta)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }

    /* ─────────────────────────────  Cálculo (puro)  ───────────────────────────── */

    /** confiable / nuevo / riesgo (ver las reglas arriba). */
    public static function nivelRiesgo(int $entregados, int $devueltos, bool $manual): string
    {
        if ($manual) return 'riesgo';
        $resueltos = $entregados + $devueltos;
        if ($resueltos === 0) return 'nuevo';
        return ($entregados * 100 / $resueltos) > 50.0 ? 'confiable' : 'riesgo';
    }

    /** Teléfono de 10 dígitos o null. Un solo criterio para todo el CRM. */
    public static function normalizar(string $telefono): ?string
    {
        return ConsultaPedidos::normalizarTelefono($telefono);
    }

    /** Une «nombre» y «apellidos» sin dobles espacios. */
    private static function nombreCompleto(string $nombre, string $apellidos): string
    {
        return trim((string)preg_replace('/\s+/', ' ', trim($nombre) . ' ' . trim($apellidos)));
    }

    /* ─────────────────────────────  Lectura de las fuentes  ───────────────────────────── */

    /**
     * Lee una tabla de origen. Si todavía no existe (instalación nueva) devuelve vacío: el CRM no debe romperse
     * porque Dropi o las vendedoras aún no se hayan usado.
     *
     * @return array<int, array<string, mixed>>
     */
    private function leer(string $sql): array
    {
        try {
            return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        } catch (\PDOException $e) {
            if ($e->getCode() !== '42S02' && $e->getCode() !== '42S22') error_log('[Cliente] ' . $e->getMessage());
            return [];
        }
    }

    /** @return array<int, array<string, mixed>> */
    private function ordenes(): array
    {
        new DropiOrden(); // asegura la tabla y sus columnas (vendedora_id incluida)
        return $this->leer("
            SELECT id, dropi_id, nombre, apellidos, telefono, fecha_pedido, estado, estatus_desde, departamento, municipio,
                   tipo_entrega, novedad, devolucion_exenta, vendedora_id
            FROM dropi_ordenes ORDER BY fecha_pedido, id
        ");
    }

    /**
     * Pedidos de la landing que pueden corresponder a una orden de Dropi: los cancelados a mano no (nunca se
     * escribieron en Dropi), los que canceló o devolvió Dropi sí. Mismo criterio que el dashboard.
     *
     * @return array<int, array<string, mixed>>
     */
    private function pedidosLanding(): array
    {
        new Pedido(); // asegura dropi_estado, canal y dropi_order_id
        return $this->leer("
            SELECT id, nombre, apellidos, telefono, departamento, municipio, direccion, tipo_entrega, estado, dropi_estado,
                   dropi_order_id, canal, created_at
            FROM pedidos
            WHERE estado <> 'cancelado' OR dropi_estado IN ('cancelado', 'devolucion')
            ORDER BY created_at, id
        ");
    }

    /* ─────────────────────────────  Reconstrucción  ───────────────────────────── */

    /**
     * Recalcula TODOS los clientes desde las fuentes. Idempotente. No toca las notas, las etiquetas manuales ni el
     * permiso de WhatsApp.
     *
     * @return array{clientes:int, nuevos:int, sin_telefono_valido:int, por_nivel:array<string,int>}
     */
    public function reconstruir(): array
    {
        $acum = [];     // tel10 => resumen
        $invalidos = 0;

        $ordenes = $this->ordenes();
        $pedidos = $this->pedidosLanding();
        $pares   = DashboardDropi::emparejar($ordenes, $pedidos);          // id de orden => id de pedido
        $enDropi = array_flip($pares);                                      // id de pedido => id de orden

        $nuevoResumen = static fn(): array => [
            'nombre' => '', 'departamento' => '', 'municipio' => '', 'direccion' => '', 'fecha_datos' => '',
            'vendedora_id' => null, 'fecha_vendedora' => '',
            'entregados' => 0, 'devueltos' => 0, 'en_curso' => 0, 'pedidos' => 0, 'ultimo' => null,
            'club' => false, 'oficina' => false, 'novedad' => false, 'fecha_oficina' => '',
            'manual' => false,
        ];
        // Los datos de contacto salen del pedido más reciente que los tenga.
        $datos = static function (array &$r, string $fecha, string $nombre, string $depto, string $muni, string $dir = '') {
            if ($fecha < $r['fecha_datos']) return;
            if ($nombre !== '') $r['nombre'] = $nombre;
            if ($depto !== '')  $r['departamento'] = $depto;
            if ($muni !== '')   $r['municipio'] = $muni;
            if ($dir !== '')    $r['direccion'] = $dir;
            $r['fecha_datos'] = $fecha;
        };
        $ultimo = static function (array &$r, ?string $fecha) {
            if ($fecha && ($r['ultimo'] === null || $fecha > $r['ultimo'])) $r['ultimo'] = $fecha;
        };
        $oficina = static function (array &$r, string $fecha, string $tipo) {
            if ($tipo === '' || $fecha < $r['fecha_oficina']) return;
            $r['oficina'] = ($tipo === 'oficina');
            $r['fecha_oficina'] = $fecha;
        };

        // 1) Órdenes de Dropi (de la más antigua a la más nueva).
        foreach ($ordenes as $o) {
            $t = self::normalizar((string)$o['telefono']);
            if ($t === null) { $invalidos++; continue; }
            $r = &$acum[$t];
            $r ??= $nuevoResumen();
            $fecha = (string)($o['fecha_pedido'] ?? '');
            $datos($r, $fecha, self::nombreCompleto((string)$o['nombre'], (string)$o['apellidos']), (string)$o['departamento'], (string)$o['municipio']);
            $oficina($r, $fecha, (string)$o['tipo_entrega']);
            if (!empty($o['vendedora_id']) && $fecha >= $r['fecha_vendedora']) {
                $r['vendedora_id'] = (int)$o['vendedora_id'];
                $r['fecha_vendedora'] = $fecha;
            }
            $estado = (string)$o['estado'];
            if ($estado === 'cancelado') { unset($r); continue; }
            $r['pedidos']++;
            $ultimo($r, $fecha ?: null);
            if ($estado === 'entregado') {
                $r['entregados']++;
            } elseif ($estado === 'devolucion') {
                if (!(int)$o['devolucion_exenta']) $r['devueltos']++;
            } else {
                $r['en_curso']++;
                if ((string)$o['novedad'] !== '' && !in_array($estado, self::ESTADOS_CERRADOS, true)) $r['novedad'] = true;
            }
            unset($r);
        }

        // 2) Pedidos de la landing. Si ya son una orden de Dropi se usan solo para el contacto, la dirección y el canal.
        foreach ($pedidos as $p) {
            $t = self::normalizar((string)$p['telefono']);
            if ($t === null) { $invalidos++; continue; }
            $r = &$acum[$t];
            $r ??= $nuevoResumen();
            $fecha = (string)($p['created_at'] ?? '');
            $datos($r, $fecha, self::nombreCompleto((string)$p['nombre'], (string)$p['apellidos']), (string)$p['departamento'], (string)$p['municipio'], (string)$p['direccion']);
            $oficina($r, $fecha, (string)$p['tipo_entrega']);
            if ((string)($p['canal'] ?? '') === 'club') $r['club'] = true;

            if (isset($enDropi[(int)$p['id']])) { unset($r); continue; } // ya se contó como orden de Dropi
            if ((string)$p['estado'] === 'cancelado') { unset($r); continue; }
            $r['pedidos']++;
            $ultimo($r, $fecha ?: null);
            switch ((string)$p['estado']) {
                case 'entregado': $r['entregados']++; break;
                default:          $r['en_curso']++;   break; // nuevo, contactado, confirmado, enviado, en_oficina
            }
            unset($r);
        }

        // 3) Contactos anotados a mano (histórico): solo aportan nombre y lugar si no hay nada mejor.
        foreach ($this->leer('SELECT telefono, nombre, apellidos, municipio, departamento FROM contactos_manuales') as $c) {
            $t = self::normalizar((string)$c['telefono']);
            if ($t === null) { $invalidos++; continue; }
            $r = &$acum[$t];
            $r ??= $nuevoResumen();
            if ($r['nombre'] === '')       $r['nombre'] = self::nombreCompleto((string)$c['nombre'], (string)$c['apellidos']);
            if ($r['municipio'] === '')    $r['municipio'] = (string)$c['municipio'];
            if ($r['departamento'] === '') $r['departamento'] = (string)$c['departamento'];
            unset($r);
        }

        // 4) Marcados a mano como riesgo (se reconocen por los últimos 8 dígitos).
        $porSufijo = [];
        foreach (array_keys($acum) as $t) $porSufijo[substr($t, -8)][] = $t;
        foreach ($this->leer('SELECT sufijo, telefono, nombre FROM clientes_riesgo') as $m) {
            $destinos = $porSufijo[(string)$m['sufijo']] ?? [];
            if (!$destinos) {
                $t = self::normalizar((string)$m['telefono']);
                if ($t === null) { $invalidos++; continue; }
                $acum[$t] = $nuevoResumen();
                $acum[$t]['nombre'] = trim((string)$m['nombre']);
                $destinos = [$t];
                $porSufijo[substr($t, -8)][] = $t;
            }
            foreach ($destinos as $t) $acum[$t]['manual'] = true;
        }

        return $this->guardar($acum, $invalidos);
    }

    /**
     * Escribe el resumen en la base: crea o actualiza cada cliente y rehace sus etiquetas automáticas.
     *
     * @param array<string, array<string, mixed>> $acum
     * @return array{clientes:int, nuevos:int, sin_telefono_valido:int, por_nivel:array<string,int>}
     */
    private function guardar(array $acum, int $invalidos): array
    {
        $ahora = date('Y-m-d H:i:s');
        $nombresVendedoras = [];
        foreach ($this->leer('SELECT id, nombre FROM vendedoras') as $v) $nombresVendedoras[(int)$v['id']] = (string)$v['nombre'];

        $existentes = [];
        foreach ($this->db->query('SELECT id, telefono FROM clientes WHERE negocio_id = ' . self::NEGOCIO)->fetchAll(PDO::FETCH_ASSOC) as $c) {
            $existentes[(string)$c['telefono']] = (int)$c['id'];
        }

        $upsert = $this->db->prepare("
            INSERT INTO clientes (negocio_id, telefono, nombre, departamento, municipio, direccion, vendedora_id, riesgo, riesgo_manual,
                                  entregados, devueltos, en_curso, pedidos_total, ultimo_pedido_at, creado_at, actualizado_at)
            VALUES (:n, :t, :nombre, :depto, :muni, :dir, :vend, :riesgo, :manual, :ent, :dev, :curso, :total, :ultimo, :ahora, :ahora2)
            ON DUPLICATE KEY UPDATE
                nombre = VALUES(nombre), departamento = VALUES(departamento), municipio = VALUES(municipio),
                direccion = VALUES(direccion), vendedora_id = VALUES(vendedora_id), riesgo = VALUES(riesgo),
                riesgo_manual = VALUES(riesgo_manual), entregados = VALUES(entregados), devueltos = VALUES(devueltos),
                en_curso = VALUES(en_curso), pedidos_total = VALUES(pedidos_total), ultimo_pedido_at = VALUES(ultimo_pedido_at),
                actualizado_at = VALUES(actualizado_at)
        ");
        $idDe = $this->db->prepare('SELECT id FROM clientes WHERE negocio_id = :n AND telefono = :t');
        $borrarAuto = $this->db->prepare("DELETE FROM clientes_etiquetas WHERE cliente_id = :c AND origen = 'auto'");
        $poner = $this->db->prepare("INSERT IGNORE INTO clientes_etiquetas (cliente_id, etiqueta, origen) VALUES (:c, :e, 'auto')");

        $nuevos = 0;
        $porNivel = array_fill_keys(self::NIVELES, 0);
        $this->db->beginTransaction();
        try {
            foreach ($acum as $tel => $r) {
                $riesgo = self::nivelRiesgo($r['entregados'], $r['devueltos'], $r['manual']);
                $porNivel[$riesgo]++;
                $upsert->execute([
                    ':n' => self::NEGOCIO, ':t' => (string)$tel,
                    ':nombre' => mb_substr((string)$r['nombre'], 0, 150), ':depto' => mb_substr((string)$r['departamento'], 0, 100),
                    ':muni' => mb_substr((string)$r['municipio'], 0, 100), ':dir' => mb_substr((string)$r['direccion'], 0, 255),
                    ':vend' => $r['vendedora_id'], ':riesgo' => $riesgo, ':manual' => $r['manual'] ? 1 : 0,
                    ':ent' => $r['entregados'], ':dev' => $r['devueltos'], ':curso' => $r['en_curso'], ':total' => $r['pedidos'],
                    ':ultimo' => $r['ultimo'], ':ahora' => $ahora, ':ahora2' => $ahora,
                ]);
                $id = $existentes[(string)$tel] ?? null;
                if ($id === null) {
                    $nuevos++;
                    $idDe->execute([':n' => self::NEGOCIO, ':t' => (string)$tel]);
                    $id = (int)$idDe->fetchColumn();
                }

                $etiquetas = [];
                if ($r['club'])    $etiquetas[] = 'Club';
                if ($r['oficina']) $etiquetas[] = 'Recoge en oficina';
                if ($r['novedad']) $etiquetas[] = 'Con novedad';
                if ($r['vendedora_id'] && isset($nombresVendedoras[$r['vendedora_id']])) {
                    $etiquetas[] = mb_substr('Vendedora: ' . $nombresVendedoras[$r['vendedora_id']], 0, 40);
                }
                $borrarAuto->execute([':c' => $id]);
                foreach ($etiquetas as $e) $poner->execute([':c' => $id, ':e' => $e]);
            }
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }

        return ['clientes' => count($acum), 'nuevos' => $nuevos, 'sin_telefono_valido' => $invalidos, 'por_nivel' => $porNivel];
    }

    /* ─────────────────────────────  Lista  ───────────────────────────── */

    public const POR_PAGINA = 40;

    /** Minutos que puede tener la última reconstrucción antes de que la lista la rehaga sola al abrirse. */
    public const FRESCURA_MINUTOS = 10;

    /** ¿Hace falta reconstruir? Sí si no hay clientes o si pasaron más de FRESCURA_MINUTOS desde la última vez. */
    public function estaVencido(): bool
    {
        $ultima = $this->db->query('SELECT MAX(actualizado_at) FROM clientes WHERE negocio_id = ' . self::NEGOCIO)->fetchColumn();
        return !$ultima || strtotime((string)$ultima) < time() - self::FRESCURA_MINUTOS * 60;
    }

    /** @return array{todos:int, confiable:int, nuevo:int, riesgo:int} */
    public function contadores(): array
    {
        $out = ['todos' => 0, 'confiable' => 0, 'nuevo' => 0, 'riesgo' => 0];
        $q = $this->db->query('SELECT riesgo, COUNT(*) AS n FROM clientes WHERE negocio_id = ' . self::NEGOCIO . ' GROUP BY riesgo');
        foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
            if (isset($out[$r['riesgo']])) $out[$r['riesgo']] = (int)$r['n'];
            $out['todos'] += (int)$r['n'];
        }
        return $out;
    }

    /** Etiquetas en uso, las más usadas primero. @return array<int, array{etiqueta:string, n:int}> */
    public function etiquetasEnUso(int $limite = 12): array
    {
        $stmt = $this->db->prepare('
            SELECT e.etiqueta, COUNT(*) AS n
            FROM clientes_etiquetas e JOIN clientes c ON c.id = e.cliente_id AND c.negocio_id = :neg
            GROUP BY e.etiqueta ORDER BY n DESC, e.etiqueta LIMIT :lim
        ');
        $stmt->bindValue(':neg', self::NEGOCIO, PDO::PARAM_INT);
        $stmt->bindValue(':lim', max(1, $limite), PDO::PARAM_INT);
        $stmt->execute();
        return array_map(static fn($r) => ['etiqueta' => (string)$r['etiqueta'], 'n' => (int)$r['n']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /**
     * Una página de clientes, los de pedido más reciente primero.
     *
     * @param string $q        texto del buscador: con dígitos busca por teléfono (se ignoran +57 y espacios); si no, por nombre o municipio
     * @param string $nivel    '' (todos) o confiable / nuevo / riesgo
     * @param string $etiqueta '' o el nombre exacto de una etiqueta
     * @return array{filas: array<int, array<string,mixed>>, total:int, paginas:int, pagina:int}
     */
    public function listar(string $q = '', string $nivel = '', string $etiqueta = '', int $pagina = 1): array
    {
        $donde = ['c.negocio_id = ' . self::NEGOCIO];
        $args = [];
        $q = trim($q);
        if ($q !== '') {
            $digitos = (string)preg_replace('/\D+/', '', $q);
            if (strlen($digitos) >= 3 && preg_match('/^[\d\s+\-()]+$/', $q)) {
                $digitos = (strlen($digitos) === 12 && strpos($digitos, '57') === 0) ? substr($digitos, 2) : $digitos;
                $donde[] = 'c.telefono LIKE :tel';
                $args[':tel'] = '%' . $digitos . '%';
            } else {
                $donde[] = '(c.nombre LIKE :nom OR c.municipio LIKE :mun)';
                $args[':nom'] = $args[':mun'] = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $q) . '%';
            }
        }
        if (in_array($nivel, self::NIVELES, true)) {
            $donde[] = 'c.riesgo = :nivel';
            $args[':nivel'] = $nivel;
        }
        if ($etiqueta !== '') {
            $donde[] = 'EXISTS (SELECT 1 FROM clientes_etiquetas e WHERE e.cliente_id = c.id AND e.etiqueta = :etq)';
            $args[':etq'] = $etiqueta;
        }
        $cond = implode(' AND ', $donde);

        $stmt = $this->db->prepare("SELECT COUNT(*) FROM clientes c WHERE {$cond}");
        $stmt->execute($args);
        $total = (int)$stmt->fetchColumn();
        $paginas = max(1, (int)ceil($total / self::POR_PAGINA));
        $pagina = max(1, min($pagina, $paginas));

        $stmt = $this->db->prepare("
            SELECT c.* FROM clientes c WHERE {$cond}
            ORDER BY (c.ultimo_pedido_at IS NULL), c.ultimo_pedido_at DESC, c.id DESC
            LIMIT " . self::POR_PAGINA . ' OFFSET ' . (($pagina - 1) * self::POR_PAGINA)
        );
        $stmt->execute($args);
        $filas = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $porCliente = [];
        if ($filas) {
            $ids = array_map(static fn($f) => (int)$f['id'], $filas);
            $in = implode(',', $ids);
            foreach ($this->db->query("SELECT cliente_id, etiqueta, origen FROM clientes_etiquetas WHERE cliente_id IN ({$in}) ORDER BY etiqueta")->fetchAll(PDO::FETCH_ASSOC) as $e) {
                $porCliente[(int)$e['cliente_id']][] = ['etiqueta' => (string)$e['etiqueta'], 'origen' => (string)$e['origen']];
            }
        }
        foreach ($filas as &$f) $f['etiquetas'] = $porCliente[(int)$f['id']] ?? [];
        unset($f);

        return ['filas' => $filas, 'total' => $total, 'paginas' => $paginas, 'pagina' => $pagina];
    }

    /* ─────────────────────────────  Ficha  ───────────────────────────── */

    public function porId(int $id): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM clientes WHERE id = :id AND negocio_id = :neg');
        $stmt->execute([':id' => $id, ':neg' => self::NEGOCIO]);
        $c = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$c) return null;
        $c['etiquetas'] = $this->etiquetasDe((int)$c['id']);
        return $c;
    }

    /** El cliente de un teléfono de 10 dígitos (id y poco más), o null si todavía no existe. */
    public function idPorTelefono(string $telefono10): ?int
    {
        $stmt = $this->db->prepare('SELECT id FROM clientes WHERE negocio_id = :neg AND telefono = :t');
        $stmt->execute([':neg' => self::NEGOCIO, ':t' => $telefono10]);
        $id = $stmt->fetchColumn();
        return $id === false ? null : (int)$id;
    }

    /** @return array<int, array{etiqueta:string, origen:string}> */
    public function etiquetasDe(int $id): array
    {
        $stmt = $this->db->prepare('SELECT etiqueta, origen FROM clientes_etiquetas WHERE cliente_id = :c ORDER BY origen, etiqueta');
        $stmt->execute([':c' => $id]);
        return array_map(static fn($e) => ['etiqueta' => (string)$e['etiqueta'], 'origen' => (string)$e['origen']], $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    /** @return array<int, array{id:int, texto:string, usuario_nombre:string, creado_at:string}> */
    public function notas(int $id): array
    {
        $stmt = $this->db->prepare('SELECT id, texto, usuario_nombre, creado_at FROM clientes_notas WHERE cliente_id = :c AND negocio_id = :neg ORDER BY creado_at DESC, id DESC');
        $stmt->execute([':c' => $id, ':neg' => self::NEGOCIO]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function agregarNota(int $id, string $texto, string $usuario): bool
    {
        $texto = trim($texto);
        if ($texto === '' || !$this->porId($id)) return false;
        return $this->db->prepare('INSERT INTO clientes_notas (negocio_id, cliente_id, texto, usuario_nombre, creado_at) VALUES (:neg, :c, :t, :u, NOW())')
            ->execute([':neg' => self::NEGOCIO, ':c' => $id, ':t' => mb_substr($texto, 0, 2000), ':u' => mb_substr(trim($usuario), 0, 150)]);
    }

    public function borrarNota(int $id, int $notaId): bool
    {
        return $this->db->prepare('DELETE FROM clientes_notas WHERE id = :n AND cliente_id = :c AND negocio_id = :neg')
            ->execute([':n' => $notaId, ':c' => $id, ':neg' => self::NEGOCIO]);
    }

    /** Pone una etiqueta a mano. Una igual que ya exista (automática o manual) no se duplica. */
    public function agregarEtiqueta(int $id, string $etiqueta): bool
    {
        $etiqueta = mb_substr(trim((string)preg_replace('/\s+/', ' ', $etiqueta)), 0, 40);
        if ($etiqueta === '' || !$this->porId($id)) return false;
        return $this->db->prepare("INSERT IGNORE INTO clientes_etiquetas (cliente_id, etiqueta, origen) VALUES (:c, :e, 'manual')")
            ->execute([':c' => $id, ':e' => $etiqueta]);
    }

    /** Quita una etiqueta puesta a mano. Las automáticas no se quitan: el sistema las volvería a poner. */
    public function quitarEtiqueta(int $id, string $etiqueta): bool
    {
        if (!$this->porId($id)) return false;
        return $this->db->prepare("DELETE FROM clientes_etiquetas WHERE cliente_id = :c AND etiqueta = :e AND origen = 'manual'")
            ->execute([':c' => $id, ':e' => $etiqueta]);
    }

    /**
     * Lo que ha pasado con este cliente, lo más reciente primero: sus pedidos de la página, las órdenes de Dropi y los
     * mensajes de WhatsApp que se le armaron desde Seguimiento. (Desde la fase 2 también los chats.)
     *
     * @return array<int, array{fecha:string, titulo:string, detalle:string, tono:string}>  tono: ok | camino | malo | aviso | gris
     */
    public function lineaDeTiempo(array $cliente, int $limite = 40): array
    {
        $tel = (string)$cliente['telefono'];
        $eventos = [];
        $texto = static fn($s) => trim((string)preg_replace('/\s+/', ' ', (string)$s));
        $producto = static function (array $o): string {
            $p = trim((string)($o['producto'] ?? ''));
            $n = (int)($o['cantidad'] ?? 1);
            return $p === '' ? '' : $p . ($n > 1 ? ' ×' . $n : '');
        };

        // Órdenes de Dropi
        try {
            $stmt = $this->db->prepare("
                SELECT fecha_pedido, estado, estatus, estatus_desde, guia, transportadora, producto, cantidad, novedad, municipio
                FROM dropi_ordenes WHERE RIGHT(REPLACE(REPLACE(telefono, ' ', ''), '+', ''), 10) = :t
                ORDER BY fecha_pedido DESC, id DESC LIMIT 30
            ");
            $stmt->execute([':t' => $tel]);
            $titulos = [
                'entregado' => ['Pedido entregado', 'ok'], 'enviado' => ['Pedido en camino', 'camino'],
                'en_oficina' => ['Esperando en la oficina', 'aviso'], 'devolucion' => ['Pedido devuelto', 'malo'],
                'cancelado' => ['Pedido cancelado', 'malo'], 'confirmado' => ['Pedido confirmado', 'camino'],
            ];
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $o) {
                $estado = (string)$o['estado'];
                [$titulo, $tono] = $titulos[$estado] ?? ['Pedido en Dropi: ' . $texto($o['estatus']), 'gris'];
                $partes = array_filter([$producto($o), $texto($o['transportadora']) . ($o['guia'] !== '' ? ' · guía ' . $o['guia'] : '')]);
                $fecha = (string)($o['estatus_desde'] ?: $o['fecha_pedido']);
                $eventos[] = ['fecha' => $fecha, 'titulo' => $titulo, 'detalle' => implode(' · ', $partes), 'tono' => $tono];
                if ($texto($o['novedad']) !== '' && !in_array($estado, self::ESTADOS_CERRADOS, true)) {
                    $eventos[] = ['fecha' => $fecha, 'titulo' => 'Novedad en la entrega', 'detalle' => $texto($o['novedad']), 'tono' => 'aviso'];
                }
            }
        } catch (\PDOException $e) {
            if ($e->getCode() !== '42S02') error_log('[Cliente] línea de tiempo (Dropi): ' . $e->getMessage());
        }

        // Pedidos hechos en la página (o en el Club)
        try {
            new Pedido(); // asegura la columna canal
            $stmt = $this->db->prepare("
                SELECT p.created_at, p.estado, p.canal, pr.nombre AS producto
                FROM pedidos p LEFT JOIN productos pr ON pr.id = p.producto_id
                WHERE RIGHT(REPLACE(REPLACE(p.telefono, ' ', ''), '+', ''), 10) = :t
                ORDER BY p.created_at DESC, p.id DESC LIMIT 30
            ");
            $stmt->execute([':t' => $tel]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $p) {
                $eventos[] = [
                    'fecha'   => (string)$p['created_at'],
                    'titulo'  => ((string)$p['canal'] === 'club' ? 'Pedido hecho en el Club' : 'Pedido hecho en la página') . ((string)$p['estado'] === 'cancelado' ? ' (cancelado)' : ''),
                    'detalle' => $texto($p['producto']),
                    'tono'    => (string)$p['estado'] === 'cancelado' ? 'malo' : 'gris',
                ];
            }
        } catch (\PDOException $e) {
            if ($e->getCode() !== '42S02') error_log('[Cliente] línea de tiempo (pedidos): ' . $e->getMessage());
        }

        // Mensajes de WhatsApp armados desde Seguimiento
        try {
            $stmt = $this->db->prepare("
                SELECT created_at, estado_usado, usuario_nombre FROM wa_mensajes_log
                WHERE RIGHT(REPLACE(REPLACE(telefono, ' ', ''), '+', ''), 10) = :t ORDER BY created_at DESC LIMIT 20
            ");
            $stmt->execute([':t' => $tel]);
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $m) {
                $eventos[] = [
                    'fecha' => (string)$m['created_at'], 'titulo' => 'Mensaje de WhatsApp',
                    'detalle' => trim($texto($m['estado_usado']) . ($m['usuario_nombre'] !== '' ? ' · ' . $m['usuario_nombre'] : ''), ' ·'), 'tono' => 'gris',
                ];
            }
        } catch (\PDOException $e) {
            if ($e->getCode() !== '42S02') error_log('[Cliente] línea de tiempo (WhatsApp): ' . $e->getMessage());
        }

        usort($eventos, static fn($a, $b) => strcmp($b['fecha'], $a['fecha']));
        return array_slice($eventos, 0, max(1, $limite));
    }
}
