<?php

/**
 * Campana del panel y avisos al celular.
 *
 *  GET  lista        → los pedidos recientes para la campana (nombre, producto, total, hace cuánto)
 *  GET  clave        → clave pública VAPID (la crea la primera vez) para que el navegador se suscriba
 *  POST suscribir    → guarda este celular como destino de los avisos
 *  POST desuscribir  → lo quita
 *  POST prueba       → manda un aviso de prueba a este celular y dice si llegó al servicio de avisos
 *
 * Todo responde JSON y exige sesión; los POST exigen además el csrf_token del panel.
 */
class AdminNotificacionesController extends Controller
{
    public function index()
    {
        header('Location: ' . BASE_URL . '/AdminPedidos/index');
        exit;
    }

    public function lista()
    {
        $this->exigirSesion();
        $pedidos = new Pedido();
        $items = [];
        foreach ($pedidos->ultimosParaCampana(15) as $r) {
            $items[] = [
                'id'       => (int)$r['id'],
                'nombre'   => trim(($r['nombre'] ?? '') . ' ' . ($r['apellidos'] ?? '')),
                'producto' => (string)($r['producto'] ?? ''),
                'cantidad' => (int)($r['cantidad_total'] ?? 1),
                'municipio'=> (string)($r['municipio'] ?? ''),
                'total'    => (float)($r['precio_total'] ?? 0),
                'estado'   => (string)($r['estado'] ?? ''),
                'hace_seg' => max(0, (int)($r['hace_seg'] ?? 0)),
            ];
        }
        $this->json(['ok' => true, 'items' => $items]);
    }

    public function clave()
    {
        $this->exigirSesion();
        if (!WebPush::disponible()) {
            $this->json(['ok' => false, 'error' => 'El servidor no puede enviar avisos al celular.'], 501);
        }
        $k = WebPush::clavesVapid();
        if (!$k) $this->json(['ok' => false, 'error' => 'No se pudo preparar la clave de los avisos.'], 500);
        $this->json(['ok' => true, 'clave' => $k['publica']]);
    }

    public function suscribir()
    {
        $this->exigirSesion();
        $this->exigirPost();

        $endpoint = trim((string)($_POST['endpoint'] ?? ''));
        $p256dh   = trim((string)($_POST['p256dh'] ?? ''));
        $auth     = trim((string)($_POST['auth'] ?? ''));

        if (!$this->endpointValido($endpoint)) $this->json(['ok' => false, 'error' => 'Dirección de avisos no válida.'], 422);
        if (strlen(WebPush::b64uDecode($p256dh)) !== 65 || strlen(WebPush::b64uDecode($auth)) < 8) {
            $this->json(['ok' => false, 'error' => 'Claves de avisos no válidas.'], 422);
        }

        $ok = (new PushSuscripcion())->guardar(
            (int)($_SESSION['usuario_id'] ?? 0) ?: null,
            $endpoint,
            $p256dh,
            $auth,
            (string)($_SERVER['HTTP_USER_AGENT'] ?? '')
        );
        $this->json(['ok' => $ok]);
    }

    public function desuscribir()
    {
        $this->exigirSesion();
        $this->exigirPost();
        $endpoint = trim((string)($_POST['endpoint'] ?? ''));
        if ($endpoint !== '') (new PushSuscripcion())->eliminarPorEndpoint($endpoint);
        $this->json(['ok' => true]);
    }

    public function prueba()
    {
        $this->exigirSesion();
        $this->exigirPost();
        $endpoint = trim((string)($_POST['endpoint'] ?? ''));
        if ($endpoint === '') $this->json(['ok' => false, 'estado' => 'error', 'error' => 'Falta este celular.'], 422);
        $r = PushNotificar::prueba($endpoint);
        // 'caducada' = el servicio de avisos ya no conoce este celular: hay que volver a activarlo
        $this->json(['ok' => $r['estado'] === 'ok', 'estado' => $r['estado'], 'http' => $r['http']]);
    }

    // ------------------------------------------------------------------ privados

    private function exigirSesion(): void
    {
        if (empty($_SESSION['usuario_id'])) $this->json(['ok' => false, 'error' => 'sesion'], 401);
    }

    private function exigirPost(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') $this->json(['ok' => false, 'error' => 'método'], 405);
        $this->requireCsrf();
    }

    /**
     * El servidor va a escribirle a esta dirección, así que solo https y de un servicio con nombre
     * (no una IP ni un nombre interno). En local se admite http://127.0.0.1 para poder probar con un servicio falso.
     */
    private function endpointValido(string $e): bool
    {
        if ($e === '' || strlen($e) > 2048) return false;
        $p = parse_url($e);
        if (empty($p['scheme']) || empty($p['host'])) return false;
        $host = strtolower($p['host']);
        if (function_exists('es_entorno_local') && es_entorno_local() && in_array($host, ['127.0.0.1', 'localhost'], true)) {
            return in_array($p['scheme'], ['http', 'https'], true);
        }
        if ($p['scheme'] !== 'https') return false;
        if (filter_var($host, FILTER_VALIDATE_IP) || strpos($host, '.') === false) return false;
        if (preg_match('/\.(local|internal|localhost|test)$/', $host)) return false;
        return true;
    }

    private function json(array $d, int $http = 200): void
    {
        http_response_code($http);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode($d, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
