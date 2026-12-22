<?php

/**
 * Bandeja de WhatsApp en el panel (fase 2). Por ahora la atiende solo el dueño.
 *
 *  index      → lista de chats + el chat abierto (?c=ID) + el cliente al lado
 *  enviar     → responde texto (AJAX o formulario normal)
 *  estado     → cerrar / reabrir un chat
 *  media/ID   → foto, audio, video o documento de un mensaje (solo con sesión)
 *  refrescar  → la pantalla pregunta cada pocos segundos si hay algo nuevo
 */
class AdminBandejaController extends Controller
{
    public function index()
    {
        $this->requireLogin();
        $b = new WhatsappBandeja();
        [$filtro, $q] = $this->filtros();
        $convId = (int)($_GET['c'] ?? 0);

        $conv = $convId > 0 ? $b->conversacion($convId) : null;
        if ($conv && (int)$conv['no_leidos'] > 0) {
            $b->marcarLeida($convId);
            $conv['no_leidos'] = 0;
        }

        $this->view('admin/bandeja/index', [
            'filtro'      => $filtro,
            'q'           => $q,
            'contadores'  => $b->contadores(),
            'chats'       => $b->listar($filtro, $q),
            'conv'        => $conv,
            'convPedida'  => $convId,
            'waListo'     => (new WhatsappConfig())->completo(),
            'firma'       => $b->firma($conv ? (int)$conv['id'] : null),
            'flash'       => $this->tomarFlash(),
        ]);
    }

    /** Responder con texto. Con fetch devuelve JSON; sin JavaScript vuelve al chat. */
    public function enviar()
    {
        $this->requireLogin();
        $this->requireCsrf();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { $this->ir(); return; }

        $convId = (int)($_POST['c'] ?? 0);
        $usuario = (string)($_SESSION['usuario_nombre'] ?? 'Dueño');
        $r = (new WhatsappEnvio())->enviarTexto($convId, (string)($_POST['texto'] ?? ''), $usuario);

        if ($this->esAjax()) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($r['ok'] ? ['ok' => true] : ['ok' => false, 'error' => $r['error']]);
            return;
        }
        if (!$r['ok']) $_SESSION['bandeja_flash'] = ['tipo' => 'error', 'texto' => $r['error'], 'texto_borrador' => (string)($_POST['texto'] ?? '')];
        $this->ir(['c' => $convId]);
    }

    public function estado()
    {
        $this->requireLogin();
        $this->requireCsrf();
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { $this->ir(); return; }
        $convId = (int)($_POST['c'] ?? 0);
        $estado = (string)($_POST['estado'] ?? '');
        if ((new WhatsappBandeja())->cambiarEstado($convId, $estado)) {
            $_SESSION['bandeja_flash'] = ['tipo' => 'ok', 'texto' => $estado === 'cerrada' ? 'Chat cerrado. Si el cliente vuelve a escribir, se abre solo.' : 'Chat abierto de nuevo.'];
        }
        $this->ir(['c' => $convId, 'filtro' => $estado === 'cerrada' ? 'cerradas' : null]);
    }

    /** Archivo de un mensaje. Se descarga de Meta la primera vez y queda guardado en la carpeta privada. */
    public function media($id = 0)
    {
        if (empty($_SESSION['usuario_id'])) { http_response_code(403); exit; }
        session_write_close(); // no bloquear las demás peticiones mientras baja el archivo
        $md = new WhatsappMedia();
        $m = $md->mensaje((int)$id);
        if (!$m) { http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); echo 'No existe.'; return; }
        $r = $md->asegurar($m);
        if (!$r['ok']) {
            http_response_code(502);
            header('Content-Type: text/plain; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            echo $r['error'];
            return;
        }
        WhatsappMedia::servir($r['ruta'], $r['mime'], $m['media_nombre']);
    }

    /** ¿Hay algo nuevo? Si la firma cambió, devuelve la lista y el chat ya pintados. */
    public function refrescar()
    {
        $this->requireLogin();
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        $b = new WhatsappBandeja();
        [$filtro, $q] = $this->filtros();
        $convId = (int)($_GET['c'] ?? 0);
        $firmaAntes = (string)($_GET['firma'] ?? '');

        $firma = $b->firma($convId ?: null);
        if ($firma === $firmaAntes) { echo json_encode(['cambio' => false]); return; }

        $conv = $convId > 0 ? $b->conversacion($convId) : null;
        if ($conv && (int)$conv['no_leidos'] > 0) {   // lo está viendo: queda leído
            $b->marcarLeida($convId);
            $conv['no_leidos'] = 0;
            $firma = $b->firma($convId);
        }
        $datos = ['filtro' => $filtro, 'q' => $q, 'contadores' => $b->contadores(), 'chats' => $b->listar($filtro, $q),
                  'conv' => $conv, 'convPedida' => $convId, 'waListo' => (new WhatsappConfig())->completo()];
        echo json_encode([
            'cambio'     => true,
            'firma'      => $firma,
            'lista'      => $this->pintar('_lista', $datos),
            'mensajes'   => $conv ? $this->pintar('_mensajes', $datos) : null,
            'cabecera'   => $conv ? $this->pintar('_cabecera', $datos) : null,
            'ventana'    => $conv ? (int)$conv['ventana'] : null,
            'sinLeer'    => WhatsappBandeja::chatsSinLeer(),
        ]);
    }

    // ── ayudas ────────────────────────────────────────────────────────────

    private function pintar(string $parcial, array $datos): string
    {
        extract($datos);
        ob_start();
        require __DIR__ . '/../views/admin/bandeja/_ayudas.php';
        require __DIR__ . '/../views/admin/bandeja/' . $parcial . '.php';
        return (string)ob_get_clean();
    }

    /** @return array{0:string,1:string} */
    private function filtros(): array
    {
        $f = (string)($_GET['filtro'] ?? 'todas');
        if (!in_array($f, WhatsappBandeja::FILTROS, true)) $f = 'todas';
        $q = mb_substr(trim((string)($_GET['q'] ?? '')), 0, 60);
        return [$f, $q];
    }

    private function esAjax(): bool
    {
        return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';
    }

    private function tomarFlash(): ?array
    {
        $f = $_SESSION['bandeja_flash'] ?? null;
        unset($_SESSION['bandeja_flash']);
        return is_array($f) ? $f : null;
    }

    private function ir(array $q = []): void
    {
        $q = array_filter($q, static fn($v) => $v !== null && $v !== '' && $v !== 0);
        header('Location: ' . BASE_URL . '/AdminBandeja/index' . ($q ? '?' . http_build_query($q) : ''));
        exit;
    }

    private function requireLogin(): void
    {
        if (empty($_SESSION['usuario_id'])) {
            header('Location: ' . BASE_URL . '/Auth/login');
            exit;
        }
    }
}
