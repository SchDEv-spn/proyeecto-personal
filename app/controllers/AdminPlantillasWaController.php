<?php

class AdminPlantillasWaController extends Controller
{
    public function index()
    {
        $this->requireLogin();

        $model      = new PlantillaWa();
        $plantillas = $model->keyedByEstado();

        // Órdenes de Dropi: tarjetas de resumen y vista con la que se abre la página.
        $ordenes    = new DropiOrden();
        $contadores = $ordenes->contadores();
        // En el PC abre sin filtro (todas las órdenes). El botón «Avisar» del celular pide ?vista=auto:
        // ahí sí se abre la cola de avisos, y si no hay nadie por avisar, todas.
        $vista = (string)($_GET['vista'] ?? '');
        if ($vista === 'auto') {
            $vista = $contadores['por_avisar'] > 0 ? 'por_avisar' : 'todas';
        } elseif (!in_array($vista, DropiOrden::VISTAS, true)) {
            $vista = 'todas';
        }

        // Productos de Dropi que aún no se emparejan con uno de la tienda (con una sugerencia por el nombre)
        // y los que ya se emparejaron, que el dueño puede corregir.
        $sinEmparejar    = $ordenes->productosSinEmparejar();
        $emparejados     = $ordenes->productosEmparejados();
        $productosTienda = ($sinEmparejar || $emparejados) ? $ordenes->productosTienda() : [];
        foreach ($sinEmparejar as &$s) $s['sugerido'] = DropiOrden::sugerirProducto($s['nombre'], $productosTienda);
        unset($s);

        $this->view('admin/plantillas_wa/index', [
            'sinEmparejar'      => $sinEmparejar,
            'emparejados'       => $emparejados,
            'productosTienda'   => $productosTienda,
            'plantillas'        => $plantillas,
            'contadores'        => $contadores,
            'ultimaImportacion' => $ordenes->ultimaImportacion(),
            'mcpUltima'         => $ordenes->ultimaActualizacionMcp(),
            'vistaInicial'      => $vista,
            'mcpConectado'      => (new DropiMcpAuth())->conectado(),
            'mcpError'          => $_SESSION['admin_dropi_mcp_error']   ?? null,
            'mcpSuccess'        => $_SESSION['admin_dropi_mcp_success'] ?? null,
        ]);
        unset($_SESSION['admin_dropi_mcp_error'], $_SESSION['admin_dropi_mcp_success']);
    }

