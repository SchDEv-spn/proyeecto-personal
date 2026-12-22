<?php /* Filtros + lista de chats. Se repinta sola (AdminBandeja/refrescar). Necesita _ayudas.php. */ ?>
<nav class="bdj-filtros" aria-label="Filtrar chats">
    <?php foreach (['todas' => 'Todas', 'sin_responder' => 'Sin responder', 'cerradas' => 'Cerradas'] as $k => $nom): ?>
        <a class="cli-filtro" href="<?= $esc($bUrl(['filtro' => $k, 'c' => null])) ?>"<?= $filtro === $k ? ' aria-current="true"' : '' ?>><?= $esc($nom) ?> <b><?= (int)$contadores[$k] ?></b></a>
    <?php endforeach; ?>
</nav>

<?php if (!$chats): ?>
    <div class="bdj-vacio">
        <i class="fab fa-whatsapp" aria-hidden="true"></i>
        <?php if ($q !== ''): ?>
            <p>Ningún chat coincide con «<?= $esc($q) ?>».</p>
            <a href="<?= $esc($bUrl(['q' => null, 'c' => null])) ?>">Ver todos</a>
        <?php elseif ($filtro === 'sin_responder'): ?>
            <p>No hay chats esperando respuesta.</p>
        <?php elseif ($filtro === 'cerradas'): ?>
            <p>No hay chats cerrados.</p>
        <?php else: ?>
            <p>Todavía no ha escrito nadie. Los mensajes aparecen aquí solos cuando WhatsApp esté conectado.</p>
        <?php endif; ?>
    </div>
<?php else: ?>
    <ul class="bdj-chats">
        <?php foreach ($chats as $ch):
            $sel = $conv && (int)$conv['id'] === (int)$ch['id'];
            $nivel = $ch['cli_riesgo'] ?? '';
            $sinResp = $ch['estado'] === 'abierta' && $ch['ultimo_mensaje_dir'] === 'in'; ?>
            <li>
                <a class="bdj-chat<?= $sel ? ' is-activo' : '' ?><?= (int)$ch['no_leidos'] > 0 ? ' is-nuevo' : '' ?>" href="<?= $esc($bUrl(['c' => (int)$ch['id']])) ?>"<?= $sel ? ' aria-current="true"' : '' ?>>
                    <span class="cli-avatar<?= $nivel ? ' cli-avatar--' . $esc($nivel) : '' ?>" aria-hidden="true"><?= $esc($bIniciales($ch['nombre_mostrar'])) ?></span>
                    <span class="bdj-chat__txt">
                        <span class="bdj-chat__fila">
                            <b><?= $esc($ch['nombre_mostrar']) ?></b>
                            <small><?= $esc($bHoraLista($ch['ultimo_mensaje_at'])) ?></small>
                        </span>
                        <span class="bdj-chat__fila">
                            <span class="bdj-chat__ultimo"><?= $ch['ultimo_mensaje_dir'] === 'out' ? '<i class="fas fa-reply" aria-label="Tú:"></i> ' : '' ?><?= $esc($ch['ultimo_mensaje_texto'] !== '' ? $ch['ultimo_mensaje_texto'] : '…') ?></span>
                            <?php if ((int)$ch['no_leidos'] > 0): ?>
                                <span class="bdj-chat__globo" aria-label="<?= (int)$ch['no_leidos'] ?> sin leer"><?= (int)$ch['no_leidos'] > 99 ? '99+' : (int)$ch['no_leidos'] ?></span>
                            <?php elseif ($sinResp): ?>
                                <span class="bdj-chat__estado">Sin responder</span>
                            <?php endif; ?>
                        </span>
                    </span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
