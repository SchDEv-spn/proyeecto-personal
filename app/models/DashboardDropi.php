<?php

/**
 * Ventas REALES para el dashboard, tomadas de las órdenes de Dropi que se importan en
 * Seguimiento (tabla dropi_ordenes). El dashboard de la landing solo ve los pedidos que
 * entran por la landing; aquí entra todo lo que se escribió en Dropi, venga de donde venga
 * (la landing, WhatsApp, las vendedoras).
 *
 * Reglas que conviene no romper:
 *  - Una orden de Dropi se cuenta en el período de su FECHA DE PEDIDO ("de lo que se vendió
 *    en estas fechas, qué se entregó y qué se devolvió"); las recientes siguen en camino.
 *  - Canal: todo pedido que entra por la landing es "landing", esté o no ya en Dropi; lo demás que
 *    hay en Dropi (WhatsApp, venta directa) es "whatsapp". Un pedido de la landing se reconoce en
 *    Dropi por el ID que dejó la API (pedidos.dropi_order_id) o, si no, por el mismo teléfono (últimos
 *    8 dígitos) y fechas cercanas. Cada pedido de la landing reclama A LO SUMO UNA orden de Dropi: si el
 *    mismo cliente vuelve a comprar por WhatsApp, esa segunda orden no se le atribuye a la landing.
 *    Los pedidos del Club de clientes (pedidos.canal = 'club') siguen la misma regla y son su propio canal, "club".
 *  - Un pedido de la landing que todavía no está en Dropi cuenta con su propio estado (nuevo, contactado,
 *    confirmado, cancelado…): los nuevos y contactados son "por confirmar". Cuando ya está en Dropi manda
 *    el estado de Dropi, pero la fecha sigue siendo la del pedido de la landing.
 *  - Las canceladas cuentan como órdenes (se muestran, y salen aparte como "canceladas"), pero no como
 *    venta ni como dinero por cobrar.
 *  - La ganancia es la que calcula Dropi y solo existe en las órdenes entregadas. La ganancia
 *    neta le resta el flete de regreso de las devoluciones, que le cobran al dueño.
 *  - "Ganancia de lo vendido" (la tarjeta grande de Inicio, decisión del dueño 2026-12-14): sube con
 *    cada pedido del período. Suma la ganancia real de las entregadas y, de las que siguen en camino o
 *    por confirmar, la que dejarían si se entregan (gananciaEstimada); resta los fletes de regreso.
 *    "Hoy" ya no sale en $0 solo porque un pedido de hoy no se entrega hoy.
 *  - El embudo de WhatsApp empieza en la orden de Dropi: los chats que no llegaron a ser
 *    orden no se ven (no hay forma de saberlo desde Dropi).
 *  - Si falla la lectura (tabla ausente, etc.) el dashboard sigue sin esta sección.
 */
class DashboardDropi extends Model
{
    public const RANGOS = ['hoy', 'ayer', 'semana', 'mes', 'mes_pasado', 'trimestre', 'siempre', 'personalizado'];
    public const CANALES = ['todos', 'landing', 'club', 'whatsapp'];

    /** La orden de Dropi se escribe después del pedido de la landing: hasta 14 días. */
    private const VENTANA_ADELANTE = 14 * 86400;
    /** …y se deja 1 día hacia atrás por la diferencia de horas entre servidor y archivo. */
    private const VENTANA_ATRAS = 86400;

    private const MAX_PRODUCTOS = 8;
    /** Hasta cuántos días se grafica por día; más allá, por semana (y por mes después de ~2 años). */
    private const MAX_DIAS_POR_DIA = 92;
    private const MAX_DIAS_POR_SEMANA = 750;

    /** Días que muestra la tarjeta «Ganancia esperada hoy» (hoy y los anteriores). */
    private const DIAS_GANANCIA = 7;
    private const DIAS_SEMANA = ['dom', 'lun', 'mar', 'mié', 'jue', 'vie', 'sáb'];

    private const ABREVIATURAS_MES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    private const ESTADOS = ['nuevo', 'contactado', 'confirmado', 'enviado', 'en_oficina', 'entregado', 'devolucion', 'otro', 'cancelado'];
    /** Lo que se ve de un pedido de la landing que todavía no está en Dropi. */
    private const ESTADOS_PEDIDO = ['nuevo', 'contactado', 'confirmado', 'enviado', 'en_oficina', 'entregado', 'cancelado'];

    /* ─────────────────────────────  Período  ───────────────────────────── */

