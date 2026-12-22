<?php

class AdminPerfilController extends Controller
{
    public function index()
    {
        $this->requireLogin();

        $id = (int)$_SESSION['usuario_id'];
        $usuarioModel = new Usuario();
        $usuario = $usuarioModel->obtenerPorId($id);

        if (!$usuario) {
            header("Location: " . BASE_URL . "/Auth/logout");
            exit;
        }

        $flash = $_SESSION['perfil_flash'] ?? null;
        unset($_SESSION['perfil_flash']);

        // Dispositivos con la sesión recordada (si la tabla no se puede leer, la pantalla sigue funcionando)
        $sesiones = [];
        try {
            $sesiones = (new SesionRecordada())->listar($id);
        } catch (Throwable $e) {
            error_log('perfil sesiones: ' . $e->getMessage());
        }

        $this->view('admin/perfil/index', [
            'usuario'        => $usuario,
            'flash'          => $flash,
            'usuarioNombre'  => $usuario['nombre'],
            'usuarioEmail'   => $usuario['email'],
            'sesiones'       => $sesiones,
            'selectorActual' => SesionRecordada::selectorActual(),
        ]);
    }

    public function guardar()
    {
        $this->requireLogin();
        $this->requireCsrf();

        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header("Location: " . BASE_URL . "/AdminPerfil/index");
            exit;
        }

        $id     = (int)$_SESSION['usuario_id'];
        $accion = $_POST['accion'] ?? '';

        $usuarioModel = new Usuario();

        if ($accion === 'perfil') {
            $nombre = trim($_POST['nombre'] ?? '');
            $email  = trim($_POST['email']  ?? '');

            if ($nombre === '' || $email === '') {
                $this->volver('error', 'Nombre y email son obligatorios.', 'cuenta');
            }

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $this->volver('error', 'El email no tiene un formato válido.', 'cuenta');
            }

            try {
                $ok = $usuarioModel->actualizarPerfil($id, $nombre, $email);
            } catch (Throwable $e) {
                $this->volver('error', 'Ese correo ya está en uso por otra cuenta.', 'cuenta');
            }

            if ($ok) {
                $_SESSION['usuario_nombre'] = $nombre;
                $_SESSION['usuario_email']  = $email;
                $this->volver('ok', 'Perfil actualizado correctamente.');
            }
            $this->volver('error', 'No se pudo guardar. Intenta de nuevo.', 'cuenta');

        } elseif ($accion === 'password') {
            $actual   = $_POST['password_actual']   ?? '';
            $nueva    = $_POST['password_nueva']    ?? '';
            $confirmar = $_POST['password_confirmar'] ?? '';

            if ($actual === '' || $nueva === '' || $confirmar === '') {
                $this->volver('error', 'Todos los campos de contraseña son obligatorios.', 'password');
            }

            if ($nueva !== $confirmar) {
                $this->volver('error', 'La nueva contraseña y la confirmación no coinciden.', 'password');
            }

            if (strlen($nueva) < 8) {
                $this->volver('error', 'La contraseña debe tener al menos 8 caracteres.', 'password');
            }

            $usuario = $usuarioModel->obtenerPorId($id);
            if (!$usuario || !password_verify($actual, $usuario['password_hash'])) {
                $this->volver('error', 'La contraseña actual es incorrecta.', 'password');
            }

            $hash = password_hash($nueva, PASSWORD_BCRYPT);
            if (!$usuarioModel->cambiarPassword($id, $hash)) {
                $this->volver('error', 'No se pudo cambiar la contraseña. Intenta de nuevo.', 'password');
            }

            // Con la contraseña nueva, los otros dispositivos recordados deben volver a entrar
            $cerradas = 0;
            try {
                $cerradas = (new SesionRecordada())->cerrarOtras($id, SesionRecordada::selectorActual());
            } catch (Throwable $e) {}
            $this->volver('ok', 'Contraseña actualizada correctamente.'
                . ($cerradas > 0 ? ' Se cerró la sesión en tus otros dispositivos.' : ''));

        } elseif (in_array($accion, ['recordar_aqui', 'olvidar_aqui', 'cerrar_sesion', 'cerrar_otras'], true)) {
            try {
                $s = new SesionRecordada();

                if ($accion === 'recordar_aqui') {
                    $s->olvidarEste();
                    $s->recordar($id);
                    $this->volver('ok', 'Listo: este dispositivo mantendrá la sesión iniciada por 90 días.', 'sesiones');

                } elseif ($accion === 'olvidar_aqui') {
                    $s->olvidarEste();
                    $this->volver('ok', 'Este dispositivo ya no mantiene la sesión: la próxima vez te pedirá la contraseña.', 'sesiones');

                } elseif ($accion === 'cerrar_sesion') {
                    $idSesion = (int)($_POST['sesion_id'] ?? 0);
                    // Si es la de este mismo dispositivo, también se quita la cookie
                    $esta = false;
                    foreach ($s->listar($id) as $f) {
                        if ((int)$f['id'] === $idSesion && $f['selector'] === SesionRecordada::selectorActual()) $esta = true;
                    }
                    $ok = $s->cerrar($id, $idSesion);
                    if ($ok && $esta) SesionRecordada::quitarCookie();
                    $this->volver($ok ? 'ok' : 'error', $ok ? 'Sesión cerrada en ese dispositivo.' : 'No se encontró esa sesión.', 'sesiones');

                } else {
                    $n = $s->cerrarOtras($id, SesionRecordada::selectorActual());
                    $this->volver('ok', $n > 0 ? 'Se cerró la sesión en los demás dispositivos.' : 'No había otros dispositivos con la sesión abierta.', 'sesiones');
                }
            } catch (PDOException $e) {
                error_log('perfil sesiones: ' . $e->getMessage());
                $this->volver('error', 'No se pudo completar. Intenta de nuevo.', 'sesiones');
            }
        }

        header("Location: " . BASE_URL . "/AdminPerfil/index");
        exit;
    }

    /** Deja el mensaje (y el panel que debe reabrirse) y vuelve a Mi perfil. */
    private function volver(string $tipo, string $msg, string $panel = ''): void
    {
        $_SESSION['perfil_flash'] = ['tipo' => $tipo, 'msg' => $msg, 'panel' => $panel];
        header("Location: " . BASE_URL . "/AdminPerfil/index");
        exit;
    }

    private function requireLogin(): void
    {
        if (empty($_SESSION['usuario_id'])) {
            header("Location: " . BASE_URL . "/Auth/login");
            exit;
        }
    }
}
