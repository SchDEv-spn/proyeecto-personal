<?php

/**
 * La tienda pública del Club de clientes: /club/<token>[/producto/<id>|/pedido|/agregar|/cantidad|/confirmar].
 * El enlace personal es la llave. /club/vista es la misma tienda para el dueño, con su sesión del panel.
 *
 * No hay token CSRF a propósito: el enlace ya es un secreto que otro sitio no conoce, y la sesión se pierde en algunos
 * navegadores de las apps (Facebook, Instagram), donde el cliente no podría ni agregar un producto.
 * Tampoco se limita por IP: son 128 bits al azar, y en la red del celular muchos clientes comparten la misma IP.
 */
class ClubController extends Controller
{
    private ClubTienda $tienda;
    private array $acceso;
    private string $base;

    public function index()
    {
        $this->cerrado();
    }

    public function abrir(string $token = '', string $accion = '', string $dato = '')
    {
        // Datos del cliente: ni cachés ni buscadores, y la dirección (que es la llave) no viaja a otros sitios.
        header('Cache-Control: no-store, max-age=0');
        header('X-Robots-Tag: noindex, nofollow');
        header('Referrer-Policy: no-referrer');

        $this->tienda = new ClubTienda();
        $delPanel = isset($_SESSION['usuario_id']);
        if ($token === 'vista') {
            if (!$delPanel) $this->cerrado();
            $acceso = $this->tienda->accesoVista($_SESSION['club_vista'] ?? []);
        } else {
            $acceso = $this->tienda->acceso($token);
        }
        if (!$acceso) $this->cerrado();
        $this->acceso = $acceso;
        $this->base   = BASE_URL . '/club/' . $token;

        $post = $_SERVER['REQUEST_METHOD'] === 'POST';
        if (in_array($accion, ['agregar', 'cantidad', 'confirmar'], true)) {
            if (!$post) $this->ir($accion === 'agregar' ? '' : '/pedido');
            $this->{$accion}();
            return;
        }

        // Cuenta como visita solo si la abre una persona: no el dueño, ni el robot que arma la vista previa en WhatsApp,
        // ni la recarga de la misma pantalla al agregar un producto.
        $robot = preg_match('/whatsapp|facebookexternalhit|bot|crawler|spider|preview/i', (string)($_SERVER['HTTP_USER_AGENT'] ?? 'bot'));
        if (!$delPanel && !$robot && ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') !== 'fetch') $this->tienda->registrarVisita($acceso['id']);

        if ($accion === 'producto') $this->producto((int)$dato);
        elseif ($accion === 'pedido') $this->pedido();
        elseif ($accion === '') $this->pintar('tienda', ['productos' => $this->tienda->productos()]);
        else $this->ir('');
    }

    /* ─────────────────────────────  Pantallas  ───────────────────────────── */

    private function producto(int $id, string $aviso = ''): void
    {
        $p = $this->tienda->productos()[$id] ?? null;
        if (!$p) $this->ir('');
        $this->pintar('producto', ['p' => $p, 'fotos' => $this->tienda->fotos($id), 'aviso' => $aviso]);
    }

    /** @param array<string,string> $falta  lo que faltó al confirmar */
    private function pedido(array $falta = [], string $aviso = ''): void
    {
        $incompleta = ClubTienda::faltaEntrega($this->acceso['entrega']) !== [];
        $this->pintar('pedido', ['falta' => $falta, 'aviso' => $aviso, 'editar' => $incompleta || !empty($_REQUEST['cambiar']) || $falta]);
    }

    private function pintar(string $vista, array $datos): void
    {
        $this->view('club/' . $vista, $datos + [
            'a' => $this->acceso, 'base' => $this->base, 'cuentas' => $this->tienda->cuentas($this->acceso), 'reglas' => $this->tienda->reglas(),
        ]);
    }

    /** La misma página para todo lo que no abre: no se dice si el enlace existió. */
    private function cerrado(): void
    {
        $this->notFound('Este enlace no está disponible. Escríbenos por WhatsApp y te ayudamos.');
    }

    /* ─────────────────────────────  Acciones  ───────────────────────────── */

    private function agregar(): void
    {
        $id = (int)($_POST['producto'] ?? 0);
        try {
            $this->guardar('carrito', $this->tienda->agregar($this->acceso['carrito'], $id, is_string($_POST['color'] ?? null) ? $_POST['color'] : ''));
        } catch (InvalidArgumentException $e) {
            $this->producto($id, $e->getMessage());
            return;
        }
        // Desde la tienda se queda en la tienda, a la altura del mismo producto; desde la ficha pasa a «Tu pedido».
        $this->ir(($_POST['desde'] ?? '') === 'tienda' ? '#p-' . $id : '/pedido');
    }

    /** Los botones − y +: valor = "<línea>:<cantidad>". Van en el mismo formulario que la entrega, así que de paso se guarda lo escrito. */
    private function cantidad(): void
    {
        $this->recordarEntrega();
        [$clave, $n] = explode(':', (is_string($_POST['linea'] ?? null) ? $_POST['linea'] : '') . ':', 3);
        if (ctype_digit($n)) $this->guardar('carrito', $this->tienda->cambiar($this->acceso['carrito'], $clave, min(99, (int)$n)));
        $this->ir('/pedido' . (!empty($_POST['cambiar']) ? '?cambiar=1' : ''));
    }

    private function confirmar(): void
    {
        $this->recordarEntrega();
        if (!$this->tienda->cuentas($this->acceso)['lineas']) $this->ir('/pedido');
        $falta = ClubTienda::faltaEntrega($this->acceso['entrega']);
        if ($falta) {
            $this->pedido($falta);
            return;
        }
        // Fase 5: aquí se crea el pedido. Mientras tanto el club no se puede encender (Club::TIENDA_LISTA), solo se llega desde la vista previa.
        unset($_POST['cambiar'], $_REQUEST['cambiar']);
        $this->pedido([], $this->acceso['vista']
            ? 'Esto es la vista previa: aquí el cliente haría su pedido. No se pidió nada.'
            : 'Todavía no estamos recibiendo pedidos por aquí. Escríbenos por WhatsApp.');
    }

    private function recordarEntrega(): void
    {
        $nueva = ClubTienda::entregaDe($_POST, $this->acceso['entrega']);
        if ($nueva !== $this->acceso['entrega']) $this->guardar('entrega', $nueva);
    }

    private function guardar(string $que, array $valor): void
    {
        $this->acceso[$que] = $valor;
        if ($this->acceso['vista']) $_SESSION['club_vista'][$que] = $valor;
        else $this->tienda->guardar($this->acceso['id'], $que, $valor);
    }

    private function ir(string $a): void
    {
        header('Location: ' . $this->base . $a, true, 303);
        exit;
    }
}