    /**
     * Ventana de fechas de un rango del dashboard y la ventana anterior con la que se compara.
     * Si el período sigue en curso (el mes a medias), la anterior tiene la misma duración que lo
     * transcurrido, para no comparar un mes a medias con uno completo.
     *
     * @return array{rango: string, etiqueta: string, desde: ?string, hasta: ?string, inicio: DateTime, fin: DateTime,
     *               prev_inicio: ?DateTime, prev_fin: ?DateTime, ahora: DateTime}
     */
    public static function periodo(string $rango, ?string $desde = null, ?string $hasta = null, ?DateTime $ahora = null): array
    {
        $tz    = new DateTimeZone('America/Bogota');
        $ahora = $ahora ? (clone $ahora) : new DateTime('now', $tz);
        $hoy   = (clone $ahora)->setTime(0, 0, 0);
        if (!in_array($rango, self::RANGOS, true)) $rango = 'mes';

        $fecha = static function (?string $s) use ($tz): ?DateTime {
            if ($s === null || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $s, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) return null;
            return new DateTime($s . ' 00:00:00', $tz);
        };
        $d = $rango === 'personalizado' ? $fecha($desde) : null;
        $h = $rango === 'personalizado' ? $fecha($hasta) : null;
        if ($rango === 'personalizado' && (!$d || !$h || $d > $h)) $rango = 'mes';

        $prevCompleto = null; // la ventana anterior cuando el período ya terminó y es calendario (mes, trimestre)
        switch ($rango) {
            case 'hoy':
                $inicio = $hoy; $fin = (clone $hoy)->modify('+1 day'); $etiqueta = 'Hoy'; break;
            case 'ayer':
                $fin = $hoy; $inicio = (clone $hoy)->modify('-1 day'); $etiqueta = 'Ayer'; break;
            case 'semana':
                $inicio = (clone $hoy)->modify('monday this week'); $fin = (clone $inicio)->modify('+1 week'); $etiqueta = 'Esta semana'; break;
            case 'mes_pasado':
                $fin = (clone $hoy)->modify('first day of this month'); $inicio = (clone $fin)->modify('first day of last month'); $etiqueta = 'Mes pasado';
                $prevCompleto = [(clone $inicio)->modify('first day of last month'), $inicio]; break;
            case 'trimestre':
                $mes = (int)$hoy->format('n');
                $inicio = (clone $hoy)->setDate((int)$hoy->format('Y'), $mes - (($mes - 1) % 3), 1);
                $fin = (clone $inicio)->modify('+3 months'); $etiqueta = 'Este trimestre';
                $prevCompleto = [(clone $inicio)->modify('-3 months'), $inicio]; break;
            case 'siempre':
                $inicio = new DateTime('2000-01-01 00:00:00', $tz); $fin = (clone $hoy)->modify('+1 day'); $etiqueta = 'Desde siempre'; break;
            case 'personalizado':
                $inicio = $d; $fin = (clone $h)->modify('+1 day');
                $etiqueta = $d->format('d/m/Y') . ' → ' . $h->format('d/m/Y'); break;
            case 'mes':
            default:
                $rango = 'mes';
                $inicio = (clone $hoy)->modify('first day of this month'); $fin = (clone $inicio)->modify('first day of next month'); $etiqueta = 'Este mes';
                $prevCompleto = [(clone $inicio)->modify('first day of last month'), $inicio]; break;
        }

        $prevInicio = $prevFin = null;
        if ($rango !== 'siempre') {
            if ($fin <= $ahora) {
                // El período ya terminó: se compara con el anterior completo.
                [$prevInicio, $prevFin] = $prevCompleto ?? [
                    (clone $inicio)->modify('-' . max(1, (int)round(($fin->getTimestamp() - $inicio->getTimestamp()) / 86400)) . ' days'), $inicio,
                ];
            } else {
                // En curso: lo mismo que lleva transcurrido (como mínimo un día), justo antes del inicio.
                $transcurrido = max(86400, $ahora->getTimestamp() - $inicio->getTimestamp());
                $prevFin = $inicio;
                $prevInicio = (clone $inicio)->modify('-' . (int)ceil($transcurrido) . ' seconds');
            }
        }

        return [
            'rango' => $rango, 'etiqueta' => $etiqueta,
            'desde' => $rango === 'personalizado' ? $d->format('Y-m-d') : null,
            'hasta' => $rango === 'personalizado' ? $h->format('Y-m-d') : null,
            'inicio' => $inicio, 'fin' => $fin, 'prev_inicio' => $prevInicio, 'prev_fin' => $prevFin, 'ahora' => $ahora,
        ];
    }

    /* ─────────────────────────────  Resumen  ───────────────────────────── */

    /**
     * Resumen del período. $canal ('todos', 'landing', 'club' o 'whatsapp') recorta tarjetas, tablas de
     * transportadora/producto, estados y gráficos; el desglose por canal y los embudos siempre
     * traen todos los canales, para compararlos.
     *
     * @return array|null  ['hay_datos' => false] si no hay ni órdenes de Dropi ni pedidos de la landing.
     */
    public function resumen(array $periodo, string $canal = 'todos'): ?array
    {
        if (!in_array($canal, self::CANALES, true)) $canal = 'todos';

        $dropi = $this->contarDropi();
        if ($dropi['n'] === 0 && $this->contarPedidos() === 0) return ['hay_datos' => false];

        $inicio = $periodo['inicio'];
        $fin    = $periodo['fin'];
        $hayPrev = $periodo['prev_inicio'] !== null && $periodo['prev_fin'] !== null && $periodo['prev_inicio'] < $periodo['prev_fin'];

        $entradas   = $this->entradas($inicio, $fin);
        $anteriores = $hayPrev ? $this->entradas($periodo['prev_inicio'], $periodo['prev_fin']) : [];

        $filtrar = static fn(array $es): array => $canal === 'todos' ? $es
            : array_values(array_filter($es, fn($o) => $o['canal'] === $canal));

        $res   = self::agregar($filtrar($entradas), []);   // lo que se ve según el canal elegido
        $ambos = self::agregar($entradas, []);             // comparación entre canales
        $res['canal']   = $ambos['canal'];
        $res['embudos'] = $ambos['canal'];
        $res['anterior'] = $hayPrev ? self::agregar($filtrar($anteriores), [])['total'] : null;

        // "Desde siempre" arranca en la primera orden, no en el año 2000.
        $inicioSerie = $inicio;
        if ((int)$inicio->format('Y') < 2001) {
            $primera = null;
            foreach ($entradas as $o) if ($primera === null || $o['fecha_pedido'] < $primera) $primera = $o['fecha_pedido'];
            $inicioSerie = $primera !== null ? new DateTime(substr((string)$primera, 0, 10) . ' 00:00:00', $inicio->getTimezone()) : (clone $fin)->modify('-1 day');
        }
        $res['serie'] = self::serie($entradas, [], $inicioSerie, min($fin, (clone $periodo['ahora'])->modify('+1 second')));

        // Tarjeta grande: ganancia esperada del período elegido (Hoy, Ayer, Mes…), sin restar devoluciones, con sus barras.
        $res['ganancia_esperada'] = $this->gananciaEsperada($periodo, $filtrar, $entradas, $anteriores, $hayPrev, $inicioSerie);

        $res['hay_datos'] = true;
        $res['hay_dropi'] = $dropi['n'] > 0;
        $res['canal_sel'] = $canal;
        $res['periodo'] = ['rango' => $periodo['rango'], 'etiqueta' => $periodo['etiqueta'], 'desde' => $periodo['desde'], 'hasta' => $periodo['hasta']];
        $res['total_ordenes_importadas'] = $dropi['n'];
        $res['ultima_actualizacion'] = $dropi['ultima'];
        return $res;
    }

