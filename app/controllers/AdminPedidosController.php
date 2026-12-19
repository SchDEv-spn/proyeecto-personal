<?php

class AdminPedidosController extends Controller
{
    public function index()
    {
        $this->requireLogin();

        $datos = $this->datosPedidos();
        // Pestaña «Pedidos» de la barra de abajo (?vista=pedidos): la misma página con solo la lista, así que
        // no se calculan las ventas de Dropi, «Para hoy» ni los gráficos de 30 días (carga más rápido en el celular).
        $vistaPedidos = (($_GET['vista'] ?? '') === 'pedidos');
        // Ventas reales de Dropi (si falla la lectura, el dashboard sale igual sin esa sección).
        $datos['dropi'] = $vistaPedidos ? null : $this->datosDropi();
        $datos['plantillas_wa'] = (new PlantillaWa())->keyedByEstado();
        $datos['hoy'] = $vistaPedidos ? null : $this->datosHoy();
        $datos['hay_club'] = (new Pedido())->hayDelClub() || (new Club())->encendido(); // para mostrar «Solo del club»
        $datos['pedidos30'] = $vistaPedidos ? [] : $this->datosUltimos30();

        $this->view('admin/pedidos/index', $datos);
    }

    /**
     * Los pedidos de los últimos 30 días, con lo justo para los dos gráficos «últimos 30 días»: no dependen del
     * período elegido en la tabla (que abre en "Hoy").
     */
    private function datosUltimos30(): array
    {
        [$desde] = $this->calcularRangoFechas('hoy');
        $hasta = (clone $desde)->modify('+1 day');
        $desde->modify('-29 days');
        $filas = (new Pedido())->obtenerPorRango($desde->format('Y-m-d H:i:s'), $hasta->format('Y-m-d H:i:s'), 3000);

        return array_map(fn($p) => [
            'id'             => $p['id']             ?? null,
            'estado'         => $p['estado']         ?? null,
            'created_at'     => $p['created_at']     ?? null,
            'precio_total'   => $p['precio_total']   ?? null,
            'precio_venta'   => $p['precio_venta']   ?? null,
            'cantidad_total' => $p['cantidad_total'] ?? null,
        ], self::sinClub($filas));
    }

    /**
     * "Para hoy": lo que está esperando que el dueño haga algo, sin importar el rango de fechas de la página:
     * clientes por avisar, entregas con novedad, pedidos esperando recogida en la oficina y pedidos nuevos de la
     * landing sin contactar. Es lo mismo que cuentan Seguimiento y el globito del menú. Si algo falla, la
     * sección simplemente no sale (null) y el dashboard se ve como siempre.
     */
    private function datosHoy(): ?array
    {
        try {
            $c = (new DropiOrden(false))->contadores();
        } catch (Throwable $e) {
            error_log('[AdminPedidos] para hoy: ' . $e->getMessage());
            return null;
        }
        $nuevos = 0;
        try {
            $nuevos = (new Pedido())->contarNuevos();
        } catch (Throwable $e) {
            error_log('[AdminPedidos] pedidos nuevos: ' . $e->getMessage());
        }
        return [
            'por_avisar'         => (int)$c['por_avisar'],
            'novedad'            => (int)$c['novedad'],
            'novedad_sin_motivo' => (int)$c['novedad_sin_motivo'],
            'esperando'          => (int)$c['esperando'],
            'piden_recordatorio' => (int)$c['piden_recordatorio'],
            'nuevos'             => (int)$nuevos,
        ];
    }

