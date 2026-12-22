<?php /* Burbujas del chat abierto. Se repinta sola. Necesita _ayudas.php y $conv. */
$mensajes = $conv['mensajes'] ?? [];

// Las reacciones no son burbujas: se pegan al mensaje al que reaccionan (la última gana; vacía = la quitó).
$reacciones = [];
$porWamid = [];
foreach ($mensajes as $m) {
    if ($m['tipo'] === 'reaction') {
        if ($m['contexto_wamid']) $reacciones[$m['contexto_wamid']] = (string)$m['cuerpo'];
        continue;
    }
    $porWamid[$m['wamid']] = $m;
}

$ticks = [
    'pending'   => ['fa-regular fa-clock', 'Enviando'],
    'sent'      => ['fas fa-check', 'Enviado'],
    'delivered' => ['fas fa-check-double', 'Entregado'],
    'read'      => ['fas fa-check-double bdj-leido', 'Leído'],
    'failed'    => ['fas fa-circle-exclamation', 'No se pudo enviar'],
];
$mediaUrl = static fn(array $m) => BASE_URL . '/AdminBandeja/media/' . (int)$m['id'];
$diaAnterior = null;
?>
<?php if (!$mensajes): ?>
    <p class="bdj-sin-mensajes">Todavía no hay mensajes en este chat.</p>
<?php endif; ?>
<?php if (count($mensajes) >= 120): ?>
    <p class="bdj-sin-mensajes">Se muestran los últimos 120 mensajes.</p>
<?php endif; ?>
<?php foreach ($mensajes as $m):
    if ($m['tipo'] === 'reaction') continue;
    $dia = $bDia($m['creado_at']);
    if ($dia !== $diaAnterior): $diaAnterior = $dia; ?>
        <div class="bdj-dia"><span><?= $esc($dia) ?></span></div>
    <?php endif;
    $sale = $m['direccion'] === 'out';
    $extra = $m['extra'] ? (json_decode($m['extra'], true) ?: []) : [];
    $cuerpo = (string)($m['cuerpo'] ?? '');
?>
    <div class="bdj-msg bdj-msg--<?= $sale ? 'out' : 'in' ?><?= $m['estado'] === 'failed' ? ' bdj-msg--fallo' : '' ?>">
        <?php if ($m['contexto_wamid'] && isset($porWamid[$m['contexto_wamid']])):
            $cit = $porWamid[$m['contexto_wamid']]; ?>
            <div class="bdj-cita"><?= $esc(mb_strimwidth((string)($cit['cuerpo'] ?: ucfirst($cit['tipo'])), 0, 90, '…')) ?></div>
        <?php endif; ?>

        <?php switch ($m['tipo']):
            case 'image': case 'sticker': ?>
                <a href="<?= $esc($mediaUrl($m)) ?>" target="_blank" rel="noopener" class="bdj-foto">
                    <img src="<?= $esc($mediaUrl($m)) ?>" alt="<?= $m['tipo'] === 'sticker' ? 'Sticker' : 'Foto del cliente' ?>" loading="lazy">
                </a>
                <?php break;
            case 'audio': ?>
                <audio controls preload="none" src="<?= $esc($mediaUrl($m)) ?>"></audio>
                <span class="bdj-etq"><i class="fas fa-microphone" aria-hidden="true"></i> <?= !empty($extra['voice']) ? 'Nota de voz' : 'Audio' ?></span>
                <?php break;
            case 'video': ?>
                <video controls preload="none" src="<?= $esc($mediaUrl($m)) ?>"></video>
                <?php break;
            case 'document': ?>
                <a class="bdj-doc" href="<?= $esc($mediaUrl($m)) ?>" target="_blank" rel="noopener">
                    <i class="fas fa-file-lines" aria-hidden="true"></i>
                    <span><?= $esc($m['media_nombre'] ?: 'Documento') ?></span>
                </a>
                <?php break;
            case 'location':
                $lat = $extra['lat'] ?? null; $lng = $extra['lng'] ?? null; ?>
                <a class="bdj-doc" href="https://www.google.com/maps?q=<?= rawurlencode((string)$lat) ?>,<?= rawurlencode((string)$lng) ?>" target="_blank" rel="noopener">
                    <i class="fas fa-location-dot" aria-hidden="true"></i><span><?= $esc($cuerpo !== '' ? $cuerpo : 'Ubicación compartida') ?></span>
                </a>
                <?php $cuerpo = ''; break;
            case 'interactive': case 'button': ?>
                <span class="bdj-etq"><i class="fas fa-hand-pointer" aria-hidden="true"></i> Tocó un botón</span>
                <?php break;
            case 'contacts': ?>
                <span class="bdj-etq"><i class="fas fa-address-card" aria-hidden="true"></i> Compartió un contacto</span>
                <?php break;
            case 'text': case 'template':
                break;
            default: ?>
                <span class="bdj-etq bdj-etq--raro"><i class="fas fa-circle-question" aria-hidden="true"></i> <?= $m['tipo'] === 'unsupported' ? 'Un mensaje que WhatsApp no deja ver aquí' : 'Mensaje de tipo «' . $esc($m['tipo']) . '»' ?></span>
        <?php endswitch; ?>

        <?php if ($cuerpo !== ''): ?>
            <p class="bdj-texto"><?= nl2br($esc($cuerpo)) ?></p>
        <?php endif; ?>

        <span class="bdj-pie">
            <?php if ($sale): ?><span class="bdj-quien"><?= $esc(preg_replace('/^usuario:/', '', $m['enviado_por']) === 'bot' ? 'bot' : preg_replace('/^usuario:/', '', $m['enviado_por'])) ?> · </span><?php endif; ?>
            <?= $esc($bHora($m['creado_at'])) ?>
            <?php if ($sale && isset($ticks[$m['estado']])): ?>
                <i class="<?= $ticks[$m['estado']][0] ?>" title="<?= $esc($ticks[$m['estado']][1]) ?>" aria-label="<?= $esc($ticks[$m['estado']][1]) ?>"></i>
            <?php endif; ?>
        </span>
        <?php if ($m['estado'] === 'failed'): ?>
            <span class="bdj-error">No le llegó<?= $m['error'] ? ': ' . $esc($m['error']) : '' ?></span>
        <?php endif; ?>
        <?php if (!empty($reacciones[$m['wamid']])): ?>
            <span class="bdj-reaccion" title="Reacción del cliente"><?= $esc($reacciones[$m['wamid']]) ?></span>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
