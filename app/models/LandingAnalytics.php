<?php

/**
 * LandingAnalytics — analítica propia de la landing.
 *
 * Por qué existe teniendo Clarity: Clarity da grabaciones y mapas de calor,
 * pero su Data Export API solo devuelve los últimos 1-3 días agregados, con
 * 10 llamadas diarias, y no expone etiquetas personalizadas. Con eso no se
 * puede responder la pregunta del negocio: cuánta gente entró y en qué punto
 * exacto se cayó la intención de compra. Eso necesita histórico propio.
 *
 * Dos tablas:
 *   landing_sesiones — una fila por visita, con el estado agregado ya
 *                      calculado (paso máximo, scroll, sección más lejana).
 *                      El panel consulta casi todo aquí: una sola tabla,
 *                      sin recorrer eventos, que es lo que mantiene barato
 *                      el dashboard en hosting compartido.
 *   landing_eventos  — el detalle, para desglosar secciones y campos.
 */
class LandingAnalytics extends Model
{
    /** Pasos del embudo. El número se guarda en landing_sesiones.paso_max. */
    public const PASOS = [
        1 => 'Entró a la landing',
        2 => 'Se quedó leyendo',
        3 => 'Tocó un botón de compra',
        4 => 'Llegó al formulario',
        5 => 'Empezó a llenarlo',
        6 => 'Envió el formulario',
        7 => 'Pedido confirmado',
    ];

    /**
     * Cómo se agrupan las visitas en «Últimas visitas» (clave => [nombre, condición SQL]).
     * Cada visita cae en un solo grupo, así que los grupos suman el total.
     */
    public const GRUPOS_VISITA = [
        'todas'    => ['Todas', ''],
        'pidieron' => ['Pidieron', 's.pedido_id IS NOT NULL OR s.paso_max >= 7'],
        'medias'   => ['Dejaron a medias', 's.pedido_id IS NULL AND s.paso_max IN (5, 6)'],
        'interes'  => ['Se interesaron', 's.pedido_id IS NULL AND s.paso_max IN (3, 4)'],
        'miraron'  => ['Solo miraron', 's.pedido_id IS NULL AND s.paso_max <= 2'],
    ];

    /** Nombre de cada sección como la ve el dueño; el rastreo guarda el interno («price box»). */
    private const NOMBRES_SECCION = [
        'top' => 'Portada', 'price box' => 'Precio', 'benefits' => 'Beneficios', 'caract' => 'Características',
        'porque' => 'Por qué elegirlo', 'para quien' => 'Para quién es', 'comparison' => 'Comparación',
        'como funciona' => 'Cómo funciona', 'regalo' => 'Regalo', 'authority' => 'Confianza',
        'faqs' => 'Preguntas frecuentes', 'wa testimonios' => 'Testimonios de WhatsApp',
        'testimonios ticker' => 'Testimonios', 'pedido' => 'Formulario', 'form pedido' => 'Formulario',
    ];

    private const NOMBRES_CAMPO = [
        'telefono' => 'Teléfono', 'direccion' => 'Dirección', 'nombre completo' => 'Nombre',
        'tipo entrega' => 'Tipo de entrega', 'nota entrega' => 'Nota para la entrega', 'cantidad total' => 'Cantidad',
    ];

    /** Recibe la etiqueta sin el número del orden y con espacios («wa testimonios»). */
    public static function nombreSeccion(string $etiqueta): string
    {
        return self::NOMBRES_SECCION[$etiqueta] ?? ucfirst($etiqueta);
    }

    public static function nombreCampo(string $etiqueta): string
    {
        return self::NOMBRES_CAMPO[$etiqueta] ?? ucfirst($etiqueta);
    }

    /** Evento del navegador → paso del embudo que acredita. */
    private const PASO_POR_EVENTO = [
        'vista'      => 1,
        'seccion'    => 1,
        'interes'    => 2,
        'cta'        => 3,
        'formulario' => 4,
        'campo'      => 5,
        'envio'      => 6,
    ];

    /** Tipos aceptados desde el navegador. Todo lo demás se descarta. */
    private const TIPOS = [
        'vista', 'interes', 'seccion', 'cta', 'formulario',
        'campo', 'envio', 'salida', 'error',
    ];

    /** Tope de eventos por sesión: un bucle en el cliente no puede llenar la tabla. */
    private const MAX_EVENTOS_SESION = 80;

    // ══════════════════════════════════════════════════════════
    //  ESCRITURA (endpoint público de tracking)
    // ══════════════════════════════════════════════════════════