    /**
     * Los pedidos de la landing del rango pedido (rango, desde, hasta en la dirección), con sus métricas,
     * tendencias y riesgos. Los usan la página y vistaRango().
     */
    private function datosPedidos(): array
    {
        // ✅ Rango permitido: hoy | ayer | semana | mes | personalizado | siempre
        $rango = $_GET['rango'] ?? 'hoy'; // sin filtro en la dirección se abre en "Hoy"
        $permitidos = ['hoy', 'ayer', 'semana', 'mes', 'personalizado', 'siempre'];
        if (!in_array($rango, $permitidos, true)) $rango = 'hoy';

        // Fechas custom para rango personalizado
        $desdeStr = null;
        $hastaStr = null;
        if ($rango === 'personalizado') {
            $desdeStr = isset($_GET['desde']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['desde']) ? $_GET['desde'] : null;
            $hastaStr = isset($_GET['hasta']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['hasta']) ? $_GET['hasta'] : null;
            if (!$desdeStr || !$hastaStr || $desdeStr > $hastaStr) $rango = 'hoy';
        }

        // ✅ Fechas inicio/fin (America/Bogota) en formato SQL
        list($inicioObj, $finObj) = $this->calcularRangoFechas($rango, $desdeStr, $hastaStr);
        $inicioStr = $inicioObj->format('Y-m-d H:i:s');
        $finStr    = $finObj->format('Y-m-d H:i:s');

        $pedidoModel = new Pedido();

        // "Desde siempre" necesita traer más filas que un rango acotado
        $limite = ($rango === 'siempre') ? 2000 : 300;

        // ✅ Ideal: filtrar desde el modelo/DB
        if (method_exists($pedidoModel, 'obtenerPorRango')) {
            $pedidos = $pedidoModel->obtenerPorRango($inicioStr, $finStr, $limite);
        } else {
            // ✅ Fallback: filtrar en PHP
            $todos = $pedidoModel->obtenerTodos(2000);

            $inicioTs = $inicioObj->getTimestamp();
            $finTs    = $finObj->getTimestamp();

            $pedidos = array_values(array_filter($todos, function ($p) use ($inicioTs, $finTs) {
                $ts = strtotime($p['created_at'] ?? '');
                if (!$ts) return false;
                return ($ts >= $inicioTs && $ts < $finTs);
            }));

            $pedidos = array_slice($pedidos, 0, $limite);
        }

        // ======= Métricas sobre el rango =======
        // Las tarjetas, el embudo y los gráficos de «Landing» no cuentan los pedidos del club (la tabla sí los trae):
        // el club tiene su canal en «Ventas reales».
        $deLanding       = self::sinClub($pedidos);
        $totalPedidos    = count($deLanding);
        $totalUtilidad   = 0.0;
        $totalVenta      = 0.0;
        $totalProveedor  = 0.0;
        $pedidosNuevos   = 0;
        $pedidosActivos  = 0;

        foreach ($deLanding as $p) {
            $estado = $p['estado'] ?? '';

            $cantidad = (int)($p['cantidad_total'] ?? 1);
            if ($cantidad < 1) $cantidad = 1;

            $precioUnit     = (float)($p['precio_venta'] ?? 0);
            $precioProvUnit = (float)($p['precio_proveedor'] ?? 0);

            // Total cobrado al cliente
            $precioTotal = isset($p['precio_total'])
                ? (float)$p['precio_total']
                : ($precioUnit * $cantidad);

            // Costo envío: prioridad pedido -> producto -> 0
            $costoEnvio = 0.0;
            if (isset($p['costo_envio'])) {
                $costoEnvio = (float)$p['costo_envio'];
            } elseif (isset($p['producto_costo_envio'])) {
                $costoEnvio = (float)$p['producto_costo_envio'];
            }
            if ($costoEnvio < 0) $costoEnvio = 0;

            // Utilidad total
            if (isset($p['utilidad_total'])) {
                $utilidadTotal = (float)$p['utilidad_total'];
            } else {
                $costoTotal = ($precioProvUnit * $cantidad) + $costoEnvio;
                $utilidadTotal = $precioTotal - $costoTotal;
            }
            if (!is_finite($utilidadTotal)) $utilidadTotal = 0.0;

            if ($estado === 'nuevo') {
                $pedidosNuevos++;
            }

            // Métricas: excluimos cancelados
            if ($estado === 'cancelado') {
                continue;
            }

            $pedidosActivos++;
            $totalVenta     += $precioTotal;
            $totalUtilidad  += $utilidadTotal;
            $totalProveedor += ($precioProvUnit * $cantidad);
        }

        $ticketPromedio = $pedidosActivos > 0 ? round($totalVenta / $pedidosActivos) : 0;

        // ======= Período previo para tendencias =======
        list($prevInicioObj, $prevFinObj) = $this->calcularRangoPrevio($rango, $inicioObj, $finObj);

        $pedidosPrev = [];
        if (method_exists($pedidoModel, 'obtenerPorRango')) {
            $pedidosPrev = $pedidoModel->obtenerPorRango(
                $prevInicioObj->format('Y-m-d H:i:s'),
                $prevFinObj->format('Y-m-d H:i:s'),
                300
            );
        }
        $pedidosPrev = self::sinClub($pedidosPrev);

        $prevPedidos  = count($pedidosPrev);
        $prevVenta    = 0.0;
        $prevUtilidad = 0.0;

        foreach ($pedidosPrev as $pp) {
            if (($pp['estado'] ?? '') === 'cancelado') continue;
            $cant2        = max(1, (int)($pp['cantidad_total'] ?? 1));
            $punit2       = (float)($pp['precio_venta']     ?? 0);
            $pprov2       = (float)($pp['precio_proveedor'] ?? 0);
            $ptotal2      = isset($pp['precio_total']) ? (float)$pp['precio_total'] : ($punit2 * $cant2);
            $envio2       = 0.0;
            if (isset($pp['costo_envio']))          $envio2 = (float)$pp['costo_envio'];
            elseif (isset($pp['producto_costo_envio'])) $envio2 = (float)$pp['producto_costo_envio'];
            if ($envio2 < 0) $envio2 = 0;
            $prevVenta    += $ptotal2;
            $prevUtilidad += $ptotal2 - ($pprov2 * $cant2) - $envio2;
        }

        $tendencias = [
            'pedidos'  => $this->calcTrendPct((float)$totalPedidos, (float)$prevPedidos),
            'ventas'   => $this->calcTrendPct($totalVenta,    $prevVenta),
            'utilidad' => $this->calcTrendPct($totalUtilidad, $prevUtilidad),
        ];

        // Clientes con una devolución anterior (ver DropiOrden): se marcan en el listado para
        // confirmarlos por WhatsApp antes de despachar. Si falla la consulta, el listado sale igual.
        $riesgos = [];
        try {
            $riesgos = (new DropiOrden(false))->riesgoPorTelefonos(array_column($pedidos, 'telefono'));
        } catch (\Throwable $e) {
            error_log('[AdminPedidos] riesgo de clientes: ' . $e->getMessage());
        }

        $etiquetas = ['hoy' => 'Hoy', 'ayer' => 'Ayer', 'semana' => 'Esta semana', 'mes' => 'Este mes', 'personalizado' => 'Rango personalizado', 'siempre' => 'Desde siempre'];
        $esPersonalizado = $rango === 'personalizado' && $desdeStr && $hastaStr;

        return [
            'riesgos'          => $riesgos,
            'pedidos'          => $pedidos,
            'total_pedidos'    => $totalPedidos,
            'total_utilidad'   => $totalUtilidad,
            'total_venta'      => $totalVenta,
            'total_proveedor'  => $totalProveedor,
            'pedidos_nuevos'   => $pedidosNuevos,
            'ticket_promedio'  => $ticketPromedio,
            'rango'            => $rango,
            'desde'            => $desdeStr,
            'hasta'            => $hastaStr,
            'tendencias'       => $tendencias,
            'rango_etiqueta'   => $etiquetas[$rango] ?? 'Fecha',
            'csv_href'         => BASE_URL . '/AdminPedidos/exportarCsv?rango=' . $rango
                                  . ($esPersonalizado ? '&desde=' . urlencode($desdeStr) . '&hasta=' . urlencode($hastaStr) : ''),
            // Lo que el JavaScript de la página necesita de cada pedido (gráficos, embudo y tarjetas)
            'pedidos_js'       => array_map(fn($p) => [
                'id'                   => $p['id']                   ?? null,
                'estado'               => $p['estado']               ?? null,
                'created_at'           => $p['created_at']           ?? null,
                'updated_at'           => $p['updated_at']           ?? null,
                'precio_total'         => $p['precio_total']         ?? null,
                'precio_venta'         => $p['precio_venta']         ?? null,
                'precio_proveedor'     => $p['precio_proveedor']     ?? null,
                'producto_costo_envio' => $p['producto_costo_envio'] ?? null,
                'cantidad_total'       => $p['cantidad_total']       ?? null,
                'telefono'             => $p['telefono']             ?? null,
            ], $deLanding),
        ];
    }

