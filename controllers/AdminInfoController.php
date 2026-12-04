<?php
/**
 * controllers/AdminInfoController.php
 * BACKOFFICE du module "Infos et alertes santé" (rôle admin uniquement) :
 * CRUD des articles et des alertes. La logique (SQL, validation) reste dans
 * InfoController, comme AdminController s'appuie sur AuthController.
 */
class AdminInfoController extends Controller
{
    protected string $page = 'admin_articles';
    protected string $title = 'LabTrack Admin';

    private InfoController $info;
    private AuthController $auth;
    private array $t;

    public function __construct()
    {
        // Le rôle est vérifié côté serveur pour CHAQUE page et action
        AuthController::requireRole('admin');
        $this->info = new InfoController();
        $this->auth = new AuthController();
        $this->t    = AuthController::loadTranslations();
    }

    // ---------------------------- ARTICLES ----------------------------

    public function articles(): void
    {
        FeedImporter::maybeRun(Database::getConnexion()); // au plus une fois toutes les N heures (config/import.php)
        $q         = trim(InfoController::str($_GET['q'] ?? ''));
        $categorie = InfoController::str($_GET['categorie'] ?? '');
        $statut    = InfoController::str($_GET['statut'] ?? '');

        $this->render('articles', [
            'title'       => $this->t['adm_articles'] . ' · LabTrack Admin',
            'currentPage' => 'admin_articles',
            'articles'    => $this->info->adminSearchArticles($q, $categorie, $statut),
            'lastImport'  => FeedImporter::lastImport(Database::getConnexion()),
            'importEvery' => (int) (FeedImporter::config()['auto_heures'] ?? 0),
            'drafts'      => count($this->info->adminSearchArticles('', '', 'brouillon')),
            'query'       => $q,
            'categorie'   => in_array($categorie, InfoController::CATEGORIES, true) ? $categorie : '',
            'statut'      => in_array($statut, ['publie', 'brouillon'], true) ? $statut : '',
            'flash'       => AuthController::pullFlash(),
        ], 'infos_scripts');
    }

    /** Ajout (sans ?id=) ou modification (avec ?id=) : GET affiche, POST enregistre */
    public function articleForm(): void
    {
        $id      = (int) ($_GET['id'] ?? 0);
        $editing = $id > 0;
        $target  = $editing ? $this->info->findArticle($id) : null;

        if ($editing && !$target) {
            AuthController::setFlash('error', 'err_article_not_found');
            $this->redirect('admin_articles');
        }

        $errors = [];
        $old = $target
            ? [
                'titre' => $target->getTitre(), 'resume' => $target->getResume(), 'contenu' => $target->getContenu(),
                'categorie' => $target->getCategorie(), 'source' => $target->getSource(), 'source_url' => $target->getSourceUrl(),
                'langue' => $target->getLangue(), 'publie' => $target->isPublie() ? 1 : 0, 'notify' => 0,
            ]
            : [
                'titre' => '', 'resume' => '', 'contenu' => '', 'categorie' => 'prevention', 'source' => 'oms',
                'source_url' => '', 'langue' => AuthController::getLang(), 'publie' => 1, 'notify' => 1,
            ];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $errors = $this->info->adminSaveArticle($id, $_POST, (int) $_SESSION['user_id']);
            if (empty($errors)) {
                AuthController::setFlash('success', $editing ? 'msg_article_updated' : 'msg_article_created');
                $this->redirect('admin_articles');
            }
            // on réaffiche ce que l'admin a saisi
            foreach (['titre', 'resume', 'contenu', 'categorie', 'source', 'source_url', 'langue'] as $k) {
                $old[$k] = trim((string) ($_POST[$k] ?? ''));
            }
            $old['publie'] = !empty($_POST['publie']) ? 1 : 0;
            $old['notify'] = !empty($_POST['notify']) ? 1 : 0;
        }

        $heading = $editing ? $this->t['adm_edit_article'] : $this->t['adm_add_article'];
        $this->render('article_form', [
            'title'       => $heading . ' · LabTrack Admin',
            'heading'     => $heading,
            'currentPage' => 'admin_articles',
            'editing'     => $editing,
            'target'      => $target,
            'old'         => $old,
            'errors'      => $errors,
        ], 'infos_scripts');
    }

    public function importArticles(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->info->adminImportArticles($_POST);
        }
        $this->redirect('admin_articles');
    }

    public function calendarAlerts(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->info->adminCalendarAlerts($_POST);
        }
        $this->redirect('admin_alerts');
    }

    public function deleteArticle(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->info->adminDeleteArticle($_POST);
        }
        $this->redirect('admin_articles');
    }

    // ----------------------------- ALERTES -----------------------------

    public function alerts(): void
    {
        $type   = InfoController::str($_GET['type'] ?? '');
        $statut = InfoController::str($_GET['statut'] ?? '');

        $this->render('alerts', [
            'title'       => $this->t['adm_alerts'] . ' · LabTrack Admin',
            'currentPage' => 'admin_alerts',
            'alerts'      => $this->info->adminSearchAlerts($type, $statut),
            'type'        => in_array($type, InfoController::TYPES, true) ? $type : '',
            'statut'      => in_array($statut, ['active', 'inactive'], true) ? $statut : '',
            'flash'       => AuthController::pullFlash(),
        ], 'infos_scripts');
    }

    public function alertForm(): void
    {
        $id      = (int) ($_GET['id'] ?? 0);
        $editing = $id > 0;
        $target  = $editing ? $this->info->adminFindAlert($id) : null;

        if ($editing && !$target) {
            AuthController::setFlash('error', 'err_alert_not_found');
            $this->redirect('admin_alerts');
        }

        $errors = [];
        $old = $target
            ? [
                'type' => $target->getType(), 'titre' => $target->getTitre(), 'message' => $target->getMessage(),
                'langue' => $target->getLangue(), 'date_debut' => (string) $target->getDateDebut(),
                'date_fin' => (string) $target->getDateFin(), 'article_id' => (int) $target->getArticleId(),
                'active' => $target->isActive() ? 1 : 0, 'public' => $target->getPublic(),
            ]
            : [
                'type' => 'campagne', 'titre' => '', 'message' => '', 'langue' => AuthController::getLang(),
                'date_debut' => '', 'date_fin' => '', 'article_id' => 0, 'active' => 1, 'public' => 'tous',
            ];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $errors = $this->info->adminSaveAlert($id, $_POST);
            if (empty($errors)) {
                AuthController::setFlash('success', $editing ? 'msg_alert_updated' : 'msg_alert_created');
                $this->redirect('admin_alerts');
            }
            foreach (['type', 'titre', 'message', 'langue', 'date_debut', 'date_fin', 'public'] as $k) {
                $old[$k] = trim((string) ($_POST[$k] ?? ''));
            }
            $old['article_id'] = (int) ($_POST['article_id'] ?? 0);
            $old['active'] = !empty($_POST['active']) ? 1 : 0;
        }

        $heading = $editing ? $this->t['adm_edit_alert'] : $this->t['adm_add_alert'];
        $this->render('alert_form', [
            'title'       => $heading . ' · LabTrack Admin',
            'heading'     => $heading,
            'currentPage' => 'admin_alerts',
            'editing'     => $editing,
            'old'         => $old,
            'errors'      => $errors,
            'articleChoices' => $this->info->adminArticleChoices(),
        ], 'infos_scripts');
    }

    public function deleteAlert(): void
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->info->adminDeleteAlert($_POST);
        }
        $this->redirect('admin_alerts');
    }
}
