<?php
/**
 * controllers/InfoController.php
 * Module "Infos et alertes santé" de LabTrack (fonction 3).
 * Contient TOUTE la logique de ce module : requêtes SQL préparées, validation,
 * favoris, alertes. Les vues ne reçoivent que des variables prêtes à afficher.
 *
 *  - pages patient (frontoffice) : index, show, favorites, alerts + actions POST
 *  - méthodes admin* : appelées par AdminInfoController (même principe que
 *    AdminController -> AuthController : le contrôleur admin reste très court)
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/ArticleModel.php';
require_once __DIR__ . '/../models/AlerteModel.php';
require_once __DIR__ . '/FeedImporter.php';
require_once __DIR__ . '/AlertCalendar.php';
require_once __DIR__ . '/AiUsage.php';

class InfoController extends Controller
{
    public const CATEGORIES = ['diabete', 'tension', 'cholesterol', 'cancer', 'nutrition', 'prevention', 'autre'];
    public const SOURCES    = ['oms', 'ministere', 'autre'];
    public const TYPES      = ['article', 'campagne', 'depistage'];
    /** Public d'une alerte : tout le monde, familles avec enfants, familles avec aînés (lu par l'Espace famille) */
    public const PUBLICS    = ['tous', 'enfants', 'aines'];
    /** Domaines officiels du ministère de la Santé (une source « ministère » doit pointer vers l'un d'eux) */
    public const MINISTRY_HOSTS = ['santetunisie.rns.tn', 'sante.gov.tn', 'gov.tn'];
    /**
     * Sujets de santé -> catégorie d'articles. Mots cherchés (en minuscules, sans accents) dans les maladies
     * chroniques du dossier médical et dans les noms des analyses hors norme.
     */
    public const HEALTH_TOPICS = [
        'diabete'     => ['diab', 'glycemi', 'hba1c', 'glyqu', 'insulin', 'السكري', 'سكر'],
        'tension'     => ['hypertens', 'tension', 'pression arter', 'blood pressure', 'ضغط'],
        'cholesterol' => ['cholest', 'ldl', 'hdl', 'triglycer', 'dyslipid', 'lipid', 'الكوليسترول', 'دهون'],
        'cancer'      => ['cancer', 'tumeur', 'tumour', 'سرطان'],
        'nutrition'   => ['obes', 'surpoids', 'vitamine', 'vitamin', 'ferritin', 'fer serique', 'anemi', 'carence', 'السمنة', 'فقر الدم'],
    ];
    /** Seules les analyses de cette période comptent pour « Pour vous » */
    public const FOR_YOU_RESULT_DAYS = 365;

    /** Une alerte « nouvel article » reste affichée ce nombre de jours */
    public const NEW_ARTICLE_ALERT_DAYS = 30;
    public const PER_PAGE   = 9;

    private PDO $db;
    private array $t;

    public function __construct()
    {
        $this->db = Database::getConnexion();
        $this->t  = AuthController::loadTranslations();
        $this->ensureTables();

        // Alertes du jour (journées internationales de la santé) : une vérification par jour, sans réseau
        AlertCalendar::maybeRun($this->db);
    }

    // ==============================================================
    // PAGES PATIENT (frontoffice)
    // ==============================================================

    /** Liste des articles : recherche, filtres, pagination */
    public function index(): void
    {
        AuthController::requireAuth();
        $userId = (int) $_SESSION['user_id'];

        // Nouveaux articles des sources officielles : une fois par semaine au plus (config/import.php)
        FeedImporter::maybeRun($this->db);

        $filters = [
            'q'         => mb_substr(trim(self::str($_GET['q'] ?? '')), 0, 100),
            'categorie' => in_array(self::str($_GET['categorie'] ?? ''), self::CATEGORIES, true) ? $_GET['categorie'] : '',
            'source'    => in_array(self::str($_GET['source'] ?? ''), self::SOURCES, true) ? $_GET['source'] : '',
            'all'       => !empty($_GET['all']),   // toutes les langues ?
        ];
        $filters['langue'] = $filters['all'] ? '' : AuthController::getLang();

        // « Pour vous » (par défaut) : articles sur SES sujets de santé, d'après son dossier et ses résultats.
        // Un gestionnaire ou aidant peut choisir un proche (?owner=m<id>, vérifié dans ownersFor).
        $owners = $this->ownersFor($userId);
        $ownerKey = self::str($_GET['owner'] ?? '');
        if (!isset($owners[$ownerKey])) {
            $ownerKey = 'u' . $userId;
        }
        $owner = $owners[$ownerKey];
        $filters['owner'] = $owner['self'] ? '' : $ownerKey;
        $profile = $this->healthProfile($userId, $owner['membre_id']);
        $vue = self::str($_GET['vue'] ?? '');
        $filters['vue'] = in_array($vue, ['pour_vous', 'tous'], true) ? $vue : 'pour_vous';   // la page parle d'abord de LUI
        $filters['cats'] = $filters['vue'] === 'pour_vous' ? array_keys($profile['topics']) : [];
        if ($filters['vue'] === 'pour_vous' && !$filters['cats']) {
            $filters['cats'] = ['__aucun__'];   // rien d'identifié : liste vide + invitation à compléter le dossier
        }

        $total = $this->countArticles($filters);
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        $page  = min(max(1, (int) ($_GET['p'] ?? 1)), $pages);

        $this->renderFront('infos', [
            'pageTitle'   => $this->t['inf_title'] . ' - LabTrack',
            'currentPage' => 'infos',
            'articles'    => $this->findArticles($filters, $userId, self::PER_PAGE, ($page - 1) * self::PER_PAGE),
            'filters'     => $filters,
            'total'       => $total,
            'page'        => $page,
            'pages'       => $pages,
            'unread'      => $this->countUnreadAlerts($userId),
            'bannerAlerts' => $this->findAlerts($userId, AuthController::getLang(), true, 2, array_keys($profile['topics'])),
            'favCount'    => $this->countFavorites($userId),
            'flash'       => AuthController::pullFlash(),
            'profile'     => $profile,
            'owners'      => $owners,
            'owner'       => $owner,
        ]);
    }

    /**
     * Personnes dont je peux voir les articles « Pour vous » : moi, et les proches sans compte des familles
     * où je suis gestionnaire ou aidant (même règle que le dossier médical et les rappels).
     * @return array<string, array{key: string, label: string, membre_id: ?int, self: bool}>
     */
    public function ownersFor(int $userId): array
    {
        $owners = ['u' . $userId => ['key' => 'u' . $userId, 'label' => (string) ($_SESSION['nom'] ?? ''), 'membre_id' => null, 'self' => true]];
        if (!$this->tableExists('famille_membre')) {
            return $owners;
        }
        $stmt = $this->db->prepare(
            "SELECT d.id, d.nom FROM famille_membre d
             JOIN famille_membre moi ON moi.famille_id = d.famille_id AND moi.user_id = :u AND moi.role IN ('manager', 'caregiver')
             WHERE d.user_id IS NULL ORDER BY d.nom"
        );
        $stmt->execute(['u' => $userId]);
        foreach ($stmt->fetchAll() as $row) {
            $owners['m' . $row['id']] = ['key' => 'm' . $row['id'], 'label' => (string) $row['nom'], 'membre_id' => (int) $row['id'], 'self' => false];
        }
        return $owners;
    }

    /** Détail d'un article */
    public function show(): void
    {
        AuthController::requireAuth();
        $userId  = (int) $_SESSION['user_id'];
        $article = $this->findArticle((int) ($_GET['id'] ?? 0), $userId);

        // un brouillon n'est visible que par un admin (aperçu)
        if (!$article || (!$article->isPublie() && !AuthController::hasRole('admin'))) {
            AuthController::setFlash('error', 'err_article_unavailable');
            $this->redirect('infos');
        }

        $aiError = $_SESSION['inf_ai_error'] ?? null;
        unset($_SESSION['inf_ai_error']);
        $this->renderFront('info_article', [
            'pageTitle'   => $article->getTitre() . ' - LabTrack',
            'currentPage' => 'infos',
            'article'     => $article,
            'related'     => $this->findRelated($article),
            'flash'       => AuthController::pullFlash(),
            // Explication simple par l'IA (déjà faite dans ma langue ?) et carte pour la demander
            'aiExplain'   => $this->articleExplanation($article->getId(), AuthController::getLang()),
            'aiEnabled'   => AiUsage::enabled() && $article->isPublie(),
            'aiLeft'      => AiUsage::enabled() ? AiUsage::left($this->db, $userId) : 0,
            'aiError'     => $aiError,
        ]);
    }

    /**
     * POST : « Expliquer simplement » un article, dans la langue du patient (IA Gemini gratuite).
     * Seul le texte PUBLIC de l'article est envoyé (titre, résumé, contenu) : aucune donnée du patient.
     * L'explication est gardée par article et par langue : un seul appel sert à tous les patients.
     */
    public function aiExplain(): void
    {
        AuthController::requireAuth();
        $userId = (int) $_SESSION['user_id'];
        $id = (int) ($_POST['article_id'] ?? 0);
        $back = function (?string $error = null) use ($id): never {
            if ($error !== null) {
                $_SESSION['inf_ai_error'] = $error;
            }
            $this->redirect('info_article', 'id=' . $id . '#ai');
        };
        if (!self::csrfOk($_POST['csrf_token'] ?? null)) {
            $back($this->t['err_csrf']);
        }
        $article = $this->findArticle($id, $userId);
        if (!$article || !$article->isPublie()) {
            AuthController::setFlash('error', 'err_article_unavailable');
            $this->redirect('infos');
        }
        $lang = AuthController::getLang();
        if ($this->articleExplanation($id, $lang) !== null) {
            $back();   // déjà expliqué dans cette langue (par un autre patient) : pas de nouvel appel
        }
        if (($err = AiUsage::precheck($this->db, $userId, $_POST, $this->t)) !== null) {
            $back($err);
        }
        $text = "Titre : " . $article->getTitre() . "\nRésumé : " . $article->getResume()
              . "\nTexte :\n" . mb_substr($article->getContenu(), 0, 6000);
        try {
            $data = AiUsage::ai()->generateJson([['text' => $text]], $this->explainSystem($lang), [
                'type' => 'OBJECT',
                'properties' => [
                    'explication' => ['type' => 'STRING'],
                    'points'      => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                    'medecin'     => ['type' => 'STRING'],
                ],
                'required' => ['explication', 'points', 'medecin'],
            ], 3000);
            AiUsage::log($this->db, $userId, 'article', true);
        } catch (AiException $e) {
            AiUsage::log($this->db, $userId, 'article', false);
            $back(AiUsage::errorMessage($e, $this->t));
        }
        // On ne croit pas l'IA sur parole : textes coupés, au plus 5 points, rien de vide
        $clean = ['explication' => mb_substr(trim((string) ($data['explication'] ?? '')), 0, 1500), 'points' => [],
                  'medecin' => mb_substr(trim((string) ($data['medecin'] ?? '')), 0, 400)];
        foreach (array_slice((array) ($data['points'] ?? []), 0, 5) as $p) {
            if (is_string($p) && trim($p) !== '') {
                $clean['points'][] = mb_substr(trim($p), 0, 300);
            }
        }
        if ($clean['explication'] === '') {
            $back($this->t['an_ai_err_failed']);
        }
        $this->ensureAiTable();
        $this->db->prepare('INSERT INTO article_ia (article_id, langue, contenu) VALUES (:a, :l, :c)
                            ON DUPLICATE KEY UPDATE contenu = VALUES(contenu), created_at = CURRENT_TIMESTAMP')
            ->execute(['a' => $id, 'l' => $lang, 'c' => json_encode($clean, JSON_UNESCAPED_UNICODE)]);
        AuthController::setFlash('success', 'inf_ai_done');
        $back();
    }

    /** Consigne de l'IA : expliquer l'article avec des mots simples, sans conseil médical personnel */
    private function explainSystem(string $lang): string
    {
        return "Tu es l'assistant santé de LabTrack (Tunisie). On te donne un article d'information santé venant d'une source officielle.\n"
            . "Explique-le à un patient sans connaissances médicales, en " . AiAssistant::languageName($lang) . ", même si l'article est dans une autre langue.\n"
            . "- explication : 3 à 5 phrases courtes qui disent de quoi parle l'article et pourquoi c'est utile ; explique chaque mot médical.\n"
            . "- points : 2 à 5 choses à retenir, une phrase chacune, uniquement ce que dit l'article (n'invente rien).\n"
            . "- medecin : une phrase qui dit quand en parler à son médecin.\n"
            . AiAssistant::SAFETY_RULES;
    }

    /** Explication déjà faite pour cet article dans cette langue : ['explication','points','medecin','date'] ou null */
    private function articleExplanation(int $articleId, string $lang): ?array
    {
        if (!$this->tableExists('article_ia')) {
            return null;
        }
        $stmt = $this->db->prepare('SELECT contenu, created_at FROM article_ia WHERE article_id = :a AND langue = :l');
        $stmt->execute(['a' => $articleId, 'l' => $lang]);
        $row = $stmt->fetch();
        $data = $row ? json_decode((string) $row['contenu'], true) : null;
        return is_array($data) ? $data + ['date' => (string) $row['created_at']] : null;
    }

    /** Table des explications IA (une par article et par langue, effacées quand l'article change) */
    private function ensureAiTable(): void
    {
        $this->db->exec("CREATE TABLE IF NOT EXISTS article_ia (
    article_id INT NOT NULL,
    langue     ENUM('fr','en','ar') NOT NULL,
    contenu    TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (article_id, langue),
    CONSTRAINT fk_article_ia FOREIGN KEY (article_id) REFERENCES article(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        self::$tables['article_ia'] = true;
    }

    /** Mes articles favoris */
    public function favorites(): void
    {
        AuthController::requireAuth();
        $userId = (int) $_SESSION['user_id'];

        $this->renderFront('info_favorites', [
            'pageTitle'   => $this->t['inf_tab_favorites'] . ' - LabTrack',
            'currentPage' => 'info_favorites',
            'articles'    => $this->findFavorites($userId),
            'unread'      => $this->countUnreadAlerts($userId),
            'favCount'    => $this->countFavorites($userId),
            'flash'       => AuthController::pullFlash(),
        ]);
    }

    /** Mes alertes : nouvel article, campagne, dépistage */
    public function alerts(): void
    {
        AuthController::requireAuth();
        $userId = (int) $_SESSION['user_id'];
        $all    = !empty($_GET['all']);

        $this->renderFront('info_alerts', [
            'pageTitle'   => $this->t['inf_alerts_title'] . ' - LabTrack',
            'currentPage' => 'info_alerts',
            'alerts'      => $this->findAlerts($userId, $all ? '' : AuthController::getLang(), false, 50, array_keys($this->healthProfile($userId)['topics'])),
            'all'         => $all,
            'unread'      => $this->countUnreadAlerts($userId, $all),
            'favCount'    => $this->countFavorites($userId),
            'flash'       => AuthController::pullFlash(),
        ]);
    }

    /** POST : ajouter ou retirer un favori */
    public function toggleFavorite(): void
    {
        AuthController::requireAuth();
        $userId = (int) $_SESSION['user_id'];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!self::csrfOk($_POST['csrf_token'] ?? null)) {
                AuthController::setFlash('error', 'err_csrf');
            } else {
                $articleId = (int) ($_POST['article_id'] ?? 0);
                $article = $this->findArticle($articleId, $userId);
                if ($article && $article->isPublie()) {
                    if ($article->isFavori()) {
                        $stmt = $this->db->prepare('DELETE FROM favori WHERE user_id = :u AND article_id = :a');
                        $stmt->execute(['u' => $userId, 'a' => $articleId]);
                        AuthController::setFlash('success', 'msg_fav_removed');
                    } else {
                        $stmt = $this->db->prepare('INSERT IGNORE INTO favori (user_id, article_id) VALUES (:u, :a)');
                        $stmt->execute(['u' => $userId, 'a' => $articleId]);
                        AuthController::setFlash('success', 'msg_fav_added');
                    }
                } else {
                    AuthController::setFlash('error', 'err_article_unavailable');
                }
            }
        }

        // Retour vers la page d'origine (liste blanche : pas de redirection libre)
        $back = (string) ($_POST['back'] ?? 'infos');
        if ($back === 'info_article') {
            $this->redirect('info_article', 'id=' . (int) ($_POST['article_id'] ?? 0));
        }
        if ($back === 'info_favorites') {
            $this->redirect('info_favorites');
        }
        // Retour sur la même page de la liste, avec les mêmes filtres (valeurs revérifiées)
        $query = [];
        $q = mb_substr(trim(self::str($_POST['q'] ?? '')), 0, 100);
        if ($q !== '') {
            $query['q'] = $q;
        }
        if (in_array(self::str($_POST['categorie'] ?? ''), self::CATEGORIES, true)) {
            $query['categorie'] = $_POST['categorie'];
        }
        if (in_array(self::str($_POST['source'] ?? ''), self::SOURCES, true)) {
            $query['source'] = $_POST['source'];
        }
        if (!empty($_POST['all'])) {
            $query['all'] = 1;
        }
        if (in_array(self::str($_POST['vue'] ?? ''), ['pour_vous', 'tous'], true)) {
            $query['vue'] = $_POST['vue'];
        }
        $ownerKey = self::str($_POST['owner'] ?? '');
        if ($ownerKey !== '' && isset($this->ownersFor($userId)[$ownerKey]) && $ownerKey !== 'u' . $userId) {
            $query['owner'] = $ownerKey;
        }
        $p = max(1, (int) ($_POST['p'] ?? 1));
        if ($p > 1) {
            $query['p'] = $p;
        }
        $this->redirect('infos', http_build_query($query));
    }

    /** POST : marquer une alerte (ou toutes) comme lue */
    public function markAlertRead(): void
    {
        AuthController::requireAuth();
        $userId = (int) $_SESSION['user_id'];

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!self::csrfOk($_POST['csrf_token'] ?? null)) {
                AuthController::setFlash('error', 'err_csrf');
            } elseif (($_POST['alerte_id'] ?? '') === 'all') {
                // toutes les alertes visibles dans la langue courante
                $sql    = 'INSERT IGNORE INTO alerte_lue (user_id, alerte_id)
           SELECT :u, al.id FROM alerte al WHERE ' . self::VISIBLE_ALERT;
                $params = ['u' => $userId];
                if (empty($_POST['all'])) {
                    $sql .= ' AND al.langue = :langue';
                    $params['langue'] = AuthController::getLang();
                }
                $stmt = $this->db->prepare($sql);
                $stmt->execute($params);
                AuthController::setFlash('success', 'msg_alerts_read');
            } else {
                $alerteId = (int) ($_POST['alerte_id'] ?? 0);
                // on ne marque que les alertes qui existent et sont visibles
                $stmt = $this->db->prepare(
                    'INSERT IGNORE INTO alerte_lue (user_id, alerte_id)
                     SELECT :u, al.id FROM alerte al WHERE al.id = :a AND ' . self::VISIBLE_ALERT
                );
                $stmt->execute(['u' => $userId, 'a' => $alerteId]);
                AuthController::setFlash('success', 'msg_alert_read');
            }
        }
        $this->redirect('info_alerts', !empty($_POST['all']) ? 'all=1' : '');
    }

    // ==============================================================
    // ACCÈS AUX DONNÉES : ARTICLES (requêtes préparées)
    // ==============================================================

    /** Condition SQL commune : alerte active et dans sa période d'affichage */
    private const VISIBLE_ALERT = 'al.active = 1
        AND (al.date_debut IS NULL OR al.date_debut <= CURDATE())
        AND (al.date_fin IS NULL OR al.date_fin >= CURDATE())';

    /**
     * Construit le WHERE des articles PUBLIÉS selon les filtres du patient.
     * @return array [string $where, array $params]
     */
    private function articleWhere(array $f): array
    {
        $where  = ['a.publie = 1'];
        $params = [];
        if ($f['langue'] !== '') {
            $where[] = 'a.langue = :langue';
            $params['langue'] = $f['langue'];
        }
        if ($f['categorie'] !== '') {
            $where[] = 'a.categorie = :categorie';
            $params['categorie'] = $f['categorie'];
        }
        if ($f['source'] !== '') {
            $where[] = 'a.source = :source';
            $params['source'] = $f['source'];
        }
        if (!empty($f['cats'])) {               // vue « Pour vous » : seulement les sujets du patient
            $names = [];
            foreach (array_values($f['cats']) as $i => $c) {
                $names[] = ':cat' . $i;
                $params['cat' . $i] = $c;
            }
            $where[] = 'a.categorie IN (' . implode(', ', $names) . ')';
        }
        if ($f['q'] !== '') {
            // un paramètre nommé ne peut pas être réutilisé avec les vraies requêtes préparées : q1 et q2
            $where[] = '(a.titre LIKE :q1 OR a.resume LIKE :q2)';
            $like = '%' . addcslashes($f['q'], '%_\\') . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
        }
        return [implode(' AND ', $where), $params];
    }

    private function countArticles(array $f): int
    {
        [$where, $params] = $this->articleWhere($f);
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM article a WHERE ' . $where);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    /** @return ArticleModel[] */
    private function findArticles(array $f, int $userId, int $limit, int $offset): array
    {
        [$where, $params] = $this->articleWhere($f);
        $stmt = $this->db->prepare(
            'SELECT a.*, (fv.user_id IS NOT NULL) AS est_favori
             FROM article a
             LEFT JOIN favori fv ON fv.article_id = a.id AND fv.user_id = :uid
             WHERE ' . $where . '
             ORDER BY a.created_at DESC, a.id DESC
             LIMIT :lim OFFSET :off'
        );
        foreach ($params as $name => $value) {
            $stmt->bindValue(':' . $name, $value);
        }
        $stmt->bindValue(':uid', $userId, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return array_map([ArticleModel::class, 'fromArray'], $stmt->fetchAll());
    }

    /** Un article (publié ou non), avec l'indicateur favori de l'utilisateur */
    public function findArticle(int $id, int $userId = 0): ?ArticleModel
    {
        if ($id <= 0) {
            return null;
        }
        $stmt = $this->db->prepare(
            'SELECT a.*, (fv.user_id IS NOT NULL) AS est_favori
             FROM article a
             LEFT JOIN favori fv ON fv.article_id = a.id AND fv.user_id = :uid
             WHERE a.id = :id LIMIT 1'
        );
        $stmt->execute(['uid' => $userId, 'id' => $id]);
        $row = $stmt->fetch();
        return $row ? ArticleModel::fromArray($row) : null;
    }

    /** @return ArticleModel[] articles proches : même catégorie et même langue */
    private function findRelated(ArticleModel $article): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM article
             WHERE publie = 1 AND categorie = :c AND langue = :l AND id <> :id
             ORDER BY created_at DESC LIMIT 3'
        );
        $stmt->execute(['c' => $article->getCategorie(), 'l' => $article->getLangue(), 'id' => $article->getId()]);
        return array_map([ArticleModel::class, 'fromArray'], $stmt->fetchAll());
    }

    // ==============================================================
    // ACCÈS AUX DONNÉES : FAVORIS
    // ==============================================================

    /** @return ArticleModel[] */
    private function findFavorites(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT a.*, 1 AS est_favori
             FROM favori fv
             JOIN article a ON a.id = fv.article_id
             WHERE fv.user_id = :uid AND a.publie = 1
             ORDER BY fv.created_at DESC'
        );
        $stmt->execute(['uid' => $userId]);
        return array_map([ArticleModel::class, 'fromArray'], $stmt->fetchAll());
    }

    private function countFavorites(int $userId): int
    {
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM favori fv JOIN article a ON a.id = fv.article_id
             WHERE fv.user_id = :uid AND a.publie = 1'
        );
        $stmt->execute(['uid' => $userId]);
        return (int) $stmt->fetchColumn();
    }

    // ==============================================================
    // ACCÈS AUX DONNÉES : ALERTES (côté patient)
    // ==============================================================

    /**
     * Alertes visibles pour un patient.
     * @param string $langue    '' = toutes les langues
     * @param bool   $onlyUnread  seulement les non lues
     * @return AlerteModel[]
     */
    private function findAlerts(int $userId, string $langue, bool $onlyUnread, int $limit, array $topics = []): array
    {
        $sql = 'SELECT al.id, al.type, al.titre, al.message, al.langue, al.date_debut, al.date_fin,
                       ar.id AS article_id, al.active, al.created_at, ar.categorie AS article_categorie,
                       (l.user_id IS NOT NULL) AS est_lue
                FROM alerte al
                LEFT JOIN alerte_lue l ON l.alerte_id = al.id AND l.user_id = :uid
                LEFT JOIN article ar ON ar.id = al.article_id AND ar.publie = 1
                WHERE ' . self::VISIBLE_ALERT;
        $params = ['uid' => $userId];
        if ($langue !== '') {
            $sql .= ' AND al.langue = :langue';
            $params['langue'] = $langue;
        }
        if ($onlyUnread) {
            $sql .= ' AND l.user_id IS NULL';
        }
        // Les alertes sur SES sujets de santé (article lié de même catégorie) passent en premier
        $mine = '(1 = 0)';   // pas de sujet : aucun ordre particulier (un « 0 » seul serait lu comme un numéro de colonne)
        if ($topics) {
            $names = [];
            foreach (array_values($topics) as $i => $c) {
                $names[] = ':top' . $i;
                $params['top' . $i] = $c;
            }
            $mine = '(ar.categorie IN (' . implode(', ', $names) . '))';
        }
        $sql .= ' ORDER BY est_lue ASC, ' . $mine . ' DESC, al.created_at DESC, al.id DESC LIMIT :lim';

        $stmt = $this->db->prepare($sql);
        foreach ($params as $name => $value) {
            $stmt->bindValue(':' . $name, $value);
        }
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return array_map([AlerteModel::class, 'fromArray'], $stmt->fetchAll());
    }

    /** Nombre d'alertes non lues dans la langue courante */
    private function countUnreadAlerts(int $userId, bool $allLangs = false): int
    {
        $sql = 'SELECT COUNT(*) FROM alerte al
                LEFT JOIN alerte_lue l ON l.alerte_id = al.id AND l.user_id = :uid
                WHERE ' . self::VISIBLE_ALERT . ' AND l.user_id IS NULL';
        $params = ['uid' => $userId];
        if (!$allLangs) {
            $sql .= ' AND al.langue = :langue';
            $params['langue'] = AuthController::getLang();
        }
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }

    // ==============================================================
    // BACKOFFICE : ARTICLES (appelé par AdminInfoController)
    // ==============================================================

    /** @return ArticleModel[] */
    public function adminSearchArticles(string $q, string $categorie, string $statut): array
    {
        $where = [];
        $params = [];
        if ($q !== '') {
            $where[] = '(titre LIKE :q1 OR resume LIKE :q2)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
        }
        if (in_array($categorie, self::CATEGORIES, true)) {
            $where[] = 'categorie = :c';
            $params['c'] = $categorie;
        }
        if ($statut === 'publie' || $statut === 'brouillon') {
            $where[] = 'publie = :p';
            $params['p'] = $statut === 'publie' ? 1 : 0;
        }
        $sql = 'SELECT * FROM article' . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . ' ORDER BY created_at DESC, id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return array_map([ArticleModel::class, 'fromArray'], $stmt->fetchAll());
    }

    /**
     * Crée (id = 0) ou modifie (id > 0) un article.
     * @return array liste d'erreurs (vide = enregistré)
     */
    public function adminSaveArticle(int $id, array $post, int $authorId): array
    {
        if (!self::csrfOk($post['csrf_token'] ?? null)) {
            return [$this->t['err_csrf']];
        }
        [$errors, $d] = $this->validateArticle($post);
        if ($errors) {
            return $errors;
        }

        $wasPublished = $id > 0 && ($before = $this->findArticle($id)) !== null && $before->isPublie();
        if ($id > 0) {
            $stmt = $this->db->prepare(
                'UPDATE article SET titre = :titre, resume = :resume, contenu = :contenu, categorie = :categorie,
                        source = :source, source_url = :url, langue = :langue, publie = :publie
                 WHERE id = :id'
            );
            $stmt->execute($d + ['id' => $id]);
            if ($this->tableExists('article_ia')) {   // le texte a pu changer : l'explication IA est refaite à la demande
                $this->db->prepare('DELETE FROM article_ia WHERE article_id = :id')->execute(['id' => $id]);
            }
        } else {
            $stmt = $this->db->prepare(
                'INSERT INTO article (titre, resume, contenu, categorie, source, source_url, langue, publie, auteur_id)
                 VALUES (:titre, :resume, :contenu, :categorie, :source, :url, :langue, :publie, :auteur)'
            );
            $stmt->execute($d + ['auteur' => $authorId]);
            $id = (int) $this->db->lastInsertId();
        }

        // Case « prévenir les patients » : UNE alerte « nouvel article », quand l'article devient publié
        // (pas à chaque modification, et jamais deux fois pour le même article)
        if (!empty($post['notify']) && $d['publie'] === 1 && !$wasPublished && !$this->hasArticleAlert($id)) {
            $this->createArticleAlert($id, $d['titre'], $d['langue']);
        }
        // Article repassé en brouillon : son alerte « nouvel article » est masquée ; republié : réaffichée
        $this->db->prepare("UPDATE alerte SET active = :a WHERE type = 'article' AND article_id = :id")
            ->execute(['a' => $d['publie'], 'id' => $id]);
        return [];
    }

    /** POST : importer maintenant les nouveaux articles des sources officielles (bouton admin) */
    public function adminImportArticles(array $post): void
    {
        if (!self::csrfOk($post['csrf_token'] ?? null)) {
            AuthController::setFlash('error', 'err_csrf');
            return;
        }
        $result = FeedImporter::run($this->db);
        FeedImporter::markImported($this->db);   // le prochain import automatique : dans une semaine
        if ($result['feeds_ok'] === 0) {
            AuthController::setFlash('error', 'adm_import_fail');
        } elseif ($result['added'] === 0) {
            AuthController::setFlash('success', 'adm_import_none');
        } else {
            AuthController::setFlash('success', 'adm_import_ok');
            $_SESSION['flash']['n'] = $result['added'];
        }
        // Compte rendu par source : « OMS (en) : +5 | ... | Flux X : erreur »
        $lines = array_merge($result['report'], array_map(static fn($e) => '⚠ ' . $e, $result['errors']));
        if ($lines) {
            $_SESSION['flash']['detail'] = implode(' | ', $lines);
        }
    }

    /** POST : ajouter maintenant les alertes de la date du jour (bouton admin) */
    public function adminCalendarAlerts(array $post): void
    {
        if (!self::csrfOk($post['csrf_token'] ?? null)) {
            AuthController::setFlash('error', 'err_csrf');
            return;
        }
        $created = AlertCalendar::run($this->db);
        if ($created === 0) {
            AuthController::setFlash('success', 'adm_cal_none');
        } else {
            AuthController::setFlash('success', 'adm_cal_ok');
            $_SESSION['flash']['n'] = intdiv($created, 3);   // 3 alertes (fr, ar, en) par journée
        }
    }

    /** POST : supprimer un article (ses favoris disparaissent, ses alertes perdent le lien) */
    public function adminDeleteArticle(array $post): bool
    {
        if (!self::csrfOk($post['csrf_token'] ?? null)) {
            AuthController::setFlash('error', 'err_csrf');
            return false;
        }
        $id = (int) ($post['article_id'] ?? 0);
        // Les alertes « nouvel article » de cet article n'ont plus de sens : supprimées.
        // Les campagnes / dépistages liés restent (le lien devient vide : ON DELETE SET NULL).
        $this->db->prepare("DELETE FROM alerte WHERE type = 'article' AND article_id = :id")->execute(['id' => $id]);
        $stmt = $this->db->prepare('DELETE FROM article WHERE id = :id');
        $stmt->execute(['id' => $id]);
        AuthController::setFlash('success', 'msg_article_deleted');
        return true;
    }

    /** @return array [array $errors, array $donneesNettoyees] */
    private function validateArticle(array $post): array
    {
        $errors = [];
        $titre   = trim(self::str($post['titre'] ?? ''));
        $resume  = trim(self::str($post['resume'] ?? ''));
        $contenu = trim(self::str($post['contenu'] ?? ''));
        $categorie = self::str($post['categorie'] ?? '');
        $source  = self::str($post['source'] ?? '');
        $url     = trim(self::str($post['source_url'] ?? ''));
        $langue  = self::str($post['langue'] ?? '');

        if (mb_strlen($titre) < 5 || mb_strlen($titre) > 200) {
            $errors[] = $this->t['err_art_titre'];
        }
        if (mb_strlen($resume) < 10 || mb_strlen($resume) > 300) {
            $errors[] = $this->t['err_art_resume'];
        }
        if (mb_strlen($contenu) < 50) {
            $errors[] = $this->t['err_art_contenu'];
        }
        if (!in_array($categorie, self::CATEGORIES, true)) {
            $errors[] = $this->t['err_art_categorie'];
        }
        if (!in_array($source, self::SOURCES, true)) {
            $errors[] = $this->t['err_art_source'];
        }
        if (!in_array($langue, AuthController::LANGUES, true)) {
            $errors[] = $this->t['err_art_langue'];
        }

        // Lien officiel obligatoire : c'est ce qui rend l'article vérifiable
        if (!self::isHttpUrl($url) || strlen($url) > 255) {
            $errors[] = $this->t['err_art_url'];
        } else {
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            if ($source === 'oms' && !self::hostIs($host, 'who.int')) {
                $errors[] = $this->t['err_art_url_oms'];
            } elseif ($source === 'ministere' && !self::isMinistryHost($host)) {
                $errors[] = $this->t['err_art_url_min'];
            }
        }

        return [$errors, [
            'titre'     => $titre,
            'resume'    => $resume,
            'contenu'   => $contenu,
            'categorie' => $categorie,
            'source'    => $source,
            'url'       => $url,
            'langue'    => $langue,
            'publie'    => !empty($post['publie']) ? 1 : 0,
        ]];
    }

    /** Alerte automatique « Nouvel article » écrite dans la langue de l'article */
    private function createArticleAlert(int $articleId, string $titre, string $langue): void
    {
        $tr = require __DIR__ . '/../config/lang/infos/' . $langue . '.php'; // $langue vient de la liste blanche
        $stmt = $this->db->prepare(
            'INSERT INTO alerte (type, titre, message, langue, date_debut, date_fin, article_id)
             VALUES (\'article\', :titre, :message, :langue, CURDATE(), CURDATE() + INTERVAL :jours DAY, :article)'
        );
        $stmt->bindValue(':titre', mb_substr($tr['inf_alert_new_article'] . ' ' . $titre, 0, 150));
        $stmt->bindValue(':message', $tr['inf_alert_new_article_msg']);
        $stmt->bindValue(':langue', $langue);
        $stmt->bindValue(':jours', self::NEW_ARTICLE_ALERT_DAYS, PDO::PARAM_INT);
        $stmt->bindValue(':article', $articleId, PDO::PARAM_INT);
        $stmt->execute();
    }

    // ==============================================================
    // BACKOFFICE : ALERTES (appelé par AdminInfoController)
    // ==============================================================

    /** @return AlerteModel[] */
    public function adminSearchAlerts(string $type, string $statut): array
    {
        $where = [];
        $params = [];
        if (in_array($type, self::TYPES, true)) {
            $where[] = 'type = :t';
            $params['t'] = $type;
        }
        if ($statut === 'active' || $statut === 'inactive') {
            $where[] = 'active = :a';
            $params['a'] = $statut === 'active' ? 1 : 0;
        }
        $sql = 'SELECT * FROM alerte' . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
             . ' ORDER BY created_at DESC, id DESC';
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return array_map([AlerteModel::class, 'fromArray'], $stmt->fetchAll());
    }

    public function adminFindAlert(int $id): ?AlerteModel
    {
        if ($id <= 0) {
            return null;
        }
        $stmt = $this->db->prepare('SELECT * FROM alerte WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? AlerteModel::fromArray($row) : null;
    }

    /** Liste (id, titre) des articles publiés : pour lier une alerte à un article */
    public function adminArticleChoices(): array
    {
        return $this->db->query('SELECT id, titre FROM article WHERE publie = 1 ORDER BY created_at DESC, id DESC')->fetchAll();
    }

    /**
     * Crée (id = 0) ou modifie (id > 0) une alerte.
     * @return array liste d'erreurs (vide = enregistré)
     */
    public function adminSaveAlert(int $id, array $post): array
    {
        if (!self::csrfOk($post['csrf_token'] ?? null)) {
            return [$this->t['err_csrf']];
        }

        $errors  = [];
        $type    = self::str($post['type'] ?? '');
        $titre   = trim(self::str($post['titre'] ?? ''));
        $message = trim(self::str($post['message'] ?? ''));
        $langue  = self::str($post['langue'] ?? '');
        $debut   = trim(self::str($post['date_debut'] ?? ''));
        $fin     = trim(self::str($post['date_fin'] ?? ''));
        $articleId = (int) ($post['article_id'] ?? 0);
        $public    = self::str($post['public'] ?? 'tous');

        if (!in_array($type, self::TYPES, true)) {
            $errors[] = $this->t['err_alert_type'];
        }
        if (mb_strlen($titre) < 3 || mb_strlen($titre) > 150) {
            $errors[] = $this->t['err_alert_titre'];
        }
        if (mb_strlen($message) < 10 || mb_strlen($message) > 500) {
            $errors[] = $this->t['err_alert_message'];
        }
        if (!in_array($langue, AuthController::LANGUES, true)) {
            $errors[] = $this->t['err_art_langue'];
        }
        if (($debut !== '' && !self::validDate($debut)) || ($fin !== '' && !self::validDate($fin))) {
            $errors[] = $this->t['err_alert_dates'];
        } elseif ($debut !== '' && $fin !== '' && $fin < $debut) {
            $errors[] = $this->t['err_alert_dates_order'];
        }
        if ($articleId > 0 && (!($linked = $this->findArticle($articleId)) || !$linked->isPublie())) {
            $errors[] = $this->t['err_alert_article'];   // un brouillon ne peut pas être montré aux patients
        }
        if (!in_array($public, self::PUBLICS, true)) {
            $errors[] = $this->t['err_alert_public'];
        }
        if ($errors) {
            return $errors;
        }

        $data = [
            'type'    => $type,
            'titre'   => $titre,
            'message' => $message,
            'langue'  => $langue,
            'debut'   => $debut !== '' ? $debut : null,
            'fin'     => $fin !== '' ? $fin : null,
            'article' => $articleId > 0 ? $articleId : null,
            'active'  => !empty($post['active']) ? 1 : 0,
            'public'  => $public,
        ];
        if ($id > 0) {
            $stmt = $this->db->prepare(
                'UPDATE alerte SET type = :type, titre = :titre, message = :message, langue = :langue,
                        date_debut = :debut, date_fin = :fin, article_id = :article, active = :active, public = :public
                 WHERE id = :id'
            );
            $stmt->execute($data + ['id' => $id]);
        } else {
            $stmt = $this->db->prepare(
                'INSERT INTO alerte (type, titre, message, langue, date_debut, date_fin, article_id, active, public)
                 VALUES (:type, :titre, :message, :langue, :debut, :fin, :article, :active, :public)'
            );
            $stmt->execute($data);
        }
        return [];
    }

    /** POST : supprimer une alerte */
    public function adminDeleteAlert(array $post): bool
    {
        if (!self::csrfOk($post['csrf_token'] ?? null)) {
            AuthController::setFlash('error', 'err_csrf');
            return false;
        }
        $stmt = $this->db->prepare('DELETE FROM alerte WHERE id = :id');
        $stmt->execute(['id' => (int) ($post['alerte_id'] ?? 0)]);
        AuthController::setFlash('success', 'msg_alert_deleted');
        return true;
    }

    // ==============================================================
    // OUTILS
    // ==============================================================

    /** Valeur de $_GET / $_POST en texte : un tableau (?q[]=x) devient une chaîne vide */
    public static function str($value): string
    {
        return is_string($value) ? $value : '';
    }

    /** Jeton CSRF de la session (même jeton que AuthController::getCsrfToken) */
    private static function csrfOk($token): bool
    {
        return is_string($token) && $token !== '' && !empty($_SESSION['csrf_token'])
            && hash_equals($_SESSION['csrf_token'], $token);
    }

    /** Vrai pour une adresse http(s) : refuse javascript:, data:, etc. */
    public static function isHttpUrl(string $url): bool
    {
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        return in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
    }

    /** Adresse sûre pour un href : '#' si ce n'est pas du http(s) */
    public static function safeUrl(string $url): string
    {
        return self::isHttpUrl($url) ? $url : '#';
    }

    /**
     * Profil de santé du patient pour « Pour vous », calculé sur le serveur (rien n'est envoyé ailleurs) :
     *  - maladies chroniques de son dossier médical (module de Fatma) ;
     *  - dernière valeur de chaque analyse des 12 derniers mois, si elle est hors norme
     *    (dossier médical, et bilans sanguins du module d'Ismail).
     * $membreId : un proche sans compte (le contrôle d'accès est fait avant, dans ownersFor).
     * @return array{topics: array<string, string[]>, hasRecord: bool} catégorie => raisons affichées
     */
    public function healthProfile(int $userId, ?int $membreId = null): array
    {
        $col = $membreId !== null ? 'membre_id' : 'user_id';      // nom de colonne fixe, jamais venu de l'URL
        $who = $membreId ?? $userId;
        $other = $membreId !== null ? '_other' : '';
        $topics = [];
        $add = function (string $text, string $reason) use (&$topics): void {
            $norm = self::normalize($text);
            foreach (self::HEALTH_TOPICS as $cat => $words) {
                foreach ($words as $w) {
                    if (str_contains($norm, $w)) {
                        if (!in_array($reason, $topics[$cat] ?? [], true)) {
                            $topics[$cat][] = $reason;
                        }
                        break;
                    }
                }
            }
        };
        $since = date('Y-m-d', strtotime('-' . self::FOR_YOU_RESULT_DAYS . ' days'));
        $outOfRange = function (?float $v, ?float $min, ?float $max): ?string {
            if ($v === null) {
                return null;
            }
            return ($min !== null && $v < $min) ? 'low' : (($max !== null && $v > $max) ? 'high' : null);
        };
        $hasRecord = false;
        $seenTests = [];

        // 1. Dossier médical : résultats hors norme puis maladies chroniques
        if ($this->tableExists('dossier_medical')) {
            $stmt = $this->db->prepare('SELECT id, maladies_chroniques FROM dossier_medical WHERE ' . $col . ' = :u LIMIT 1');
            $stmt->execute(['u' => $who]);
            if ($dossier = $stmt->fetch()) {
                $hasRecord = true;
                if ($this->tableExists('entree_medicale')) {
                    $stmt = $this->db->prepare("SELECT titre, valeur, ref_min, ref_max, date_entree FROM entree_medicale
                        WHERE dossier_id = :d AND type = 'analyse' AND valeur IS NOT NULL AND date_entree >= :since
                        ORDER BY date_entree DESC, id DESC");
                    $stmt->execute(['d' => (int) $dossier['id'], 'since' => $since]);
                    foreach ($stmt->fetchAll() as $r) {
                        $key = self::normalize((string) $r['titre']);
                        if (isset($seenTests[$key])) {
                            continue;   // seule la dernière valeur de chaque analyse compte
                        }
                        $seenTests[$key] = true;
                        $state = $outOfRange((float) $r['valeur'], $r['ref_min'] !== null ? (float) $r['ref_min'] : null, $r['ref_max'] !== null ? (float) $r['ref_max'] : null);
                        if ($state !== null) {
                            $add((string) $r['titre'], sprintf($this->t['inf_pv_reason_' . $state], $r['titre'], self::shortDate((string) $r['date_entree'])));
                        }
                    }
                }
                foreach (preg_split('/[,;\n]+/u', (string) $dossier['maladies_chroniques']) ?: [] as $disease) {
                    if (trim($disease) !== '') {
                        $add($disease, sprintf($this->t['inf_pv_reason_disease' . $other], trim($disease)));
                    }
                }
            }
        }
        // 2. Bilans sanguins (module d'Ismail) pas encore recopiés dans le dossier
        if ($this->tableExists('bilan_resultat') && $this->tableExists('bilan_sanguin')) {
            $stmt = $this->db->prepare('SELECT r.nom, r.valeur, r.ref_min, r.ref_max, b.date_bilan FROM bilan_resultat r
                JOIN bilan_sanguin b ON b.id = r.bilan_id WHERE b.' . $col . ' = :u AND b.date_bilan >= :since
                ORDER BY b.date_bilan DESC, r.id DESC');
            $stmt->execute(['u' => $who, 'since' => $since]);
            foreach ($stmt->fetchAll() as $r) {
                $key = self::normalize((string) $r['nom']);
                if (isset($seenTests[$key])) {
                    continue;
                }
                $seenTests[$key] = true;
                $state = $outOfRange((float) $r['valeur'], $r['ref_min'] !== null ? (float) $r['ref_min'] : null, $r['ref_max'] !== null ? (float) $r['ref_max'] : null);
                if ($state !== null) {
                    $add((string) $r['nom'], sprintf($this->t['inf_pv_reason_' . $state], $r['nom'], self::shortDate((string) $r['date_bilan'])));
                }
            }
        }
        return ['topics' => $topics, 'hasRecord' => $hasRecord];
    }

    /** Minuscules sans accents (pour comparer « Diabète » et « diab ») */
    private static function normalize(string $s): string
    {
        $s = mb_strtolower($s, 'UTF-8');
        return strtr($s, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'à' => 'a', 'â' => 'a', 'î' => 'i', 'ï' => 'i',
                          'ô' => 'o', 'ù' => 'u', 'û' => 'u', 'ç' => 'c', 'œ' => 'oe']);
    }

    /** 2026-11-09 -> 09/11/2026 */
    private static function shortDate(string $d): string
    {
        $dt = DateTime::createFromFormat('!Y-m-d', substr($d, 0, 10));
        return $dt ? $dt->format('d/m/Y') : $d;
    }

    /** @var array<string, bool> tables présentes (cache de la requête) */
    private static array $tables = [];

    private function tableExists(string $name): bool
    {
        if (!array_key_exists($name, self::$tables)) {
            $stmt = $this->db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t');
            $stmt->execute(['t' => $name]);
            self::$tables[$name] = (int) $stmt->fetchColumn() > 0;
        }
        return self::$tables[$name];
    }

    /** Une alerte « nouvel article » existe déjà pour cet article ? */
    private function hasArticleAlert(int $articleId): bool
    {
        $stmt = $this->db->prepare("SELECT 1 FROM alerte WHERE type = 'article' AND article_id = :id LIMIT 1");
        $stmt->execute(['id' => $articleId]);
        return (bool) $stmt->fetchColumn();
    }

    /** Domaine officiel du ministère de la Santé (santetunisie.rns.tn, sante.gov.tn, *.gov.tn), pas n'importe quel .tn */
    public static function isMinistryHost(string $host): bool
    {
        foreach (self::MINISTRY_HOSTS as $d) {
            if (self::hostIs(strtolower($host), $d)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Tables du module, créées au premier usage (une fois par session), comme les autres modules.
     * Base plus ancienne : la colonne public des alertes est ajoutée. Données de démonstration : docs/infos_demo.sql.
     */
    private function ensureTables(): void
    {
        if (!empty($_SESSION['infos_tables_v1'])) {
            return;
        }
        $this->db->exec("CREATE TABLE IF NOT EXISTS article (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    titre       VARCHAR(200) NOT NULL,
    resume      VARCHAR(300) NOT NULL,
    contenu     MEDIUMTEXT NOT NULL,
    categorie   ENUM('diabete','tension','cholesterol','cancer','nutrition','prevention','autre') NOT NULL DEFAULT 'prevention',
    source      ENUM('oms','ministere','autre') NOT NULL DEFAULT 'oms',
    source_url  VARCHAR(255) NOT NULL,
    langue      ENUM('fr','ar','en') NOT NULL DEFAULT 'fr',
    publie      TINYINT(1) NOT NULL DEFAULT 0,
    auteur_id   INT NULL DEFAULT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_article_auteur FOREIGN KEY (auteur_id) REFERENCES utilisateur(id) ON DELETE SET NULL,
    INDEX idx_article_filtre (publie, langue, categorie)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->db->exec("CREATE TABLE IF NOT EXISTS favori (
    user_id    INT NOT NULL,
    article_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, article_id),
    CONSTRAINT fk_favori_user    FOREIGN KEY (user_id)    REFERENCES utilisateur(id) ON DELETE CASCADE,
    CONSTRAINT fk_favori_article FOREIGN KEY (article_id) REFERENCES article(id)     ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->db->exec("CREATE TABLE IF NOT EXISTS alerte (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    type       ENUM('article','campagne','depistage') NOT NULL DEFAULT 'campagne',
    titre      VARCHAR(150) NOT NULL,
    message    VARCHAR(500) NOT NULL,
    langue     ENUM('fr','ar','en') NOT NULL DEFAULT 'fr',
    public     ENUM('tous','enfants','aines') NOT NULL DEFAULT 'tous',
    date_debut DATE NULL DEFAULT NULL,
    date_fin   DATE NULL DEFAULT NULL,
    article_id INT NULL DEFAULT NULL,
    active     TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_alerte_article FOREIGN KEY (article_id) REFERENCES article(id) ON DELETE SET NULL,
    INDEX idx_alerte_filtre (active, langue, date_fin)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->db->exec("ALTER TABLE alerte ADD COLUMN IF NOT EXISTS public ENUM('tous','enfants','aines') NOT NULL DEFAULT 'tous' AFTER langue");
        $this->db->exec("CREATE TABLE IF NOT EXISTS alerte_lue (
    user_id   INT NOT NULL,
    alerte_id INT NOT NULL,
    lue_le    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, alerte_id),
    CONSTRAINT fk_lue_user   FOREIGN KEY (user_id)   REFERENCES utilisateur(id) ON DELETE CASCADE,
    CONSTRAINT fk_lue_alerte FOREIGN KEY (alerte_id) REFERENCES alerte(id)      ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $_SESSION['infos_tables_v1'] = true;
    }

    /** Le nom d'hôte est $domain ou un sous-domaine de $domain (www.who.int, x.rns.tn...) */
    private static function hostIs(string $host, string $domain): bool
    {
        return $host === $domain || substr($host, -strlen('.' . $domain)) === '.' . $domain;
    }

    /** Date AAAA-MM-JJ réelle (refuse 2026-02-31) */
    private static function validDate(string $d): bool
    {
        $dt = DateTime::createFromFormat('Y-m-d', $d);
        return $dt !== false && $dt->format('Y-m-d') === $d;
    }
}
