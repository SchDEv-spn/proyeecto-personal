<?php

/**
 * «Mantener sesión iniciada» y bloqueo por intentos fallidos del acceso al panel.
 *
 * Sesión recordada: al entrar con la casilla marcada se guarda en la base un token
 * (solo su huella SHA-256) y en el dispositivo una cookie «selector.validador» que dura 90 días
 * y se renueva con el uso. Si la sesión de PHP caduca (el hosting la borra a los ~24 min),
 * index.php llama a restaurar() y el panel sigue abierto sin pedir la contraseña.
 * Cada dispositivo se ve y se cierra desde Mi perfil → Sesiones abiertas.
 *
 * Intentos fallidos: tabla login_intentos con huellas (nunca la IP ni el correo en claro).
 */
class SesionRecordada extends Model
{
    public const COOKIE        = 'tm_recordar';
    public const DIAS          = 90;
    public const MAX_POR_IP    = 5;    // fallos en la ventana antes de bloquear esa IP
    public const MAX_POR_CORREO = 12;  // fallos desde cualquier IP contra el mismo correo
    public const VENTANA_MIN   = 15;

    private static bool $listo = false;

    public function __construct()
    {
        parent::__construct();
        $this->crearTablas();
    }

    private function crearTablas(): void
    {
        if (self::$listo) return;
        self::$listo = true;
        $this->db->exec("
            CREATE TABLE IF NOT EXISTS sesiones_recordadas (
                id            INT AUTO_INCREMENT PRIMARY KEY,
                usuario_id    INT NOT NULL,
                selector      CHAR(24) NOT NULL,
                validador_hash CHAR(64) NOT NULL,
                dispositivo   VARCHAR(120) NOT NULL DEFAULT '',
                ip_fin        VARCHAR(45) NOT NULL DEFAULT '',
                creada_en     DATETIME NOT NULL,
                ultimo_uso    DATETIME NOT NULL,
                expira_en     DATETIME NOT NULL,
                UNIQUE KEY uq_selector (selector),
                KEY idx_usuario (usuario_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        $this->db->exec("
            CREATE TABLE IF NOT EXISTS login_intentos (
                id         INT AUTO_INCREMENT PRIMARY KEY,
                creado_en  DATETIME NOT NULL,
                ip_hash    CHAR(64) NOT NULL,
                correo_hash CHAR(64) NOT NULL,
                KEY idx_ip (ip_hash, creado_en),
                KEY idx_correo (correo_hash, creado_en)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
    }

    /* ───────────────────────────── Sesión recordada ───────────────────────────── */

    /** Crea el token de este dispositivo y deja puesta la cookie. */
    public function recordar(int $usuarioId): void
    {
        $selector  = bin2hex(random_bytes(12));
        $validador = bin2hex(random_bytes(32));
        $this->db->prepare(
            "INSERT INTO sesiones_recordadas (usuario_id, selector, validador_hash, dispositivo, ip_fin, creada_en, ultimo_uso, expira_en)
             VALUES (?, ?, ?, ?, ?, NOW(), NOW(), DATE_ADD(NOW(), INTERVAL " . self::DIAS . " DAY))"
        )->execute([
            $usuarioId, $selector, hash('sha256', $validador),
            self::describirDispositivo((string)($_SERVER['HTTP_USER_AGENT'] ?? '')),
            self::ipCorta((string)($_SERVER['REMOTE_ADDR'] ?? '')),
        ]);
        self::ponerCookie($selector . '.' . $validador);
        // Limpieza de paso: lo vencido no sirve de nada
        $this->db->exec("DELETE FROM sesiones_recordadas WHERE expira_en < NOW()");
    }

    /**
     * Si hay cookie válida, abre la sesión de PHP del usuario. Devuelve true si lo logró.
     * Una cookie mala o vencida se borra del dispositivo.
     */
    public function restaurar(): bool
    {
        $partes = self::leerCookie();
        if (!$partes) return false;
        [$selector, $validador] = $partes;

        $stmt = $this->db->prepare(
            "SELECT s.*, u.id AS uid, u.nombre, u.email
               FROM sesiones_recordadas s
               JOIN usuarios u ON u.id = s.usuario_id AND u.activo = 1
              WHERE s.selector = ? AND s.expira_en >= NOW() LIMIT 1"
        );
        $stmt->execute([$selector]);
        $fila = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$fila || !hash_equals($fila['validador_hash'], hash('sha256', $validador))) {
            self::quitarCookie();
            return false;
        }

        session_regenerate_id(true);
        $_SESSION['usuario_id']     = (int)$fila['uid'];
        $_SESSION['usuario_nombre'] = $fila['nombre'];
        $_SESSION['usuario_email']  = $fila['email'];

        // Renovación: se corre el vencimiento 90 días desde el último uso (a lo sumo una vez al día)
        if (strtotime($fila['ultimo_uso']) < time() - 86400) {
            $this->db->prepare(
                "UPDATE sesiones_recordadas SET ultimo_uso = NOW(), expira_en = DATE_ADD(NOW(), INTERVAL " . self::DIAS . " DAY) WHERE id = ?"
            )->execute([$fila['id']]);
            self::ponerCookie($selector . '.' . $validador);
        }
        return true;
    }

    /** Selector de la cookie de este dispositivo (o null). */
    public static function selectorActual(): ?string
    {
        $p = self::leerCookie();
        return $p ? $p[0] : null;
    }

    public function listar(int $usuarioId): array
    {
        $stmt = $this->db->prepare(
            "SELECT id, selector, dispositivo, ip_fin, creada_en, ultimo_uso, expira_en
               FROM sesiones_recordadas WHERE usuario_id = ? AND expira_en >= NOW() ORDER BY ultimo_uso DESC"
        );
        $stmt->execute([$usuarioId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function cerrar(int $usuarioId, int $id): bool
    {
        $stmt = $this->db->prepare("DELETE FROM sesiones_recordadas WHERE id = ? AND usuario_id = ?");
        $stmt->execute([$id, $usuarioId]);
        return $stmt->rowCount() > 0;
    }

    /** Cierra todas las del usuario menos la de este dispositivo (si $selectorQueSeQueda viene). */
    public function cerrarOtras(int $usuarioId, ?string $selectorQueSeQueda): int
    {
        $stmt = $this->db->prepare("DELETE FROM sesiones_recordadas WHERE usuario_id = ? AND selector <> ?");
        $stmt->execute([$usuarioId, (string)$selectorQueSeQueda]);
        return $stmt->rowCount();
    }

    /** Olvida este dispositivo (al cerrar sesión o al apagar «mantener sesión»). */
    public function olvidarEste(): void
    {
        $sel = self::selectorActual();
        if ($sel) $this->db->prepare("DELETE FROM sesiones_recordadas WHERE selector = ?")->execute([$sel]);
        self::quitarCookie();
    }

    /* ───────────────────────────── Intentos fallidos ───────────────────────────── */

    private static function huella(string $tipo, string $valor): string
    {
        return hash('sha256', 'login|' . $tipo . '|' . mb_strtolower(trim($valor)));
    }

    /** Minutos que faltan para poder intentar otra vez, o 0 si puede intentar. */
    public function minutosDeBloqueo(string $ip, string $correo): int
    {
        $desde = date('Y-m-d H:i:s', time() - self::VENTANA_MIN * 60);
        $espera = 0;
        foreach ([
            ['ip_hash',     self::huella('ip', $ip),         self::MAX_POR_IP],
            ['correo_hash', self::huella('correo', $correo), self::MAX_POR_CORREO],
        ] as [$col, $h, $max]) {
            $stmt = $this->db->prepare("SELECT COUNT(*), MIN(creado_en) FROM login_intentos WHERE $col = ? AND creado_en >= ?");
            $stmt->execute([$h, $desde]);
            [$n, $primero] = $stmt->fetch(PDO::FETCH_NUM);
            if ((int)$n >= $max && $primero) {
                $libre = strtotime($primero) + self::VENTANA_MIN * 60;
                $espera = max($espera, (int)ceil(($libre - time()) / 60));
            }
        }
        return max(0, $espera);
    }

    public function registrarFallo(string $ip, string $correo): void
    {
        $this->db->prepare("INSERT INTO login_intentos (creado_en, ip_hash, correo_hash) VALUES (NOW(), ?, ?)")
            ->execute([self::huella('ip', $ip), self::huella('correo', $correo)]);
        $this->db->exec("DELETE FROM login_intentos WHERE creado_en < DATE_SUB(NOW(), INTERVAL 1 DAY)");
    }

    /** Un acceso correcto borra los fallos de esa IP y de ese correo. */
    public function limpiarFallos(string $ip, string $correo): void
    {
        $this->db->prepare("DELETE FROM login_intentos WHERE ip_hash = ? OR correo_hash = ?")
            ->execute([self::huella('ip', $ip), self::huella('correo', $correo)]);
    }

    /* ───────────────────────────── Ayudas ───────────────────────────── */

    private static function leerCookie(): ?array
    {
        $c = (string)($_COOKIE[self::COOKIE] ?? '');
        if (!preg_match('/^([a-f0-9]{24})\.([a-f0-9]{64})$/', $c, $m)) return null;
        return [$m[1], $m[2]];
    }

    private static function https(): bool
    {
        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    }

    private static function ponerCookie(string $valor): void
    {
        if (headers_sent()) return;
        setcookie(self::COOKIE, $valor, [
            'expires'  => time() + self::DIAS * 86400,
            'path'     => '/',
            'secure'   => self::https(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE[self::COOKIE] = $valor;
    }

    public static function quitarCookie(): void
    {
        if (!headers_sent()) {
            setcookie(self::COOKIE, '', [
                'expires' => time() - 3600, 'path' => '/',
                'secure' => self::https(), 'httponly' => true, 'samesite' => 'Lax',
            ]);
        }
        unset($_COOKIE[self::COOKIE]);
    }

    /** Solo el final de la IP: sirve para reconocer el dispositivo sin guardar el dato completo. */
    private static function ipCorta(string $ip): string
    {
        if (strpos($ip, ':') !== false) return '…' . substr($ip, -4);
        $p = explode('.', $ip);
        return count($p) === 4 ? '…' . $p[2] . '.' . $p[3] : '';
    }

    /** «Chrome en Android», «Safari en iPhone»… a partir del User-Agent. */
    public static function describirDispositivo(string $ua): string
    {
        if ($ua === '') return 'Dispositivo desconocido';
        $so = 'otro equipo';
        if (stripos($ua, 'Android') !== false)                                   $so = 'Android';
        elseif (preg_match('/iPhone|iPad|iPod/i', $ua))                          $so = 'iPhone';
        elseif (stripos($ua, 'Windows') !== false)                               $so = 'Windows';
        elseif (stripos($ua, 'Macintosh') !== false || stripos($ua, 'Mac OS') !== false) $so = 'Mac';
        elseif (stripos($ua, 'Linux') !== false)                                 $so = 'Linux';

        $nav = 'Navegador';
        if (preg_match('/Edg(e|A|iOS)?\//', $ua))                                $nav = 'Edge';
        elseif (preg_match('/OPR\/|Opera/', $ua))                                $nav = 'Opera';
        elseif (stripos($ua, 'SamsungBrowser') !== false)                        $nav = 'Samsung Internet';
        elseif (preg_match('/Firefox|FxiOS/', $ua))                              $nav = 'Firefox';
        elseif (preg_match('/Chrome|CriOS/', $ua))                               $nav = 'Chrome';
        elseif (stripos($ua, 'Safari') !== false)                                $nav = 'Safari';

        return $nav . ' en ' . $so;
    }

    public static function esMovil(string $descripcion): bool
    {
        return (bool)preg_match('/Android|iPhone/', $descripcion);
    }
}
