<?php

/**
 * "Actualizar ahora" de Seguimiento y cron_dropi_mcp_sync.php: trae de Dropi, por su
 * conector MCP, las órdenes de los últimos 30 días y
 *   - a las que YA están guardadas les pone al día estatus y guía (DropiOrden::
 *     actualizarEstadoDesdeMcp — solo esos dos campos, nunca novedad/dinero/departamento);
 *   - a las NUEVAS las crea con lo que el MCP trae (DropiImport::ordenDesdeMcp + procesar,
 *     las mismas reglas del Excel: estado, avisos ya enviados, producto de la tienda…).
 * Así no hace falta subir el Excel todos los días. El Excel sigue siendo la fuente completa:
 * trae lo que el MCP no (texto de la novedad, último movimiento, costo/flete/comisión/
 * ganancia, departamento) y al subirlo completa estas órdenes sin duplicarlas.
 *
 * Al consultar un número no se hace todo esto: solo se pone al día lo de ese cliente (alDia).
 *
 * De paso, los pedidos de la landing toman el estado de su orden (DropiPedidosSync).
 *
 * Llama a Dropi directo (DropiMcpCliente), sin un modelo de lenguaje en medio: los nombres
 * y teléfonos de los clientes llegan tal cual.
 */
class DropiMcpSync
{
    /** Los mismos ~30 días que se descargan del Excel: cualquier orden con entrega pendiente cabe. */
    private const DIAS_VENTANA = 30;

    private const POR_PAGINA = 100;
    private const MAX_PAGINAS = 20;

    /**
     * Tope de órdenes nuevas por corrida: cada una es una consulta get_order (~0,6 s) y el botón corre dentro
     * de una petición web con su límite de tiempo. El resto entra en la siguiente corrida.
     */
    private const MAX_NUEVAS = 30;

    /** Al consultar un número no se vuelve a preguntar por una orden que se vio hace menos de esto. */
    public const SEGUNDOS_AL_DIA = 60;

    /** Si Dropi falló hace menos de esto, las consultas no lo reintentan (el botón "Actualizar ahora" sí). */
    private const SEGUNDOS_TRAS_FALLO = 60;
    private const CLAVE_FALLO = 'dropi_mcp_ultimo_fallo';

    /**
     * La actualización que se dispara sola al consultar un número (Seguimiento y la consulta de las vendedoras):
     * le pregunta a Dropi SOLO por las órdenes en curso de ese teléfono o guía. La general la hacen el cron y el botón.
     *
     * Si ese número no tiene ninguna orden en curso guardada puede ser un pedido nuevo, y Dropi no deja pedirlo sin su
     * ID: ahí sí se trae la lista completa (salvo que esté recién traída).
     *
     * @return array{ok: bool, cambio?: bool, completa?: bool, error?: string}  completa: se trajo la lista entera
     */
    public function alDia(string $numero): array
    {
        $ajustes = new AppSettings();
        if (!(new DropiMcpAuth())->conectado()) return ['ok' => false, 'error' => 'Dropi en vivo no está conectado.'];
        if (time() - (int)$ajustes->get(self::CLAVE_FALLO, '0') < self::SEGUNDOS_TRAS_FALLO) {
            return ['ok' => false, 'error' => 'Dropi no respondió hace un momento.'];
        }
        try {
            $ordenes = (new DropiOrden())->enCursoDeNumero($numero);
            $r = $ordenes ? $this->actualizarOrdenes($ordenes) : null;
            if ($r === null) $r = $this->completaSiHaceFalta();
        } catch (Throwable $e) {
            error_log('[DropiMcpSync] al consultar: ' . $e->getMessage());
            $r = ['ok' => false, 'error' => 'No se pudo actualizar desde Dropi.'];
        }
        if (!$r['ok'] && empty($r['ocupado'])) $ajustes->set(self::CLAVE_FALLO, (string)time());
        return $r;
    }