    /**
     * Una página de órdenes de Dropi para la tabla de Seguimiento (DataTables en modo
     * servidor: el historial puede tener miles de filas). Las celdas salen ya escapadas;
     * 'datos' lleva lo que necesita el compositor de WhatsApp para armar el mensaje.
     */
    public function ordenesDropi()
    {
        $this->requireLogin();
        header('Content-Type: application/json; charset=utf-8');

        $ordenes = new DropiOrden();
        $pagina = $ordenes->listar([
            'vista'  => (string)($_GET['vista']  ?? 'todas'),
            'buscar' => (string)($_GET['buscar'] ?? ''),
            'desde'  => (string)($_GET['desde']  ?? ''),
            'hasta'  => (string)($_GET['hasta']  ?? ''),
            'estatus'        => (string)($_GET['estatus']        ?? ''),
            'transportadora' => (string)($_GET['transportadora'] ?? ''),
            'aviso'          => (string)($_GET['aviso']          ?? ''),
        ], (int)($_GET['start'] ?? 0), (int)($_GET['length'] ?? 25));

        $filas = [];
        $datos = [];
        foreach ($pagina['filas'] as $o) {
            [$fila, $dato] = $this->filaOrdenDropi($o);
            $filas[] = $fila;
            $datos[(int)$o['id']] = $dato;
        }

        // Club de clientes: a las entregadas les va su enlace personal en «Pedir foto» (si el club está encendido).
        $club    = new Club();
        $enlaces = $club->enlacesDe($pagina['filas']);
        if ($enlaces) {
            $regalo = $club->reglas()['regalo'];
            $meses  = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
            foreach ($enlaces as $id => $e) {
                $vence = strtotime($e['vence_at']);
                $datos[$id]['club'] = [
                    'enlace' => Club::baseEnlace() . $e['token'],
                    'regalo' => $regalo > 0 ? '$' . number_format($regalo, 0, ',', '.') : '',
                    'vence'  => (int)date('j', $vence) . ' de ' . $meses[(int)date('n', $vence)],
                ];
            }
        }

        echo json_encode([
            'draw'            => (int)($_GET['draw'] ?? 0),
            'recordsTotal'    => $pagina['total'],
            'recordsFiltered' => $pagina['filtrado'],
            'data'            => $filas,
            'datos'           => $datos,
            'contadores'      => $ordenes->contadores(),
            'opciones'        => $pagina['opciones'],
            'dias'            => $pagina['dias'],   // solo en la cola de avisos: cuántas órdenes por día
            'hoy'             => date('Y-m-d'),
        ], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    /**
     * Dice a qué producto de la tienda corresponde un producto de Dropi (o que no lo tiene) y lo
     * aplica a todas las órdenes ya importadas. producto_id: el id del producto, o "ninguno".
     * Sirve también para corregir un emparejamiento ya hecho: se vuelve a aplicar entero.
     */
    public function emparejarProducto()
    {
        $this->requireLogin();
        $this->requireCsrf();
        $this->soloPost();

        $eleccion = (string)($_POST['producto_id'] ?? '');
        if ($eleccion === 'ninguno')                            $pid = null;
        elseif (ctype_digit($eleccion) && (int)$eleccion > 0)   $pid = (int)$eleccion;
        else $this->responderJson(['ok' => false, 'error' => 'Elige tu producto, o "No lo tengo en mi tienda".']);

        $ordenes = new DropiOrden();
        if (!$ordenes->emparejarProducto((string)($_POST['dropi_id'] ?? ''), $pid)) {
            $this->responderJson(['ok' => false, 'error' => 'No encontré ese producto de Dropi o ese producto de tu tienda.']);
        }
        $this->responderJson(['ok' => true, 'pendientes' => count($ordenes->productosSinEmparejar())]);
    }

    /**
     * Deja constancia de un mensaje enviado (o de un "ya le avisé" por otro medio) a
     * una orden de Dropi: marca ese aviso en la orden —que es lo que la saca de
     * "Por avisar"— y, si hubo mensaje, lo anota en el registro de WhatsApp.
     */
    public function registrarAvisoDropi()
    {
        $this->requireLogin();
        $this->requireCsrf();
        header('Content-Type: application/json; charset=utf-8');

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            echo json_encode(['ok' => false, 'error' => 'Método no permitido']);
            exit;
        }

        $id     = (int)($_POST['orden_id'] ?? 0);
        $estado = trim((string)($_POST['estado'] ?? ''));
        $guia   = trim((string)($_POST['guia'] ?? ''));
        $solo   = !empty($_POST['solo_marcar']);
        $tipoNovedad = trim((string)($_POST['novedad_tipo'] ?? ''));

        $plantillas = ['nuevo', 'pago_anticipado', 'confirmado', 'enviado', 'en_reparto', 'en_oficina', 'recordatorio_oficina', 'ultimo_aviso_oficina', 'novedad', 'entregado', 'cancelado'];
        if (!in_array($estado, $plantillas, true)) {
            echo json_encode(['ok' => false, 'error' => 'Mensaje no reconocido']);
            exit;
        }

        $ordenes = new DropiOrden();
        $orden   = $ordenes->porId($id);
        // El mensaje llevaba el enlace del club: se abre el acceso. Va antes que el aviso para que, si falla, la orden
        // siga pendiente y se le pueda volver a escribir (el enlace es el mismo).
        if ($orden && !$solo && !empty($_POST['club'])) (new Club())->registrarEnvio($orden);
        if (!$orden || !$ordenes->registrarAviso($id, $estado, $guia, $tipoNovedad)) {
            echo json_encode(['ok' => false, 'error' => 'No encontré la orden']);
            exit;
        }

        if (!$solo) {
            (new WaMensajeLog())->registrar(
                (string)$orden['telefono'],
                trim($orden['nombre'] . ' ' . $orden['apellidos']),
                $estado,
                $_SESSION['usuario_nombre'] ?? 'Admin'
            );
        }

        echo json_encode(['ok' => true, 'contadores' => $ordenes->contadores()], JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * "Ya avisé a todos los de este día" (título de cada día de la cola): los marca como avisados sin enviar mensajes.
     * Recibe el día y los mismos filtros de la lista que se está viendo.
     */
    public function marcarAvisadosDia()
    {
        $this->requireLogin();
        $this->requireCsrf();
        $this->soloPost();

        $ordenes = new DropiOrden();
        $n = $ordenes->marcarAvisadosDelDia([
            'vista'          => (string)($_POST['vista'] ?? ''),
            'aviso'          => (string)($_POST['aviso'] ?? ''),
            'buscar'         => (string)($_POST['buscar'] ?? ''),
            'desde'          => (string)($_POST['desde'] ?? ''),
            'hasta'          => (string)($_POST['hasta'] ?? ''),
            'estatus'        => (string)($_POST['estatus'] ?? ''),
            'transportadora' => (string)($_POST['transportadora'] ?? ''),
        ], (string)($_POST['dia'] ?? ''));

        $this->responderJson(['ok' => true, 'marcadas' => $n, 'contadores' => $ordenes->contadores()]);
    }

    /* ───────────────  Clientes con devolución  ───────────────
     *
     * Quien devuelve un pedido le cuesta el flete de regreso al dueño. Cada devolución
     * que fue culpa del cliente lo deja marcado (una vez: "devolvió antes"; dos o más:
     * "reincidente"); el dueño puede decir que una devolución no fue culpa del cliente
     * y también marcar a mano a alguien. La marca se muestra en Seguimiento, en esta
     * pantalla y en los pedidos nuevos de la landing (listado, detalle y Telegram).
     */

    public function clientesRiesgo()
    {
        $this->requireLogin();
        $this->view('admin/plantillas_wa/clientes_riesgo', ['clientes' => (new DropiOrden())->clientesRiesgo()]);
    }

    public function marcarDevolucion()
    {
        $this->requireLogin();
        $this->requireCsrf();
        $this->soloPost();

        $ok = (new DropiOrden())->marcarDevolucion((int)($_POST['orden_id'] ?? 0), !empty($_POST['exenta']), (string)($_POST['nota'] ?? ''));
        $this->responderJson($ok ? ['ok' => true] : ['ok' => false, 'error' => 'No encontré esa devolución.']);
    }

    public function agregarClienteRiesgo()
    {
        $this->requireLogin();
        $this->requireCsrf();
        $this->soloPost();

        $ok = (new DropiOrden())->agregarClienteRiesgo((string)($_POST['telefono'] ?? ''), (string)($_POST['nombre'] ?? ''), (string)($_POST['nota'] ?? ''));
        $this->responderJson($ok ? ['ok' => true] : ['ok' => false, 'error' => 'Escribe un teléfono válido.']);
    }

    public function quitarClienteRiesgo()
    {
        $this->requireLogin();
        $this->requireCsrf();
        $this->soloPost();

        (new DropiOrden())->quitarClienteRiesgo((int)($_POST['id'] ?? 0));
        $this->responderJson(['ok' => true]);
    }

    private function soloPost(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->responderJson(['ok' => false, 'error' => 'Método no permitido']);
        }
    }

    private function responderJson(array $datos): void
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($datos, JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Celdas (HTML ya escapado) y datos del compositor de una orden de la tabla.
     *
     * @return array{0: array<string,string>, 1: array<string,mixed>}
     */
    private function filaOrdenDropi(array $o): array
    {
        $e = static fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
        $dias = static fn(int $n) => $n <= 0 ? 'hoy' : ($n === 1 ? 'ayer' : "hace {$n} días");

        $estado    = (string)$o['estado'];
        $etiquetas = DropiImport::ETIQUETAS;
        $siguiente = DropiOrden::siguienteAviso($o);
        $nombre    = trim($o['nombre'] . ' ' . $o['apellidos']);
        $diasEstado = (int)$o['dias_estado'];
        $diasPedido = (int)$o['dias_pedido'];

        // Producto con su variación (color): "Bolso en Cuero · Negro".
        $producto = [];
        foreach ($o['lineas'] as $l) {
            $texto = $e($l['producto']) . ($l['variacion'] !== '' ? ' <small class="seg-sub">' . $e($l['variacion']) . ($l['cantidad'] > 1 ? ' × ' . (int)$l['cantidad'] : '') . '</small>' : '');
            $producto[] = '<div>' . $texto . '</div>';
        }
        $productoHtml = $producto ? implode('', $producto) : $e($o['producto'] !== '' ? $o['producto'] : '—');

        // Cuánto lleva en este estado.
        if ($estado === 'en_oficina') {
            $tiempo = $diasEstado <= 0 ? 'Llegó hoy' : $diasEstado . ' día' . ($diasEstado === 1 ? '' : 's') . ' en oficina';
        } elseif ($estado === 'entregado') {
            $tiempo = 'Entregado ' . $dias($diasEstado);
        } elseif ($estado === 'devolucion') {
            $tiempo = 'Devolución ' . $dias($diasEstado);
        } elseif ($estado === 'cancelado') {
            $tiempo = 'Cancelado';
        } else {
            $tiempo = 'Pedido ' . $dias($diasPedido);
        }

        // Último mensaje enviado a esta orden.
        $avisos = [
            'aviso_enviado_at' => 'Guía enviada', 'aviso_oficina_at' => 'Avisado que llegó',
            'aviso_recordatorio_at' => 'Recordatorio enviado', 'aviso_ultimo_at' => 'Última oportunidad enviada',
            'aviso_entregado_at' => 'Foto pedida',
        ];
        $ultimoAviso = null;
        foreach ($avisos as $col => $texto) {
            if (!empty($o[$col]) && ($ultimoAviso === null || $o[$col] > $ultimoAviso[0])) $ultimoAviso = [$o[$col], $texto];
        }
        if ($ultimoAviso !== null) {
            $dAviso = (int)floor((strtotime(date('Y-m-d')) - strtotime(substr($ultimoAviso[0], 0, 10))) / 86400);
            $avisoHtml = '<small class="seg-sub">' . $e($ultimoAviso[1]) . ' ' . $dias($dAviso) . '</small>';
        } elseif ($estado === 'en_oficina') {
            $avisoHtml = '<small class="seg-sub" style="color:var(--red);font-weight:700">Sin aviso</small>';
        } elseif (in_array($estado, ['confirmado', 'enviado'], true) && trim((string)$o['guia']) !== '') {
            // Tiene guía y todavía no se le ha enviado al cliente: que se note en cualquier lista.
            $avisoHtml = '<small class="seg-sub" style="color:var(--red);font-weight:700">Guía sin enviar</small>';
        } else {
            $avisoHtml = '';
        }

        $insignias = '';
        if ($siguiente && $siguiente['estado'] === 'recordatorio_oficina') $insignias .= '<span class="seg-est seg-est--oficina seg-est--linea"><span class="seg-est__p" aria-hidden="true"></span>Toca recordatorio</span>';
        if ($siguiente && $siguiente['estado'] === 'ultimo_aviso_oficina')  $insignias .= '<span class="seg-est seg-est--urgente seg-est--linea"><span class="seg-est__p" aria-hidden="true"></span>Última oportunidad</span>';
        if (!empty($o['sin_actualizar'])) $insignias .= '<span class="seg-est seg-est--linea" title="No apareció en tus últimas descargas de Dropi"><span class="seg-est__p" aria-hidden="true"></span>Sin actualizar</span>';

        // Estado (propuesta C, 2026-12-18): el recorrido bodega → camión → oficina o casa → entregado, con la parada
        // actual grande, de color y latiendo; al lado, el estado en texto y lo que dice Dropi.
        [$recHtml, $recTexto, $recClase] = $this->recorrido($o);
        $estadoHtml = '<div class="seg-rec-fila">' . $recHtml . '<span class="seg-rec-fila__txt">'
            . '<b class="seg-est seg-est--' . $recClase . '">' . $e($recTexto) . '</b>'
            . '<small class="seg-sub">Dropi: ' . $e($o['estatus'] !== '' ? $o['estatus'] : '—') . '</small>'
            . ($o['novedad'] !== '' ? '<small class="seg-sub" style="color:var(--lilac-tx);font-weight:700">'
                . (isset(DropiOrden::NOVEDAD_ETIQUETAS[$o['novedad_tipo']]) ? $e(DropiOrden::NOVEDAD_ETIQUETAS[$o['novedad_tipo']]) . ': ' : '')
                . $e($o['novedad']) . '</small>' : '')
            . '</span></div>';

        $precioTxt = (float)$o['valor'] > 0 ? '$' . number_format((float)$o['valor'], 0, ',', '.') : '';

        $lugar = $e($o['municipio']) . ($o['departamento'] !== '' ? ' <small class="seg-sub">' . $e($o['departamento']) . '</small>' : '')
            . ($o['guia'] !== '' ? '<small class="seg-sub">Guía ' . $e($o['guia']) . '</small>' : '')
            . ($estado === 'devolucion' && (float)$o['flete_devolucion'] > 0
                ? '<small class="seg-sub" style="color:var(--red);font-weight:700">Flete de devolución $' . number_format((float)$o['flete_devolucion'], 0, ',', '.') . '</small>' : '');

        // Botón: el mensaje que toca, o "Mensaje" para abrir el compositor con cualquier plantilla.
        if ($siguiente) {
            $accion = '<button type="button" class="btn-primary" data-act="avisar" data-id="' . (int)$o['id'] . '"><i class="fab fa-whatsapp" aria-hidden="true"></i> ' . $e($siguiente['etiqueta']) . '</button>'
                . '<button type="button" class="btn-ghost seg-ya" data-act="ya" data-id="' . (int)$o['id'] . '" title="Márcalo si ya le avisaste por otro medio">Ya avisé</button>';
        } else {
            $accion = '<button type="button" class="btn-primary btn-primary--soft" data-act="avisar" data-id="' . (int)$o['id'] . '"><i class="fab fa-whatsapp" aria-hidden="true"></i> Mensaje</button>';
        }

        // Celular: la ficha muestra el nombre corto y qué toca decirle, con un punto que respira (sin el recorrido: el dueño lo quiere solo en PC)
        // (sin aviso pendiente, el mismo estado del PC).
        [$estCorto, $estClase] = $this->estadoCorto($o, $siguiente);
        if (!$siguiente) [$estCorto, $estClase] = [$recTexto, $recClase];   // sin aviso pendiente: lo mismo que el PC
        $corto = self::nombreCorto((string)$o['nombre'], (string)$o['apellidos']);
        $estMovil = '<span class="seg-est seg-est--' . $estClase . '"><span class="seg-est__p" aria-hidden="true"></span>' . $e($estCorto) . '</span>';
        $movilHtml = '<span class="seg-mov"><span class="ped-av" aria-hidden="true"></span><span class="seg-mov__txt"><span class="seg-mov__nombre">' . $e($corto !== '' ? $corto : 'Sin nombre') . '</span>' . $estMovil . '</span></span>';
        $accion .= '<button type="button" class="seg-wa-red" data-act="avisar" data-id="' . (int)$o['id'] . '" aria-label="Avisar a ' . $e($nombre !== '' ? $nombre : 'este cliente') . ' por WhatsApp"><i class="fab fa-whatsapp" aria-hidden="true"></i> Mensaje</button>';

        // Primer nombre y primer apellido para ahorrar espacio; el completo queda al pasar el mouse.
        $clienteHtml = $movilHtml . '<strong title="' . $e($nombre) . '">' . $e($corto !== '' ? $corto : 'Sin nombre') . '</strong><small class="seg-sub">' . $e($o['telefono']) . '</small>' . self::verClienteHtml((string)$o['telefono'])
            . riesgo_cliente_chip($o['riesgo'] ?? null)
            . '<span class="seg-m"><small class="seg-sub">' . $e($o['producto']) . ' · ' . $e($o['municipio']) . '</small>'
            . $estadoHtml . '<small class="seg-sub"><b>' . $e($tiempo) . '</b></small>' . $avisoHtml . $insignias . '</span>';

        $fila = [
            'DT_RowAttr' => ['data-id' => (int)$o['id']],   // en el celular se toca la ficha entera
            'dia'      => $o['estatus_desde'] ? substr((string)$o['estatus_desde'], 0, 10) : '',   // para agrupar la cola por día
            'cliente'  => $clienteHtml,
            'estado'   => $estadoHtml . $insignias,
            'tiempo'   => '<b>' . $e($tiempo) . '</b>' . $avisoHtml,
            'producto' => $productoHtml,
            'lugar'    => $lugar,
            'accion'   => $accion,
        ];

        $novedadTextos = DropiOrden::novedadTextos($o['novedad_tipo'] !== '' ? $o['novedad_tipo'] : 'otra', (string)$o['municipio'], $precioTxt);

        $transportadora = DropiOrden::transportadoraInfo((string)($o['transportadora'] ?? ''));

        $dato = [
            'ordenId'      => (int)$o['id'],
            'telefono'     => $o['telefono'],
            'nombre'       => $o['nombre'],
            'apellidos'    => $o['apellidos'],
            'producto'     => $o['producto'],
            'cantidad'     => (string)max(1, (int)$o['cantidad']),
            'precio'       => $precioTxt,
            'municipio'    => $o['municipio'],
            'departamento' => $o['departamento'],
            'tipoEntrega'  => $o['tipo_entrega'] !== '' ? $o['tipo_entrega'] : 'oficina',
            'transportadora' => $transportadora['nombre'] ?? '',
            'rastreoUrl'     => $transportadora['rastreo'] ?? '',
            'numeroGuia'   => $o['guia'],
            'estado'       => $siguiente ? $siguiente['estado'] : DropiOrden::plantillaPorDefecto($estado),
            'siguiente'    => $siguiente ? $siguiente['estado'] : null,
            // Para armar el mensaje: hasta cuándo puede recoger, y qué pasó + qué se le pide si hay novedad.
            'fechaLimite'  => $estado === 'en_oficina' ? DropiOrden::fechaLimite($o['estatus_desde']) : '',
            'novedadMotivo'   => $novedadTextos['motivo'],
            'novedadPeticion' => $novedadTextos['peticion'],
            // Para la tarjeta de «Avisando» del celular.
            'estCorto'     => $estCorto,
            'estClase'     => $estClase,
            'dia'          => $fila['dia'],
            'diasPedido'   => $diasPedido,
        ];
        // Con novedad, el mensaje deja elegir el motivo (las órdenes del MCP no lo traen): la tarjeta lleva las opciones ya armadas.
        if ($o['novedad'] !== '') {
            $dato['novedadTipo']     = $o['novedad_tipo'] !== '' ? $o['novedad_tipo'] : 'otra';
            $dato['novedadOpciones'] = DropiOrden::novedadOpciones((string)$o['municipio'], $precioTxt);
        }

        return [$fila, $dato];
    }

    /** Íconos de las cuatro paradas del recorrido: bodega, camión, oficina o casa, entregado. */
    private const RECORRIDO_ICONOS = [
        '<path d="M3 21V9l9-6 9 6v12"/><path d="M9 21v-6h6v6"/>',
        '<path d="M2 6h12v10H2z"/><path d="M14 10h4l3 3v3h-7"/><circle cx="6" cy="18" r="1.6"/><circle cx="17" cy="18" r="1.6"/>',
        '<path d="M3 11l9-7 9 7"/><path d="M5 10v10h14V10"/>',
        '<path d="M5 12l5 5 9-10"/>',
    ];

    /**
     * Recorrido de la orden (propuesta C que eligió el dueño, 2026-12-18): bodega → camión → oficina o casa →
     * entregado. Lo recorrido queda del color del estado y la parada actual va grande, rellena y latiendo.
     * Novedad: se queda en su parada, en morado. Devolución: rojo y punteado, de regreso. Cancelada: sin latido.
     *
     * @return array{0: string, 1: string, 2: string}  [html, texto del estado, clave de color .seg-est--*]
     */
    private function recorrido(array $o): array
    {
        $estado  = (string)$o['estado'];
        $reparto = clave_color((string)($o['estatus'] ?? '')) === 'enreparto';
        $novedad = trim((string)($o['novedad'] ?? '')) !== '' && !in_array($estado, ['entregado', 'cancelado', 'devolucion'], true);

        $mapa = [
            'confirmado' => [0, 'En bodega', 'confirmado'],
            'enviado'    => $reparto ? [2, 'En reparto', 'reparto'] : [1, 'En camino', 'enviado'],
            'en_oficina' => [2, 'En la oficina', 'oficina'],
            'entregado'  => [3, 'Entregado', 'entregado'],
            'devolucion' => [1, 'Devolución', 'urgente'],
            'cancelado'  => [0, 'Cancelado', 'urgente'],
        ];
        if (isset($mapa[$estado])) {
            [$paso, $texto, $clase] = $mapa[$estado];
        } else {
            // Sin clasificar: se muestra lo que dice Dropi ("Pendiente", "En transporte"); si ya salió de la bodega, va en camino.
            $est  = trim((string)($o['estatus'] ?? ''));
            $paso = $est !== '' && !preg_match('/pendiente|procesamiento|gu[ií]a|bodega origen/iu', $est) ? 1 : 0;
            $texto = $est === '' ? 'Sin clasificar'
                : mb_strtoupper(mb_substr($est, 0, 1, 'UTF-8'), 'UTF-8') . mb_strtolower(str_replace('_', ' ', mb_substr($est, 1, null, 'UTF-8')), 'UTF-8');
            $clase = 'otro';
        }
        if ($novedad) [$texto, $clase] = ['Novedad', 'novedad'];

        $atras = $estado === 'devolucion';
        $html = '<span class="seg-rec seg-est--' . $clase . ($atras ? ' is-atras' : '') . ($estado === 'cancelado' ? ' is-quieto' : '') . '" aria-hidden="true">';
        foreach (self::RECORRIDO_ICONOS as $i => $svg) {
            if ($i > 0) $html .= '<span class="seg-rec__l' . (($atras ? $i <= 2 : $i <= $paso) ? ' is-hecho' : '') . '"></span>';
            $cls = $i === $paso ? ' is-ahora' : (($atras ? $i <= 2 : $i < $paso) ? ' is-hecho' : '');
            $html .= '<span class="seg-rec__p' . $cls . '"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">' . $svg . '</svg></span>';
        }
        return [$html . '</span>', $texto, $clase];
    }

    /**
     * Primer nombre y primer apellido: "María Fernanda" + "Rodríguez Pérez" → "María Rodríguez". Si todo vino en el
     * nombre, con cuatro palabras o más se toma la penúltima (el primer apellido); con menos, la última.
     */
    /** «Ver cliente»: enlace a la ficha del CRM (solo en el PC; en el celular la ficha se toca entera). Vacío si el teléfono no sirve. */
    private static function verClienteHtml(string $telefono): string
    {
        $t = ConsultaPedidos::normalizarTelefono($telefono);
        return $t === null ? '' : '<small class="seg-sub"><a class="seg-vercli" href="' . BASE_URL . '/AdminClientes/telefono/' . $t . '">Ver cliente</a></small>';
    }

    private static function nombreCorto(string $nombre, string $apellidos): string
    {
        $part = ['de', 'del', 'la', 'las', 'los', 'y', 'da'];
        $esPart = static fn(string $w): bool => in_array(mb_strtolower($w, 'UTF-8'), $part, true);
        $n = preg_split('/\s+/u', trim($nombre), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $a = preg_split('/\s+/u', trim($apellidos), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (!$n) { $n = $a; $a = []; }
        if (!$n) return '';
        if (!$a) {
            // Todo vino en el nombre: con cuatro palabras o más el primer apellido es la penúltima; con menos, la última.
            $c = count($n);
            if ($c === 1) return $n[0];
            $a = [$n[$c >= 4 ? $c - 2 : $c - 1]];
            $n = array_slice($n, 0, $c >= 4 ? $c - 2 : $c - 1);
        }
        // Dropi a veces corta dentro de un apellido compuesto ("Brayan De" | "La Cruz…"): las partículas van con el apellido.
        $pre = [];
        for ($i = count($n) - 1; $i > 0 && $esPart($n[$i]); $i--) array_unshift($pre, $n[$i]);
        $ap = [];
        foreach ($a as $w) { $ap[] = $w; if (!$esPart($w)) break; }
        return trim($n[0] . ' ' . implode(' ', array_merge($pre, $ap)));
    }

    /**
     * Texto corto y clase de color del estado para la ficha del celular: lo que toca decirle
     * si falta un aviso ("Ya salió", "Hoy llega"…), o el estado de la orden si no falta nada.
     *
     * @return array{0:string,1:string}  [texto, clave de color .seg-est--*]
     */
    private function estadoCorto(array $o, ?array $siguiente): array
    {
        if ($siguiente) {
            if ($siguiente['estado'] === 'novedad') {
                $tipo = (string)($o['novedad_tipo'] ?? '');
                $et = ($tipo !== '' && $tipo !== 'otra' && isset(DropiOrden::NOVEDAD_ETIQUETAS[$tipo])) ? ' · ' . mb_strtolower(DropiOrden::NOVEDAD_ETIQUETAS[$tipo]) : '';
                return ['Novedad' . $et, 'novedad'];
            }
            $textos = [
                'enviado'              => ['Ya salió', 'enviado'],
                'en_reparto'           => ['Hoy llega', 'reparto'],
                'en_oficina'           => ['Llegó a la oficina', 'oficina'],
                'recordatorio_oficina' => ['Recordatorio', 'oficina'],
                'ultimo_aviso_oficina' => ['Última oportunidad', 'urgente'],
                'entregado'            => ['Pedir foto', 'entregado'],
            ];
            if (isset($textos[$siguiente['estado']])) return $textos[$siguiente['estado']];
        }
        $estado = (string)$o['estado'];
        if (trim((string)($o['novedad'] ?? '')) !== '' && !in_array($estado, ['entregado', 'cancelado', 'devolucion'], true)) return ['Novedad', 'novedad'];
        $textos = [
            'confirmado' => ['Confirmado', 'confirmado'],
            'enviado'    => ['En camino', 'enviado'],
            'en_oficina' => ['En oficina', 'oficina'],
            'entregado'  => ['Entregado', 'entregado'],
            'cancelado'  => ['Cancelado', 'urgente'],
            'devolucion' => ['Devolución', 'urgente'],
        ];
        return $textos[$estado] ?? [DropiImport::ETIQUETAS[$estado] ?? 'Sin clasificar', 'otro'];
    }

    /* ───────────────  Importar órdenes desde la exportación de Dropi  ───────────────
     *
     * Tres pasos: subir el Excel → vista previa (qué entra, qué se actualiza, a qué
     * producto de la tienda corresponde cada producto de Dropi) → importar. La lógica
     * está en DropiImport; aquí solo se valida el archivo y se pasan los datos a la vista.
     */

    private const DROPI_MAX_BYTES = 8 * 1024 * 1024;

    public function importarDropi()
    {
        $this->requireLogin();
        $this->vistaImportarDropi(['paso' => 'subir']);
    }

    public function importarDropiVista()
    {
        $this->requireLogin();
        $this->requireCsrf();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . BASE_URL . '/AdminPlantillasWa/importarDropi');
            exit;
        }

        $archivo = $_FILES['archivo'] ?? null;
        $error = $this->validarArchivoDropi($archivo);
        if ($error !== null) {
            $this->vistaImportarDropi(['paso' => 'subir', 'errores' => [$error]]);
            return;
        }

        $import = new DropiImport();
        try {
            $lectura = $import->leerArchivo($archivo['tmp_name']);
        } catch (\RuntimeException $e) {
            $this->vistaImportarDropi(['paso' => 'subir', 'errores' => [$e->getMessage()]]);
            return;
        }
        if (empty($lectura['ordenes'])) {
            $this->vistaImportarDropi(['paso' => 'subir', 'errores' => [
                'El archivo no trae ninguna orden. Revisa que sea la descarga de órdenes de Dropi y que el rango de fechas tenga pedidos.',
            ]]);
            return;
        }

        $lectura['archivo'] = mb_substr(basename((string)$archivo['name']), 0, 120);
        $_SESSION['dropi_import_token'] = $import->guardarTemporal($lectura);

        $productosDropi = $import->productosDeDropi($lectura['ordenes']);
        $mapaProductos  = $import->mapaProductos(array_keys($productosDropi));
        $this->vistaImportarDropi([
            'paso'           => 'previa',
            'token'          => $_SESSION['dropi_import_token'],
            'previa'         => $import->procesar($lectura['ordenes'], false),
            'omitidas'       => $lectura['omitidas'],
            'productosDropi' => $productosDropi,
            'mapa'           => $mapaProductos,
            'locales'        => $import->productosLocales(),
            'sugerencias'    => $this->sugerenciasDeProductos($productosDropi, $mapaProductos),
            'nombreArchivo'  => mb_substr(basename((string)$archivo['name']), 0, 80),
        ]);
    }

    public function importarDropiConfirmar()
    {
        $this->requireLogin();
        $this->requireCsrf();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: ' . BASE_URL . '/AdminPlantillasWa/importarDropi');
            exit;
        }

        $token    = (string)($_POST['token'] ?? '');
        $esperado = (string)($_SESSION['dropi_import_token'] ?? '');
        $import   = new DropiImport();
        $lectura  = ($esperado !== '' && hash_equals($esperado, $token)) ? $import->leerTemporal($token) : null;

        if ($lectura === null) {
            $this->vistaImportarDropi(['paso' => 'subir', 'errores' => [
                'La vista previa venció o ya se importó. Sube el archivo de nuevo.',
            ]]);
            return;
        }

        $eleccion = [];
        $nombres  = [];
        foreach ($import->productosDeDropi($lectura['ordenes']) as $dropiId => $p) {
            $nombres[$dropiId]  = $p['nombre'];
            $eleccion[$dropiId] = (int)($_POST['producto'][$dropiId] ?? 0);
        }

        try {
            $import->guardarMapa($eleccion, $nombres);
            $resultado = $import->procesar($lectura['ordenes'], true, (string)($lectura['archivo'] ?? ''), (string)($_SESSION['usuario_nombre'] ?? 'Admin'));
        } catch (\Throwable $e) {
            error_log('[importarDropi] ' . $e->getMessage());
            $this->vistaImportarDropi(['paso' => 'subir', 'errores' => [
                'No se pudo importar y no se guardó nada. Intenta de nuevo; si sigue fallando, avísame.',
            ]]);
            return;
        }

        $import->borrarTemporal($token);
        unset($_SESSION['dropi_import_token']);

        // Los pedidos de la landing toman el estado de su orden.
        $resultado['pedidos'] = DropiPedidosSync::ejecutarSinRomper();

        $this->vistaImportarDropi([
            'paso'       => 'resultado',
            'resultado'  => $resultado,
            'omitidas'   => $lectura['omitidas'],
            'contadores' => (new DropiOrden())->contadores(),
        ]);
    }

    /**
     * Para los productos de Dropi que todavía no se emparejan: cuál de la tienda se parece (ver
     * DropiOrden::sugerirProducto). Llega preseleccionado en la vista previa; el dueño lo confirma.
     *
     * @param  array<string, array{nombre: string}> $productosDropi
     * @param  array<string, ?int>                  $mapa
     * @return array<string, int>
     */
    private function sugerenciasDeProductos(array $productosDropi, array $mapa): array
    {
        $pendientes = array_filter($productosDropi, static fn($p, $id) => ($mapa[$id] ?? null) === null, ARRAY_FILTER_USE_BOTH);
        if (!$pendientes) return [];

        $tienda = (new DropiOrden())->productosTienda();
        $out = [];
        foreach ($pendientes as $id => $p) {
            $sugerido = DropiOrden::sugerirProducto($p['nombre'], $tienda);
            if ($sugerido !== null) $out[$id] = $sugerido;
        }
        return $out;
    }

    /** @return string|null  mensaje de error, o null si el archivo es utilizable */
    private function validarArchivoDropi(?array $archivo): ?string
    {
        if (!$archivo || ($archivo['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return 'Elige el archivo Excel que descargaste de Dropi.';
        }
        if ($archivo['error'] === UPLOAD_ERR_INI_SIZE || $archivo['error'] === UPLOAD_ERR_FORM_SIZE
            || (int)$archivo['size'] > self::DROPI_MAX_BYTES) {
            return 'El archivo es demasiado grande. Descarga un rango de fechas más corto.';
        }
        if ($archivo['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($archivo['tmp_name'])) {
            return 'No se pudo subir el archivo. Intenta de nuevo.';
        }
        if (strtolower(pathinfo((string)$archivo['name'], PATHINFO_EXTENSION)) !== 'xlsx') {
            return 'El archivo tiene que ser un Excel .xlsx (la descarga de órdenes de Dropi).';
        }
        // Un .xlsx es un zip: empieza por "PK".
        $h = @fopen($archivo['tmp_name'], 'rb');
        $firma = $h ? fread($h, 2) : '';
        if ($h) fclose($h);
        if ($firma !== 'PK') {
            return 'El archivo no es un Excel .xlsx válido.';
        }
        return null;
    }

    private function vistaImportarDropi(array $datos): void
    {
        $this->view('admin/plantillas_wa/importar_dropi', $datos);
    }

    private function requireLogin(): void
    {
        if (empty($_SESSION['usuario_id'])) {
            header('Location: ' . BASE_URL . '/Auth/login');
            exit;
        }
    }
}
