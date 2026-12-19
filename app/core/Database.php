<?php
/**
 * Conexión a la base de datos. Todos los modelos de una petición comparten la misma: el hosting rechaza a ratos las
 * conexiones cuando se abren muchas de golpe («[2002] Operation not permitted»), y el panel abría hasta 18 por pantalla.
 */
class Database {
    public $conn;

    /** Esperas entre intentos, en milisegundos: los rechazos del hosting duran muy poco. */
    private const ESPERAS = [100, 250, 500, 900];
    /** Tras una pausa larga (una llamada a Dropi o a la IA) se comprueba que la conexión siga viva. */
    private const PAUSA = 15;

    private static ?PDO $comun = null;
    private static float $entregada = 0.0;

    public function __construct() {
        $c = self::$comun;
        if ($c !== null && $c->inTransaction()) {
            // Hay una transacción a medias: quien llega ahora va aparte, para no quedar dentro ni cerrarla (crear tablas la cierra).
            $this->conn = self::conectar();
            return;
        }
        if ($c === null || (microtime(true) - self::$entregada > self::PAUSA && !self::viva($c))) {
            self::$comun = self::conectar();
        }
        self::$entregada = microtime(true);
        $this->conn = self::$comun;
    }

    private static function viva(PDO $c): bool {
        try {
            return @$c->query('SELECT 1') !== false;
        } catch (PDOException $e) {
            return false;
        }
    }

    private static function conectar(): PDO {
        $cfg = require __DIR__ . '/../config/config.php';

        for ($i = 0; ; $i++) {
            try {
                return new PDO(
                    "mysql:host={$cfg['db_host']};dbname={$cfg['db_name']};charset=utf8mb4",
                    $cfg['db_user'],
                    $cfg['db_password'],
                    [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci; SET time_zone = '-05:00'",
                    ]
                );
            } catch (PDOException $e) {
                // 2002/2006/2013: no se pudo conectar; 1040/1203/1226: demasiadas conexiones. Lo demás (clave, base) no se arregla esperando.
                $pasajero = in_array((int)$e->getCode(), [2002, 2006, 2013, 1040, 1203, 1226], true);
                if ($pasajero && isset(self::ESPERAS[$i])) {
                    usleep(self::ESPERAS[$i] * 1000);
                    continue;
                }
                error_log('DB connection error (' . ($i + 1) . ' intentos): ' . $e->getMessage());
                if (!headers_sent()) http_response_code(503);
                die("Error interno del servidor. Por favor intenta más tarde.");
            }
        }
    }
}