    /**
     * Pone al día estas órdenes con un get_order por cada una.
     *
     * @param  array<int, array{dropi_id: string, hace: ?int}> $ordenes
     * @return array|null null si Dropi no dio el estado de alguna (hay que ir por la lista completa)
     */
    private function actualizarOrdenes(array $ordenes): ?array
    {
        $viejas = array_filter($ordenes, fn($o) => $o['hace'] === null || (int)$o['hace'] >= self::SEGUNDOS_AL_DIA);
        if (!$viejas) return ['ok' => true, 'cambio' => false];

        $tok = (new DropiMcpAuth())->tokenVigente();
        if (!$tok['ok']) return ['ok' => false, 'error' => $tok['error']];
        $cliente = new DropiMcpCliente($tok['token']);
        $modelo = new DropiOrden();
        $cambio = false;
        $falta = false;
        foreach ($viejas as $o) {
            $d = $cliente->llamar('get_order', ['id' => (string)$o['dropi_id']]);
            if (!$d['ok'] && strpos($d['error'] ?? '', 'Dropi rechazó') === false) return $d;
            $datos = (array)($d['datos'] ?? []);
            if (!isset($datos['status']) && is_array($datos['order'] ?? null)) $datos = $datos['order'];
            $estatus = is_string($datos['status'] ?? null) ? trim($datos['status']) : '';
            if ($estatus === '') { $falta = true; continue; }
            $guia = is_scalar($datos['tracking_code'] ?? null) ? (string)$datos['tracking_code'] : '';
            if ($modelo->actualizarEstadoDesdeMcp((string)$o['dropi_id'], $estatus, $guia) === 'actualizada') $cambio = true;
        }
        if ($cambio) DropiPedidosSync::ejecutarSinRomper(); // el pedido de la landing toma el estado de su orden
        return $falta ? null : ['ok' => true, 'cambio' => $cambio];
    }

    private function completaSiHaceFalta(): array
    {
        $hace = (new DropiOrden())->segundosDesdeMcp();
        if ($hace !== null && $hace < self::SEGUNDOS_AL_DIA) return ['ok' => true, 'cambio' => true];
        $r = $this->ejecutar(null, self::SEGUNDOS_AL_DIA);
        if (!$r['ok']) return $r;
        return ['ok' => true, 'completa' => true, 'cambio' => !empty($r['reciente']) || ($r['nuevas'] ?? 0) > 0 || ($r['actualizadas'] ?? 0) > 0];
    }

    /**
     * Al final se pone al día el estado de los pedidos de la landing (DropiPedidosSync); 'pedidos' es cuántos
     * cambiaron de estado, o null si eso falló (las órdenes quedan actualizadas igual).
     *
     * Solo corre una a la vez (DropiOrden::tomarTurnoMcp). Con $siPasaronSegundos > 0 no hace nada si ya se actualizó
     * hace menos de eso, p. ej. porque la que estaba corriendo acaba de terminar.
     *
     * @return array{ok: bool, error?: string, ocupado?: bool, reciente?: bool, total?: int, nuevas?: int, actualizadas?: int, iguales?: int, omitidas?: int, pendientes?: int, pedidos?: ?int, sin_clasificar?: array<string,int>}
     */
    public function ejecutar(?DropiMcpCliente $cliente = null, int $siPasaronSegundos = 0): array
    {
        set_time_limit(280);

        $turno = new DropiOrden();
        if (!$turno->tomarTurnoMcp(45)) {
            return ['ok' => false, 'ocupado' => true, 'error' => 'Ya hay una actualización de Dropi en curso. Espera un momento.'];
        }
        try {
            if ($siPasaronSegundos > 0) {
                $hace = $turno->segundosDesdeMcp();
                if ($hace !== null && $hace < $siPasaronSegundos) return ['ok' => true, 'reciente' => true];
            }
            $r = $this->sincronizar($cliente);
            // Desde la consola solo corre el cron: se anota para que Configuración avise si dejó de correr.
            if (PHP_SAPI === 'cli') { (new AppSettings())->set('dropi_cron_ultima', date('Y-m-d H:i:s')); }
            return $r;
        } finally {
            $turno->soltarTurnoMcp();
        }
    }

    private function sincronizar(?DropiMcpCliente $cliente): array
    {
        if ($cliente === null) {
            $tok = (new DropiMcpAuth())->tokenVigente();
            if (!$tok['ok']) return ['ok' => false, 'error' => $tok['error']];
            $cliente = new DropiMcpCliente($tok['token']);
        }

        $lista = $this->traerOrdenes($cliente);
        if (!$lista['ok']) return $lista;
        $filas = $lista['ordenes'];

        $ordenModel = new DropiOrden();
        $existentes = $ordenModel->idsExistentes(array_keys($filas));

        $conteo = ['actualizadas' => 0, 'iguales' => 0, 'omitidas' => 0];
        $nuevasFilas = [];
        foreach ($filas as $id => $f) {
            if (isset($existentes[$id])) {
                $r = $ordenModel->actualizarEstadoDesdeMcp($id, (string)($f['status'] ?? ''), (string)($f['tracking_code'] ?? ''));
                $conteo[$r === 'actualizada' ? 'actualizadas' : ($r === 'igual' ? 'iguales' : 'omitidas')]++;
            } else {
                $nuevasFilas[$id] = $f;
            }
        }

        $nuevas = $this->crearNuevas($cliente, $nuevasFilas, $conteo['omitidas']);
        if (!$nuevas['ok']) return $nuevas;

        $total = count($filas);
        if ($total > 0) {
            $ordenModel->registrarImportacion('cron-mcp', 'via-mcp', $total, $nuevas['creadas'], $conteo['actualizadas'], $conteo['iguales']);
        }

        $pedidos = DropiPedidosSync::ejecutarSinRomper();

        // Sin vista previa (como la del Excel), los estatus que Seguimiento no conoce se avisan aquí: esas órdenes
        // quedan "Sin clasificar" y fuera de las listas de avisos hasta que se decida qué estado les toca.
        $sinClasificar = [];
        foreach ($filas as $f) {
            $st = mb_strtoupper(trim((string)($f['status'] ?? '')), 'UTF-8');
            if (DropiImport::estatusSinClasificar($st)) $sinClasificar[$st] = ($sinClasificar[$st] ?? 0) + 1;
        }

        return ['ok' => true, 'total' => $total, 'nuevas' => $nuevas['creadas'], 'pendientes' => $nuevas['pendientes'], 'pedidos' => $pedidos, 'sin_clasificar' => $sinClasificar] + $conteo;
    }

