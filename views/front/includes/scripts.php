<?php
/**
 * views/front/includes/scripts.php
 * Scripts JavaScript communs, placés juste avant </body>.
 */
?>
<script src="assets/front/plugins/jquery/jquery.js"></script>
<script src="assets/front/plugins/bootstrap/bootstrap.min.js"></script>
<script src="assets/front/plugins/slick-carousel/slick/slick.min.js"></script>
<script src="assets/front/js/script.js"></script>
<script src="<?= e(asset('assets/front/js/labtrack.js')) ?>"></script>
<script src="<?= e(asset('assets/js/form-validation.js')) ?>"></script>
<?php if (!empty($_SESSION['user_id'])): ?>
<script src="<?= e(asset('assets/front/js/family-notify.js')) ?>" defer></script>
<?php endif; ?>
