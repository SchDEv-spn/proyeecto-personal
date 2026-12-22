<?php

class AuthController extends Controller
{
    public function login()
    {
        // Si ya está logueado, lo mandamos al panel
        if (!empty($_SESSION['usuario_id'])) {
            header("Location: " . BASE_URL . "/AdminPedidos/index");
            exit;
        }

        $errores = $_SESSION['login_errores'] ?? [];
        $old     = $_SESSION['login_old']     ?? [];

        unset($_SESSION['login_errores'], $_SESSION['login_old']);

        $this->view('auth/login', [
            'errores' => $errores,
            'old'     => $old,
            // Viene de un aviso de pedido: la pantalla lo dice (sin nombres: aún no ha entrado nadie)
            'vieneDeAviso' => !empty($_SESSION['volver_a_pedido']),
        ]);
    }

    public function procesar()
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: " . BASE_URL . "/Auth/login");
            exit;
        }

        $this->requireCsrf();

        $email    = trim($_POST['email']    ?? '');
        $password = trim($_POST['password'] ?? '');

        $errores = [];

        if ($email === '') {
            $errores[] = "El correo electrónico es obligatorio.";
        }
        if ($password === '') {
            $errores[] = "La contraseña es obligatoria.";
        }

        if (!empty($errores)) {
            $_SESSION['login_errores'] = $errores;
            $_SESSION['login_old'] = [
                'email' => $email,
            ];
            header("Location: " . BASE_URL . "/Auth/login");
            exit;
        }

        // Freno a los intentos de adivinar la contraseña (si la tabla falla, el acceso sigue funcionando)
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $sesiones = null;
        try {
            $sesiones = new SesionRecordada();
            $espera = $sesiones->minutosDeBloqueo($ip, $email);
            if ($espera > 0) {
                $_SESSION['login_errores'] = ["Demasiados intentos fallidos. Espera $espera " . ($espera === 1 ? 'minuto' : 'minutos') . " e inténtalo de nuevo."];
                $_SESSION['login_old'] = ['email' => $email];
                header("Location: " . BASE_URL . "/Auth/login");
                exit;
            }
        } catch (Throwable $e) {
            error_log('login intentos: ' . $e->getMessage());
            $sesiones = null;
        }

        $usuarioModel = new Usuario();
        $usuario = $usuarioModel->obtenerPorEmail($email);

        if (!$usuario || !password_verify($password, $usuario['password_hash'])) {
            if ($sesiones) { try { $sesiones->registrarFallo($ip, $email); } catch (Throwable $e) {} }
            $_SESSION['login_errores'] = ["Correo o contraseña incorrectos."];
            $_SESSION['login_old'] = [
                'email' => $email,
            ];
            header("Location: " . BASE_URL . "/Auth/login");
            exit;
        }

        // Login OK: regenerar ID de sesión previene session fixation
        session_regenerate_id(true);

        $_SESSION['usuario_id']     = $usuario['id'];
        $_SESSION['usuario_nombre'] = $usuario['nombre'];
        $_SESSION['usuario_email']  = $usuario['email'];

        if ($sesiones) {
            try {
                $sesiones->limpiarFallos($ip, $email);
                $sesiones->olvidarEste(); // si este dispositivo ya tenía un token, no se deja huérfano
                if (!empty($_POST['recordar'])) $sesiones->recordar((int)$usuario['id']);
            } catch (Throwable $e) { error_log('sesion recordada: ' . $e->getMessage()); }
        }

        // Si venía de un aviso de pedido (AdminPedidosController::requireLogin), se le lleva a ese pedido
        $destino = "/AdminPedidos/index";
        $volver  = $_SESSION['volver_a_pedido'] ?? null;
        unset($_SESSION['volver_a_pedido']);
        if (is_array($volver) && (int)($volver['id'] ?? 0) > 0) {
            $destino = "/AdminPedidos/index?vista=pedidos&rango=semana&pedido=" . (int)$volver['id']
                     . (!empty($volver['wa']) ? "&wa=1" : "");
        }

        header("Location: " . BASE_URL . $destino);
        exit;
    }

    public function logout()
    {
        // Este dispositivo deja de estar recordado
        try { if (!empty($_COOKIE[SesionRecordada::COOKIE])) (new SesionRecordada())->olvidarEste(); } catch (Throwable $e) {}

        // Cerramos sesión actual
        $_SESSION = [];
        if (session_id() !== '' || isset($_COOKIE[session_name()])) {
            setcookie(session_name(), '', time() - 3600, '/');
        }
        session_destroy();

        header("Location: " . BASE_URL . "/Auth/login");
        exit;
    }
}
