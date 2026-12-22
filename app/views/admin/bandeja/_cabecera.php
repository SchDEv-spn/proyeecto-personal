<?php /* Cabecera del chat abierto. Se repinta sola. Necesita _ayudas.php y $conv. */
[$vClase, $vTxt] = $bVentana((int)$conv['ventana']);
$nivel = $conv['cli_riesgo'] ?? '';
?>
<a class="bdj-volver" href="<?= $esc($bUrl(['c' => null])) ?>" aria-label="Volver a los chats"><i class="fas fa-arrow-left" aria-hidden="true"></i></a>
<span class="cli-avatar<?= $nivel ? ' cli-avatar--' . $esc($nivel) : '' ?>" aria-hidden="true"><?= $esc($bIniciales($conv['nombre_mostrar'])) ?></span>
<div class="bdj-cab__quien">
    <h2><?= $esc($conv['nombre_mostrar']) ?></h2>
    <p>
        <?= $esc($conv['telefono_mostrar']) ?>
        <?php if (!empty($conv['referral_titulo'])): ?> · llegó por anuncio «<?= $esc($conv['referral_titulo']) ?>»<?php elseif (!empty($conv['referral_ad_id'])): ?> · llegó por un anuncio<?php endif; ?>
    </p>
</div>
<span class="bdj-ventana bdj-ventana--<?= $vClase ?>" title="WhatsApp deja escribir libre durante 24 horas desde el último mensaje del cliente"><i class="fas fa-<?= $vClase === 'abierta' ? 'clock' : 'lock' ?>" aria-hidden="true"></i> <?= $esc($vTxt) ?></span>
<?php if (!empty($conv['cli_id'])): ?>
    <a class="bdj-cab__cliente" href="<?= BASE_URL ?>/AdminClientes/index?id=<?= (int)$conv['cli_id'] ?>" aria-label="Ver la ficha del cliente"><i class="fas fa-address-card" aria-hidden="true"></i></a>
<?php endif; ?>