    /**
     * Guarda un lote de eventos de una sesión.
     *
     * Devuelve false si el lote se descartó (bot, payload inválido). No lanza:
     * la analítica nunca debe romper la landing ni devolver un error visible.
     */
    public function registrar(array $payload, string $userAgent): bool
    {
        $sid = (string)($payload['sid'] ?? '');
        if (!preg_match('/^[a-f0-9]{32}$/', $sid)) return false;
        if ($this->esBot($userAgent)) return false;

        $eventos = $this->normalizarEventos($payload['ev'] ?? []);
        if (!$eventos) return false;

        try {
            $sesion = $this->buscarSesion($sid);
            if ($sesion === null) {
                $sesion = $this->crearSesion($sid, $payload, $userAgent);
                if ($sesion === null) return false;
            }

            if ((int)$sesion['eventos'] >= self::MAX_EVENTOS_SESION) return false;

            $this->insertarEventos((int)$sesion['id'], $eventos);
            $this->actualizarAgregados((int)$sesion['id'], $payload, $eventos);
            return true;
        } catch (\Throwable $e) {
            error_log('LandingAnalytics::registrar — ' . $e->getMessage());
            return false;
        }
    }

    /**
     * Enlaza la sesión con el pedido creado. Se llama desde el servidor al
     * guardar el pedido, no desde el navegador: el paso 7 es el único dato
     * del embudo que no depende de que el JS del cliente sobreviva.
     */
    public function marcarPedido(string $sid, int $pedidoId): void
    {
        if (!preg_match('/^[a-f0-9]{32}$/', $sid) || $pedidoId <= 0) return;

        try {
            $stmt = $this->db->prepare(
                'UPDATE landing_sesiones
                    SET pedido_id = ?, paso_max = 7, visto_en = NOW()
                  WHERE sid = ? LIMIT 1'
            );
            $stmt->execute([$pedidoId, $sid]);
        } catch (\Throwable $e) {
            error_log('LandingAnalytics::marcarPedido — ' . $e->getMessage());
        }
    }

    // ── Piezas internas de escritura ──────────────────────────

