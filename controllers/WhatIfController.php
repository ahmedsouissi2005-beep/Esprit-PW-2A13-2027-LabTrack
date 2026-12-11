<?php
/**
 * controllers/WhatIfController.php
 * Classe de base des contrôleurs du module « Et si… ».
 *
 * Elle garde tout ce que donne le Controller commun (redirect(), capture(), données partagées
 * $t, $lang, $dir, $csrfToken) et cherche seulement les vues dans le dossier du module :
 *   renderFront('etsi', [...])       -> views/front/etsi/etsi.php (page complète du frontoffice,
 *                                       avec les includes communs views/front/includes/*)
 *   render('etsi_admin', [...])      -> views/back/pages/etsi_admin.php, placée dans le layout
 *                                       commun du backoffice (views/back/layout.php)
 * Les scripts d'une page du backoffice ($scriptsView) peuvent être ceux de l'équipe
 * (views/back/pages/users_scripts.php : confirmation avant suppression ; user_form_scripts.php :
 * validation des formulaires) : ils sont, comme ceux du module, dans views/back/pages/.
 * Ainsi controllers/Controller.php reste inchangé.
 *
 * database() donne la connexion commune avec les tables du module à jour (migrations appliquées au besoin).
 */
require_once LABTRACK_PATH . '/config/database.php';

abstract class WhatIfController extends Controller
{
    /**
     * Connexion à la base commune (config/database.php), tables du module à jour : les migrations en attente
     * sont appliquées au premier appel de la requête (WhatIfMigrator). Si la base ne peut pas être mise à jour,
     * la réponse est un 503 sans détail technique ; la cause est écrite dans le journal d'erreurs de PHP.
     */
    protected function database(): PDO
    {
        $db = Database::getConnexion();
        try {
            WhatIfMigrator::ensureUpToDate($db);
        } catch (Throwable $e) {
            error_log('What-If : base non mise à jour - ' . $e->getMessage());
            $this->unavailable();
        }
        return $db;
    }

    /** Réponse 503 « module indisponible », en JSON pour l'API de l'assistant, en texte simple pour une page */
    private function unavailable(): never
    {
        $message = AuthController::loadTranslations()['etsi_err_unavailable'] ?? 'Service unavailable';
        http_response_code(503);
        header('Retry-After: 30');
        header('Cache-Control: no-store');
        if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')) {
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'code' => 'unavailable', 'error' => $message, 'retryable' => true], JSON_UNESCAPED_UNICODE);
        } else {
            header('Content-Type: text/plain; charset=utf-8');
            echo $message;
        }
        exit;
    }

    /** Jeton CSRF du formulaire POST (champ csrf_token) identique à celui de la session ? */
    protected function checkCsrf(): bool
    {
        $token = $_POST['csrf_token'] ?? null;
        return is_string($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }

    /** Identifiant du compte connecté (0 sans connexion) */
    protected function me(): int
    {
        return (int) ($_SESSION['user_id'] ?? 0);
    }

    /** Page du frontoffice du module (mêmes variables que Controller::renderFront) */
    protected function renderFront(string $view, array $data = []): void
    {
        $data['pageTitle'] = $data['pageTitle'] ?? $this->title;
        $data['currentPage'] = $data['currentPage'] ?? $this->page;
        echo $this->capture(LABTRACK_PATH . '/views/front/etsi/' . $view . '.php', $data);
    }

    /** Page du backoffice du module, dans le layout commun (mêmes variables que Controller::render) */
    protected function render(string $view, array $data = [], ?string $scriptsView = null): void
    {
        $data['title'] = $data['title'] ?? $this->title;
        $data['currentPage'] = $data['currentPage'] ?? $this->page;
        $data['content'] = $this->capture(LABTRACK_PATH . '/views/back/pages/' . $view . '.php', $data);
        $data['extraScripts'] = '';
        if ($scriptsView !== null) {
            $data['extraScripts'] = $this->capture(LABTRACK_PATH . '/views/back/pages/' . $scriptsView . '.php', $data);
        }
        echo $this->capture(LABTRACK_PATH . '/views/back/layout.php', $data);
    }
}
