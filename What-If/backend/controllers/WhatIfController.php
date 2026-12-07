<?php
/**
 * What-If/backend/controllers/WhatIfController.php
 * Classe de base des contrôleurs du module « Et si… ».
 *
 * Elle garde tout ce que donne le Controller commun (redirect(), capture(), données partagées
 * $t, $lang, $dir, $csrfToken) et cherche seulement les vues dans le dossier du module :
 *   renderFront('etsi', [...])       -> What-If/pages/front/etsi.php (page complète du frontoffice,
 *                                       avec les includes communs views/front/includes/*)
 *   render('etsi_admin', [...])      -> What-If/pages/back/etsi_admin.php, placée dans le layout
 *                                       commun du backoffice (views/back/layout.php)
 * Les scripts d'une page du backoffice ($scriptsView) peuvent être ceux de l'équipe
 * (views/back/pages/users_scripts.php : confirmation avant suppression ; user_form_scripts.php :
 * validation des formulaires) : ils sont cherchés dans le module, puis dans views/back/pages/.
 * Ainsi controllers/Controller.php reste inchangé.
 */
abstract class WhatIfController extends Controller
{
    /** Page du frontoffice du module (mêmes variables que Controller::renderFront) */
    protected function renderFront(string $view, array $data = []): void
    {
        $data['pageTitle'] = $data['pageTitle'] ?? $this->title;
        $data['currentPage'] = $data['currentPage'] ?? $this->page;
        echo $this->capture(WHATIF_PATH . '/pages/front/' . $view . '.php', $data);
    }

    /** Page du backoffice du module, dans le layout commun (mêmes variables que Controller::render) */
    protected function render(string $view, array $data = [], ?string $scriptsView = null): void
    {
        $data['title'] = $data['title'] ?? $this->title;
        $data['currentPage'] = $data['currentPage'] ?? $this->page;
        $data['content'] = $this->capture(WHATIF_PATH . '/pages/back/' . $view . '.php', $data);
        $data['extraScripts'] = '';
        if ($scriptsView !== null) {
            $own = WHATIF_PATH . '/pages/back/' . $scriptsView . '.php';
            $data['extraScripts'] = $this->capture(is_file($own) ? $own : LABTRACK_PATH . '/views/back/pages/' . $scriptsView . '.php', $data);
        }
        echo $this->capture(LABTRACK_PATH . '/views/back/layout.php', $data);
    }
}