    /**
     * Todas las órdenes de la ventana, páginas de 100 hasta agotarlas.
     *
     * @return array{ok: bool, error?: string, ordenes?: array<string, array<string,string>>}  indexadas por ID de Dropi
     */
    private function traerOrdenes(DropiMcpCliente $cliente): array
    {
        $desde = date('Y-m-d', strtotime('-' . self::DIAS_VENTANA . ' days'));
        $hasta = date('Y-m-d', strtotime('+1 day')); // mañana: no depender de la zona horaria del servidor

        $ordenes = [];
        for ($pagina = 0; $pagina < self::MAX_PAGINAS; $pagina++) {
            $r = $cliente->llamar('list_orders', [
                'from' => $desde, 'until' => $hasta,
                'result_number' => self::POR_PAGINA, 'start' => $pagina * self::POR_PAGINA,
            ]);
            if (!$r['ok']) return $r;

            $items = (array)($r['datos']['items'] ?? []);
            foreach ($items as $it) {
                $id = (string)preg_replace('/\D+/', '', (string)($it['order_id'] ?? ''));
                if ($id !== '') $ordenes[$id] = $it;
            }
            if (count($items) < self::POR_PAGINA) break;
        }
        return ['ok' => true, 'ordenes' => $ordenes];
    }

    /**
     * Crea las órdenes que todavía no están guardadas: pide el detalle (productos) de cada una
     * y las pasa por el mismo importador del Excel. Una que no trae teléfono válido (no hay a
     * quién avisar) se cuenta como omitida; una cuyo detalle falló o pasa del tope queda
     * pendiente para la siguiente corrida.
     *
     * @param  array<string, array<string,string>> $filas
     * @return array{ok: bool, error?: string, creadas?: int, pendientes?: int}
     */
    private function crearNuevas(DropiMcpCliente $cliente, array $filas, int &$omitidas): array
    {
        if (!$filas) return ['ok' => true, 'creadas' => 0, 'pendientes' => 0];

        // Las más recientes primero: si hay que dejar algunas para la siguiente corrida, que sean las más viejas.
        uasort($filas, fn($a, $b) => strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? '')));

        $import = new DropiImport();
        $armadas = [];
        $pendientes = 0;
        foreach ($filas as $id => $f) {
            if (!$import->telefonoValido((string)($f['customer_phone'] ?? ''))) { $omitidas++; continue; }
            if (count($armadas) >= self::MAX_NUEVAS) { $pendientes++; continue; }

            $d = $cliente->llamar('get_order', ['id' => (string)$id]);
            if (!$d['ok']) {
                // Si ni la primera responde, es la conexión y no esa orden: que se vea el error.
                if (!$armadas && $pendientes === 0 && $this->esFalloDeConexion($d['error'] ?? '')) return $d;
                $pendientes++;
                continue;
            }

            $o = $import->ordenDesdeMcp($f, $d['datos']);
            if ($o === null) { $omitidas++; continue; }
            $armadas[] = $o;
        }

        $creadas = 0;
        if ($armadas) {
            $res = $import->procesar($armadas, true, 'via-mcp', 'cron-mcp', false);
            $creadas = (int)$res['conteo']['nuevo'];
        }
        return ['ok' => true, 'creadas' => $creadas, 'pendientes' => $pendientes];
    }

    private function esFalloDeConexion(string $error): bool
    {
        return strpos($error, 'No se pudo conectar') !== false || strpos($error, 'HTTP 401') !== false;
    }
}
