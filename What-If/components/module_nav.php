<?php
/**
 * What-If/components/module_nav.php
 * Navigation entre les deux parties du module What-If : l'assistant (conversations avec Gemini)
 * et « Mon programme » (formulaire, programme personnalisé, suivi). Incluse en haut des pages du module.
 * Variables : $currentPage, $t
 */
$wiAssistant = $currentPage === 'etsi';
?>
<nav class="lt-wi-tabs mb-4" aria-label="<?= e($t['mod_etsi']) ?>">
    <a class="lt-wi-tab<?= $wiAssistant ? ' is-active' : '' ?>" href="index.php?page=etsi"<?= $wiAssistant ? ' aria-current="page"' : '' ?>>
        <i class="icofont-ui-chat" aria-hidden="true"></i><span><?= $t['etsi_tab_assistant'] ?></span>
    </a>
    <a class="lt-wi-tab<?= $wiAssistant ? '' : ' is-active' ?>" href="index.php?page=etsi_programme"<?= $wiAssistant ? '' : ' aria-current="page"' ?>>
        <i class="icofont-heart-beat-alt" aria-hidden="true"></i><span><?= $t['etsi_tab_programme'] ?></span>
    </a>
</nav>
<?php unset($wiAssistant);