    /**
     * Canal de un grupo de órdenes ya leídas (por ejemplo las de un teléfono): busca los pedidos de la
     * landing que pueden corresponderles y aplica la misma regla del dashboard.
     *
     * @param array<int, array<string, mixed>> $ordenes filas con id, dropi_id, telefono, fecha_pedido
     * @return array<int, 'landing'|'club'|'whatsapp'>
     */
    public function canalesDe(array $ordenes): array
    {
        if (!$ordenes) return [];
        usort($ordenes, fn($a, $b) => [$a['fecha_pedido'], (int)$a['id']] <=> [$b['fecha_pedido'], (int)$b['id']]);
        try {
            $min = new DateTime((string)$ordenes[0]['fecha_pedido']);
            $max = new DateTime((string)$ordenes[count($ordenes) - 1]['fecha_pedido']);
        } catch (Exception $e) {
            return array_fill_keys(array_map('intval', array_column($ordenes, 'id')), 'whatsapp');
        }
        return self::clasificarCanales($ordenes, $this->pedidosLanding(
            (clone $min)->modify('-' . (self::VENTANA_ADELANTE / 86400) . ' days'),
            (clone $max)->modify('+2 days')
        ));
    }

    /**
     * Los pedidos del club hechos en [desde, hasta), con el estado y el dinero que ya dice Dropi (los mismos números del
     * dashboard), por id de pedido.
     *
     * @return array<int, array<string, mixed>>
     */
    public function delClub(DateTime $desde, DateTime $hasta): array
    {
        $out = [];
        foreach ($this->entradas($desde, $hasta) as $o) {
            if ($o['canal'] === 'club') $out[(int)substr($o['id'], 1)] = $o + ['esperado' => self::esperadoDe($o)];
        }
        return $out;
    }

    /* ─────────────────────────────  Lectura  ───────────────────────────── */

    /** @return array{n: int, ultima: ?string}  cuántas órdenes de Dropi hay (0 si la tabla todavía no existe) */
    private function contarDropi(): array
    {
        try {
            $r = $this->db->query('SELECT COUNT(*) AS n, MAX(visto_at) AS ultima FROM dropi_ordenes')->fetch(PDO::FETCH_ASSOC);
            return ['n' => (int)$r['n'], 'ultima' => $r['ultima'] ?: null];
        } catch (PDOException $e) {
            if ($e->getCode() === '42S02') return ['n' => 0, 'ultima' => null]; // la tabla se crea en la primera importación
            throw $e;
        }
    }