    private static function sinClub(array $pedidos): array
    {
        return array_values(array_filter($pedidos, static fn($p) => ($p['canal'] ?? null) !== 'club'));
    }

    /**
     * Solo lo que cambia al elegir otro rango de fechas (tarjetas, filas de la tabla y pedidos para los gráficos),
     * para cambiarlo sin recargar el dashboard. Sin sesión responde 401 (no la página de inicio de sesión).
     */
    public function vistaRango()
    {
        if (empty($_SESSION['usuario_id'])) {
            http_response_code(401);
            exit;
        }
        try {
            $datos = $this->datosPedidos();
        } catch (\Throwable $e) {
            error_log('[AdminPedidos] vista por rango: ' . $e->getMessage());
            http_response_code(500);
            exit;
        }

        $parcial = function (string $archivo) use ($datos): string {
            extract($datos);
            ob_start();
            require __DIR__ . '/../views/admin/pedidos/' . $archivo;
            return ob_get_clean();
        };

        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode([
            'rango'    => $datos['rango'],
            'desde'    => $datos['desde'],
            'hasta'    => $datos['hasta'],
            'etiqueta' => $datos['rango_etiqueta'],
            'csv'      => $datos['csv_href'],
            'tarjetas' => $parcial('_dash_tarjetas.php'),
            'filas'    => $parcial('_pedidos_filas.php'),
            'pedidos'  => $datos['pedidos_js'],
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    /**
     * Ventas reales: lo que dicen las órdenes de Dropi importadas en Seguimiento y los pedidos de la landing, de
     * todos los canales. Tiene su propio período (dropi_rango: hoy, ayer, semana, mes, mes_pasado, trimestre,
     * siempre, personalizado) y su propio canal (dropi_canal: todos, landing, club, whatsapp), distintos del filtro de
     * los pedidos de la landing de más abajo. Lee los parámetros de la dirección. null si no se pudo leer.
     */
    private function datosDropi(): ?array
    {
        try {
            $dash    = new DashboardDropi();
            $periodoD = DashboardDropi::periodo(
                (string)($_GET['dropi_rango'] ?? 'hoy'), // sin filtro en la dirección se abre en "Hoy"
                isset($_GET['dropi_desde']) ? (string)$_GET['dropi_desde'] : null,
                isset($_GET['dropi_hasta']) ? (string)$_GET['dropi_hasta'] : null
            );
            $canalD = (string)($_GET['dropi_canal'] ?? 'todos');
            $dropi  = $dash->resumen($periodoD, $canalD);
            if ($dropi) $dropi['hay_club'] = $canalD === 'club' || (new Pedido())->hayDelClub() || (new Club())->encendido();
            if ($dropi && !empty($dropi['hay_datos'])) {
                $act = $dropi['total'];
                $ant = $dropi['anterior'];
                $dropi['tendencias'] = [
                    'ordenes'       => $this->calcTrendPct((float)$act['ordenes'],         (float)($ant['ordenes'] ?? 0)),
                    'entregado'     => $this->calcTrendPct((float)$act['valor_entregado'], (float)($ant['valor_entregado'] ?? 0)),
                    'ganancia_neta' => $this->calcTrendPct((float)$act['ganancia_neta'],   (float)($ant['ganancia_neta'] ?? 0)),
                ];
            } elseif ($dropi !== null) {
                $dropi['periodo'] = ['rango' => $periodoD['rango'], 'etiqueta' => $periodoD['etiqueta'], 'desde' => $periodoD['desde'], 'hasta' => $periodoD['hasta']];
                $dropi['canal_sel'] = in_array($canalD, DashboardDropi::CANALES, true) ? $canalD : 'todos';
            }
            return $dropi;
        } catch (\Throwable $e) {
            error_log('[AdminPedidos] ventas de Dropi: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Solo la sección "Ventas reales · Dropi", ya armada, para cambiar de período o de canal sin recargar el
     * dashboard (public/js/dashboard-dropi.js). Sin sesión responde 401 (no la página de inicio de sesión) para
     * que el navegador no la pegue en el dashboard.
     */
    public function dropiSeccion()
    {
        if (empty($_SESSION['usuario_id'])) {
            http_response_code(401);
            exit;
        }
        $dropi = $this->datosDropi();
        if ($dropi === null) {
            http_response_code(500);
            exit;
        }
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        require __DIR__ . '/../views/admin/pedidos/_dropi_resumen.php';
        exit;
    }

    private function calcularRangoPrevio(string $rango, DateTime $inicio, ?DateTime $finActual = null): array
    {
        $fin = clone $inicio;
        switch ($rango) {
            case 'siempre':
                // Sin periodo previo con qué comparar: ventana vacía => tendencia plana
                $inicio = clone $fin;
                break;
            case 'personalizado':
                if ($finActual !== null) {
                    $durSecs = $finActual->getTimestamp() - $inicio->getTimestamp();
                    $inicio = (clone $fin)->modify("-{$durSecs} seconds");
                } else {
                    $inicio = (clone $fin)->modify('-1 month');
                }
                break;
            case 'hoy':
            case 'ayer':
                $inicio = (clone $fin)->modify('-1 day');
                break;
            case 'semana':
                $inicio = (clone $fin)->modify('-1 week');
                break;
            case 'mes':
            default:
                $inicio = (clone $fin)->modify('-1 month');
                break;
        }
        return [$inicio, $fin];
    }

    private function calcTrendPct(float $current, float $prev): array
    {
        if ($prev == 0.0) {
            return ['pct' => null, 'dir' => 'flat', 'label' => '—'];
        }
        $pct = (int)round(($current - $prev) / $prev * 100);
        $dir = $pct > 0 ? 'up' : ($pct < 0 ? 'down' : 'flat');
        $lbl = ($pct > 0 ? '+' : '') . $pct . '%';
        return ['pct' => $pct, 'dir' => $dir, 'label' => $lbl];
    }

    // ✅ ÚNICA versión del helper (sin duplicados)
    private function calcularRangoFechas(string $rango, ?string $desdeStr = null, ?string $hastaStr = null): array
    {
        $tz  = new DateTimeZone('America/Bogota');
        $now = new DateTime('now', $tz);

        switch ($rango) {
            case 'siempre':
                // Desde el primer pedido posible hasta el fin del día de hoy
                $inicio = (new DateTime('2000-01-01 00:00:00', $tz));
                $fin    = (clone $now)->setTime(0, 0, 0)->modify('+1 day');
                break;

            case 'personalizado':
                $inicio = (new DateTime($desdeStr, $tz))->setTime(0, 0, 0);
                $fin    = (new DateTime($hastaStr, $tz))->setTime(0, 0, 0)->modify('+1 day');
                break;

            case 'hoy':
                $inicio = (clone $now)->setTime(0, 0, 0);
                $fin    = (clone $inicio)->modify('+1 day');
                break;

            case 'ayer':
                $fin    = (clone $now)->setTime(0, 0, 0);
                $inicio = (clone $fin)->modify('-1 day');
                break;

            case 'semana':
                $inicio = (clone $now)->modify('monday this week')->setTime(0, 0, 0);
                $fin    = (clone $inicio)->modify('+1 week');
                break;

            case 'mes':
            default:
                $inicio = (clone $now)->modify('first day of this month')->setTime(0, 0, 0);
                $fin    = (clone $inicio)->modify('first day of next month');
                break;
        }

        return [$inicio, $fin];
    }

    public function exportarCsv()
    {
        $this->requireLogin();

        $rango      = $_GET['rango'] ?? 'hoy';
        $permitidos = ['hoy', 'ayer', 'semana', 'mes', 'personalizado', 'siempre'];
        if (!in_array($rango, $permitidos, true)) $rango = 'hoy';

        $desdeStr = null;
        $hastaStr = null;
        if ($rango === 'personalizado') {
            $desdeStr = isset($_GET['desde']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['desde']) ? $_GET['desde'] : null;
            $hastaStr = isset($_GET['hasta']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['hasta']) ? $_GET['hasta'] : null;
            if (!$desdeStr || !$hastaStr || $desdeStr > $hastaStr) $rango = 'hoy';
        }

        list($inicioObj, $finObj) = $this->calcularRangoFechas($rango, $desdeStr, $hastaStr);
        $pedidoModel = new Pedido();

        if (method_exists($pedidoModel, 'obtenerPorRango')) {
            $pedidos = $pedidoModel->obtenerPorRango(
                $inicioObj->format('Y-m-d H:i:s'),
                $finObj->format('Y-m-d H:i:s'),
                2000
            );
        } else {
            $pedidos = $pedidoModel->obtenerTodos(2000);
        }

        $rangoLabel = ($rango === 'personalizado' && $desdeStr && $hastaStr)
            ? $desdeStr . '_' . $hastaStr
            : $rango;
        $filename = 'pedidos_' . $rangoLabel . '_' . date('Ymd_His') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: no-cache, no-store, must-revalidate');
        header('Pragma: no-cache');
        header('Expires: 0');

        $out = fopen('php://output', 'w');
        fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF)); // UTF-8 BOM para Excel

        fputcsv($out, [
            'ID', 'Fecha', 'Estado',
            'Nombre', 'Apellidos', 'Teléfono',
            'Municipio', 'Departamento',
            'Producto', 'Cantidad',
            'Precio Total', 'Costo Proveedor', 'Costo Envío', 'Utilidad',
            'Tipo Entrega', 'Dirección',
        ]);

        foreach ($pedidos as $p) {
            $cant        = max(1, (int)($p['cantidad_total'] ?? 1));
            $punit       = (float)($p['precio_venta']      ?? 0);
            $ptotal      = isset($p['precio_total']) ? (float)$p['precio_total'] : ($punit * $cant);
            $pprov       = (float)($p['precio_proveedor']  ?? 0);
            $cenvio      = isset($p['costo_envio'])
                ? (float)$p['costo_envio']
                : (float)($p['producto_costo_envio'] ?? 0);
            $utilidad    = $ptotal - ($pprov * $cant) - $cenvio;

            fputcsv($out, [
                $p['id']              ?? '',
                $p['created_at']      ?? '',
                $p['estado']          ?? '',
                $p['nombre']          ?? '',
                $p['apellidos']       ?? '',
                $p['telefono']        ?? '',
                $p['municipio']       ?? '',
                $p['departamento']    ?? '',
                $p['producto_nombre'] ?? '',
                $cant,
                number_format($ptotal,   2, '.', ''),
                number_format($pprov * $cant, 2, '.', ''),
                number_format($cenvio,   2, '.', ''),
                number_format($utilidad, 2, '.', ''),
                $p['tipo_entrega']    ?? '',
                $p['direccion']       ?? '',
            ]);
        }

        fclose($out);
        exit;
    }

    public function actualizarTelefono()
    {
        $this->requireLogin();
        $this->requireCsrf();
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
            exit;
        }

        $id       = (int)(  $_POST['id']       ?? 0);
        $telefono = trim((string)($_POST['telefono'] ?? ''));

        if ($id <= 0 || $telefono === '') {
            echo json_encode(['ok' => false, 'error' => 'Datos inválidos']);
            exit;
        }

        if (!preg_match('/^[\d\s\+\-\(\)]{6,20}$/', $telefono)) {
            echo json_encode(['ok' => false, 'error' => 'Formato de teléfono no válido']);
            exit;
        }

        $pedidoModel = new Pedido();
        $ok = $pedidoModel->actualizarTelefono($id, $telefono);

        echo json_encode($ok
            ? ['ok' => true, 'telefono' => $telefono]
            : ['ok' => false, 'error' => 'No se pudo guardar']
        );
        exit;
    }

    /**
     * Se llama automáticamente al hacer clic en "Abrir WhatsApp" del picker
     * (funciones.js) para un pedido real — sincroniza el estado del pedido
     * con la pestaña de plantilla usada y guarda la guía, ver
     * Pedido::registrarEnvioWa().
     */
    public function registrarEnvioWa()
    {
        $this->requireLogin();
        $this->requireCsrf();
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
            exit;
        }

        $id     = (int)($_POST['id']     ?? 0);
        $estado = trim((string)($_POST['estado'] ?? ''));
        $guia   = trim((string)($_POST['guia']   ?? ''));

        if ($id <= 0) {
            echo json_encode(['ok' => false, 'error' => 'Falta el id del pedido']);
            exit;
        }

        $ok = (new Pedido())->registrarEnvioWa($id, $estado, $guia !== '' ? $guia : null);
        echo json_encode(['ok' => $ok]);
        exit;
    }

    public function detalle()
    {
        $this->requireLogin();

        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) {
            header("Location: " . BASE_URL . "/AdminPedidos/index");
            exit;
        }

        $pedidoModel = new Pedido();
        $pedido = $pedidoModel->obtenerPorId($id);

        if (!$pedido) {
            header("Location: " . BASE_URL . "/AdminPedidos/index");
            exit;
        }

        $riesgo = null;
        try {
            $tel = (string)($pedido['telefono'] ?? '');
            $riesgo = (new DropiOrden(false))->riesgoPorTelefonos([$tel])[DropiOrden::sufijo($tel)] ?? null;
        } catch (\Throwable $e) {
            error_log('[AdminPedidos] riesgo de cliente: ' . $e->getMessage());
        }

        if (isset($_GET['partial']) && $_GET['partial'] == '1') {
            require __DIR__ . '/../views/admin/pedidos/_detalle_modal.php';
            return;
        }

        $this->view('admin/pedidos/detalle', [
            'pedido' => $pedido,
            'riesgo' => $riesgo,
        ]);
    }

    public function cambiarEstado()
    {
        $this->requireLogin();
        $this->requireCsrf();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: " . BASE_URL . "/AdminPedidos/index");
            exit;
        }

        $id     = (int)($_POST['id'] ?? 0);
        $estado = trim($_POST['estado'] ?? '');

        if ($id <= 0 || $estado === '') {
            if (!empty($_POST['ajax']) && $_POST['ajax'] == '1') {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'Datos inválidos']);
                return;
            }
            header("Location: " . BASE_URL . "/AdminPedidos/index");
            exit;
        }

        $estadosPosibles = ['nuevo', 'contactado', 'confirmado', 'enviado', 'en_oficina', 'entregado', 'cancelado'];
        if (!in_array($estado, $estadosPosibles, true)) {
            if (!empty($_POST['ajax']) && $_POST['ajax'] == '1') {
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode(['ok' => false, 'error' => 'Estado no permitido']);
                return;
            }
            header("Location: " . BASE_URL . "/AdminPedidos/index");
            exit;
        }

        $pedidoModel = new Pedido();
        $reactivado = $estado === 'confirmado' && ($pedidoModel->obtenerPorId($id)['estado'] ?? '') === 'cancelado';
        $pedidoModel->actualizarEstado($id, $estado);

        // Solo se manda a Dropi cuando el admin confirma el pedido por
        // WhatsApp — no en cuanto llega, para no pagarle al proveedor por
        // pedidos falsos o de prueba. Ver decisión del 2026-08-24.
        $dropiResultado = null;
        if ($estado === 'confirmado') {
            $dropiResultado = $this->sincronizarDropi($id, false, $reactivado);
        }

        if (!empty($_POST['ajax']) && $_POST['ajax'] == '1') {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode([
                'ok'     => true,
                'id'     => $id,
                'estado' => $estado,
                'dropi'  => $dropiResultado,
                'badge'  => $dropiResultado !== null ? dropi_badge_html($id, $dropiResultado['dropi_order_id'] ?? null, $dropiResultado['error'] ?? null) : null,
            ]);
            return;
        }

        header("Location: " . BASE_URL . "/AdminPedidos/index");
        exit;
    }

    /** «Cambiar color» del detalle del pedido: misma cantidad, otros colores. */
    public function actualizarColores()
    {
        $this->requireLogin();
        $this->requireCsrf();
        header('Content-Type: application/json; charset=utf-8');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
            return;
        }
        $id = (int)($_POST['id'] ?? 0);
        $pedido = $id > 0 ? (new Pedido())->obtenerPorId($id) : null;
        if (!$pedido) {
            echo json_encode(['ok' => false, 'error' => 'El pedido no existe.']);
            return;
        }
        // Solo colores activos del producto del pedido.
        $validos = (new ProductoColor())->obtenerActivosPorProducto((int)$pedido['producto_id']);
        $items = [];
        foreach ((array)($_POST['colores'] ?? []) as $color => $cant) {
            $color = (string)$color;
            if (in_array($color, $validos, true) && (int)$cant > 0) $items[$color] = (int)$cant;
        }
        echo json_encode((new Pedido())->cambiarColores($id, $items), JSON_UNESCAPED_UNICODE);
    }

    /** Botones del pedido: «Enviar a Dropi igual» (forzar=1) y «Reintentar». */
    public function enviarDropi()
    {
        $this->requireLogin();
        $this->requireCsrf();
        header('Content-Type: application/json; charset=utf-8');
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
            return;
        }
        $id = (int)($_POST['id'] ?? 0);
        $res = $id > 0 ? $this->sincronizarDropi($id, !empty($_POST['forzar'])) : null;
        $badge = $res !== null ? dropi_badge_html($id, $res['dropi_order_id'] ?? null, $res['error'] ?? null) : null;
        echo json_encode(['ok' => true, 'id' => $id, 'badge' => $badge, 'dropi' => $res ?? ['ok' => false, 'error' => 'Este pedido no se puede enviar (ya tiene orden, está en proceso o su producto no viene de Dropi).', 'dropi_order_id' => null]], JSON_UNESCAPED_UNICODE);
    }

    /** POST: la orden se canceló en Dropi; el pedido queda libre para corregirlo y confirmarlo otra vez. */
    public function rehacerDropi()
    {
        $this->requireLogin();
        $this->requireCsrf();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') { $this->json(['ok' => false, 'error' => 'Método no permitido']); return; }
        $id = (int)($_POST['id'] ?? 0);
        $pedido = $id > 0 ? (new Pedido())->obtenerPorId($id) : null;
        if (!$pedido) { $this->json(['ok' => false, 'error' => 'El pedido no existe.']); return; }
        // Ya estaba libre (p. ej. un doble clic): no hay nada que soltar.
        $error = empty($pedido['dropi_order_id']) ? null : $this->soltarOrdenCancelada($pedido, 'contactado');
        if ($error !== null) { $this->json(['ok' => false, 'error' => $error]); return; }
        $this->json(['ok' => true, 'id' => $id, 'estado' => (new Pedido())->obtenerPorId($id)['estado']]);
    }

    /**
     * Suelta la orden del pedido solo si Dropi confirma que está cancelada: si siguiera viva, volver a enviarlo
     * crearía dos envíos. Si Dropi no responde, vale lo último que dijo. @return ?string el motivo si no se pudo
     */
    private function soltarOrdenCancelada(array $pedido, string $estado): ?string
    {
        $orden = (int)$pedido['dropi_order_id'];
        try {
            $d = (new EnvioDropi())->estatusOrden($orden);
            if ($d['ok']) {
                (new DropiOrden())->actualizarEstadoDesdeMcp((string)$orden, $d['estatus'], $d['guia']);
                if (DropiImport::estadoDesdeEstatus($d['estatus']) !== 'cancelado') {
                    return "En Dropi la orden #{$orden} está en «{$d['estatus']}», no cancelada. Cancélala primero en Dropi y vuelve a intentarlo.";
                }
            } elseif (($pedido['dropi_estado'] ?? '') !== 'cancelado') {
                return "No se pudo revisar la orden #{$orden} en Dropi: {$d['error']}";
            }
        } catch (Throwable $e) {
            error_log('[Dropi] revisar la orden ' . $orden . ': ' . $e->getMessage());
            return 'No se pudo revisar la orden en Dropi. Intenta de nuevo.';
        }
        return (new Pedido())->soltarOrdenDropi((int)$pedido['id'], $orden, $estado)
            ? null : 'El pedido cambió mientras tanto. Ciérralo y ábrelo otra vez.';
    }

    public function contadores()
    {
        $this->requireLogin();

        $pedidoModel   = new Pedido();
        $pedidosNuevos = $pedidoModel->contarNuevos();

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['pedidos_nuevos' => $pedidosNuevos]);
        exit();
    }

    private function requireLogin()
    {
        if (empty($_SESSION['usuario_id'])) {
            // Venía de un aviso al celular (?pedido=ID): al entrar, vuelve a ese pedido (ver AuthController::procesar)
            if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && ctype_digit((string)($_GET['pedido'] ?? '')) && (int)$_GET['pedido'] > 0) {
                $_SESSION['volver_a_pedido'] = ['id' => (int)$_GET['pedido'], 'wa' => (($_GET['wa'] ?? '') === '1')];
            }
            header("Location: " . BASE_URL . "/Auth/login");
            exit;
        }
    }

    /**
     * Crea la orden en Dropi para un pedido ya confirmado. Nunca debe
     * romper el cambio de estado: cualquier fallo queda guardado en
     * pedidos.dropi_sync_error para que el admin lo vea en el panel, y el
     * pedido local sigue su curso igual.
     *
     * Devuelve null cuando no aplicaba intentarlo (local, ya sincronizado,
     * o el producto no tiene dropi_product_id — no todo producto viene de
     * Dropi). Devuelve ['ok' => bool, 'error' => ?string, 'dropi_order_id' => ?int]
     * cuando sí se intentó, para que la respuesta AJAX lo muestre.
     */
    /**
     * Crea la orden en Dropi por el MCP (ver EnvioDropi). $forzar = el admin ya decidió
     * enviarlo aunque el cliente tenga pocas entregas (p. ej. ya pagó el envío). $reactivado = estaba
     * cancelado en el panel: su orden también pudo cancelarse en Dropi sin que el panel lo sepa todavía.
     */
    private function sincronizarDropi(int $pedidoId, bool $forzar = false, bool $reactivado = false): ?array
    {
        // Igual que la Conversions API: un pedido de prueba en local jamás
        // debe convertirse en un envío real a un proveedor.
        if (es_entorno_local()) return null;

        try {
            $pedidoModel = new Pedido();
            $pedido = $pedidoModel->obtenerPorId($pedidoId);
            if (!$pedido) return null;

            // Idempotencia: si ya tiene orden creada, no reintentar solo. Salvo que Dropi
            // la haya cancelado: volver a confirmar el pedido es pedir una nueva.
            if (!empty($pedido['dropi_order_id'])) {
                $cancelada = ($pedido['dropi_estado'] ?? '') === 'cancelado';
                if (!$cancelada && !$reactivado) return null;
                $error = $this->soltarOrdenCancelada($pedido, (string)$pedido['estado']);
                if ($error !== null && !$cancelada) return null; // su orden sigue viva: es la buena
                if ($error !== null) return ['ok' => false, 'error' => $error, 'dropi_order_id' => null];
                $pedido = $pedidoModel->obtenerPorId($pedidoId);
            }

            $productoModel = new Producto();
            $producto = $productoModel->obtenerPorId((int)$pedido['producto_id']);
            $dropiProductId = (int)($producto['dropi_product_id'] ?? 0);

            // Este producto no viene de Dropi: no es un error, es un no-op.
            // Con varios productos sigue: lineasDropiVarios() dice cuál falta por unir.
            if ($dropiProductId <= 0 && $pedido['productos_n'] <= 1) return null;

            // Reclama el pedido antes de tocar la red: un doble clic en
            // "Confirmar", o el fallback de funciones.js reintentando por un
            // fetch fallido, no debe poder crear dos órdenes en Dropi para
            // el mismo pedido. Si otra petición ya lo está sincronizando,
            // esta simplemente no hace nada.
            if (!$pedidoModel->reclamarSincronizacionDropi($pedidoId)) return null;

            try {
                if (!EnvioDropi::conectado()) {
                    $error = 'Dropi no está conectado: conéctalo en Seguimiento («Conectar actualización automática»).';
                    $pedidoModel->guardarDropiResultado($pedidoId, null, $error);
                    return ['ok' => false, 'error' => $error, 'dropi_order_id' => null];
                }

                $armado = $this->lineasDropi($pedido, $productoModel);
                if (!$armado['ok']) {
                    $pedidoModel->guardarDropiResultado($pedidoId, null, $armado['error']);
                    return ['ok' => false, 'error' => $armado['error'], 'dropi_order_id' => null];
                }
                $lineas = $armado['lineas'];

                $resultado = (new EnvioDropi())->enviar($pedido, $dropiProductId, $lineas, $forzar);
                $pedidoModel->guardarDropiResultado($pedidoId, $resultado['dropi_order_id'], $resultado['error']);

                return $resultado;
            } finally {
                // Se libera siempre: si crearOrden() sí tuvo éxito, el
                // dropi_order_id ya guardado bloquea cualquier reintento futuro
                // igual; si falló, esto es lo que permite reintentar después.
                $pedidoModel->liberarSincronizacionDropi($pedidoId);
            }
        } catch (Throwable $e) {
            error_log('[Dropi] Excepción sincronizando pedido ' . $pedidoId . ': ' . $e->getMessage());
            try {
                (new Pedido())->guardarDropiResultado($pedidoId, null, 'Error interno: ' . $e->getMessage());
            } catch (Throwable $e2) {
                // no-op: ya se logueó el error original
            }
            return ['ok' => false, 'error' => 'Error interno al sincronizar con Dropi.', 'dropi_order_id' => null];
        }
    }

    /**
     * Una línea por color con su variante de Dropi (o una sola si el producto es
     * SIMPLE en Dropi). @return array{ok: bool, lineas?: array, error?: string}
     */
    private function lineasDropi(array $pedido, Producto $productoModel): array
    {
        if ($pedido['productos_n'] > 1) return $this->lineasDropiVarios($pedido, $productoModel);

        // Mapa color => variation_id (solo tiene valores si el producto es
        // VARIABLE en Dropi; se llena al importarlo o al editarlo).
        $variacionesPorColor = [];
        foreach ($productoModel->obtenerColoresConVariacionDropi((int)$pedido['producto_id']) as $c) {
            $variacionesPorColor[$c['color']] = $c['dropi_variation_id'] !== null ? (int)$c['dropi_variation_id'] : null;
        }
        $esVariable = (bool)array_filter($variacionesPorColor, fn($v) => $v !== null);
        if (!$esVariable) {
            return ['ok' => true, 'lineas' => [['variation_id' => null, 'quantity' => max(1, (int)($pedido['cantidad_total'] ?? 1))]]];
        }
        $coloresPedido = (new PedidoColor())->obtenerPorPedido((int)$pedido['id']);
        if (empty($coloresPedido)) {
            return ['ok' => false, 'error' => 'El producto tiene colores en Dropi pero el pedido no tiene colores registrados.'];
        }
        $lineas = [];
        foreach ($coloresPedido as $item) {
            $variationId = $variacionesPorColor[$item['color']] ?? null;
            if (empty($variationId)) {
                return ['ok' => false, 'error' => "El color '{$item['color']}' no está unido a su variante de Dropi (edítalo en el producto)."];
            }
            $lineas[] = ['variation_id' => $variationId, 'quantity' => (int)$item['cantidad']];
        }
        return ['ok' => true, 'lineas' => $lineas];
    }

    /**
     * Las líneas de un pedido con varios productos (club), cada una con su producto de Dropi y su precio ya descontado.
     * Si algo no cuadra no se manda nada a medias: se dice qué arreglar.
     */
    private function lineasDropiVarios(array $pedido, Producto $productoModel): array
    {
        $lineas = [];
        $proveedores = [];
        $variantes = [];   // por producto: color => variante de Dropi
        foreach ((new Pedido())->items((int)$pedido['id']) as $i) {
            $id = (int)$i['producto_id'];
            $producto = $productoModel->obtenerPorId($id) ?: [];
            $dropiId = (int)($producto['dropi_product_id'] ?? 0);
            if ($dropiId <= 0) return ['ok' => false, 'error' => "«{$i['nombre']}» no está unido a un producto de Dropi. Únelo en el producto o crea la orden a mano."];
            $proveedores[(int)($producto['dropi_proveedor_id'] ?? 0)] = true;

            $variantes[$id] ??= array_filter(array_column($productoModel->obtenerColoresConVariacionDropi($id), 'dropi_variation_id', 'color'));
            $variante = (int)($variantes[$id][$i['color']] ?? 0);
            if ($variantes[$id] && $variante <= 0) return ['ok' => false, 'error' => "El color '{$i['color']}' de «{$i['nombre']}» no está unido a su variante de Dropi (edítalo en el producto)."];

            // El mismo producto en dos colores que Dropi no distingue va en una sola línea.
            $k = $dropiId . '-' . $variante;
            $lineas[$k] ??= ['id' => $dropiId, 'variation_id' => $variante ?: null, 'quantity' => 0, 'price' => (float)$i['precio']];
            $lineas[$k]['quantity'] += (int)$i['cantidad'];
        }
        if (count($proveedores) > 1) return ['ok' => false, 'error' => 'Los productos de este pedido ya no son del mismo proveedor: saldría en varios envíos. Crea las órdenes a mano en Dropi.'];
        return ['ok' => true, 'lineas' => EnvioDropi::repartir(array_values($lineas), (int)round((float)$pedido['precio_total']))];
    }

    /** Pedido + su producto de Dropi, para las acciones de «Envío en Dropi». */
    private function pedidoParaEnvio(int $id): array
    {
        $pedido = $id > 0 ? (new Pedido())->obtenerPorId($id) : null;
        if (!$pedido) return ['error' => 'Pedido no encontrado.'];
        $producto = (new Producto())->obtenerPorId((int)$pedido['producto_id']);
        $dropiProductId = (int)($producto['dropi_product_id'] ?? 0);
        if ($dropiProductId <= 0) return ['error' => 'El producto de este pedido no viene de Dropi.'];
        return ['pedido' => $pedido, 'dropi_product_id' => $dropiProductId];
    }

    private function json(array $datos): void
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    }

    /** GET: transportadoras de Dropi y oficinas conocidas del municipio del pedido. */
    public function opcionesEnvio()
    {
        $this->requireLogin();
        $p = $this->pedidoParaEnvio((int)($_GET['id'] ?? 0));
        if (isset($p['error'])) { $this->json(['ok' => false, 'error' => $p['error']]); return; }
        $pedido = $p['pedido'];
        $envio = new EnvioDropi();
        $this->json([
            'ok'              => true,
            'conectado'       => EnvioDropi::conectado(),
            'transportadoras' => EnvioDropi::conectado() ? $envio->transportadoras(!empty($_GET['refrescar'])) : [],
            'oficinas'        => EnvioDropi::oficinasDe((string)$pedido['municipio']),
            'elegida'         => [
                'transportadora_id' => (int)($pedido['dropi_transportadora_id'] ?? 0),
                'transportadora'    => (string)($pedido['dropi_transportadora'] ?? ''),
                'oficina'           => (string)($pedido['dropi_oficina'] ?? ''),
            ],
        ]);
    }

    /** GET: ¿el cliente recibe o devuelve, según Dropi? Sirve aunque el producto no sea de Dropi. */
    public function clienteDropi()
    {
        $this->requireLogin();
        $pedido = (new Pedido())->obtenerPorId((int)($_GET['id'] ?? 0));
        if (!$pedido) { $this->json(['ok' => false, 'error' => 'Pedido no encontrado.']); return; }
        try {
            $this->json((new EnvioDropi())->cliente((string)($pedido['telefono'] ?? '')));
        } catch (Throwable $e) {
            error_log('[Dropi] historial del cliente: ' . $e->getMessage());
            $this->json(['ok' => false, 'error' => 'No se pudo consultar el cliente en Dropi.']);
        }
    }

    /** POST: precio del envío por transportadora (quote_shipping). */
    public function cotizarEnvio()
    {
        $this->requireLogin();
        $this->requireCsrf();
        $p = $this->pedidoParaEnvio((int)($_POST['id'] ?? 0));
        if (isset($p['error'])) { $this->json(['ok' => false, 'error' => $p['error']]); return; }
        $armado = $this->lineasDropi($p['pedido'], new Producto());
        if (!$armado['ok']) { $this->json(['ok' => false, 'error' => $armado['error']]); return; }
        try {
            $this->json((new EnvioDropi())->cotizar($p['pedido'], $p['dropi_product_id'], $armado['lineas']));
        } catch (Throwable $e) {
            error_log('[Dropi] cotizar pedido: ' . $e->getMessage());
            $this->json(['ok' => false, 'error' => 'No se pudo cotizar con Dropi.']);
        }
    }

    /** POST: guarda la transportadora y la oficina elegidas (antes de crear la orden). */
    public function guardarEnvio()
    {
        $this->requireLogin();
        $this->requireCsrf();
        $p = $this->pedidoParaEnvio((int)($_POST['id'] ?? 0));
        if (isset($p['error'])) { $this->json(['ok' => false, 'error' => $p['error']]); return; }
        $pedido = $p['pedido'];
        if (!empty($pedido['dropi_order_id'])) {
            $this->json(['ok' => false, 'error' => 'La orden ya está creada en Dropi: cámbiala allá.']);
            return;
        }
        $transId = max(0, (int)($_POST['transportadora_id'] ?? 0));
        $transNombre = trim((string)($_POST['transportadora'] ?? ''));
        $oficina = trim(preg_replace('/\s+/', ' ', (string)($_POST['oficina'] ?? '')));
        if ($transId > 0) {
            // Solo una transportadora que Dropi de verdad tiene.
            $valida = null;
            foreach ((new EnvioDropi())->transportadoras() as $c) if ($c['id'] === $transId) $valida = $c;
            if (!$valida) { $this->json(['ok' => false, 'error' => 'Esa transportadora no está en la lista de Dropi.']); return; }
            $transNombre = $valida['nombre'];
        }
        $esOficina = ($pedido['tipo_entrega'] ?? '') === 'oficina';
        (new Pedido())->guardarEnvioDropi((int)$pedido['id'], $transId ?: null, $transNombre, $esOficina ? $oficina : null);
        if ($esOficina && $oficina !== '') EnvioDropi::recordarOficina((string)$pedido['municipio'], $oficina);

        // Ya confirmado y esperando (p. ej. por la oficina): se ofrece mandarlo ya.
        // Los retenidos por riesgo siguen con su propio botón «Ya pagó».
        $err = (string)($pedido['dropi_sync_error'] ?? '');
        $enviar = null;
        if (($pedido['estado'] ?? '') === 'confirmado' && $err !== ''
            && !str_starts_with($err, EnvioDropi::PREFIJO_RETENIDO) && !str_starts_with($err, EnvioDropi::PREFIJO_DUDA)) {
            $enviar = ['forzar' => str_ends_with($err, EnvioDropi::MARCA_AUTORIZADO) ? 1 : 0];
        }

        $this->json([
            'ok'       => true,
            'enviar'   => $enviar,
            'oficinas' => EnvioDropi::oficinasDe((string)$pedido['municipio']),
            'mensaje'  => 'Guardado. ' . ($transId ? 'Irá por ' . $transNombre : 'Transportadora automática')
                . ($esOficina && $oficina !== '' ? ' · oficina ' . $oficina : '') . '.',
        ]);
    }

    /** POST: quita una oficina mal escrita de la lista del municipio. */
    public function olvidarOficina()
    {
        $this->requireLogin();
        $this->requireCsrf();
        $p = $this->pedidoParaEnvio((int)($_POST['id'] ?? 0));
        if (isset($p['error'])) { $this->json(['ok' => false, 'error' => $p['error']]); return; }
        EnvioDropi::olvidarOficina((string)$p['pedido']['municipio'], (string)($_POST['oficina'] ?? ''));
        $this->json(['ok' => true, 'oficinas' => EnvioDropi::oficinasDe((string)$p['pedido']['municipio'])]);
    }
}
