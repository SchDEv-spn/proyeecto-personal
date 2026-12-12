<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Mi Perfil</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="manifest" href="<?= BASE_URL ?>/public/manifest.php">
    <meta name="theme-color" content="#0E4B39">
<?php include __DIR__ . '/../partials/_head_fonts.php'; ?>
    <link rel="stylesheet" href="<?= asset_url('public/css/admin-unified.css') ?>">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <script>if('serviceWorker' in navigator) navigator.serviceWorker.register('<?= BASE_URL ?>/sw.js');</script>
    <style>
        .perfil-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: var(--sp-5);
            align-items: start;
        }
        @media (max-width: 860px) {
            .perfil-grid { grid-template-columns: 1fr; }
        }

        .perfil-card {
            background: var(--surface);
            border-radius: var(--r-xl);
            box-shadow: var(--shadow-sm);
            padding: var(--sp-7) var(--sp-7) var(--sp-8);
            min-width: 0;
        }
        @media (max-width: 479px) { .perfil-card { padding: var(--sp-5) var(--sp-5) var(--sp-6); } }

        .perfil-id {
            display: flex;
            align-items: center;
            gap: var(--sp-4);
            padding-bottom: var(--sp-5);
            margin-bottom: var(--sp-5);
            border-bottom: 1px solid var(--border);
        }
        .perfil-id strong {
            display: block;
            font-family: var(--font-display);
            font-size: var(--text-xl);
            font-weight: 800;
            letter-spacing: -.02em;
            color: var(--tx);
            line-height: 1.2;
        }
        .perfil-id span { display: block; font-size: var(--text-sm); color: var(--tx-muted); overflow-wrap: anywhere; }

        .avatar-ring {
            flex-shrink: 0;
            width: 68px;
            height: 68px;
            border-radius: var(--r-full);
            background: var(--green-dark);
            color: var(--sun);
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: var(--font-display);
            font-size: 1.6rem;
            font-weight: 800;
            letter-spacing: -.02em;
            text-transform: uppercase;
        }

        .perfil-card-title {
            font-family: var(--font-display);
            font-size: var(--text-lg);
            font-weight: 800;
            letter-spacing: -.02em;
            color: var(--tx);
            margin-bottom: var(--sp-5);
            display: flex;
            align-items: center;
            gap: var(--sp-3);
        }
        .perfil-card-title i {
            width: 34px;
            height: 34px;
            border-radius: var(--r-full);
            background: var(--mint);
            color: var(--green-dark);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: .85rem;
        }

        .field-group {
            display: flex;
            flex-direction: column;
            gap: var(--sp-4);
            margin-bottom: var(--sp-6);
        }

        .field-label {
            display: block;
            font-size: var(--text-sm);
            font-weight: 700;
            color: var(--tx);
            margin-bottom: var(--sp-2);
        }

        .field-input {
            width: 100%;
            box-sizing: border-box;
            min-height: 46px;
            background: var(--surface-2);
            border: 1.5px solid var(--border);
            border-radius: var(--r-md);
            color: var(--tx);
            font-family: var(--font);
            font-size: var(--text-base);
            padding: .7rem 1rem;
            transition: border-color .18s, box-shadow .18s, background .18s;
        }
        .field-input:hover { border-color: var(--border-strong); }
        .field-input:focus {
            outline: none;
            background: var(--surface);
            border-color: var(--green-dark);
            box-shadow: 0 0 0 4px var(--green-glow);
        }
        .field-input::placeholder { color: var(--tx-dim); }

        .btn-save {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: var(--sp-2);
            min-height: 46px;
            background: var(--green-dark);
            color: #fff;
            border: none;
            border-radius: var(--r-full);
            font-family: var(--font);
            font-size: var(--text-base);
            font-weight: 700;
            padding: .7rem 1.6rem;
            cursor: pointer;
            box-shadow: 0 6px 16px rgba(14, 75, 57, .22);
            transition: background .18s, transform .12s, box-shadow .18s;
        }
        .btn-save:hover { background: var(--green-dark-h); transform: translateY(-1px); }
        .btn-save:active { transform: translateY(0); }
        .btn-save:focus-visible { outline: 3px solid var(--sun); outline-offset: 2px; }

        .flash-banner {
            display: flex;
            align-items: center;
            gap: var(--sp-3);
            padding: var(--sp-3) var(--sp-4);
            border-radius: var(--r-lg);
            font-size: var(--text-sm);
            font-weight: 600;
            margin-bottom: var(--sp-5);
        }
        .flash-ok    { background: var(--mint);     color: var(--green-dark); }
        .flash-error { background: var(--coral-bg); color: var(--coral-tx); }

        .divider {
            border: none;
            border-top: 1px solid var(--border);
            margin: var(--sp-2) 0;
        }

        .hint {
            font-size: var(--text-xs);
            color: var(--tx-muted);
            margin-top: var(--sp-2);
        }
    </style>
</head>
<body>
<?php
$usuario       = $usuario       ?? [];
$flash         = $flash         ?? null;
$usuarioNombre = $_SESSION['usuario_nombre'] ?? ($usuario['nombre'] ?? 'Admin');
$usuarioEmail  = $_SESSION['usuario_email']  ?? ($usuario['email']  ?? '');