    private function contarPedidos(): int
    {
        try {
            return (int)$this->db->query('SELECT COUNT(*) FROM pedidos')->fetchColumn();
        } catch (PDOException $e) {
            error_log('[DashboardDropi] pedidos de la landing: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Las órdenes del período (de Dropi y de la landing) ya unificadas: ver construirEntradas. Se leen
     * con margen —30 días antes y hasta 15 después— para que el cruce entre pedidos y órdenes sea el
     * mismo sin importar dónde caiga el borde del período.
     *
     * @return array<int, array<string, mixed>>
     */
    private function entradas(DateTime $desde, DateTime $hasta): array
    {
        $viejas = (new Pedido())->todasLasOrdenesViejas(); // (y asegura las columnas canal y dropi_estado)
        $antes = (clone $desde)->modify('-30 days');
        $ordenes = $this->ordenes($antes, (clone $hasta)->modify('+' . (self::VENTANA_ADELANTE / 86400 + 1) . ' days'));
        // La orden que se canceló para volver a hacerla no es otra venta: cuenta solo la nueva.
        $ordenes = array_values(array_filter($ordenes, fn($o) => !isset($viejas[(string)$o['dropi_id']])));
        return self::construirEntradas(
            $this->pedidosDelPeriodo($desde, $hasta),
            $ordenes,
            $this->pedidosLanding($antes, (clone $hasta)->modify('+1 day')),
            $desde,
            $hasta
        );
    }

    /** @return array<int, array<string, mixed>> */
    private function ordenes(DateTime $inicio, DateTime $fin): array
    {
        try {
            $stmt = $this->db->prepare('
                SELECT o.id, o.dropi_id, o.telefono, o.fecha_pedido, o.estado, o.transportadora, o.producto, o.valor, o.ganancia, o.flete_devolucion,
                       o.costo_proveedor, o.flete, o.comision,
                       IF(t.faltan = 0, t.prov_tienda, NULL) AS prov_tienda, IF(t.faltan = 0, t.envio_tienda, NULL) AS envio_tienda
                FROM dropi_ordenes o
                LEFT JOIN (
                    -- Costo según tus productos (los emparejados en Seguimiento), para cuando Dropi no trae el del proveedor.
                    SELECT l.orden_id, SUM(p.precio_proveedor * GREATEST(1, l.cantidad)) AS prov_tienda, MAX(p.costo_envio) AS envio_tienda,
                           SUM(p.id IS NULL OR p.precio_proveedor IS NULL OR p.precio_proveedor <= 0) AS faltan
                    FROM dropi_orden_lineas l
                    LEFT JOIN productos p ON p.id = l.producto_id
                    GROUP BY l.orden_id
                ) t ON t.orden_id = o.id
                WHERE o.fecha_pedido >= :inicio AND o.fecha_pedido < :fin
                ORDER BY o.fecha_pedido, o.id
            ');
            $stmt->execute([':inicio' => $inicio->format('Y-m-d H:i:s'), ':fin' => $fin->format('Y-m-d H:i:s')]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            if ($e->getCode() === '42S02') return [];
            throw $e;
        }
    }

    /** Todos los pedidos que entraron por la landing o el club en el período, en cualquier estado (también los cancelados). */
    private function pedidosDelPeriodo(DateTime $desde, DateTime $hasta): array
    {
        try {
            $stmt = $this->db->prepare('
                SELECT p.id, p.telefono, p.created_at, p.estado, p.precio_total, p.utilidad_total, p.canal, pr.nombre AS producto
                FROM pedidos p
                LEFT JOIN productos pr ON pr.id = p.producto_id
                WHERE p.created_at >= :desde AND p.created_at < :hasta
                ORDER BY p.created_at, p.id
            ');
            $stmt->execute([':desde' => $desde->format('Y-m-d H:i:s'), ':hasta' => $hasta->format('Y-m-d H:i:s')]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('[DashboardDropi] pedidos del período: ' . $e->getMessage());
            return [];
        }
    }
    /**
     * Pedidos de la landing que pueden corresponder a una orden de Dropi. Los cancelados a mano no (nunca se
     * escribieron en Dropi); los que canceló o devolvió Dropi sí (ver DropiPedidosSync).
     */
    private function pedidosLanding(DateTime $desde, DateTime $hasta): array
    {
        try {
            new Pedido(); // asegura la columna dropi_estado
            $stmt = $this->db->prepare("
                SELECT id, telefono, created_at, dropi_order_id, canal
                FROM pedidos
                WHERE created_at >= :desde AND created_at < :hasta
                  AND (estado <> 'cancelado' OR dropi_estado IN ('cancelado', 'devolucion'))
                ORDER BY created_at, id
            ");
            $stmt->execute([':desde' => $desde->format('Y-m-d H:i:s'), ':hasta' => $hasta->format('Y-m-d H:i:s')]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            error_log('[DashboardDropi] pedidos de la landing: ' . $e->getMessage());
            return []; // sin poder cruzar, todo se cuenta como WhatsApp/directo en vez de romper el dashboard
        }
    }

    /* ─────────────────────────────  Cálculo (puro)  ───────────────────────────── */

    /**
     * Qué pedido de la landing corresponde a cada orden de Dropi. Las órdenes deben venir de la más
     * antigua a la más nueva: cada una reclama el primer pedido libre que le corresponde, y un pedido
     * lo reclama una sola orden.
     *
     * @param array<int, array<string, mixed>> $ordenes filas con id, dropi_id, telefono, fecha_pedido
     * @param array<int, array<string, mixed>> $pedidos  filas con id, telefono, created_at, dropi_order_id
     * @return array<int, int>  id de pedido por id de orden (solo las órdenes que vienen de la landing)
     */
    public static function emparejar(array $ordenes, array $pedidos): array
    {
        $pares = [];
        $porDropiId = [];
        $porTelefono = [];
        foreach ($pedidos as $i => $p) {
            $ts = strtotime((string)$p['created_at']);
            if ($ts === false) continue;
            $did = (string)($p['dropi_order_id'] ?? '');
            if ($did !== '' && $did !== '0') $porDropiId[$did] = $i;
            $porTelefono[DropiOrden::sufijo((string)$p['telefono'])][] = ['i' => $i, 'ts' => $ts];
        }

        $usados = [];
        // 1) Vínculo exacto: la API dejó el ID de Dropi en el pedido.
        foreach ($ordenes as $o) {
            $did = (string)($o['dropi_id'] ?? '');
            if ($did !== '' && isset($porDropiId[$did]) && !isset($usados[$porDropiId[$did]])) {
                $usados[$porDropiId[$did]] = true;
                $pares[(int)$o['id']] = (int)$pedidos[$porDropiId[$did]]['id'];
            }
        }

        // 2) Mismo teléfono y fechas cercanas, de la orden más antigua a la más nueva; cada pedido se usa una sola vez.
        foreach ($ordenes as $o) {
            $id = (int)$o['id'];
            if (isset($pares[$id])) continue;
            $t = strtotime((string)$o['fecha_pedido']);
            if ($t === false) continue;
            foreach ($porTelefono[DropiOrden::sufijo((string)$o['telefono'])] ?? [] as $c) {
                if (isset($usados[$c['i']])) continue;
                if ($t >= $c['ts'] - self::VENTANA_ATRAS && $t <= $c['ts'] + self::VENTANA_ADELANTE) {
                    $usados[$c['i']] = true;
                    $pares[$id] = (int)$pedidos[$c['i']]['id'];
                    break;
                }
            }
        }
        return $pares;
    }

    /**
     * Qué órdenes de Dropi vienen de la landing y cuáles no.
     *
     * @return array<int, 'landing'|'club'|'whatsapp'>  canal por id de orden
     */
    public static function clasificarCanales(array $ordenes, array $pedidos): array
    {
        $pares = self::emparejar($ordenes, $pedidos);
        $delPedido = [];
        foreach ($pedidos as $p) $delPedido[(int)$p['id']] = self::canalDePedido($p);
        $canales = [];
        foreach ($ordenes as $o) $canales[(int)$o['id']] = $delPedido[$pares[(int)$o['id']] ?? 0] ?? 'whatsapp';
        return $canales;
    }

    private static function canalDePedido(array $p): string
    {
        return ($p['canal'] ?? null) === 'club' ? 'club' : 'landing';
    }

    /** Canal de una orden: el suyo o el del mapa id → canal; lo que no se reconoce es WhatsApp / directo. */
    private static function canalDe(array $o, array $canales): string
    {
        $c = $o['canal'] ?? ($canales[(int)$o['id']] ?? 'whatsapp');
        return in_array($c, ['landing', 'club'], true) ? $c : 'whatsapp';
    }

    /** Estado con el que se cuenta un pedido de la landing que todavía no está en Dropi. */
    private static function estadoDePedido(string $estado): string
    {
        return in_array($estado, self::ESTADOS_PEDIDO, true) ? $estado : 'nuevo';
    }

    /**
     * Las órdenes del período, de todos los canales, listas para sumar:
     *  - cada pedido de la landing o del club del período (cualquier estado): si ya está en Dropi manda el estado, el
     *    dinero y la transportadora de Dropi; si no, cuenta con su propio estado y su precio. La fecha es la
     *    del pedido, esté donde esté la orden de Dropi;
     *  - cada orden de Dropi del período que NO corresponde a un pedido de la landing: es de WhatsApp.
     *
     * @param array $pedidosPeriodo     pedidos de la landing creados en [desde, hasta), en cualquier estado
     * @param array $ordenes            órdenes de Dropi con margen alrededor del período
     * @param array $pedidosQueReclaman pedidos (sin los cancelados) con margen, para el cruce
     * @return array<int, array<string, mixed>>  id, canal, estado, fecha_pedido, valor, ganancia, flete_devolucion, transportadora, producto, en_dropi
     */
    public static function construirEntradas(array $pedidosPeriodo, array $ordenes, array $pedidosQueReclaman, DateTime $desde, DateTime $hasta): array
    {
        usort($ordenes, fn($a, $b) => [$a['fecha_pedido'], (int)$a['id']] <=> [$b['fecha_pedido'], (int)$b['id']]);
        $pares = self::emparejar($ordenes, $pedidosQueReclaman);
        $ordenDe = array_flip($pares); // pedido → orden
        $porId = [];
        foreach ($ordenes as $o) $porId[(int)$o['id']] = $o;

        $entrada = static fn(string $id, string $canal, string $estado, $fecha, array $o, string $producto, bool $enDropi): array => [
            'id' => $id, 'canal' => $canal, 'estado' => $estado, 'fecha_pedido' => (string)$fecha,
            'valor' => (float)($o['valor'] ?? 0), 'ganancia' => $o['ganancia'] ?? null, 'flete_devolucion' => (float)($o['flete_devolucion'] ?? 0),
            'ganancia_estimada' => self::gananciaEstimada($o),
            'transportadora' => (string)($o['transportadora'] ?? ''), 'producto' => $producto, 'en_dropi' => $enDropi,
        ];

        $entradas = [];
        foreach ($pedidosPeriodo as $p) {
            $canal = self::canalDePedido($p);
            $oid = $ordenDe[(int)$p['id']] ?? null;
            $o = $oid !== null ? ($porId[$oid] ?? null) : null;
            if ($o !== null) {
                $producto = trim((string)$o['producto']) !== '' ? trim((string)$o['producto']) : trim((string)($p['producto'] ?? ''));
                $e = $entrada('p' . $p['id'], $canal, (string)$o['estado'], $p['created_at'], $o, $producto, true);
                // Del club siempre se sabe el costo: se guardó con el pedido, aunque la orden de Dropi no esté emparejada.
                if ($canal === 'club') $e['ganancia_estimada'] ??= isset($p['utilidad_total']) ? (float)$p['utilidad_total'] : null;
                $entradas[] = $e;
            } else {
                $entradas[] = $entrada('p' . $p['id'], $canal, self::estadoDePedido((string)$p['estado']), $p['created_at'],
                    ['valor' => $p['precio_total'] ?? 0, 'utilidad_landing' => $p['utilidad_total'] ?? null], trim((string)($p['producto'] ?? '')), false);
            }
        }

        $d = $desde->format('Y-m-d H:i:s');
        $h = $hasta->format('Y-m-d H:i:s');
        foreach ($ordenes as $o) {
            if (isset($pares[(int)$o['id']])) continue; // ya cuenta con su pedido de la landing
            $f = (string)$o['fecha_pedido'];
            if ($f < $d || $f >= $h) continue;
            $entradas[] = $entrada('o' . $o['id'], 'whatsapp', (string)$o['estado'], $f, $o, trim((string)$o['producto']), true);
        }
        return $entradas;
    }
    /**
     * Totales y desgloses de una lista de órdenes. Con $canales en null no se hace el desglose por canal; con [] se hace
     * por el campo "canal" de cada orden (como las que arma construirEntradas) y con un mapa id → canal, por ese mapa.
     *
     * @return array{total: array, canal: array, transportadora: array, producto: array}
     */
    public static function agregar(array $ordenes, ?array $canales): array
    {
        $total = self::vacio();
        $porCanal = ['landing' => self::vacio(), 'club' => self::vacio(), 'whatsapp' => self::vacio()];
        $porTransp = [];
        $porProducto = [];

        foreach ($ordenes as $o) {
            self::sumar($total, $o);
            if ($canales !== null) self::sumar($porCanal[self::canalDe($o, $canales)], $o);

            $t = self::nombreTransportadora((string)($o['transportadora'] ?? ''));
            $porTransp[$t] ??= self::vacio();
            self::sumar($porTransp[$t], $o);

            $p = trim((string)($o['producto'] ?? '')) !== '' ? trim((string)$o['producto']) : 'Sin producto';
            $porProducto[$p] ??= self::vacio();
            self::sumar($porProducto[$p], $o);
        }

        $lista = static function (array $grupos): array {
            $out = [];
            foreach ($grupos as $nombre => $b) {
                if ($b['ordenes'] === 0) continue;
                $out[] = ['nombre' => (string)$nombre] + self::derivados($b);
            }
            usort($out, fn($a, $b) => [$b['ordenes'], $b['ganancia_neta']] <=> [$a['ordenes'], $a['ganancia_neta']]);
            return $out;
        };

        $productos = $lista($porProducto);
        return [
            'total'          => self::derivados($total),
            'canal'          => $canales !== null ? array_map([self::class, 'derivados'], $porCanal) : [],
            'transportadora' => $lista($porTransp),
            'producto'       => array_slice($productos, 0, self::MAX_PRODUCTOS),
            'productos_extra' => max(0, count($productos) - self::MAX_PRODUCTOS),
        ];
    }

    /**
     * Órdenes (con las canceladas) y ventas ($, sin ellas) por franja de tiempo y por canal. La franja se adapta al
     * largo del período: por hora si es de un día, por día hasta ~3 meses, por semana hasta ~2 años y
     * por mes después. No grafica el futuro: termina en $hasta.
     *
     * @return array{paso: string, etiquetas: string[], claves: string[],
     *               landing: array{ordenes: int[], ventas: float[]}, club: array{ordenes: int[], ventas: float[]}, whatsapp: array{ordenes: int[], ventas: float[]}}
     */
    public static function serie(array $ordenes, array $canales, DateTime $inicio, DateTime $hasta): array
    {
        $dias = max(1, (int)ceil(($hasta->getTimestamp() - $inicio->getTimestamp()) / 86400));
        $paso = $dias <= 1 ? 'hora' : ($dias <= self::MAX_DIAS_POR_DIA ? 'dia' : ($dias <= self::MAX_DIAS_POR_SEMANA ? 'semana' : 'mes'));

        $clave = static function (DateTime $t) use ($paso): string {
            switch ($paso) {
                case 'hora':   return $t->format('Y-m-d H');
                case 'dia':    return $t->format('Y-m-d');
                case 'semana': return (clone $t)->modify('monday this week')->format('Y-m-d');
                default:       return $t->format('Y-m');
            }
        };
        $etiqueta = static function (DateTime $t) use ($paso): string {
            $mes = self::ABREVIATURAS_MES[(int)$t->format('n') - 1];
            switch ($paso) {
                case 'hora':   return $t->format('G') . 'h';
                case 'dia':    return $t->format('j') . ' ' . $mes;
                case 'semana': return 'sem ' . $t->format('j') . ' ' . $mes;
                default:       return $mes . ' ' . $t->format('Y');
            }
        };

        // Primera franja alineada (el lunes de esa semana, el primer día del mes…).
        $t = clone $inicio;
        if ($paso === 'semana') $t = (clone $t)->setTime(0, 0, 0)->modify('monday this week');
        if ($paso === 'mes')    $t = (clone $t)->setTime(0, 0, 0)->modify('first day of this month');
        if ($paso === 'dia')    $t->setTime(0, 0, 0);
        if ($paso === 'hora')   $t->setTime((int)$t->format('G'), 0, 0);
        $salto = ['hora' => '+1 hour', 'dia' => '+1 day', 'semana' => '+1 week', 'mes' => '+1 month'][$paso];

        $out = ['paso' => $paso, 'etiquetas' => [], 'claves' => [],
                'landing' => ['ordenes' => [], 'ventas' => []], 'club' => ['ordenes' => [], 'ventas' => []], 'whatsapp' => ['ordenes' => [], 'ventas' => []]];
        $indice = [];
        $limite = 0;
        while ($t < $hasta && $limite++ < 400) {
            $k = $clave($t);
            if (!isset($indice[$k])) {
                $indice[$k] = count($out['claves']);
                $out['claves'][] = $k;
                $out['etiquetas'][] = $etiqueta($t);
                foreach (['landing', 'club', 'whatsapp'] as $c) { $out[$c]['ordenes'][] = 0; $out[$c]['ventas'][] = 0.0; }
            }
            $t = (clone $t)->modify($salto);
        }

        foreach ($ordenes as $o) {
            try { $f = new DateTime((string)$o['fecha_pedido']); } catch (Exception $e) { continue; }
            $k = $clave($f);
            if (!isset($indice[$k])) continue;
            $c = self::canalDe($o, $canales);
            $out[$c]['ordenes'][$indice[$k]]++;
            if (($o['estado'] ?? '') !== 'cancelado') $out[$c]['ventas'][$indice[$k]] += (float)($o['valor'] ?? 0);
        }
        return $out;
    }

    /**
     * Tarjeta grande (decisiones del dueño 2026-12-18): lo que se espera ganar con los pedidos montados en el período
     * elegido. Es lo estimado: no se resta nada por devoluciones ni fletes de regreso. Hoy y Ayer se ven junto a los
     * 6 días anteriores; los demás períodos, por día, semana o mes según lo largos que sean.
     *
     * @return array{valor: float, pedidos: int, sin_estimacion: int, barras: array, actual: ?int, comparar: ?array{0: string, 1: float}}
     */
    private function gananciaEsperada(array $periodo, callable $filtrar, array $entradas, array $anteriores, bool $hayPrev, DateTime $inicioSerie): array
    {
        $ahora = $periodo['ahora'];
        $hoy   = (clone $ahora)->setTime(0, 0, 0);

        if (in_array($periodo['rango'], ['hoy', 'ayer'], true)) {
            $dia   = $periodo['rango'] === 'hoy' ? $hoy : (clone $hoy)->modify('-1 day');
            $desde = (clone $dia)->modify('-' . (self::DIAS_GANANCIA - 1) . ' days');
            $hasta = (clone $dia)->modify('+1 day');
            $barras = self::franjasGanancia($filtrar($this->entradas($desde, $hasta)), $desde, $hasta, 'dia', $hoy, $ahora);
            $n = count($barras);
            $act = $barras[$n - 1];
            $ant = $barras[$n - 2];
            return [
                'valor' => $act['ganancia'], 'pedidos' => $act['pedidos'], 'sin_estimacion' => $act['sin_estimacion'],
                'barras' => $barras, 'actual' => $n - 1,
                // Hoy va a medias: se compara con ayer hasta la misma hora.
                'comparar' => $periodo['rango'] === 'hoy' ? ['Ayer a esta hora', $ant['a_esta_hora']] : ['Antier', $ant['ganancia']],
            ];
        }

        $hasta = min($periodo['fin'], (clone $ahora)->modify('+1 second'));
        $dias  = max(1, (int)ceil(($hasta->getTimestamp() - $inicioSerie->getTimestamp()) / 86400));
        $paso  = $dias <= self::MAX_DIAS_POR_DIA ? 'dia' : ($dias <= self::MAX_DIAS_POR_SEMANA ? 'semana' : 'mes');
        $barras = self::franjasGanancia($filtrar($entradas), $inicioSerie, $hasta, $paso, $hoy, $ahora);

        $total = ['ganancia' => 0.0, 'pedidos' => 0, 'sin_estimacion' => 0];
        foreach ($barras as $b) foreach ($total as $k => $_) $total[$k] += $b[$k];
        $anterior = null;
        if ($hayPrev) {
            $anterior = 0.0;
            foreach ($filtrar($anteriores) as $o) {
                if (($o['estado'] ?? '') === 'cancelado') continue;
                $anterior += self::esperadoDe($o) ?? 0.0;
            }
        }
        return [
            'valor' => $total['ganancia'], 'pedidos' => $total['pedidos'], 'sin_estimacion' => $total['sin_estimacion'],
            'barras' => $barras, 'actual' => null,
            'comparar' => $anterior !== null ? [$periodo['rango'] === 'mes' || $periodo['rango'] === 'semana' || $periodo['rango'] === 'trimestre' ? 'Mismo tramo del período anterior' : 'Período anterior', $anterior] : null,
        ];
    }

    /** Lo que se espera de un pedido: la ganancia real de Dropi si la trae (menos en devoluciones), si no la estimada. */
    private static function esperadoDe(array $o): ?float
    {
        if (($o['estado'] ?? '') !== 'devolucion' && ($o['ganancia'] ?? null) !== null && $o['ganancia'] !== '') return (float)$o['ganancia'];
        return ($o['ganancia_estimada'] ?? null) !== null ? (float)$o['ganancia_estimada'] : null;
    }

    /**
     * Ganancia esperada por franja (día, semana o mes) de $inicio a $hasta, sin los cancelados.
     * 'etiqueta' es la corta (Hoy, Ayer, Antier, lun 14…), 'fecha' la que lleva el mes (14 dic) y 'titulo' la que se
     * muestra al pasar por encima.
     * 'a_esta_hora' (solo por día) es lo de ese día hasta la hora de $ahora, para comparar con hoy.
     *
     * @return array<int, array{etiqueta: string, titulo: string, ganancia: float, a_esta_hora: float, pedidos: int, sin_estimacion: int}>
     */
    public static function franjasGanancia(array $entradas, DateTime $inicio, DateTime $hasta, string $paso, DateTime $hoy, DateTime $ahora): array
    {
        $clave = static function (DateTime $t) use ($paso): string {
            if ($paso === 'semana') return (clone $t)->modify('monday this week')->format('Y-m-d');
            return $t->format($paso === 'mes' ? 'Y-m' : 'Y-m-d');
        };
        $t = (clone $inicio)->setTime(0, 0, 0);
        if ($paso === 'semana') $t->modify('monday this week');
        if ($paso === 'mes')    $t->modify('first day of this month');
        $salto = ['dia' => '+1 day', 'semana' => '+1 week', 'mes' => '+1 month'][$paso] ?? '+1 day';

        $out = [];
        $indice = [];
        $limite = 0;
        while ($t < $hasta && $limite++ < 400) {
            $mes = self::ABREVIATURAS_MES[(int)$t->format('n') - 1];
            if ($paso === 'dia') {
                $atras = (int)round(($hoy->getTimestamp() - $t->getTimestamp()) / 86400);
                $titulo = self::DIAS_SEMANA[(int)$t->format('w')] . ' ' . $t->format('j') . ' ' . $mes;
                $etiqueta = [0 => 'Hoy', 1 => 'Ayer', 2 => 'Antier'][$atras] ?? self::DIAS_SEMANA[(int)$t->format('w')] . ' ' . $t->format('j');
                if ($atras >= 0 && $atras <= 2) $titulo = $etiqueta . ' · ' . $titulo;
            } elseif ($paso === 'semana') {
                $etiqueta = $t->format('j') . ' ' . $mes;
                $titulo = 'Semana del ' . $t->format('j') . ' ' . $mes;
            } else {
                $etiqueta = $mes . ' ' . $t->format('y');
                $titulo = $mes . ' ' . $t->format('Y');
            }
            $indice[$clave($t)] = count($out);
            $out[] = ['etiqueta' => $etiqueta, 'titulo' => $titulo, 'fecha' => $paso === 'mes' ? $etiqueta : $t->format('j') . ' ' . $mes, 'ganancia' => 0.0, 'a_esta_hora' => 0.0, 'pedidos' => 0, 'sin_estimacion' => 0];
            $t->modify($salto);
        }

        $hora = $ahora->format('H:i:s');
        foreach ($entradas as $o) {
            if (($o['estado'] ?? '') === 'cancelado') continue;
            $f = (string)($o['fecha_pedido'] ?? '');
            try { $k = $clave(new DateTime($f)); } catch (Exception $e) { continue; }
            if (!isset($indice[$k])) continue;
            $i = $indice[$k];
            $out[$i]['pedidos']++;
            $est = self::esperadoDe($o);
            if ($est === null) { $out[$i]['sin_estimacion']++; continue; }
            $out[$i]['ganancia'] += $est;
            if (substr($f, 11, 8) <= $hora) $out[$i]['a_esta_hora'] += $est;
        }
        return $out;
    }

    private static function nombreTransportadora(string $t): string
    {
        if (trim($t) === '') return 'Sin dato';
        $info = DropiOrden::transportadoraInfo($t);
        return $info['nombre'] ?? (mb_strtoupper(mb_substr($t, 0, 1, 'UTF-8'), 'UTF-8') . mb_strtolower(mb_substr($t, 1, null, 'UTF-8'), 'UTF-8'));
    }

    /**
     * Lo que deja una orden si se entrega. Orden de Dropi: valor − costo del proveedor − flete − comisión.
     * Desde dic 2026 Dropi ya no trae el costo del proveedor: entonces se usa el de tus productos emparejados
     * (precio de proveedor × cantidad y su costo de envío, el mismo cálculo de la utilidad de la landing).
     * Sin ninguno de los dos no se puede saber: null. Pedido de la landing que aún no está en Dropi:
     * su utilidad guardada al crearlo. La ganancia real de Dropi, cuando existe, manda en sumar().
     */
    private static function gananciaEstimada(array $o): ?float
    {
        if (array_key_exists('utilidad_landing', $o)) return $o['utilidad_landing'] !== null ? (float)$o['utilidad_landing'] : null;
        $valor = (float)($o['valor'] ?? 0);
        if ((float)($o['costo_proveedor'] ?? 0) > 0) {
            return $valor - (float)$o['costo_proveedor'] - (float)($o['flete'] ?? 0) - (float)($o['comision'] ?? 0);
        }
        if (($o['prov_tienda'] ?? null) !== null && (float)$o['prov_tienda'] > 0) {
            $flete = (float)($o['flete'] ?? 0) > 0 ? (float)$o['flete'] : (float)($o['envio_tienda'] ?? 0);
            return $valor - (float)$o['prov_tienda'] - $flete - (float)($o['comision'] ?? 0);
        }
        return null;
    }

    private static function vacio(): array
    {
        return [
            'ordenes' => 0, 'canceladas' => 0, 'vendido' => 0.0,
            'entregadas' => 0, 'valor_entregado' => 0.0, 'ganancia' => 0.0, 'entregadas_sin_ganancia' => 0,
            'devoluciones' => 0, 'valor_devuelto' => 0.0, 'flete_devolucion' => 0.0,
            'en_proceso' => 0, 'valor_en_proceso' => 0.0,
            'ganancia_vendida' => 0.0, 'sin_estimacion' => 0, 'ganancia_entregada' => 0.0,
            'por_confirmar' => 0, 'valor_por_confirmar' => 0.0,
            'estados' => array_fill_keys(self::ESTADOS, 0),
        ];
    }

    private static function sumar(array &$b, array $o): void
    {
        $estado = (string)($o['estado'] ?? '');
        $valor  = (float)($o['valor'] ?? 0);
        $b['estados'][$estado] = ($b['estados'][$estado] ?? 0) + 1;

        $b['ordenes']++;
        if ($estado === 'cancelado') { $b['canceladas']++; return; }

        $b['vendido'] += $valor;
        // Ganancia de lo vendido: la que calcula Dropi si la trae; si no, la que deja si se entrega.
        // Las devueltas no suman (su flete de regreso se resta en derivados()).
        if ($estado !== 'devolucion') {
            $real = (($o['ganancia'] ?? null) !== null && $o['ganancia'] !== '') ? (float)$o['ganancia'] : null;
            $est  = $real ?? ($o['ganancia_estimada'] ?? null);
            if ($est === null) $b['sin_estimacion']++;
            else $b['ganancia_vendida'] += (float)$est;
        }
        if ($estado === 'entregado') {
            $b['entregadas']++;
            $b['valor_entregado'] += $valor;
            if (($o['ganancia'] ?? null) === null || $o['ganancia'] === '') $b['entregadas_sin_ganancia']++;
            else $b['ganancia'] += (float)$o['ganancia'];
            // Para la tarjeta grande: la real de Dropi o, si no la trae, la calculada con el costo de tus productos.
            $b['ganancia_entregada'] += (($o['ganancia'] ?? null) !== null && $o['ganancia'] !== '') ? (float)$o['ganancia'] : (float)($o['ganancia_estimada'] ?? 0);
        } elseif ($estado === 'devolucion') {
            $b['devoluciones']++;
            $b['valor_devuelto'] += $valor;
            $b['flete_devolucion'] += (float)($o['flete_devolucion'] ?? 0);
        } elseif ($estado === 'nuevo' || $estado === 'contactado') {
            // Pedido de la landing que todavía no se confirma ni entra a Dropi.
            $b['por_confirmar']++;
            $b['valor_por_confirmar'] += $valor;
        } else {
            $b['en_proceso']++;
            $b['valor_en_proceso'] += $valor;
        }
    }

    /**
     * Agrega lo que sale de los totales: órdenes cerradas, tasas, ganancia neta y los números del embudo
     * (creadas → despachadas → entregadas, con devueltas, canceladas, por confirmar y en camino).
     */
    private static function derivados(array $b): array
    {
        $cerradas = $b['entregadas'] + $b['devoluciones'];
        $b['cerradas']         = $cerradas;
        $b['tasa_entrega']     = $cerradas > 0 ? $b['entregadas'] / $cerradas : null;
        $b['tasa_devolucion']  = $cerradas > 0 ? $b['devoluciones'] / $cerradas : null;
        $b['ganancia_neta']    = $b['ganancia'] - $b['flete_devolucion'];
        $b['ganancia_vendida_neta'] = $b['ganancia_vendida'] - $b['flete_devolucion'];
        $b['ganancia_entregada_neta'] = $b['ganancia_entregada'] - $b['flete_devolucion'];
        $b['por_entregar']     = $b['en_proceso'] + $b['por_confirmar'];

        $e = $b['estados'];
        $b['creadas']     = $b['ordenes'];
        // Salieron de la bodega: todo lo que ya no está solo "confirmado" ni cancelado.
        $b['despachadas'] = $b['entregadas'] + $b['devoluciones'] + $e['enviado'] + $e['en_oficina'] + $e['otro'];
        return $b;
    }
}
