<?php
/**
 * What-If/backend/controllers/CoachAdminController.php
 * Backoffice du module "Et si…" (module de Yassine) :
 *  - état de Gemini et chiffres globaux de l'assistant (jamais le contenu des conversations) ;
 *  - chiffres globaux des programmes bien-être (jamais les réponses ni les programmes des patients) ;
 *  - CRUD du catalogue d'aliments : catégories (etsi_coach_categorie) et aliments
 *    (etsi_coach_aliment, clé étrangère categorie_id, jointure pour le nom de la catégorie).
 *    Les aliments actifs servent à composer les repas des programmes et leurs allergènes
 *    complètent la vérification des programmes (ProgrammeGenerator).
 *
 * Règles métier :
 *  - nom français obligatoire et unique (catégorie et aliment) ; arabe / anglais facultatifs
 *    (le français est utilisé s'ils sont vides) ;
 *  - une catégorie qui contient encore des aliments ne peut pas être supprimée ;
 *  - valeurs pour 100 g : protéines + glucides + lipides <= 100 g, et calories cohérentes avec
 *    les macros (4 kcal/g protéines et glucides, 9 kcal/g lipides), à 20 % près (ou 30 kcal) ;
 *  - un aliment désactivé n'est plus utilisé dans les repas (il reste dans le catalogue).
 * Sécurité : rôle admin obligatoire, CSRF sur chaque POST, requêtes préparées, PHP + JS.
 */
require_once LABTRACK_PATH . '/config/database.php';
require_once WHATIF_PATH . '/backend/services/GeminiConfig.php';
require_once WHATIF_PATH . '/backend/services/ConversationService.php';
require_once __DIR__ . '/ProgrammeController.php';
require_once __DIR__ . '/../models/CategorieModel.php';
require_once __DIR__ . '/../models/AlimentModel.php';

class CoachAdminController extends WhatIfController
{
    /** Nom, portion, allergènes : lettres (toutes langues), chiffres et ponctuation simple */
    private const LABEL_REGEX = "/^[\p{L}\p{N}][\p{L}\p{N}\s'’().,+\/%:-]{1,149}$/u";
    private const KCAL_TOLERANCE = 0.20;
    private const KCAL_TOLERANCE_MIN = 30;

    private PDO $db;
    private array $t;
    private string $lang;

    public function __construct()
    {
        AuthController::requireRole('admin');
        $this->db = Database::getConnexion();
        $this->t = AuthController::loadTranslations();
        $this->lang = AuthController::getLang();
    }

    /** Page "Et si…" : état de Gemini, chiffres de l'assistant et des programmes, catégories et aliments (recherche, filtre, tri) */
    public function dashboard(): void
    {
        $programmes = new ProgrammeController();   // crée les tables des programmes (et le catalogue de départ) si besoin
        $config = GeminiConfig::load();
        $query = trim((string) ($_GET['q'] ?? ''));
        $categorie = (int) ($_GET['categorie'] ?? 0);
        $sort = in_array($_GET['sort'] ?? '', ['nom', 'kcal', 'proteines', 'categorie'], true) ? $_GET['sort'] : 'categorie';
        $this->render('etsi_admin', [
            'title'       => $this->t['etsi_admin_title'] . ' · LabTrack Admin',
            'heading'     => $this->t['etsi_admin_title'],
            'currentPage' => 'admin_etsi',
            'admin'       => (new AuthController())->findById((int) $_SESSION['user_id']),
            'flash'       => AuthController::pullFlash(),
            'gemini'      => ['configured' => $config->isConfigured(), 'model' => $config->model()],
            'assistant'   => ConversationService::stats($this->db),
            'coach'       => $programmes->adminStats(),
            'categories'  => $this->categories(),
            'aliments'    => $this->aliments($query, $categorie, $sort),
            'query'       => $query,
            'catFilter'   => $categorie,
            'sort'        => $sort,
        ], 'users_scripts');   // confirmation avant suppression (assets/back/js/users.js)
    }

    // ==============================================================
    // CATÉGORIES
    // ==============================================================

