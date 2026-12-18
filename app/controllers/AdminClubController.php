<?php

/**
 * Panel del Club de clientes: Productos, Reglas, Clientes y Resultados. Todo exige sesión; lo que cambia datos
 * exige POST y token CSRF. Con fetch (X-Requested-With) devuelve solo el contenido en JSON; sin JavaScript,
 * los mismos formularios funcionan recargando la página.
 */
class AdminClubController extends Controller
{
    private const PESTANAS = ['productos', 'reglas', 'clientes', 'resultados'];

    public function index()
    {
        $this->requireLogin();
        $this->mostrar($_GET);
    }

    public function encender()
    {
        $this->accion('reglas', function (Club $club) {
            $si = ($_POST['valor'] ?? '') === '1';
            $club->encender($si);
            return $si ? 'Club encendido.' : 'Club apagado.';
        });
    }

    public function reglas()
    {
        $this->accion('reglas', function (Club $club) {
            $club->guardarReglas($_POST);
            return 'Reglas guardadas.';
        });
    }

    public function proveedor()
    {
        $this->accion('productos', function (Club $club) {
            $antes = $club->proveedor()['id'];
            $id = (int)($_POST['proveedor_id'] ?? 0);
            $club->guardarProveedor($id, (string)($_POST['nombre'] ?? ''));
            return $antes === $id ? 'Nombre guardado.' : 'Proveedor del club guardado.';
        });
    }

    public function traerProveedores()
    {
        $this->accion('productos', function (Club $club) {
            @set_time_limit(60);
            $r = $club->traerProveedores();
            if (!$r['ok']) throw new InvalidArgumentException($r['error'] ?? 'Dropi no respondió.');
            if ($r['puestos'] === 0) throw new InvalidArgumentException('Dropi no entregó el proveedor de esos productos. Toca «Ver cuáles» y escríbelo a mano.');
            return 'Proveedor puesto en ' . $r['puestos'] . ($r['puestos'] === 1 ? ' producto.' : ' productos.')
                . ($r['faltan'] > 0 ? ' Faltan ' . $r['faltan'] . ': vuelve a tocar el botón o escríbelos a mano.' : '');
        });
    }

    public function ponerProveedor()
    {
        $this->accion('productos', function (Club $club) {
            if (!$club->ponerProveedor((int)($_POST['id'] ?? 0), (int)preg_replace('/\D+/', '', substr((string)($_POST['proveedor_id'] ?? ''), 0, 12)))) {
                throw new InvalidArgumentException('Escribe el número del proveedor.');
            }
            return 'Proveedor guardado.';
        });
    }

    public function mostrarProducto()
    {
        $this->accion('productos', function (Club $club) {
            if (!$club->mostrar((int)($_POST['id'] ?? 0), ($_POST['valor'] ?? '') === '1')) {
                throw new InvalidArgumentException('Ese producto no es del proveedor del club.');
            }
            return '';
        });
    }

    public function mover()
    {
        $this->accion('productos', function (Club $club) {
            $club->mover((int)($_POST['id'] ?? 0), (int)($_POST['paso'] ?? 0));
            return '';
        });
    }

    public function acceso()
    {
        $this->accion('clientes', function (Club $club) {
            $si = ($_POST['valor'] ?? '') === '1';
            $club->activarAcceso((int)($_POST['id'] ?? 0), $si);
            return $si ? 'Enlace encendido.' : 'Enlace apagado: ese cliente ya no puede entrar.';
        });
    }

    /* ─────────────────────────────  Internos  ───────────────────────────── */

    /** Un cambio: sesión, POST, CSRF, hacerlo y volver a la pestaña con su aviso. */
    private function accion(string $tab, callable $hacer): void
    {
        $this->requireLogin();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit('Método no permitido');
        }
        $this->requireCsrf();

        $ok = $error = '';
        try {
            $ok = (string)$hacer(new Club());
        } catch (InvalidArgumentException $e) {
            $error = $e->getMessage();
        }

        $estado = ['tab' => $tab];
        foreach (['f', 'q', 'n'] as $k) if (isset($_POST[$k]) && is_string($_POST[$k]) && $_POST[$k] !== '') $estado[$k] = $_POST[$k];

        if ($this->esAjax()) {
            $this->mostrar($estado, $ok, $error);
            return;
        }
        $_SESSION['club_ok'] = $ok;
        $_SESSION['club_error'] = $error;
        header('Location: ' . BASE_URL . '/AdminClub/index?' . http_build_query($estado));
        exit;
    }

    private function mostrar(array $q, string $ok = '', string $error = ''): void
    {
        $texto = static fn($k) => is_string($q[$k] ?? null) ? $q[$k] : '';
        $club = new Club();
        $tab  = in_array($texto('tab'), self::PESTANAS, true) ? $texto('tab') : 'productos';

        $datos = [
            'tab'       => $tab,
            'encendido' => $club->encendido(),
            'nVisibles' => count($club->visibles()),
            'reglas'    => $club->reglas(),
        ];
        if ($tab === 'productos') {
            $datos += ['productos' => $club->productos(), 'proveedor' => $club->proveedor(), 'conocidos' => $club->proveedoresConocidos()];
        } elseif ($tab === 'clientes') {
            $filtro = in_array($texto('f'), Club::FILTROS, true) ? $texto('f') : 'todos';
            $buscar = mb_substr(trim($texto('q')), 0, 60);
            $n      = max(30, min(1000, (int)$texto('n')));
            $datos += ['filtro' => $filtro, 'buscar' => $buscar, 'n' => $n, 'conteo' => $club->conteo(), 'lista' => $club->accesos($filtro, $buscar, $n), 'base' => $this->baseEnlace()];
        } elseif ($tab === 'resultados') {
            $datos += ['embudo' => $club->embudo()];
        }

        if ($this->esAjax()) {
            extract($datos);
            ob_start();
            require __DIR__ . '/../views/admin/club/_contenido.php';
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            header('Vary: X-Requested-With');
            echo json_encode(['ok' => $error === '', 'mensaje' => $ok, 'error' => $error, 'html' => ob_get_clean()], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            exit;
        }
        $datos['ok'] = $this->flash('club_ok');
        $datos['errores'] = array_filter([$this->flash('club_error')]);
        header('Vary: X-Requested-With');
        $this->view('admin/club/index', $datos);
    }

    private function baseEnlace(): string
    {
        $host = preg_replace('/[^A-Za-z0-9\.\-:]/', '', (string)($_SERVER['HTTP_HOST'] ?? 'localhost'));
        return (es_entorno_local() ? 'http' : 'https') . '://' . $host . BASE_URL . '/club/';
    }

    private function esAjax(): bool
    {
        return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
    }

    private function flash(string $clave): string
    {
        $v = (string)($_SESSION[$clave] ?? '');
        unset($_SESSION[$clave]);
        return $v;
    }

    private function requireLogin(): void
    {
        if (empty($_SESSION['usuario_id'])) {
            if ($this->esAjax()) { // la sesión venció con la pantalla abierta: el JS recarga y sale el login
                http_response_code(401);
                exit;
            }
            header('Location: ' . BASE_URL . '/Auth/login');
            exit;
        }
    }
}
