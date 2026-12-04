<?php
/**
 * views/back/pages/infos_scripts.php
 * Scripts propres aux pages "Articles" et "Alertes" du backoffice.
 * users.js : demande une confirmation avant une suppression (form[data-confirm]).
 * infos.js : validation JavaScript des formulaires (confort ; le serveur revérifie tout).
 */
?>
<script src="assets/back/js/users.js"></script>
<script src="<?= e(asset('assets/back/js/infos.js')) ?>"></script>