$initials = strtoupper(substr($usuarioNombre, 0, 1) . (strpos($usuarioNombre, ' ') !== false ? substr($usuarioNombre, strpos($usuarioNombre, ' ') + 1, 1) : ''));
?>

<div class="sidebar-overlay" aria-hidden="true"></div>
<div class="app-shell">

    <?php require __DIR__ . '/../partials/_sidebar.php'; ?>

    <main class="material-main">
        <?php
        $pageTitle       = 'Mi Perfil';
        $pageSubtitle    = 'Administra tu información de acceso';
        $showRangeFilter = false;
        $showSearch      = false;
        require __DIR__ . '/../partials/_header.php';
        ?>

        <section class="material-content">

            <?php if ($flash): ?>
                <div class="flash-banner flash-<?= $flash['tipo'] === 'ok' ? 'ok' : 'error' ?>">
                    <i class="fas fa-<?= $flash['tipo'] === 'ok' ? 'check-circle' : 'exclamation-circle' ?>"></i>
                    <?= htmlspecialchars($flash['msg']) ?>
                </div>
            <?php endif; ?>

            <div class="perfil-grid">

                <!-- ── Información personal ── -->
                <div class="perfil-card">
                    <div class="perfil-id">
                        <div class="avatar-ring" aria-hidden="true"><?= htmlspecialchars($initials ?: '?') ?></div>
                        <div>
                            <strong><?= htmlspecialchars($usuario['nombre'] ?? $usuarioNombre) ?></strong>
                            <span><?= htmlspecialchars($usuario['email'] ?? $usuarioEmail) ?></span>
                        </div>
                    </div>

                    <div class="perfil-card-title">
                        <i class="fas fa-id-card"></i>
                        Información personal
                    </div>

                    <form method="POST" action="<?= BASE_URL ?>/AdminPerfil/guardar" autocomplete="off">
                        <?= csrf_field() ?>
                        <input type="hidden" name="accion" value="perfil">

                        <div class="field-group">
                            <div>
                                <label class="field-label" for="nombre">Nombre completo</label>
                                <input
                                    id="nombre"
                                    type="text"
                                    name="nombre"
                                    class="field-input"
                                    value="<?= htmlspecialchars($usuario['nombre'] ?? '') ?>"
                                    required
                                    maxlength="120"
                                >
                            </div>
                            <div>
                                <label class="field-label" for="email">Correo electrónico</label>
                                <input
                                    id="email"
                                    type="email"
                                    name="email"
                                    class="field-input"
                                    value="<?= htmlspecialchars($usuario['email'] ?? '') ?>"
                                    required
                                    maxlength="180"
                                >
                            </div>
                        </div>

                        <button type="submit" class="btn-save">
                            <i class="fas fa-save"></i> Guardar cambios
                        </button>
                    </form>
                </div>

                <!-- ── Cambiar contraseña ── -->
                <div class="perfil-card">
                    <div class="perfil-card-title">
                        <i class="fas fa-lock"></i>
                        Cambiar contraseña
                    </div>

                    <form method="POST" action="<?= BASE_URL ?>/AdminPerfil/guardar" autocomplete="new-password">
                        <?= csrf_field() ?>
                        <input type="hidden" name="accion" value="password">

                        <div class="field-group">
                            <div>
                                <label class="field-label" for="password_actual">Contraseña actual</label>
                                <input
                                    id="password_actual"
                                    type="password"
                                    name="password_actual"
                                    class="field-input"
                                    placeholder="••••••••"
                                    required
                                    autocomplete="current-password"
                                >
                            </div>

                            <hr class="divider">

                            <div>
                                <label class="field-label" for="password_nueva">Nueva contraseña</label>
                                <input
                                    id="password_nueva"
                                    type="password"
                                    name="password_nueva"
                                    class="field-input"
                                    placeholder="Mínimo 8 caracteres"
                                    required
                                    minlength="8"
                                    autocomplete="new-password"
                                >
                                <p class="hint">Al menos 8 caracteres.</p>
                            </div>
                            <div>
                                <label class="field-label" for="password_confirmar">Confirmar nueva contraseña</label>
                                <input
                                    id="password_confirmar"
                                    type="password"
                                    name="password_confirmar"
                                    class="field-input"
                                    placeholder="Repite la nueva contraseña"
                                    required
                                    minlength="8"
                                    autocomplete="new-password"
                                >
                            </div>
                        </div>

                        <button type="submit" class="btn-save" id="btnCambiarPass">
                            <i class="fas fa-key"></i> Cambiar contraseña
                        </button>
                    </form>
                </div>

            </div>

        </section>
    </main>
</div>

<script src="<?= asset_url('public/js/modal-a11y.js') ?>"></script>

<script src="<?= asset_url('public/js/funciones.js') ?>"></script>
<script>
    // Confirm password match before submit
    document.getElementById('btnCambiarPass').closest('form').addEventListener('submit', function(e) {
        const nueva     = document.getElementById('password_nueva').value;
        const confirmar = document.getElementById('password_confirmar').value;
        if (nueva !== confirmar) {
            e.preventDefault();
            alert('Las contraseñas no coinciden.');
        }
    });
</script>
</body>
</html>