    /** Ajouter (sans ?id=) ou modifier une catégorie */
    public function categorieForm(): void
    {
        $id = (int) ($_GET['id'] ?? 0);
        $categorie = $id > 0 ? $this->findCategorie($id) : null;
        if ($id > 0 && !$categorie) {
            $this->back('error', 'etsi_a_not_found');
        }
        $old = ['role' => $categorie ? $categorie->getRole() : 'autre'];
        foreach (['fr', 'ar', 'en'] as $l) {
            $old['nom_' . $l] = $categorie ? $categorie->getNomBrut($l) : '';
        }
        $errors = [];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            foreach (array_keys($old) as $k) {
                $old[$k] = trim((string) ($_POST[$k] ?? ''));
            }
            $errors = $this->saveCategorie($categorie, $old);
            if (!$errors) {
                $this->back('success', $categorie ? 'etsi_a_msg_cat_updated' : 'etsi_a_msg_cat_added');
            }
        }
        $heading = $categorie ? $this->t['etsi_a_cat_edit'] : $this->t['etsi_a_cat_add'];
        $this->render('etsi_categorie_form', [
            'title'       => $heading . ' · LabTrack Admin',
            'heading'     => $heading,
            'currentPage' => 'admin_etsi',
            'admin'       => (new AuthController())->findById((int) $_SESSION['user_id']),
            'categorie'   => $categorie,
            'old'         => $old,
            'errors'      => $errors,
        ], 'user_form_scripts');   // validation JavaScript (assets/js/form-validation.js)
    }

    /** POST : supprimer une catégorie, seulement si elle ne contient plus d'aliments */
    public function categorieDelete(): void
    {
        if (!$this->isPost()) {
            $this->back('error', 'err_csrf');   // jeton de sécurité invalide (session expirée, autre onglet…)
        }
        $categorie = $this->findCategorie((int) ($_POST['id'] ?? 0));
        if (!$categorie) {
            $this->back('error', 'etsi_a_not_found');
        }
        if ($categorie->getNbAliments() > 0) {
            $this->back('error', 'etsi_a_err_cat_not_empty');
        }
        $this->db->prepare('DELETE FROM etsi_coach_categorie WHERE id = :id')->execute(['id' => $categorie->getId()]);
        $this->back('success', 'etsi_a_msg_cat_deleted');
    }

    private function saveCategorie(?CategorieModel $categorie, array $values): array
    {
        if (!$this->checkCsrf()) {
            return [$this->t['err_csrf']];
        }
        $errors = [];
        foreach (['fr', 'ar', 'en'] as $l) {
            $v = $values['nom_' . $l];
            if (($l === 'fr' && $v === '') || ($v !== '' && (mb_strlen($v) > 60 || !preg_match(self::LABEL_REGEX, $v)))) {
                $errors[] = sprintf($this->t['etsi_a_err_name'], $this->t['lang_' . $l], 60);
            }
        }
        // Rôle dans l'assiette : utilisé par le mode « règles » pour composer les repas
        if (!in_array($values['role'], CategorieModel::ROLES, true)) {
            $errors[] = $this->t['etsi_a_err_role'];
        }
        if (!$errors && $this->nameTaken('etsi_coach_categorie', $values['nom_fr'], $categorie?->getId())) {
            $errors[] = $this->t['etsi_a_err_cat_exists'];
        }
        if ($errors) {
            return $errors;
        }
        $params = ['nom_fr' => $values['nom_fr'], 'nom_ar' => $values['nom_ar'], 'nom_en' => $values['nom_en'], 'role' => $values['role']];
        if ($categorie) {
            $this->db->prepare('UPDATE etsi_coach_categorie SET nom_fr = :nom_fr, nom_ar = :nom_ar, nom_en = :nom_en, role = :role WHERE id = :id')
                ->execute($params + ['id' => $categorie->getId()]);
        } else {
            $this->db->prepare('INSERT INTO etsi_coach_categorie (nom_fr, nom_ar, nom_en, role) VALUES (:nom_fr, :nom_ar, :nom_en, :role)')->execute($params);
        }
        return [];
    }

    // ==============================================================
    // ALIMENTS
    // ==============================================================

    /** Ajouter (sans ?id=, ?categorie= pour la présélectionner) ou modifier un aliment */
    public function alimentForm(): void
    {
        $id = (int) ($_GET['id'] ?? 0);
        $aliment = $id > 0 ? $this->findAliment($id) : null;
        if ($id > 0 && !$aliment) {
            $this->back('error', 'etsi_a_not_found');
        }
        $categories = $this->categories();
        if (!$categories) {
            $this->back('error', 'etsi_a_err_no_category');
        }
        $num = fn(float $v): string => rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.');
        $old = [
            'categorie_id' => (string) ($aliment ? $aliment->getCategorieId() : (int) ($_GET['categorie'] ?? 0)),
            'kcal'         => $aliment ? (string) $aliment->getKcal() : '',
            'proteines'    => $aliment ? $num($aliment->getProteines()) : '',
            'glucides'     => $aliment ? $num($aliment->getGlucides()) : '',
            'lipides'      => $aliment ? $num($aliment->getLipides()) : '',
            'portion'      => $aliment ? $aliment->getPortion() : '',
            'allergenes'   => $aliment ? $aliment->getAllergenes() : '',
            'local'        => $aliment ? $aliment->isLocal() : true,
            'actif'        => $aliment ? $aliment->isActif() : true,
        ];
        foreach (['fr', 'ar', 'en'] as $l) {
            $old['nom_' . $l] = $aliment ? $aliment->getNomBrut($l) : '';
        }
        $errors = [];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            foreach (array_keys($old) as $k) {
                $old[$k] = in_array($k, ['local', 'actif'], true) ? !empty($_POST[$k]) : trim((string) ($_POST[$k] ?? ''));
            }
            $errors = $this->saveAliment($aliment, $old);
            if (!$errors) {
                $this->back('success', $aliment ? 'etsi_a_msg_food_updated' : 'etsi_a_msg_food_added');
            }
        }
        $heading = $aliment ? $this->t['etsi_a_food_edit'] : $this->t['etsi_a_food_add'];
        $this->render('etsi_aliment_form', [
            'title'       => $heading . ' · LabTrack Admin',
            'heading'     => $heading,
            'currentPage' => 'admin_etsi',
            'admin'       => (new AuthController())->findById((int) $_SESSION['user_id']),
            'aliment'     => $aliment,
            'categories'  => $categories,
            'old'         => $old,
            'errors'      => $errors,
        ], 'user_form_scripts');
    }

    /** POST : activer / désactiver un aliment (un aliment désactivé n'est plus utilisé dans les repas) */
    public function alimentToggle(): void
    {
        if (!$this->isPost()) {
            $this->back('error', 'err_csrf');   // jeton de sécurité invalide (session expirée, autre onglet…)
        }
        $aliment = $this->findAliment((int) ($_POST['id'] ?? 0));
        if (!$aliment) {
            $this->back('error', 'etsi_a_not_found');
        }
        $this->db->prepare('UPDATE etsi_coach_aliment SET actif = :a WHERE id = :id')
            ->execute(['a' => $aliment->isActif() ? 0 : 1, 'id' => $aliment->getId()]);
        $this->back('success', $aliment->isActif() ? 'etsi_a_msg_food_off' : 'etsi_a_msg_food_on');
    }

    /** POST : supprimer un aliment */
    public function alimentDelete(): void
    {
        if (!$this->isPost()) {
            $this->back('error', 'err_csrf');   // jeton de sécurité invalide (session expirée, autre onglet…)
        }
        $aliment = $this->findAliment((int) ($_POST['id'] ?? 0));
        if (!$aliment) {
            $this->back('error', 'etsi_a_not_found');
        }
        $this->db->prepare('DELETE FROM etsi_coach_aliment WHERE id = :id')->execute(['id' => $aliment->getId()]);
        $this->back('success', 'etsi_a_msg_food_deleted');
    }

    /** Validation (règles métier) puis enregistrement d'un aliment */
    private function saveAliment(?AlimentModel $aliment, array $v): array
    {
        if (!$this->checkCsrf()) {
            return [$this->t['err_csrf']];
        }
        $errors = [];
        if (!$this->findCategorie((int) $v['categorie_id'])) {
            $errors[] = $this->t['etsi_a_err_category'];
        }
        foreach (['fr', 'ar', 'en'] as $l) {
            $name = $v['nom_' . $l];
            if (($l === 'fr' && $name === '') || ($name !== '' && (mb_strlen($name) > 80 || !preg_match(self::LABEL_REGEX, $name)))) {
                $errors[] = sprintf($this->t['etsi_a_err_name'], $this->t['lang_' . $l], 80);
            }
        }
        $numbers = [];
        foreach (['kcal' => [0, 900, false], 'proteines' => [0, 100, true], 'glucides' => [0, 100, true], 'lipides' => [0, 100, true]] as $f => [$min, $max, $dec]) {
            $raw = str_replace(',', '.', $v[$f]);
            $ok = preg_match($dec ? '/^\d{1,3}(\.\d)?$/' : '/^\d{1,3}$/', $raw) && (float) $raw >= $min && (float) $raw <= $max;
            if (!$ok) {
                $errors[] = sprintf($this->t['etsi_a_err_range'], $this->t['etsi_a_f_' . $f], $min, $max);
            }
            $numbers[$f] = $ok ? ($dec ? round((float) $raw, 1) : (int) $raw) : null;
        }
        foreach (['portion' => 60, 'allergenes' => 120] as $f => $max) {
            if ($v[$f] !== '' && (mb_strlen($v[$f]) > $max || !preg_match(self::LABEL_REGEX, $v[$f]))) {
                $errors[] = sprintf($this->t['etsi_a_err_text'], $this->t['etsi_a_f_' . $f], $max);
            }
        }
        // Règles métier sur les valeurs nutritionnelles (pour 100 g)
        if (!in_array(null, $numbers, true)) {
            if ($numbers['proteines'] + $numbers['glucides'] + $numbers['lipides'] > 100) {
                $errors[] = $this->t['etsi_a_err_macros_sum'];
            } else {
                $fromMacros = 4 * $numbers['proteines'] + 4 * $numbers['glucides'] + 9 * $numbers['lipides'];
                if (abs($numbers['kcal'] - $fromMacros) > max(self::KCAL_TOLERANCE_MIN, $fromMacros * self::KCAL_TOLERANCE)) {
                    $errors[] = sprintf($this->t['etsi_a_err_kcal'], (int) round($fromMacros));
                }
            }
        }
        if (!$errors && $this->nameTaken('etsi_coach_aliment', $v['nom_fr'], $aliment?->getId())) {
            $errors[] = $this->t['etsi_a_err_food_exists'];
        }
        if ($errors) {
            return $errors;
        }
        $allergenes = implode(', ', array_filter(array_map(fn($a) => mb_strtolower(trim($a)), explode(',', $v['allergenes'])), 'strlen'));
        $params = [
            'categorie_id' => (int) $v['categorie_id'], 'nom_fr' => $v['nom_fr'], 'nom_ar' => $v['nom_ar'], 'nom_en' => $v['nom_en'],
            'kcal' => $numbers['kcal'], 'proteines' => $numbers['proteines'], 'glucides' => $numbers['glucides'], 'lipides' => $numbers['lipides'],
            'portion_habituelle' => $v['portion'] !== '' ? $v['portion'] : null, 'allergenes' => $allergenes !== '' ? $allergenes : null,
            'est_local' => $v['local'] ? 1 : 0, 'actif' => $v['actif'] ? 1 : 0,
        ];
        $columns = array_keys($params);
        if ($aliment) {
            $set = implode(', ', array_map(fn($c) => "$c = :$c", $columns));
            $this->db->prepare("UPDATE etsi_coach_aliment SET $set WHERE id = :id")->execute($params + ['id' => $aliment->getId()]);
        } else {
            $this->db->prepare('INSERT INTO etsi_coach_aliment (' . implode(', ', $columns) . ') VALUES (:' . implode(', :', $columns) . ')')->execute($params);
        }
        return [];
    }

    // ==============================================================
    // ACCÈS AUX DONNÉES
    // ==============================================================

    /** Catégories avec leur nombre d'aliments (jointure + regroupement) */
    private function categories(): array
    {
        return array_map([CategorieModel::class, 'fromArray'], $this->db->query(
            'SELECT c.*, COUNT(a.id) AS nb_aliments FROM etsi_coach_categorie c
             LEFT JOIN etsi_coach_aliment a ON a.categorie_id = c.id
             GROUP BY c.id ORDER BY c.id'
        )->fetchAll());
    }

    private function findCategorie(int $id): ?CategorieModel
    {
        $stmt = $this->db->prepare(
            'SELECT c.*, COUNT(a.id) AS nb_aliments FROM etsi_coach_categorie c
             LEFT JOIN etsi_coach_aliment a ON a.categorie_id = c.id WHERE c.id = :id GROUP BY c.id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? CategorieModel::fromArray($row) : null;
    }

    /** Aliments avec le nom de leur catégorie (jointure), recherche dans les 3 langues, filtre et tri */
    private function aliments(string $query, int $categorie, string $sort): array
    {
        $l = in_array($this->lang, ['fr', 'ar', 'en'], true) ? $this->lang : 'fr';
        $sql = "SELECT a.*, COALESCE(NULLIF(c.nom_$l, ''), c.nom_fr) AS categorie_nom
                FROM etsi_coach_aliment a JOIN etsi_coach_categorie c ON c.id = a.categorie_id WHERE 1 = 1";
        $params = [];
        if ($categorie > 0) {
            $sql .= ' AND a.categorie_id = :c';
            $params['c'] = $categorie;
        }
        if ($query !== '') {
            $like = '%' . addcslashes($query, '%_\\') . '%';
            $sql .= ' AND (a.nom_fr LIKE :q1 OR a.nom_ar LIKE :q2 OR a.nom_en LIKE :q3 OR a.allergenes LIKE :q4)';
            $params += ['q1' => $like, 'q2' => $like, 'q3' => $like, 'q4' => $like];
        }
        $order = ['nom' => 'a.nom_fr', 'kcal' => 'a.kcal DESC, a.nom_fr', 'proteines' => 'a.proteines DESC, a.nom_fr',
                  'categorie' => 'c.id, a.nom_fr'][$sort];
        $stmt = $this->db->prepare("$sql ORDER BY $order");
        $stmt->execute($params);
        return array_map([AlimentModel::class, 'fromArray'], $stmt->fetchAll());
    }

    private function findAliment(int $id): ?AlimentModel
    {
        $stmt = $this->db->prepare(
            'SELECT a.*, c.nom_fr AS categorie_nom FROM etsi_coach_aliment a
             JOIN etsi_coach_categorie c ON c.id = a.categorie_id WHERE a.id = :id'
        );
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? AlimentModel::fromArray($row) : null;
    }

    /** Nom français déjà utilisé par une autre ligne (comparaison sans tenir compte des majuscules) ? */
    private function nameTaken(string $table, string $nom, ?int $exceptId): bool
    {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM $table WHERE LOWER(nom_fr) = LOWER(:n) AND id <> :id");
        $stmt->execute(['n' => $nom, 'id' => $exceptId ?? 0]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function isPost(): bool
    {
        return $_SERVER['REQUEST_METHOD'] === 'POST' && $this->checkCsrf();
    }

    private function checkCsrf(): bool
    {
        $token = $_POST['csrf_token'] ?? null;
        return is_string($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }

    /** Retour à la page "Et si…" du backoffice avec un message */
    private function back(string $type, string $key): never
    {
        AuthController::setFlash($type, $key);
        $this->redirect('admin_etsi', 'tab=catalogue#catalogue');
    }
}