    private function buscarSesion(string $sid): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, eventos FROM landing_sesiones WHERE sid = ? LIMIT 1'
        );
        try {
            $stmt->execute([$sid]);
        } catch (\PDOException $e) {
            // Primera visita tras el deploy: las tablas aún no existen.
            if (!$this->asegurarTablas($e)) throw $e;
            return null;
        }
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    private function crearSesion(string $sid, array $payload, string $userAgent): ?array
    {
        $stmt = $this->db->prepare(
            'INSERT INTO landing_sesiones
                (sid, producto_id, slug, entorno, dispositivo, navegador, fuente,
                 campana, creado_en, visto_en)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())'
        );

        $productoId = (int)($payload['prod'] ?? 0);

        try {
            $stmt->execute([
                $sid,
                $productoId > 0 ? $productoId : null,
                $this->recortar((string)($payload['slug'] ?? ''), 120),
                (($payload['env'] ?? '') === 'local') ? 'local' : 'produccion',
                $this->dispositivo($userAgent),
                $this->recortar((string)($payload['nav'] ?? 'navegador'), 30),
                $this->recortar((string)($payload['src'] ?? 'directo'), 60),
                $this->recortar((string)($payload['camp'] ?? ''), 120) ?: null,
            ]);
        } catch (\PDOException $e) {
            // Dos pestañas del mismo visitante pueden insertar a la vez:
            // el UNIQUE(sid) resuelve el empate, el perdedor relee la fila.
            if ((string)$e->getCode() === '23000') return $this->buscarSesion($sid);
            throw $e;
        }

        return ['id' => (int)$this->db->lastInsertId(), 'eventos' => 0];
    }

    private function insertarEventos(int $sesionId, array $eventos): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO landing_eventos (sesion_id, tipo, valor, creado_en)
             VALUES (?, ?, ?, NOW())'
        );
        foreach ($eventos as $ev) {
            $stmt->execute([$sesionId, $ev['tipo'], $ev['valor']]);
        }
    }

    /**
     * Sube los máximos de la sesión. Todo va con GREATEST porque los lotes
     * pueden llegar desordenados (sendBeacon no garantiza el orden) y un
     * lote tardío no puede hacer retroceder el embudo.
     *
     * seccion_max y campo_max se comparan como texto y por eso el cliente los
     * manda con el índice delante ("07-testimonios"): así el orden alfabético
     * coincide con el orden de la página.
     */
    private function actualizarAgregados(int $sesionId, array $payload, array $eventos): void
    {
        $paso    = 1;
        $seccion = null;
        $campo   = null;

        foreach ($eventos as $ev) {
            $paso = max($paso, self::PASO_POR_EVENTO[$ev['tipo']] ?? 0);
            if ($ev['tipo'] === 'seccion' && $ev['valor'] !== null) {
                $seccion = $seccion === null ? $ev['valor'] : max($seccion, $ev['valor']);
            }
            if ($ev['tipo'] === 'campo' && $ev['valor'] !== null) {
                $campo = $campo === null ? $ev['valor'] : max($campo, $ev['valor']);
            }
        }

        $scroll   = max(0, min(100, (int)($payload['sc'] ?? 0)));
        $duracion = max(0, min(65535, (int)($payload['dur'] ?? 0)));

        /* El COALESCE de fuera no es decoración: GREATEST() devuelve NULL en
           cuanto UNO de sus argumentos es NULL. Sin él,

               campo_max = GREATEST(COALESCE(campo_max, ?), ?)

           con un lote sin eventos de campo ($campo === null) se evaluaba a
           GREATEST('09-nombre', NULL) = NULL y BORRABA el máximo ya guardado.
           Como el navegador manda un lote cada 8 segundos y otro al salir,
           casi ninguna sesión llegaba al panel con su campo_max puesto: la
           tabla "Dónde abandonan el formulario" salía vacía aunque
           landing_eventos tuviera cientos de eventos de campo, y lo poco que
           sobrevivía eran las sesiones que abandonaron en los 8 segundos
           siguientes a tocar el campo — o sea, un sesgo, no una muestra.
           Con el COALESCE de fuera, un lote sin novedad deja el valor como
           estaba en vez de tirarlo. */
        $stmt = $this->db->prepare(
            'UPDATE landing_sesiones SET
                paso_max     = GREATEST(paso_max, ?),
                scroll_max   = GREATEST(scroll_max, ?),
                duracion_seg = GREATEST(duracion_seg, ?),
                seccion_max  = COALESCE(GREATEST(COALESCE(seccion_max, ?), ?), seccion_max),
                campo_max    = COALESCE(GREATEST(COALESCE(campo_max, ?), ?), campo_max),
                eventos      = eventos + ?,
                visto_en     = NOW()
              WHERE id = ? LIMIT 1'
        );
        $stmt->execute([
            $paso, $scroll, $duracion,
            $seccion, $seccion,
            $campo, $campo,
            count($eventos),
            $sesionId,
        ]);
    }

    /**
     * Filtra y recorta lo que llega del navegador. El formato de entrada es
     * compacto ([tipo, valor]) porque el lote viaja por sendBeacon desde
     * móviles con conexión lenta.
     */
    private function normalizarEventos($crudos): array
    {
        if (!is_array($crudos)) return [];

        $out = [];
        foreach (array_slice($crudos, 0, 30) as $ev) {
            if (!is_array($ev) || !isset($ev[0])) continue;
            $tipo = (string)$ev[0];
            if (!in_array($tipo, self::TIPOS, true)) continue;

            $valor = isset($ev[1]) && $ev[1] !== '' ? $this->recortar((string)$ev[1], 64) : null;
            $out[] = ['tipo' => $tipo, 'valor' => $valor];
        }
        return $out;
    }

    private function recortar(string $v, int $max): string
    {
        return mb_substr(trim(strip_tags($v)), 0, $max);
    }

    /**
     * Los rastreadores y los previsualizadores de enlaces (Facebook abre la
     * landing cada vez que alguien comparte el link) inflarían el número de
     * visitas y hundirían la tasa de conversión sin que nada haya cambiado.
     */
    private function esBot(string $ua): bool
    {
        if ($ua === '') return true;
        return (bool)preg_match(
            '/bot|crawl|spider|slurp|headless|preview|facebookexternalhit|lighthouse|pingdom|monitor/i',
            $ua
        );
    }

    private function dispositivo(string $ua): string
    {
        if (preg_match('/iPad|Tablet|PlayBook|Silk|(Android(?!.*Mobile))/i', $ua)) return 'tablet';
        if (preg_match('/Mobile|Android|iPhone|iPod|Opera Mini|IEMobile/i', $ua)) return 'movil';
        return 'escritorio';
    }

    /**
     * Definición de las tablas. Vive aquí y no en un .sql suelto porque
     * .gitignore excluye *.sql: un archivo de migración nunca llegaría a
     * Hostinger y la analítica quedaría muda en producción.
     */
    private const DDL = [
        // Una fila por visita. El estado agregado (paso máximo, scroll,
        // sección más lejana) se guarda ya calculado para que el panel no
        // tenga que recorrer los eventos en cada consulta.
        'CREATE TABLE IF NOT EXISTS landing_sesiones (
            id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            sid           CHAR(32)        NOT NULL,
            producto_id   INT             NULL,
            slug          VARCHAR(120)    NOT NULL DEFAULT "",
            entorno       ENUM("produccion","local") NOT NULL DEFAULT "produccion",
            dispositivo   ENUM("movil","tablet","escritorio") NOT NULL DEFAULT "movil",
            navegador     VARCHAR(30)     NOT NULL DEFAULT "navegador",
            fuente        VARCHAR(60)     NOT NULL DEFAULT "directo",
            campana       VARCHAR(120)    NULL,
            paso_max      TINYINT UNSIGNED NOT NULL DEFAULT 1,
            seccion_max   VARCHAR(48)     NULL,
            campo_max     VARCHAR(32)     NULL,
            scroll_max    TINYINT UNSIGNED NOT NULL DEFAULT 0,
            duracion_seg  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            eventos       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            pedido_id     INT             NULL,
            creado_en     DATETIME        NOT NULL,
            visto_en      DATETIME        NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_landing_sesiones_sid (sid),
            KEY idx_landing_sesiones_creado (creado_en),
            KEY idx_landing_sesiones_prod (producto_id, creado_en)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',

        // El detalle del recorrido: secciones vistas, campos llenados, errores.
        'CREATE TABLE IF NOT EXISTS landing_eventos (
            id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            sesion_id  BIGINT UNSIGNED NOT NULL,
            tipo       VARCHAR(24)     NOT NULL,
            valor      VARCHAR(64)     NULL,
            creado_en  DATETIME        NOT NULL,
            PRIMARY KEY (id),
            KEY idx_landing_eventos_sesion (sesion_id),
            KEY idx_landing_eventos_tipo (tipo, creado_en)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
    ];

    /**
     * Crea las tablas al vuelo la primera vez. En Hostinger el deploy es un
     * push a main: no hay paso donde correr migraciones, y sin esto la
     * analítica quedaría muda hasta que alguien entre a phpMyAdmin.
     * Solo actúa ante el error "tabla no existe" (SQLSTATE 42S02).
     */
    private function asegurarTablas(\PDOException $e): bool
    {
        if ((string)$e->getCode() !== '42S02') return false;

        foreach (self::DDL as $sentencia) {
            $this->db->exec($sentencia);
        }
        return true;
    }

    // ══════════════════════════════════════════════════════════
    //  LECTURA (panel de estadísticas)
    // ══════════════════════════════════════════════════════════

    /**
     * Clasifica cada sesión en 'facebook' | 'tiktok' | 'otros'. Facebook y
     * TikTok se detectan por `fuente` (que landing-track.js fija desde
     * fbclid / ttclid / utm_source) y, de respaldo, por el navegador in-app.
     * Vive en un solo sitio porque lo usan tanto las tarjetas de canal como
     * el filtro global del panel.
     */
    private const CANAL_CASE = "CASE"
        . " WHEN s.fuente = 'facebook-ads' OR s.fuente LIKE 'facebook%' OR s.fuente LIKE 'instagram%'"
        . "   OR s.fuente = 'ig' OR s.fuente LIKE 'meta%'"
        . "   OR s.navegador IN ('facebook-app','instagram-app','messenger-app') THEN 'facebook'"
        . " WHEN s.fuente = 'tiktok-ads' OR s.fuente LIKE 'tiktok%'"
        . "   OR s.navegador = 'tiktok-app' THEN 'tiktok'"
        . " ELSE 'otros' END";

    /**
     * Filtro común de todas las consultas del panel.
     *
     * @return array{0:string,1:array} WHERE ya armado y sus parámetros
     */
    private function filtro(array $f): array
    {
        $where  = ['s.creado_en >= ?', 's.creado_en < ?'];
        $params = [$f['desde'], $f['hasta']];

        // Por defecto solo tráfico real: las pruebas en XAMPP local sesgan
        // todos los promedios, que es justo el problema que ya se corrigió
        // en Clarity envolviendo el snippet en es_entorno_local().
        $where[]  = 's.entorno = ?';
        $params[] = ($f['entorno'] ?? 'produccion') === 'local' ? 'local' : 'produccion';

        if (!empty($f['producto_id'])) {
            $where[]  = 's.producto_id = ?';
            $params[] = (int)$f['producto_id'];
        }

        // Filtro por canal: el mismo CASE de las tarjetas, aquí como
        // condición. Solo si viene uno de los tres válidos.
        if (in_array($f['canal'] ?? '', ['facebook', 'tiktok', 'otros'], true)) {
            $where[]  = '(' . self::CANAL_CASE . ') = ?';
            $params[] = $f['canal'];
        }

        return [implode(' AND ', $where), $params];
    }

    /** ¿Ya hay tablas de analítica? El panel lo usa para explicar el vacío. */
    public function instalado(): bool
    {
        try {
            $this->db->query('SELECT 1 FROM landing_sesiones LIMIT 1');
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Totales de cabecera: visitas, pedidos, conversión, tiempo y scroll. */
    public function resumen(array $f): array
    {
        [$where, $params] = $this->filtro($f);

        // El JOIN con pedidos no multiplica filas (cada sesión enlaza 0 o 1
        // pedido por s.pedido_id), así que COUNT(*) sigue contando sesiones.
        // Los ingresos son los ATRIBUIDOS: mismos pedidos que la tarjeta
        // "Pedidos". La nota de atribución de la vista ya explica el hueco.
        $sql = "SELECT
                    COUNT(*)                                   AS sesiones,
                    SUM(s.pedido_id IS NOT NULL)               AS pedidos,
                    SUM(s.paso_max >= 3)                       AS con_intencion,
                    SUM(s.paso_max >= 5)                       AS empezaron_form,
                    AVG(s.duracion_seg)                        AS dur_media,
                    AVG(s.scroll_max)                          AS scroll_medio,
                    COALESCE(SUM(p.precio_total), 0)           AS ingresos,
                    COALESCE(SUM(p.utilidad_total), 0)         AS utilidad
                FROM landing_sesiones s
                LEFT JOIN pedidos p ON p.id = s.pedido_id
                WHERE {$where}";

        $row = $this->consulta($sql, $params)[0] ?? [];

        $sesiones = (int)($row['sesiones'] ?? 0);
        $pedidos  = (int)($row['pedidos'] ?? 0);

        // Medianas: dos pestañas olvidadas en segundo plano inflan el
        // promedio de tiempo; la mediana no. Se saca con OFFSET sobre el
        // subconjunto ya filtrado. Sin índice en estas columnas, pero el
        // volumen de una landing lo aguanta de sobra.
        $mediana = function (string $col) use ($where, $params, $sesiones): int {
            if ($sesiones === 0 || !in_array($col, ['duracion_seg', 'scroll_max'], true)) return 0;
            $r = $this->consulta(
                "SELECT s.{$col} AS v FROM landing_sesiones s WHERE {$where}
                 ORDER BY s.{$col} LIMIT 1 OFFSET " . intdiv($sesiones, 2),
                $params
            );
            return (int)round((float)($r[0]['v'] ?? 0));
        };

        return [
            'sesiones'       => $sesiones,
            'pedidos'        => $pedidos,
            'con_intencion'  => (int)($row['con_intencion'] ?? 0),
            'empezaron_form' => (int)($row['empezaron_form'] ?? 0),
            'conversion'     => $sesiones ? round($pedidos * 100 / $sesiones, 2) : 0.0,
            'dur_media'      => (int)round((float)($row['dur_media'] ?? 0)),
            'scroll_medio'   => (int)round((float)($row['scroll_medio'] ?? 0)),
            'dur_mediana'    => $mediana('duracion_seg'),
            'scroll_mediana' => $mediana('scroll_max'),
            'ingresos'       => (float)($row['ingresos'] ?? 0),
            'utilidad'       => (float)($row['utilidad'] ?? 0),
        ];
    }

    /**
     * Pedidos REALES del periodo, contados en la tabla `pedidos`.
     *
     * Todo lo demás del panel cuenta pedidos *atribuidos*: los que llegaron
     * con track_sid y se pudieron enlazar con una sesión. Un pedido hecho sin
     * JavaScript — o con el beacon perdido, o con la sesión aún sin crear —
     * existe en `pedidos` pero el embudo no lo ve nunca.
     *
     * Sin este número al lado, el panel contradice a /AdminPedidos y no hay
     * forma de saber cuál de los dos mirar. Con él, la diferencia deja de ser
     * un misterio y pasa a ser un dato: cuánto del negocio se le escapa al
     * rastreo.
     *
     * `pedidos` no tiene columna de entorno, así que esto solo se compara en
     * la vista de producción; en local mezclaría pedidos de prueba con reales.
     *
     * Los del Club de clientes no cuentan: no pasan por la landing.
     */
    public function pedidosDelPeriodo(array $f): int
    {
        new Pedido(); // asegura la columna canal
        $sql    = 'SELECT COUNT(*) AS n FROM pedidos p
                    WHERE p.created_at >= ? AND p.created_at < ? AND p.canal IS NULL';
        $params = [$f['desde'], $f['hasta']];

        if (!empty($f['producto_id'])) {
            $sql     .= ' AND p.producto_id = ?';
            $params[] = (int)$f['producto_id'];
        }

        return (int)($this->consulta($sql, $params)[0]['n'] ?? 0);
    }

    /**
     * Ingresos y utilidad REALES del periodo, de la tabla `pedidos`.
     * Contraparte de la tarjeta "Ingresos", que muestra solo lo atribuido a
     * una sesión. `pedidos` no tiene canal ni entorno: ignora esos filtros,
     * igual que pedidosDelPeriodo().
     */
    public function ingresosDelPeriodo(array $f): array
    {
        new Pedido(); // asegura la columna canal
        $sql    = 'SELECT COALESCE(SUM(precio_total), 0)  AS ingresos,
                          COALESCE(SUM(utilidad_total), 0) AS utilidad
                     FROM pedidos p
                    WHERE p.created_at >= ? AND p.created_at < ? AND p.canal IS NULL';
        $params = [$f['desde'], $f['hasta']];

        if (!empty($f['producto_id'])) {
            $sql     .= ' AND p.producto_id = ?';
            $params[] = (int)$f['producto_id'];
        }

        $row = $this->consulta($sql, $params)[0] ?? [];
        return [
            'ingresos' => (float)($row['ingresos'] ?? 0),
            'utilidad' => (float)($row['utilidad'] ?? 0),
        ];
    }

    /**
     * El embudo: cuántas sesiones alcanzaron cada paso, con el porcentaje de
     * caída respecto al paso anterior — el número que responde "dónde se
     * pierde la intención".
     */
    public function embudo(array $f): array
    {
        [$where, $params] = $this->filtro($f);

        $sql = "SELECT s.paso_max AS paso, COUNT(*) AS n
                FROM landing_sesiones s
                WHERE {$where}
                GROUP BY s.paso_max";

        $porPaso = [];
        foreach ($this->consulta($sql, $params) as $row) {
            $porPaso[(int)$row['paso']] = (int)$row['n'];
        }

        // paso_max es el punto donde se quedó: alcanzar el paso N significa
        // sumar todos los que llegaron a N o más lejos.
        $out    = [];
        $previo = null;
        $total  = array_sum($porPaso);

        foreach (self::PASOS as $n => $nombre) {
            $alcanzaron = 0;
            foreach ($porPaso as $paso => $cant) {
                if ($paso >= $n) $alcanzaron += $cant;
            }

            $out[] = [
                'paso'        => $n,
                'nombre'      => $nombre,
                'sesiones'    => $alcanzaron,
                'pct_total'   => $total ? round($alcanzaron * 100 / $total, 1) : 0.0,
                'abandonaron' => $previo === null ? 0 : max(0, $previo - $alcanzaron),
                'pct_caida'   => ($previo === null || $previo === 0)
                    ? 0.0
                    : round(($previo - $alcanzaron) * 100 / $previo, 1),
            ];
            $previo = $alcanzaron;
        }

        return $out;
    }

    /**
     * Hasta qué sección de la página llegó cada visitante. Es el mapa de
     * scroll en tabla: la sección donde se acumulan los abandonos es la que
     * está fallando.
     */
    public function secciones(array $f): array
    {
        [$where, $params] = $this->filtro($f);

        $sql = "SELECT s.seccion_max AS seccion, COUNT(*) AS n
                FROM landing_sesiones s
                WHERE {$where} AND s.seccion_max IS NOT NULL
                GROUP BY s.seccion_max
                ORDER BY s.seccion_max ASC";

        return $this->conPorcentaje($this->consulta($sql, $params), 'seccion');
    }

    /**
     * Último campo del formulario que llegó a llenarse. Aquí se ve si la
     * gente se cae en el teléfono, en la dirección o al elegir color.
     */
    public function camposFormulario(array $f): array
    {
        [$where, $params] = $this->filtro($f);

        $sql = "SELECT s.campo_max AS campo, COUNT(*) AS n,
                       SUM(s.pedido_id IS NOT NULL) AS pedidos
                FROM landing_sesiones s
                WHERE {$where} AND s.campo_max IS NOT NULL
                GROUP BY s.campo_max
                ORDER BY s.campo_max ASC";

        return $this->conPorcentaje($this->consulta($sql, $params), 'campo');
    }

    /** Desglose por dispositivo, navegador o fuente de tráfico. */
    public function porDimension(array $f, string $columna): array
    {
        $permitidas = ['dispositivo', 'navegador', 'fuente', 'campana'];
        if (!in_array($columna, $permitidas, true)) return [];

        [$where, $params] = $this->filtro($f);

        $sql = "SELECT s.{$columna} AS etiqueta, COUNT(*) AS n,
                       SUM(s.pedido_id IS NOT NULL) AS pedidos
                FROM landing_sesiones s
                WHERE {$where} AND s.{$columna} IS NOT NULL AND s.{$columna} <> ''
                GROUP BY s.{$columna}
                ORDER BY n DESC
                LIMIT 12";

        $filas = $this->consulta($sql, $params);
        foreach ($filas as &$fila) {
            $fila['n']          = (int)$fila['n'];
            $fila['pedidos']    = (int)$fila['pedidos'];
            $fila['conversion'] = $fila['n'] ? round($fila['pedidos'] * 100 / $fila['n'], 1) : 0.0;
        }
        return $filas;
    }

    /**
     * Compras por canal pagado, para las tarjetas del panel.
     *
     * Facebook y TikTok se detectan primero por `fuente` (que landing-track.js
     * fija desde fbclid / ttclid / utm_source) y, como respaldo, por el
     * navegador in-app: un clic de Facebook sin fbclid igual llega dentro del
     * webview 'facebook-app'. Todo lo demás —directo, orgánico, navegación
     * interna— cae en "otros".
     *
     * Devuelve SIEMPRE las tres filas, en orden, aunque alguna tenga cero: la
     * vista las pinta como tarjetas fijas.
     */
    public function porCanalPublicitario(array $f): array
    {
        // El desglose siempre muestra los tres canales, aunque el panel esté
        // filtrado a uno: las tarjetas son el mapa completo y el selector.
        unset($f['canal']);
        [$where, $params] = $this->filtro($f);

        $sql = "SELECT
                    (" . self::CANAL_CASE . ")                  AS canal,
                    COUNT(*)                                    AS sesiones,
                    SUM(s.pedido_id IS NOT NULL)                AS pedidos,
                    COALESCE(SUM(p.precio_total), 0)            AS ingresos
                FROM landing_sesiones s
                LEFT JOIN pedidos p ON p.id = s.pedido_id
                WHERE {$where}
                GROUP BY canal";

        $crudo = [];
        foreach ($this->consulta($sql, $params) as $row) {
            $crudo[$row['canal']] = $row;
        }

        $meta = [
            'facebook' => ['titulo' => 'Facebook / Instagram', 'icono' => 'fab fa-facebook', 'glow' => 'glow-blue'],
            'tiktok'   => ['titulo' => 'TikTok',                'icono' => 'fab fa-tiktok',   'glow' => 'glow-purple'],
            'otros'    => ['titulo' => 'Directo / Otros',       'icono' => 'fas fa-globe',    'glow' => 'glow-green'],
        ];

        $out = [];
        foreach ($meta as $clave => $m) {
            $fila     = $crudo[$clave] ?? [];
            $sesiones = (int)($fila['sesiones'] ?? 0);
            $pedidos  = (int)($fila['pedidos'] ?? 0);
            $out[] = [
                'clave'      => $clave,
                'titulo'     => $m['titulo'],
                'icono'      => $m['icono'],
                'glow'       => $m['glow'],
                'sesiones'   => $sesiones,
                'pedidos'    => $pedidos,
                'ingresos'   => (float)($fila['ingresos'] ?? 0),
                'conversion' => $sesiones ? round($pedidos * 100 / $sesiones, 1) : 0.0,
            ];
        }

        return $out;
    }

    /** Serie diaria de visitas y pedidos, para la gráfica de evolución. */
    public function serieDiaria(array $f): array
    {
        [$where, $params] = $this->filtro($f);

        $sql = "SELECT DATE(s.creado_en) AS dia,
                       COUNT(*) AS sesiones,
                       SUM(s.pedido_id IS NOT NULL) AS pedidos
                FROM landing_sesiones s
                WHERE {$where}
                GROUP BY DATE(s.creado_en)
                ORDER BY dia ASC";

        $porDia = [];
        foreach ($this->consulta($sql, $params) as $row) {
            $porDia[$row['dia']] = [
                'sesiones' => (int)$row['sesiones'],
                'pedidos'  => (int)$row['pedidos'],
            ];
        }

        // Rellenar los días sin visitas: un hueco en la gráfica se lee como
        // "no hay dato", y aquí un cero es información.
        $out    = [];
        $cursor = new DateTime(substr($f['desde'], 0, 10));
        $fin    = new DateTime(substr($f['hasta'], 0, 10));

        while ($cursor < $fin) {
            $dia   = $cursor->format('Y-m-d');
            $out[] = [
                'dia'      => $dia,
                'sesiones' => $porDia[$dia]['sesiones'] ?? 0,
                'pedidos'  => $porDia[$dia]['pedidos']  ?? 0,
            ];
            $cursor->modify('+1 day');
        }

        return $out;
    }

    /**
     * Tráfico por hora y día de la semana, para el heatmap "cuándo entra la
     * gente" — la señal para programar la pauta. WEEKDAY() da 0=lunes …
     * 6=domingo; HOUR() ya viene en hora de Colombia porque la conexión fija
     * time_zone = '-05:00'.
     *
     * La ventana (`desde`/`hasta`) la fija quien llama: el controlador le pasa
     * varias semanas aunque el periodo del panel sea "Hoy", porque el reparto
     * por hora×día no significa nada con una sola muestra por celda.
     *
     * @return array{grid: array<int, array<int, int>>, max: int, total: int} rejilla 7×24
     */
    public function heatmapHorario(array $f): array
    {
        [$where, $params] = $this->filtro($f);

        $sql = "SELECT WEEKDAY(s.creado_en) AS dia, HOUR(s.creado_en) AS hora, COUNT(*) AS n
                FROM landing_sesiones s
                WHERE {$where}
                GROUP BY dia, hora";

        $grid  = array_fill(0, 7, array_fill(0, 24, 0));
        $max   = 0;
        $total = 0;
        foreach ($this->consulta($sql, $params) as $row) {
            $d = (int)$row['dia'];
            $h = (int)$row['hora'];
            if ($d < 0 || $d > 6 || $h < 0 || $h > 23) continue;
            $grid[$d][$h] = (int)$row['n'];
            $max    = max($max, (int)$row['n']);
            $total += (int)$row['n'];
        }

        return ['grid' => $grid, 'max' => $max, 'total' => $total];
    }

    /** Errores de JavaScript capturados en la landing, agrupados. */
    public function errores(array $f): array
    {
        [$where, $params] = $this->filtro($f);

        $sql = "SELECT e.valor AS mensaje, COUNT(DISTINCT e.sesion_id) AS n
                FROM landing_eventos e
                JOIN landing_sesiones s ON s.id = e.sesion_id
                WHERE {$where} AND e.tipo = 'error' AND e.valor IS NOT NULL
                GROUP BY e.valor
                ORDER BY n DESC
                LIMIT 10";

        $filas = $this->consulta($sql, $params);
        foreach ($filas as &$fila) $fila['n'] = (int)$fila['n'];
        return $filas;
    }

    /** Cuántas visitas hay de cada grupo de «Últimas visitas». */
    public function contarPorGrupo(array $f): array
    {
        [$where, $params] = $this->filtro($f);

        $sumas = [];
        foreach (self::GRUPOS_VISITA as $clave => [, $condicion]) {
            $sumas[] = ($condicion === '' ? 'COUNT(*)' : "SUM({$condicion})") . " AS {$clave}";
        }
        $fila = $this->consulta(
            'SELECT ' . implode(', ', $sumas) . " FROM landing_sesiones s WHERE {$where}",
            $params
        )[0] ?? [];

        $conteo = [];
        foreach (array_keys(self::GRUPOS_VISITA) as $clave) $conteo[$clave] = (int)($fila[$clave] ?? 0);
        return $conteo;
    }

    /** Últimas visitas (de un grupo, por páginas), para inspeccionar recorridos sueltos. */
    public function ultimasSesiones(array $f, int $limite = 40, string $grupo = 'todas', int $salto = 0): array
    {
        [$where, $params] = $this->filtro($f);
        $condicion = self::GRUPOS_VISITA[$grupo][1] ?? '';
        if ($condicion !== '') $where .= " AND ({$condicion})";

        $sql = "SELECT s.sid, s.creado_en, s.duracion_seg, s.scroll_max, s.paso_max,
                       s.seccion_max, s.campo_max, s.dispositivo, s.navegador,
                       s.fuente, s.pedido_id
                FROM landing_sesiones s
                WHERE {$where}
                ORDER BY s.creado_en DESC, s.id DESC
                LIMIT " . max(1, min(200, $limite)) . ' OFFSET ' . max(0, $salto);

        return $this->consulta($sql, $params);
    }

    /**
     * Borra el detalle de eventos con más de 90 días. Las sesiones (que es
     * de donde sale todo el panel) se quedan: pesan poco y son el histórico.
     * Sin esto landing_eventos crece sin techo en un hosting compartido.
     */
    public function purgarEventosViejos(): void
    {
        try {
            $this->db->exec(
                'DELETE FROM landing_eventos
                  WHERE creado_en < DATE_SUB(NOW(), INTERVAL 90 DAY)
                  LIMIT 5000'
            );
        } catch (\Throwable $e) {
            // Nada que hacer: la limpieza se reintenta en la próxima visita.
        }
    }

    /**
     * Borra las visitas marcadas como local (las pruebas desde XAMPP).
     * Antes solo se podían quitar entrando a phpMyAdmin. Nunca toca el
     * tráfico real: el WHERE por entorno es la única salvaguarda que hay,
     * así que no se parametriza ni se expone a la petición.
     */
    public function purgarPruebas(): int
    {
        try {
            $this->db->exec(
                'DELETE e FROM landing_eventos e
                   JOIN landing_sesiones s ON s.id = e.sesion_id
                  WHERE s.entorno = "local"'
            );
            return (int)$this->db->exec('DELETE FROM landing_sesiones WHERE entorno = "local"');
        } catch (\Throwable $e) {
            error_log('LandingAnalytics::purgarPruebas — ' . $e->getMessage());
            return 0;
        }
    }

    /** Todas las sesiones del periodo, para el CSV. */
    public function sesionesParaExport(array $f, int $limite = 5000): array
    {
        [$where, $params] = $this->filtro($f);

        return $this->consulta(
            "SELECT s.creado_en, s.slug, s.paso_max, s.seccion_max, s.campo_max,
                    s.scroll_max, s.duracion_seg, s.dispositivo, s.navegador,
                    s.fuente, s.campana, s.pedido_id
               FROM landing_sesiones s
              WHERE {$where}
              ORDER BY s.creado_en DESC
              LIMIT " . max(1, min(20000, $limite)),
            $params
        );
    }

    // ── Utilidades de lectura ─────────────────────────────────

    private function consulta(string $sql, array $params): array
    {
        try {
            $stmt = $this->db->prepare($sql);
            $stmt->execute($params);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        } catch (\Throwable $e) {
            error_log('LandingAnalytics — consulta fallida: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * Añade el porcentaje sobre el total y limpia el prefijo numérico que el
     * cliente usa para ordenar ("07-testimonios" → "testimonios").
     */
    private function conPorcentaje(array $filas, string $clave): array
    {
        $total = 0;
        foreach ($filas as $fila) $total += (int)$fila['n'];

        foreach ($filas as &$fila) {
            $fila['n']         = (int)$fila['n'];
            $fila['pct']       = $total ? round($fila['n'] * 100 / $total, 1) : 0.0;
            $fila['etiqueta']  = preg_replace('/^\d+-/', '', (string)$fila[$clave]);
            $fila['etiqueta']  = str_replace(['-', '_'], ' ', $fila['etiqueta']);
        }

        return $filas;
    }
}
