<?php

/**
 * CRM, fase 1: lista de clientes y su ficha. Un cliente es un teléfono (ver Cliente).
 *
 * La lista y la ficha son UNA pantalla: /AdminClientes/index?id=N abre la ficha de N junto a la lista (en el
 * celular, como una hoja que sube desde abajo). Todo exige sesión; lo que cambia datos exige POST y token CSRF.
 * El resumen de clientes se rehace solo al abrir la lista si tiene más de Cliente::FRESCURA_MINUTOS minutos.
 */
class AdminClientesController extends Controller
{
    public function index()
    {
        $this->requireLogin();
        $cli = new Cliente();

        $aviso = '';
        try {
            if ($cli->estaVencido()) {
                $r = $cli->reconstruir();
                if ($r['nuevos'] > 0) $aviso = $r['nuevos'] === 1 ? 'Apareció 1 cliente nuevo.' : "Aparecieron {$r['nuevos']} clientes nuevos.";
            }
        } catch (\Throwable $e) {
            error_log('[AdminClientes] reconstruir: ' . $e->getMessage());
        }

        $f = $this->filtros();
        $lista = $cli->listar($f['q'], $f['nivel'], $f['etiqueta'], $f['pag']);

        $ficha = null;
        $id = (int)($_GET['id'] ?? 0);
        if ($id > 0) {
            $c = $cli->porId($id);
            if ($c) {
                $ficha = [
                    'cliente'   => $c,
                    'notas'     => $cli->notas($id),
                    'tiempo'    => $cli->lineaDeTiempo($c),
                    'vendedora' => $this->nombreVendedora((int)($c['vendedora_id'] ?? 0)),
                ];
            }
        }

        $this->view('admin/clientes/index', [
            'lista'      => $lista,
            'filtros'    => $f,
            'contadores' => $cli->contadores(),
            'etiquetas'  => $cli->etiquetasEnUso(),
            'ficha'      => $ficha,
            'ok'         => $this->flash('cli_ok') ?: $aviso,
            'errores'    => array_filter([$this->flash('cli_error')]),
        ]);
    }

    /**
     * «Ver cliente» desde un pedido o desde Seguimiento: /AdminClientes/telefono/3101234567 abre la ficha de ese teléfono.
     * Si el cliente es tan nuevo que todavía no está en el resumen, se rehace y se vuelve a buscar. Solo lee y redirige.
     */
    public function telefono($tel = '')
    {
        $this->requireLogin();
        $cli = new Cliente();
        $t = Cliente::normalizar((string)$tel);
        $id = $t !== null ? $cli->idPorTelefono($t) : null;
        if ($t !== null && $id === null) {
            try {
                $cli->reconstruir();
                $id = $cli->idPorTelefono($t);
            } catch (\Throwable $e) {
                error_log('[AdminClientes] telefono: ' . $e->getMessage());
            }
        }
        if ($id === null) {
            $_SESSION['cli_error'] = 'No encontré a ese cliente.';
            $this->ir('/AdminClientes/index');
        }
        $this->ir('/AdminClientes/index?id=' . $id);
    }

    /** Rehace el resumen ahora mismo (el botón «Actualizar»). */
    public function reconstruir()
    {
        $this->requireLogin();
        $this->soloPost();
        $this->requireCsrf();
        try {
            $r = (new Cliente())->reconstruir();
            $_SESSION['cli_ok'] = 'Lista al día: ' . number_format($r['clientes'], 0, ',', '.') . ' clientes.';
        } catch (\Throwable $e) {
            error_log('[AdminClientes] reconstruir: ' . $e->getMessage());
            $_SESSION['cli_error'] = 'No pude actualizar la lista. Intenta de nuevo en un momento.';
        }
        $this->volver(0);
    }

    public function nota()
    {
        $this->requireLogin();
        $this->soloPost();
        $this->requireCsrf();
        $id = (int)($_POST['id'] ?? 0);
        $ok = (new Cliente())->agregarNota($id, (string)($_POST['texto'] ?? ''), (string)($_SESSION['usuario_nombre'] ?? ''));
        if ($ok) $_SESSION['cli_ok'] = 'Nota guardada.';
        else $_SESSION['cli_error'] = 'Escribe la nota antes de guardarla.';
        $this->volver($id);
    }

    public function borrarNota()
    {
        $this->requireLogin();
        $this->soloPost();
        $this->requireCsrf();
        $id = (int)($_POST['id'] ?? 0);
        (new Cliente())->borrarNota($id, (int)($_POST['nota_id'] ?? 0));
        $_SESSION['cli_ok'] = 'Nota borrada.';
        $this->volver($id);
    }

    public function etiqueta()
    {
        $this->requireLogin();
        $this->soloPost();
        $this->requireCsrf();
        $id = (int)($_POST['id'] ?? 0);
        if (!(new Cliente())->agregarEtiqueta($id, (string)($_POST['etiqueta'] ?? ''))) {
            $_SESSION['cli_error'] = 'Escribe el nombre de la etiqueta.';
        }
        $this->volver($id);
    }

    public function quitarEtiqueta()
    {
        $this->requireLogin();
        $this->soloPost();
        $this->requireCsrf();
        $id = (int)($_POST['id'] ?? 0);
        (new Cliente())->quitarEtiqueta($id, (string)($_POST['etiqueta'] ?? ''));
        $this->volver($id);
    }

    /* ─────────────────────────────  Apoyo  ───────────────────────────── */

    /** Lo que está pidiendo la lista: texto, nivel, etiqueta y página. Se conserva al abrir una ficha. */
    private function filtros(): array
    {
        $nivel = (string)($_GET['nivel'] ?? '');
        return [
            'q'        => mb_substr(trim((string)($_GET['q'] ?? '')), 0, 60),
            'nivel'    => in_array($nivel, Cliente::NIVELES, true) ? $nivel : '',
            'etiqueta' => mb_substr(trim((string)($_GET['etiqueta'] ?? '')), 0, 40),
            'pag'      => max(1, (int)($_GET['pag'] ?? 1)),
        ];
    }

    /** Vuelve a la lista con los mismos filtros (que viajan en el formulario) y, si hay, con la ficha abierta. */
    private function volver(int $id): void
    {
        $q = [];
        foreach (['q', 'nivel', 'etiqueta', 'pag'] as $k) {
            $v = trim((string)($_POST['v_' . $k] ?? ''));
            if ($v !== '' && !($k === 'pag' && $v === '1')) $q[$k] = mb_substr($v, 0, 60);
        }
        if ($id > 0) $q['id'] = $id;
        $this->ir('/AdminClientes/index' . ($q ? '?' . http_build_query($q) : ''));
    }

    private function nombreVendedora(int $id): string
    {
        if ($id <= 0) return '';
        try {
            $v = (new Vendedora())->porId($id);
            return $v ? (string)$v['nombre'] : '';
        } catch (\Throwable $e) {
            return '';
        }
    }

    private function flash(string $clave): string
    {
        $v = (string)($_SESSION[$clave] ?? '');
        unset($_SESSION[$clave]);
        return $v;
    }

    private function ir(string $ruta): void
    {
        header('Location: ' . BASE_URL . $ruta);
        exit;
    }

    private function soloPost(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            http_response_code(405);
            exit('Método no permitido');
        }
    }

    private function requireLogin(): void
    {
        if (empty($_SESSION['usuario_id'])) {
            header('Location: ' . BASE_URL . '/Auth/login');
            exit;
        }
    }
}
