<?php
/**
 * controllers/DossierController.php
 * Module "Dossier médical" de LabTrack (FRONTOFFICE du patient).
 * Contient TOUTE la logique métier du module : requêtes SQL préparées (PDO),
 * validation, règles métiers, mode consultation.
 * La classe AdminDossierController (backoffice) réutilise ses méthodes publiques,
 * comme AdminController réutilise AuthController.
 *
 * Deux entités liées (jointure) :
 *   dossier_medical (1)  ----<  entree_medicale (N)
 *
 * Règles métiers SIMPLES (vérifiées côté serveur, doublées en JavaScript) :
 *   R1  un seul dossier par patient ; une entrée n'existe que dans un dossier
 *   R2  le type d'entrée appartient à la liste autorisée
 *   R3  la date n'est jamais dans le futur ni avant la naissance
 *   R4  analyse : valeur + unité obligatoires ; plage normale = les deux bornes, min < max
 *   R5  symptôme : intensité de 1 à 5 obligatoire
 *   R6  sommeil : 0,5 à 24 h ; sport : 1 à 600 min
 *   R7  médicament : date de fin >= date de début (sans date de fin = en cours)
 *   R8  pas de doublon (même type, même titre, même jour) ; un seul sommeil par jour
 *   R9  contact d'urgence : nom ET téléphone tunisien (8 chiffres) ensemble ou aucun
 *   R10 un patient ne voit et ne modifie que SES entrées (contrôle de propriété)
 *   R11 une analyse vient du scan de bilan (on peut corriger ou supprimer une analyse existante,
 *       par exemple après une erreur de lecture). Tant que le module de scan n'est pas branché
 *       (route SCAN_PAGE absente), une analyse peut être saisie à la main : manualAnalysisAllowed()
 *
 * Règles métiers AVANCÉES :
 *   A1  statut automatique d'un résultat (bas / normal / élevé) selon sa plage normale
 *   A2  évolution d'une analyse dans le temps : tendance + graphique avec zone normale
 *   A3  alertes : résultats récents hors plage, mis en tête de liste
 *   A4  "Essentiel" calculé : traitements en cours (selon les dates), allergies, maladies
 *   A5  score de complétude du dossier
 *   A6  MODE CONSULTATION : le patient remet son écran au médecin ; lecture seule,
 *       tout le reste du compte est verrouillé, sortie par mot de passe (5 essais),
 *       fermeture automatique de la session après 10 minutes d'inactivité
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/DossierModel.php';
require_once __DIR__ . '/../models/EntreeModel.php';
require_once __DIR__ . '/../views/dossier_helpers.php';

class DossierController extends Controller
{
    public const TYPES     = ['analyse', 'medicament', 'symptome', 'sommeil', 'alimentation', 'sport', 'visite', 'note'];
    public const LIFESTYLE = ['sommeil', 'alimentation', 'sport'];
    public const GROUPES   = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];
    public const PER_PAGE  = 15;
    /** Backoffice : dossiers par page */
    public const ADMIN_PER_PAGE = 20;

    /**
     * Les analyses ne se saisissent PAS à la main : elles viennent du module de scan de bilans
     * (travail d'un coéquipier). SCAN_PAGE = nom de la route de ce module dans config/routes.php.
     * Tant que cette route n'existe pas, les boutons « Scanner un bilan » sont désactivés ;
     * dès qu'elle est ajoutée, ils pointent automatiquement vers elle. A modifier si le nom change.
     */
    public const SCAN_PAGE = 'scan_bilan';

    /** Mode consultation */
    public const CONSULT_IDLE_SECONDS = 1800;  // 30 minutes sans action : déconnexion (une consultation peut être longue)
    public const CONSULT_MAX_FAILS    = 5;     // mauvais mots de passe avant déconnexion
    public const CONSULT_PAGES        = ['dossier_consult', 'dossier_consult_exit'];

    /** Condition SQL : une analyse dont la valeur est hors de sa plage normale */
    private const SQL_HORS_NORMES = "e.type = 'analyse' AND e.valeur IS NOT NULL AND "
        . "((e.ref_min IS NOT NULL AND e.valeur < e.ref_min) OR (e.ref_max IS NOT NULL AND e.valeur > e.ref_max))";

    protected string $page = 'dossier';
    protected string $title = 'LabTrack';

    private PDO $db;
    private array $t;

    public function __construct()
    {
        $this->db = Database::getConnexion();
        // Textes du site + du module : AuthController charge déjà config/lang/dossier/<langue>.php
        // (fichiers de traduction de chaque module, voir AuthController::translationsFor)
        $this->t = AuthController::loadTranslations();
        // Les profils à charge viennent de l'Espace famille : ses tables doivent exister
        if (empty($_SESSION['family_tables_v1'])) {
            new FamilyController();
        }
        $this->ensureTables();
        $this->migrateDependents();
    }

    /**
     * Base créée avant les dossiers des profils à charge : user_id devient facultatif, membre_id
     * est ajouté (un dossier = un compte OU un profil à charge), et le journal des accès admin.
     */
    private function migrateDependents(): void
    {
        if (!empty($_SESSION['dossier_tables_v2'])) {
            return;
        }
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = 'dossier_medical' AND column_name = 'membre_id'");
        $stmt->execute();
        if ((int) $stmt->fetchColumn() === 0) {
            $this->db->exec('ALTER TABLE dossier_medical MODIFY user_id INT NULL,
                ADD COLUMN membre_id INT NULL AFTER user_id,
                ADD UNIQUE KEY uq_dossier_membre (membre_id),
                ADD CONSTRAINT fk_dossier_membre FOREIGN KEY (membre_id) REFERENCES famille_membre(id) ON DELETE CASCADE');
        }
        $this->db->exec("CREATE TABLE IF NOT EXISTS dossier_acces (
            id INT AUTO_INCREMENT PRIMARY KEY,
            dossier_id INT NOT NULL,
            admin_id INT NULL,
            action ENUM('view','edit','create','entry') NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            KEY idx_acces_dossier (dossier_id, created_at),
            CONSTRAINT fk_acces_dossier FOREIGN KEY (dossier_id) REFERENCES dossier_medical(id) ON DELETE CASCADE,
            CONSTRAINT fk_acces_admin FOREIGN KEY (admin_id) REFERENCES utilisateur(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $_SESSION['dossier_tables_v2'] = true;
    }

    // ==============================================================
    // PROPRIÉTAIRE DU DOSSIER : moi, ou un profil à charge que je gère
    // ==============================================================

    /**
     * Les personnes dont je peux tenir le dossier : moi, et les profils à charge des familles où
     * je suis gestionnaire ou aidant (même règle que les Rappels). Clé "u<id>" ou "m<id>".
     */
    public function ownersFor(int $userId): array
    {
        $stmt = $this->db->prepare('SELECT nom FROM utilisateur WHERE id = :id');
        $stmt->execute(['id' => $userId]);
        $owners = ['u' . $userId => ['key' => 'u' . $userId, 'label' => (string) $stmt->fetchColumn(), 'user_id' => $userId, 'membre_id' => null, 'self' => true, 'family' => null]];
        if (!$this->tableExists('famille_membre')) {
            return $owners;
        }
        $stmt = $this->db->prepare(
            "SELECT d.id, d.nom, f.nom AS famille FROM famille_membre d
             JOIN famille f ON f.id = d.famille_id
             JOIN famille_membre moi ON moi.famille_id = d.famille_id AND moi.user_id = :u AND moi.role IN ('manager', 'caregiver')
             WHERE d.user_id IS NULL ORDER BY d.nom"
        );
        $stmt->execute(['u' => $userId]);
        foreach ($stmt->fetchAll() as $row) {
            $owners['m' . $row['id']] = ['key' => 'm' . $row['id'], 'label' => (string) $row['nom'], 'user_id' => null,
                                         'membre_id' => (int) $row['id'], 'self' => false, 'family' => (string) $row['famille']];
        }
        return $owners;
    }

    /**
     * Dossier ouvert : ?owner= (vérifié dans ownersFor) le change et il est gardé en session ;
     * par défaut, le mien. Les vues reçoivent owners, ownerKey et patientName.
     */
    private function currentOwner(): array
    {
        $owners = $this->ownersFor((int) $_SESSION['user_id']);
        $key = (string) ($_GET['owner'] ?? '');
        if ($key !== '' && isset($owners[$key]) && empty($_SESSION['dossier_consult'])) {
            $_SESSION['dossier_owner'] = $key;
        }
        $current = (string) ($_SESSION['dossier_owner'] ?? '');
        if (!isset($owners[$current])) {
            $current = 'u' . (int) $_SESSION['user_id'];
        }
        self::share(['owners' => $owners, 'ownerKey' => $current, 'patientName' => $owners[$current]['label']]);
        return $owners[$current];
    }

    /** [colonne, valeur] du propriétaire, pour les requêtes (colonne choisie dans une liste fixe) */
    private static function ownerCol(array $owner): array
    {
        return $owner['membre_id'] !== null ? ['membre_id', (int) $owner['membre_id']] : ['user_id', (int) $owner['user_id']];
    }

    public function findDossierFor(array $owner): ?DossierModel
    {
        [$col, $val] = self::ownerCol($owner);
        $stmt = $this->db->prepare("SELECT * FROM dossier_medical WHERE $col = :v LIMIT 1");
        $stmt->execute(['v' => $val]);
        $row = $stmt->fetch();
        return $row ? DossierModel::fromArray($row) : null;
    }

    public function createDossierFor(array $owner, array $c): int
    {
        if ($owner['membre_id'] === null) {
            return $this->createDossier((int) $owner['user_id'], $c);
        }
        $stmt = $this->db->prepare(
            'INSERT INTO dossier_medical (membre_id, groupe_sanguin, date_naissance, allergies, maladies_chroniques, contact_urgence_nom, contact_urgence_tel)
             VALUES (:membre_id, :groupe, :naissance, :allergies, :chroniques, :cnom, :ctel)'
        );
        $stmt->execute(['membre_id' => $owner['membre_id']] + $this->dossierParams($c));
        return (int) $this->db->lastInsertId();
    }

    /** Nom affiché du titulaire d'un dossier (compte ou profil à charge), pour le backoffice */
    public function ownerNameOf(DossierModel $d): string
    {
        $stmt = $d->isDependent()
            ? $this->db->prepare('SELECT nom FROM famille_membre WHERE id = :v')
            : $this->db->prepare('SELECT nom FROM utilisateur WHERE id = :v');
        $stmt->execute(['v' => $d->isDependent() ? $d->getMembreId() : $d->getUserId()]);
        return (string) $stmt->fetchColumn();
    }

    // ----- Journal des accès de l'administration (visible par le patient) -----

    public function logAdminAccess(int $dossierId, string $action): void
    {
        $this->db->prepare('INSERT INTO dossier_acces (dossier_id, admin_id, action) VALUES (:d, :a, :x)')
            ->execute(['d' => $dossierId, 'a' => (int) $_SESSION['user_id'], 'x' => $action]);
    }

    /** Derniers accès de l'administration à un dossier */
    public function accessLog(int $dossierId, int $limit = 5): array
    {
        $stmt = $this->db->prepare(
            'SELECT a.action, a.created_at, u.nom AS admin_nom FROM dossier_acces a
             LEFT JOIN utilisateur u ON u.id = a.admin_id
             WHERE a.dossier_id = :d ORDER BY a.created_at DESC, a.id DESC LIMIT ' . (int) $limit
        );
        $stmt->execute(['d' => $dossierId]);
        return $stmt->fetchAll();
    }

    /**
     * Tables du module, créées automatiquement au premier usage (une fois par session),
     * comme les autres modules. Le même schéma, commenté, est dans database.sql.
     */
    private function ensureTables(): void
    {
        if (!empty($_SESSION['dossier_tables_v1'])) {
            return;
        }
        $this->db->exec("CREATE TABLE IF NOT EXISTS dossier_medical (
    id                   INT AUTO_INCREMENT PRIMARY KEY,
    user_id              INT NULL UNIQUE,
    membre_id            INT NULL UNIQUE,
    groupe_sanguin       ENUM('A+','A-','B+','B-','AB+','AB-','O+','O-') NULL DEFAULT NULL,
    date_naissance       DATE NULL DEFAULT NULL,
    allergies            VARCHAR(500) NULL DEFAULT NULL,
    maladies_chroniques  VARCHAR(500) NULL DEFAULT NULL,
    contact_urgence_nom  VARCHAR(100) NULL DEFAULT NULL,
    contact_urgence_tel  CHAR(8) NULL DEFAULT NULL,
    created_at           TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_dossier_user FOREIGN KEY (user_id) REFERENCES utilisateur(id) ON DELETE CASCADE,
    CONSTRAINT fk_dossier_membre FOREIGN KEY (membre_id) REFERENCES famille_membre(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->db->exec("CREATE TABLE IF NOT EXISTS entree_medicale (
    id            INT AUTO_INCREMENT PRIMARY KEY,
    dossier_id    INT NOT NULL,
    type          ENUM('analyse','medicament','symptome','sommeil','alimentation','sport','visite','note') NOT NULL,
    titre         VARCHAR(120) NOT NULL,
    date_entree   DATE NOT NULL,
    valeur        DECIMAL(10,2) NULL DEFAULT NULL,
    unite         VARCHAR(20) NULL DEFAULT NULL,
    ref_min       DECIMAL(10,2) NULL DEFAULT NULL,
    ref_max       DECIMAL(10,2) NULL DEFAULT NULL,
    intensite     TINYINT UNSIGNED NULL DEFAULT NULL,
    date_fin      DATE NULL DEFAULT NULL,
    notes         VARCHAR(1000) NULL DEFAULT NULL,
    created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_entree_dossier FOREIGN KEY (dossier_id) REFERENCES dossier_medical(id) ON DELETE CASCADE,
    INDEX idx_entree_dossier (dossier_id, type, date_entree)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $_SESSION['dossier_tables_v1'] = true;
    }

    /** Textes du module seuls (gardé pour compatibilité : loadTranslations() les contient déjà) */
    public static function loadDossierTranslations(): array
    {
        return AuthController::translationsFor(AuthController::getLang());
    }

    // ==============================================================
    // RÈGLES MÉTIERS PURES (sans base de données)
    // ==============================================================

    /** Saisie manuelle d'une analyse : seulement tant que le module de scan n'existe pas */
    public static function manualAnalysisAllowed(): bool
    {
        return self::scanUrl() === null;
    }

    /** Où ajouter une analyse : le scan de bilan s'il existe, sinon le formulaire manuel */
    public static function analysisAddUrl(): string
    {
        return self::scanUrl() ?? 'index.php?page=dossier_entry&type=analyse';
    }

    /** Adresse du module de scan de bilans, ou null s'il n'est pas encore branché */
    public static function scanUrl(): ?string
    {
        $routes = require __DIR__ . '/../config/routes.php';
        return isset($routes[self::SCAN_PAGE]) ? 'index.php?page=' . self::SCAN_PAGE : null;
    }

    /** A1 - Statut d'un résultat : bas | normal | eleve | inconnu (pas de plage normale) */
    public static function statut(?float $valeur, ?float $min, ?float $max): string
    {
        if ($valeur === null || ($min === null && $max === null)) {
            return 'inconnu';
        }
        if ($min !== null && $valeur < $min) {
            return 'bas';
        }
        if ($max !== null && $valeur > $max) {
            return 'eleve';
        }
        return 'normal';
    }

    /** A2 - Tendance entre deux valeurs : stable si l'écart est inférieur à 5 % */
    public static function tendance(float $dernier, float $precedent): array
    {
        if ($precedent == 0.0) {
            $pct = $dernier == 0.0 ? 0.0 : 100.0;
        } else {
            $pct = ($dernier - $precedent) / abs($precedent) * 100;
        }
        $dir = abs($pct) < 5.0 ? 'flat' : ($pct > 0 ? 'up' : 'down');
        return ['dir' => $dir, 'pct' => round($pct, 1)];
    }

    /** Âge en années à partir d'une date de naissance AAAA-MM-JJ */
    public static function age(?string $naissance): ?int
    {
        if ($naissance === null || $naissance === '') {
            return null;
        }
        $d = DateTime::createFromFormat('!Y-m-d', $naissance);
        return $d ? (int) $d->diff(new DateTime('today'))->y : null;
    }

    /** Jeton CSRF valide ? (même jeton que le reste du site) */
    public static function csrfOk(?string $token): bool
    {
        return is_string($token) && $token !== '' && !empty($_SESSION['csrf_token'])
            && hash_equals($_SESSION['csrf_token'], $token);
    }

    /** Nombre sans zéros inutiles (pour pré-remplir un formulaire) */
    public static function fmt(?float $v): string
    {
        return dmNum($v);
    }

    /** Date AAAA-MM-JJ stricte et réelle (pas de 31 février) ; null sinon */
    private static function parseDate(string $s): ?string
    {
        $d = DateTime::createFromFormat('!Y-m-d', $s);
        $err = DateTime::getLastErrors();
        if (!$d || ($err && ($err['warning_count'] > 0 || $err['error_count'] > 0)) || $d->format('Y-m-d') !== $s) {
            return null;
        }
        return $s;
    }

    /** Nombre avec virgule ou point décimal ; null si ce n'est pas un nombre */
    private static function parseNumber(string $s): ?float
    {
        $s = str_replace(',', '.', trim($s));
        return is_numeric($s) ? (float) $s : null;
    }

    /** Date de début d'une période de filtre (30, 90, 365 jours) ; null = tout */
    private static function periodStart(string $period): ?string
    {
        return in_array($period, ['30', '90', '365'], true)
            ? date('Y-m-d', strtotime('-' . $period . ' days'))
            : null;
    }

    // ==============================================================
    // MODE CONSULTATION (règle A6) - appelé par index.php à chaque requête
    // ==============================================================
    public static function enforceConsultationMode(string $page): void
    {
        if (empty($_SESSION['dossier_consult'])) {
            return;
        }
        if (!AuthController::isAuthenticated()) {
            unset($_SESSION['dossier_consult']);
            return;
        }
        // Inactivité : on ferme complètement la session (le patient est parti, le médecin aussi)
        if (time() - (int) ($_SESSION['dossier_consult_last'] ?? 0) > self::CONSULT_IDLE_SECONDS) {
            (new AuthController())->logout();
            header('Location: index.php?page=login');
            exit;
        }
        $_SESSION['dossier_consult_last'] = time();

        // Verrouillage : seules la consultation et la sortie sont accessibles
        if (!in_array($page, self::CONSULT_PAGES, true)) {
            header('Location: index.php?page=dossier_consult');
            exit;
        }
    }

    // ==============================================================
    // PAGES DU FRONTOFFICE (appelées par le routeur)
    // ==============================================================

    /** Page principale : "Mon dossier médical" */
    public function index(): void
    {
        $user = $this->currentUser();
        $owner = $this->currentOwner();
        $dossier = $this->findDossierFor($owner);

        $data = [
            'pageTitle'   => $this->t['mod_dossier'] . ' - LabTrack',
            'currentPage' => 'dossier',
            'user'        => $user,
            'dossier'     => $dossier,
            'flash'       => AuthController::pullFlash(),
        ];

        if ($dossier) {
            $id = $dossier->getId();
            $type = (string) ($_GET['type'] ?? '');
            if ($type !== 'lifestyle' && !in_array($type, self::TYPES, true)) {
                $type = '';
            }
            $period = in_array($_GET['period'] ?? '', ['30', '90', '365'], true) ? (string) $_GET['period'] : 'all';
            $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 60);
            $page = max(1, (int) ($_GET['p'] ?? 1));

            $counts = $this->countByType($id);
            $groupes = $this->analysesGroupes($id, $q);

            $data += [
                'filters'    => ['type' => $type, 'period' => $period, 'q' => $q],
                'counts'     => $counts,
                'totalCount' => array_sum($counts),
                'groupes'    => $groupes,
                'alertes'    => $this->alertes($groupes),
                'meds'       => $this->medicamentsEnCours($id),
                'timeline'   => $this->timeline($id, $type, $period, $q, $page),
                'stats'      => $this->lifestyleStats($id),
                'completude' => $this->completude($dossier, array_sum($counts)),
                'scanUrl'    => self::scanUrl(),
                'rappelsMeds' => $this->remindersFromRappels($owner),
                'accessLog'  => $this->accessLog($id),
                'analysisUrl'   => self::analysisAddUrl(),
                'analysisLabel' => self::scanUrl() !== null ? $this->t['dm_scan_add'] : $this->t['dm_analysis_add'],
            ];
        }
        $this->renderFront('dossier', $data);
    }

    /** Créer (pas encore de dossier) ou modifier l'Essentiel de son dossier */
    public function editDossier(): void
    {
        $user = $this->currentUser();
        $owner = $this->currentOwner();
        $dossier = $this->findDossierFor($owner);
        $errors = [];
        $old = $dossier ? self::dossierToForm($dossier) : self::postToDossierForm([]);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!self::csrfOk($_POST['csrf_token'] ?? null)) {
                $errors[] = $this->t['err_csrf'];
            } else {
                [$errors, $clean] = $this->validateDossier($_POST);
                if (empty($errors)) {
                    try {
                        if ($dossier) {
                            $this->updateDossier($dossier->getId(), $clean);
                        } else {
                            $this->createDossierFor($owner, $clean);
                        }
                        AuthController::setFlash('success', 'dm_msg_dossier_saved');
                        $this->redirect('dossier');
                    } catch (PDOException $ex) {
                        $errors[] = $this->t['err_generic'];
                    }
                }
            }
            $old = self::postToDossierForm($_POST);
        }

        $this->renderFront('dossier_form', [
            'pageTitle'   => $this->t['dm_edit_title'] . ' - LabTrack',
            'currentPage' => 'dossier',
            'user'        => $user,
            'dossier'     => $dossier,
            'old'         => $old,
            'errors'      => $errors,
        ]);
    }

    /** POST : supprimer tout son dossier (et toutes ses entrées) */
    public function deleteDossier(): void
    {
        $user = $this->currentUser();
        $owner = $this->currentOwner();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!self::csrfOk($_POST['csrf_token'] ?? null)) {
                AuthController::setFlash('error', 'err_csrf');
            } else {
                $dossier = $this->findDossierFor($owner);
                if ($dossier) {
                    $this->deleteDossierById($dossier->getId());
                    AuthController::setFlash('success', 'dm_msg_dossier_deleted');
                }
            }
        }
        $this->redirect('dossier');
    }

    /** Ajouter (sans ?id=) ou modifier (avec ?id=) une entrée */
    public function entryForm(): void
    {
        $user = $this->currentUser();
        $owner = $this->currentOwner();
        $dossier = $this->findDossierFor($owner);
        if (!$dossier) {                                         // R1
            AuthController::setFlash('error', 'dm_err_no_dossier');
            $this->redirect('dossier_edit');
        }

        $id = (int) ($_GET['id'] ?? 0);
        $entry = null;
        if ($id > 0) {
            $entry = $this->findOwnEntry($id, $owner);   // R10
            if (!$entry) {
                AuthController::setFlash('error', 'dm_err_entry_not_found');
                $this->redirect('dossier');
            }
        }

        $analysisMode = $entry !== null && $entry->getType() === 'analyse';   // R11 : correction

        $type = (string) ($_GET['type'] ?? 'symptome');
        if ($type === 'analyse' && !$analysisMode && !self::manualAnalysisAllowed()) {
            // R11 : le module de scan existe : une nouvelle analyse passe par le scan de bilan
            header('Location: ' . self::scanUrl());
            exit;
        }
        // Pas encore de module de scan : nouvelle analyse saisie à la main (le POST garde son type)
        if (!$entry && self::manualAnalysisAllowed() && ($type === 'analyse' || ($_POST['type'] ?? '') === 'analyse')) {
            $analysisMode = true;
            $type = 'analyse';
        }
        if (!in_array($type, self::TYPES, true) || ($type === 'analyse' && !$analysisMode)) {
            $type = 'symptome';
        }
        $errors = [];
        $old = $entry ? self::entryToForm($entry) : self::emptyEntryForm($type);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!self::csrfOk($_POST['csrf_token'] ?? null)) {
                $errors[] = $this->t['err_csrf'];
            } else {
                [$errors, $clean] = $this->validateEntry($_POST, $dossier->getId(), $dossier->getDateNaissance(), $id, $analysisMode);
                if (empty($errors)) {
                    if ($entry) {
                        $this->updateEntry($id, $clean);
                    } else {
                        $this->insertEntry($dossier->getId(), $clean);
                    }
                    AuthController::setFlash('success', $entry ? 'dm_msg_entry_updated' : 'dm_msg_entry_created');
                    $this->redirect('dossier');
                }
            }
            $old = self::postToEntryForm($_POST);
        }

        $this->renderFront('dossier_entry_form', [
            'pageTitle'   => ($entry ? $this->t['dm_entry_edit'] : $this->t['dm_entry_add']) . ' - LabTrack',
            'currentPage' => 'dossier',
            'user'        => $user,
            'editing'     => $entry !== null,
            'analysisMode' => $analysisMode,
            'old'         => $old,
            'errors'      => $errors,
            'action'      => 'index.php?page=dossier_entry' . ($entry ? '&id=' . $id : ($analysisMode ? '&type=analyse' : '')),
            'cancelUrl'   => 'index.php?page=dossier',
        ]);
    }

    /** POST : supprimer une entrée */
    public function deleteEntry(): void
    {
        $user = $this->currentUser();
        $owner = $this->currentOwner();
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!self::csrfOk($_POST['csrf_token'] ?? null)) {
                AuthController::setFlash('error', 'err_csrf');
            } else {
                $entry = $this->findOwnEntry((int) ($_POST['id'] ?? 0), $owner);   // R10
                if ($entry) {
                    $this->deleteEntryRow($entry->getId());
                    AuthController::setFlash('success', 'dm_msg_entry_deleted');
                } else {
                    AuthController::setFlash('error', 'dm_err_entry_not_found');
                }
            }
        }
        $this->redirect('dossier');
    }

    /** Évolution d'une analyse dans le temps (graphique + tous les résultats) */
    public function analysis(): void
    {
        $user = $this->currentUser();
        $owner = $this->currentOwner();
        $dossier = $this->findDossierFor($owner);
        if (!$dossier) {
            $this->redirect('dossier');
        }
        $titre = trim((string) ($_GET['titre'] ?? ''));
        $items = $this->analysesByTitre($dossier->getId(), $titre);
        if (empty($items)) {
            AuthController::setFlash('error', 'dm_err_entry_not_found');
            $this->redirect('dossier');
        }
        $dernier = $items[count($items) - 1];
        $precedent = count($items) > 1 ? $items[count($items) - 2] : null;

        $this->renderFront('dossier_analysis', [
            'pageTitle'   => $dernier->getTitre() . ' - LabTrack',
            'currentPage' => 'dossier',
            'user'        => $user,
            'titre'       => $dernier->getTitre(),
            'items'       => $items,
            'dernier'     => $dernier,
            'statut'      => self::statut($dernier->getValeur(), $dernier->getRefMin(), $dernier->getRefMax()),
            'tendance'    => ($precedent && $dernier->getValeur() !== null && $precedent->getValeur() !== null)
                ? self::tendance($dernier->getValeur(), $precedent->getValeur()) : null,
        ]);
    }

    // ----- MODE CONSULTATION -----

    /** POST : le patient active le mode consultation */
    public function consultStart(): void
    {
        $user = $this->currentUser();
        $owner = $this->currentOwner();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !self::csrfOk($_POST['csrf_token'] ?? null)) {
            AuthController::setFlash('error', 'err_csrf');
            $this->redirect('dossier');
        }
        if (!$this->findDossierFor($owner)) {
            AuthController::setFlash('error', 'dm_err_no_dossier');
            $this->redirect('dossier_edit');
        }
        $_SESSION['dossier_consult']      = true;
        $_SESSION['dossier_consult_owner'] = $owner['key'];   // ce dossier reste affiché pendant la consultation
        $_SESSION['dossier_consult_last'] = time();
        $_SESSION['dossier_consult_fail'] = 0;
        $this->redirect('dossier_consult');
    }

    /** Vue en lecture seule pour le médecin (ni email, ni code personnel) */
    public function consult(): void
    {
        $user = $this->currentUser();
        $owner = $this->currentOwner();
        if (empty($_SESSION['dossier_consult'])) {
            $this->redirect('dossier');
        }
        $owners = $this->ownersFor($user->getId());
        $owner = $owners[$_SESSION['dossier_consult_owner'] ?? ''] ?? $owner;
        self::share(['patientName' => $owner['label']]);
        $dossier = $this->findDossierFor($owner);
        if (!$dossier) {
            unset($_SESSION['dossier_consult']);
            $this->redirect('dossier');
        }
        $id = $dossier->getId();
        $groupes = $this->analysesGroupes($id, '');

        $this->renderFront('dossier_consult', [
            'pageTitle' => $this->t['dm_consult_title'] . ' - LabTrack',
            'user'      => $user,
            'dossier'   => $dossier,
            'groupes'   => $groupes,
            'alertes'   => $this->alertes($groupes),
            'meds'      => $this->medicamentsEnCours($id),
            'symptomes' => $this->recent($id, 'symptome', 90, 30),
            'stats'     => $this->lifestyleStats($id),
            'timeline'  => $this->timeline($id, '', 'all', '', 1, 100),
            'flash'     => AuthController::pullFlash(),
            'consultIdle' => self::CONSULT_IDLE_SECONDS,
            'rappelsMeds' => $this->remindersFromRappels($owner),
            'rappelsRdv'  => $this->appointmentsFromRappels($owner),
        ]);
    }

    /** POST : quitter le mode consultation en retapant son mot de passe */
    public function consultExit(): void
    {
        $user = $this->currentUser();
        $owner = $this->currentOwner();
        if (empty($_SESSION['dossier_consult'])) {
            $this->redirect('dossier');
        }
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !self::csrfOk($_POST['csrf_token'] ?? null)) {
            AuthController::setFlash('error', 'err_csrf');
            $this->redirect('dossier_consult');
        }
        $password = (string) ($_POST['password'] ?? '');
        if ($password !== '' && password_verify($password, $user->getPassword())) {
            unset($_SESSION['dossier_consult'], $_SESSION['dossier_consult_last'], $_SESSION['dossier_consult_fail']);
            AuthController::setFlash('success', 'dm_msg_consult_ended');
            $this->redirect('dossier');
        }
        $_SESSION['dossier_consult_fail'] = (int) ($_SESSION['dossier_consult_fail'] ?? 0) + 1;
        if ($_SESSION['dossier_consult_fail'] >= self::CONSULT_MAX_FAILS) {
            (new AuthController())->logout();      // trop d'essais : on ferme la session
            $this->redirect('login');
        }
        AuthController::setFlash('error', 'dm_err_consult_password');
        $this->redirect('dossier_consult');
    }

    // ==============================================================
    // MODULE RAPPELS & VISITES (lecture seule, si ses tables existent)
    // Le médecin voit aussi les traitements et rendez-vous saisis dans les Rappels.
    // ==============================================================

    private function tableExists(string $name): bool
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t');
        $stmt->execute(['t' => $name]);
        return (int) $stmt->fetchColumn() > 0;
    }

    /** Médicaments en cours dans les Rappels : [medicament, dose, heures "08:00 · 20:00"] */
    public function remindersFromRappels(array $owner): array
    {
        if (!$this->tableExists('rappel_medicament')) {
            return [];
        }
        [$col, $val] = self::ownerCol($owner);
        $stmt = $this->db->prepare(
            "SELECT * FROM rappel_medicament WHERE $col = :u AND date_debut <= CURDATE()
             AND (date_fin IS NULL OR date_fin >= CURDATE()) ORDER BY heure, medicament"
        );
        $stmt->execute(['u' => $val]);
        $out = [];
        foreach ($stmt->fetchAll() as $r) {
            // plusieurs prises par jour (colonne heures) si elle existe, sinon l'heure unique
            $hours = trim((string) ($r['heures'] ?? '')) !== '' ? explode(',', (string) $r['heures']) : [substr((string) $r['heure'], 0, 5)];
            $out[] = ['medicament' => (string) $r['medicament'], 'dose' => (string) ($r['dose'] ?? ''), 'heures' => implode(' · ', $hours)];
        }
        return $out;
    }

    /** Prochains rendez-vous prévus dans les Rappels (10 au plus) */
    public function appointmentsFromRappels(array $owner): array
    {
        if (!$this->tableExists('rendez_vous')) {
            return [];
        }
        [$col, $val] = self::ownerCol($owner);
        $stmt = $this->db->prepare(
            "SELECT titre, date_rdv, medecin, lieu FROM rendez_vous
             WHERE $col = :u AND date_rdv >= NOW() AND statut = 'prevu' ORDER BY date_rdv LIMIT 10"
        );
        $stmt->execute(['u' => $val]);
        return $stmt->fetchAll();
    }

    // ==============================================================
    // VALIDATION (règles simples R1 à R9) : renvoie [erreurs, valeurs nettoyées]
    // ==============================================================

    /** Validation de l'Essentiel du dossier */
    public function validateDossier(array $post): array
    {
        $errors = [];
        $t = $this->t;

        $groupe = trim((string) ($post['groupe_sanguin'] ?? ''));
        if ($groupe !== '' && !in_array($groupe, self::GROUPES, true)) {
            $errors[] = $t['dm_err_groupe'];
        }

        $naissance = trim((string) ($post['date_naissance'] ?? ''));
        if ($naissance !== '') {
            if (self::parseDate($naissance) === null
                || $naissance > date('Y-m-d')
                || $naissance < date('Y-m-d', strtotime('-120 years'))) {
                $errors[] = $t['dm_err_naissance'];
            }
        }

        $allergies = trim((string) ($post['allergies'] ?? ''));
        $chroniques = trim((string) ($post['maladies_chroniques'] ?? ''));
        if (mb_strlen($allergies) > 500 || mb_strlen($chroniques) > 500) {
            $errors[] = $t['dm_err_text_long'];
        }

        // R9 : contact d'urgence = nom ET téléphone, ou rien
        $nom = trim((string) ($post['contact_urgence_nom'] ?? ''));
        $tel = preg_replace('/[\s.\-]/', '', trim((string) ($post['contact_urgence_tel'] ?? '')));
        $tel = preg_replace('/^(\+216|00216)/', '', (string) $tel);
        if ($nom !== '' && !preg_match('/^\p{L}[\p{L}\s\'\-]{1,99}$/u', $nom)) {
            $errors[] = $t['err_nom'];
        }
        if ($tel !== '' && !preg_match('/^[2-579]\d{7}$/', $tel)) {
            $errors[] = $t['dm_err_phone'];
        }
        if (($nom === '') xor ($tel === '')) {
            $errors[] = $t['dm_err_contact_pair'];
        }

        return [$errors, [
            'groupe_sanguin'      => $groupe,
            'date_naissance'      => $naissance,
            'allergies'           => $allergies,
            'maladies_chroniques' => $chroniques,
            'contact_urgence_nom' => $nom,
            'contact_urgence_tel' => $tel,
        ]];
    }

    /**
     * Validation d'une entrée (R2 à R8).
     * @param int $exceptId id de l'entrée modifiée (0 = ajout), pour le contrôle des doublons
     * @param bool $allowAnalyse vrai seulement pour CORRIGER une analyse existante (R11)
     */
    public function validateEntry(array $post, int $dossierId, ?string $naissance, int $exceptId = 0, bool $allowAnalyse = false): array
    {
        $t = $this->t;
        $errors = [];

        $type = (string) ($post['type'] ?? '');
        if (!in_array($type, self::TYPES, true)) {                       // R2
            return [[$t['dm_err_type']], []];
        }
        if ($type === 'analyse' && !$allowAnalyse) {                     // R11
            return [[$t['dm_err_analyse_scan']], []];
        }
        if ($allowAnalyse && $type !== 'analyse') {                      // une analyse reste une analyse
            return [[$t['dm_err_type']], []];
        }

        // Titre : forcé pour le sommeil, sinon 2 à 120 caractères
        $titre = trim((string) ($post['titre'] ?? ''));
        if ($type === 'sommeil') {
            $titre = $t['dm_type_sommeil'];
        } elseif (mb_strlen($titre) < 2 || mb_strlen($titre) > 120) {
            $errors[] = $t['dm_err_titre'];
        }

        // R3 : date réelle, ni future, ni avant la naissance
        $date = trim((string) ($post['date_entree'] ?? ''));
        if (self::parseDate($date) === null || $date < '1900-01-01') {
            $errors[] = $t['dm_err_date'];
        } elseif ($date > date('Y-m-d')) {
            $errors[] = $t['dm_err_date_future'];
        } elseif ($naissance !== null && $date < $naissance) {
            $errors[] = $t['dm_err_date_birth'];
        }

        $valeur = null; $unite = null; $refMin = null; $refMax = null; $intensite = null; $dateFin = null;

        switch ($type) {
            case 'analyse':                                              // R4
                $valeur = self::parseNumber(self::valueField($post, 'analyse'));
                if ($valeur === null || $valeur < 0 || $valeur > 9999999) {
                    $errors[] = $t['dm_err_valeur'];
                }
                $unite = trim((string) ($post['unite'] ?? ''));
                if ($unite === '' || mb_strlen($unite) > 20) {
                    $errors[] = $t['dm_err_unite'];
                }
                $minRaw = trim((string) ($post['ref_min'] ?? ''));
                $maxRaw = trim((string) ($post['ref_max'] ?? ''));
                if ($minRaw !== '' || $maxRaw !== '') {
                    $refMin = self::parseNumber($minRaw);
                    $refMax = self::parseNumber($maxRaw);
                    if ($refMin === null || $refMax === null || $refMin < 0 || $refMax > 9999999) {
                        $errors[] = $t['dm_err_ref_pair'];
                        $refMin = $refMax = null;
                    } elseif ($refMin >= $refMax) {
                        $errors[] = $t['dm_err_ref_order'];
                    }
                }
                break;

            case 'sommeil':                                              // R6
                $valeur = self::parseNumber(self::valueField($post, 'sommeil'));
                if ($valeur === null || $valeur < 0.5 || $valeur > 24) {
                    $errors[] = $t['dm_err_sleep'];
                }
                $unite = 'h';
                break;

            case 'sport':                                                // R6
                $valeur = self::parseNumber(self::valueField($post, 'sport'));
                if ($valeur === null || $valeur < 1 || $valeur > 600) {
                    $errors[] = $t['dm_err_sport'];
                }
                $unite = 'min';
                break;

            case 'symptome':                                             // R5
                $raw = (string) ($post['intensite'] ?? '');
                if (!preg_match('/^[1-5]$/', $raw)) {
                    $errors[] = $t['dm_err_intensite'];
                } else {
                    $intensite = (int) $raw;
                }
                break;

            case 'medicament':                                           // R7
                $fin = trim((string) ($post['date_fin'] ?? ''));
                if ($fin !== '') {
                    if (self::parseDate($fin) === null || ($date !== '' && $fin < $date)) {
                        $errors[] = $t['dm_err_date_fin'];
                    } else {
                        $dateFin = $fin;
                    }
                }
                break;
        }

        $notes = trim((string) ($post['notes'] ?? ''));
        if (mb_strlen($notes) > 1000) {
            $errors[] = $t['dm_err_text_long'];
        }

        // R8 : pas de doublon
        if (empty($errors) && $this->duplicateExists($dossierId, $type, $titre, $date, $exceptId)) {
            $errors[] = $t['dm_err_duplicate'];
        }

        return [$errors, [
            'type'        => $type,
            'titre'       => $titre,
            'date_entree' => $date,
            'valeur'      => $valeur === null ? null : round($valeur, 2),
            'unite'       => $unite,
            'ref_min'     => $refMin,
            'ref_max'     => $refMax,
            'intensite'   => $intensite,
            'date_fin'    => $dateFin,
            'notes'       => $notes === '' ? null : $notes,
        ]];
    }

    private function duplicateExists(int $dossierId, string $type, string $titre, string $date, int $exceptId): bool
    {
        if (in_array($type, ['symptome', 'alimentation', 'note'], true)) {
            return false;
        }
        $stmt = $this->db->prepare(
            'SELECT COUNT(*) FROM entree_medicale
             WHERE dossier_id = :dossier AND type = :type AND titre = :titre AND date_entree = :date AND id <> :except'
        );
        $stmt->execute(['dossier' => $dossierId, 'type' => $type, 'titre' => $titre, 'date' => $date, 'except' => $exceptId]);
        return (int) $stmt->fetchColumn() > 0;
    }

    // ==============================================================
    // ACCÈS AUX DONNÉES : DOSSIER (requêtes préparées PDO)
    // ==============================================================
    public function findDossierByUser(int $userId): ?DossierModel
    {
        $stmt = $this->db->prepare('SELECT * FROM dossier_medical WHERE user_id = :uid LIMIT 1');
        $stmt->execute(['uid' => $userId]);
        $row = $stmt->fetch();
        return $row ? DossierModel::fromArray($row) : null;
    }

    public function findDossierById(int $id): ?DossierModel
    {
        $stmt = $this->db->prepare('SELECT * FROM dossier_medical WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? DossierModel::fromArray($row) : null;
    }

    public function createDossier(int $userId, array $c): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO dossier_medical (user_id, groupe_sanguin, date_naissance, allergies, maladies_chroniques, contact_urgence_nom, contact_urgence_tel)
             VALUES (:user_id, :groupe, :naissance, :allergies, :chroniques, :cnom, :ctel)'
        );
        $stmt->execute(['user_id' => $userId] + $this->dossierParams($c));
        return (int) $this->db->lastInsertId();
    }

    public function updateDossier(int $id, array $c): void
    {
        $stmt = $this->db->prepare(
            'UPDATE dossier_medical SET groupe_sanguin = :groupe, date_naissance = :naissance, allergies = :allergies,
                    maladies_chroniques = :chroniques, contact_urgence_nom = :cnom, contact_urgence_tel = :ctel
             WHERE id = :id'
        );
        $stmt->execute(['id' => $id] + $this->dossierParams($c));
    }

    private function dossierParams(array $c): array
    {
        $nn = fn($v) => ($v === '' || $v === null) ? null : $v;   // chaîne vide -> NULL
        return [
            'groupe'     => $nn($c['groupe_sanguin']),
            'naissance'  => $nn($c['date_naissance']),
            'allergies'  => $nn($c['allergies']),
            'chroniques' => $nn($c['maladies_chroniques']),
            'cnom'       => $nn($c['contact_urgence_nom']),
            'ctel'       => $nn($c['contact_urgence_tel']),
        ];
    }

    /** Supprime le dossier ; ses entrées partent avec lui (ON DELETE CASCADE) */
    public function deleteDossierById(int $id): void
    {
        $stmt = $this->db->prepare('DELETE FROM dossier_medical WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    // ==============================================================
    // ACCÈS AUX DONNÉES : ENTRÉES
    // ==============================================================
    public function findEntryById(int $id): ?EntreeModel
    {
        $stmt = $this->db->prepare('SELECT * FROM entree_medicale WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? EntreeModel::fromArray($row) : null;
    }

    /** R10 - JOINTURE : l'entrée n'est renvoyée que si son dossier appartient à ce patient */
    private function findOwnEntry(int $id, array $owner): ?EntreeModel
    {
        [$col, $val] = self::ownerCol($owner);
        $stmt = $this->db->prepare(
            "SELECT e.* FROM entree_medicale e
             JOIN dossier_medical d ON d.id = e.dossier_id
             WHERE e.id = :id AND d.$col = :uid LIMIT 1"
        );
        $stmt->execute(['id' => $id, 'uid' => $val]);
        $row = $stmt->fetch();
        return $row ? EntreeModel::fromArray($row) : null;
    }

    public function insertEntry(int $dossierId, array $c): int
    {
        $stmt = $this->db->prepare(
            'INSERT INTO entree_medicale (dossier_id, type, titre, date_entree, valeur, unite, ref_min, ref_max, intensite, date_fin, notes)
             VALUES (:dossier_id, :type, :titre, :date_entree, :valeur, :unite, :ref_min, :ref_max, :intensite, :date_fin, :notes)'
        );
        $stmt->execute(['dossier_id' => $dossierId] + $this->entryParams($c));
        return (int) $this->db->lastInsertId();
    }

    public function updateEntry(int $id, array $c): void
    {
        $stmt = $this->db->prepare(
            'UPDATE entree_medicale SET type = :type, titre = :titre, date_entree = :date_entree, valeur = :valeur,
                    unite = :unite, ref_min = :ref_min, ref_max = :ref_max, intensite = :intensite,
                    date_fin = :date_fin, notes = :notes
             WHERE id = :id'
        );
        $stmt->execute(['id' => $id] + $this->entryParams($c));
    }

    public function deleteEntryRow(int $id): void
    {
        $stmt = $this->db->prepare('DELETE FROM entree_medicale WHERE id = :id');
        $stmt->execute(['id' => $id]);
    }

    private function entryParams(array $c): array
    {
        return [
            'type'        => $c['type'],
            'titre'       => $c['titre'],
            'date_entree' => $c['date_entree'],
            'valeur'      => $c['valeur'],
            'unite'       => $c['unite'],
            'ref_min'     => $c['ref_min'],
            'ref_max'     => $c['ref_max'],
            'intensite'   => $c['intensite'],
            'date_fin'    => $c['date_fin'],
            'notes'       => $c['notes'],
        ];
    }

    /**
     * Entrées d'un dossier pour le backoffice (filtre facultatif par type).
     * @return EntreeModel[]
     */
    public function entriesOf(int $dossierId, string $type = ''): array
    {
        $sql = 'SELECT * FROM entree_medicale WHERE dossier_id = :d';
        $params = ['d' => $dossierId];
        if (in_array($type, self::TYPES, true)) {
            $sql .= ' AND type = :t';
            $params['t'] = $type;
        }
        $stmt = $this->db->prepare($sql . ' ORDER BY date_entree DESC, id DESC LIMIT 1000');
        $stmt->execute($params);
        return array_map([EntreeModel::class, 'fromArray'], $stmt->fetchAll());
    }

    // ==============================================================
    // CALCULS POUR LES PAGES (jointures, regroupements, statistiques)
    // ==============================================================

    /** Nombre d'entrées par type : ['analyse' => 12, ...] */
    public function countByType(int $dossierId): array
    {
        $stmt = $this->db->prepare('SELECT type, COUNT(*) AS n FROM entree_medicale WHERE dossier_id = :d GROUP BY type');
        $stmt->execute(['d' => $dossierId]);
        $counts = array_fill_keys(self::TYPES, 0);
        foreach ($stmt->fetchAll() as $row) {
            $counts[$row['type']] = (int) $row['n'];
        }
        return $counts;
    }

    /**
     * A1 + A2 + A3 : les analyses REGROUPÉES par nom (Glycémie, Cholestérol...) avec leur
     * dernier résultat, son statut et la tendance. Les résultats hors plage passent en premier.
     */
    public function analysesGroupes(int $dossierId, string $q = ''): array
    {
        $sql = "SELECT * FROM entree_medicale WHERE dossier_id = :d AND type = 'analyse'";
        $params = ['d' => $dossierId];
        if ($q !== '') {
            $sql .= ' AND titre LIKE :q';
            $params['q'] = '%' . addcslashes($q, '%_\\') . '%';
        }
        $stmt = $this->db->prepare($sql . ' ORDER BY date_entree ASC, id ASC LIMIT 5000');
        $stmt->execute($params);

        $groups = [];
        foreach ($stmt->fetchAll() as $row) {
            $en = EntreeModel::fromArray($row);
            $groups[mb_strtolower($en->getTitre())][] = $en;
        }

        $result = [];
        foreach ($groups as $items) {
            $n = count($items);
            $dernier = $items[$n - 1];
            $precedent = $n > 1 ? $items[$n - 2] : null;
            $result[] = [
                'titre'      => $dernier->getTitre(),
                'items'      => $items,
                'nb'         => $n,
                'dernier'    => $dernier,
                'statut'     => self::statut($dernier->getValeur(), $dernier->getRefMin(), $dernier->getRefMax()),
                'tendance'   => ($precedent && $dernier->getValeur() !== null && $precedent->getValeur() !== null)
                    ? self::tendance($dernier->getValeur(), $precedent->getValeur()) : null,
                'valeurs'    => array_map(fn(EntreeModel $x) => (float) $x->getValeur(), $items),
            ];
        }
        // Hors plage d'abord, puis ordre alphabétique
        usort($result, function (array $a, array $b): int {
            $wa = in_array($a['statut'], ['bas', 'eleve'], true) ? 0 : 1;
            $wb = in_array($b['statut'], ['bas', 'eleve'], true) ? 0 : 1;
            return $wa <=> $wb ?: strcasecmp($a['titre'], $b['titre']);
        });
        return $result;
    }

    /** Tous les résultats d'UNE analyse (par son nom), du plus ancien au plus récent */
    private function analysesByTitre(int $dossierId, string $titre): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM entree_medicale WHERE dossier_id = :d AND type = 'analyse' AND titre = :t
             ORDER BY date_entree ASC, id ASC"
        );
        $stmt->execute(['d' => $dossierId, 't' => $titre]);
        return array_map([EntreeModel::class, 'fromArray'], $stmt->fetchAll());
    }

    /** A3 - Dernier résultat hors plage de chaque analyse */
    public function alertes(array $groupes): array
    {
        return array_values(array_filter($groupes, fn(array $g) => in_array($g['statut'], ['bas', 'eleve'], true)));
    }

    /** A4 - Traitements EN COURS : commencés, et sans date de fin ou date de fin pas encore passée */
    public function medicamentsEnCours(int $dossierId): array
    {
        $stmt = $this->db->prepare(
            "SELECT * FROM entree_medicale
             WHERE dossier_id = :d AND type = 'medicament' AND date_entree <= :today1
               AND (date_fin IS NULL OR date_fin >= :today2)
             ORDER BY titre ASC"
        );
        $stmt->execute(['d' => $dossierId, 'today1' => date('Y-m-d'), 'today2' => date('Y-m-d')]);
        return array_map([EntreeModel::class, 'fromArray'], $stmt->fetchAll());
    }

    /** Entrées récentes d'un type (ex : symptômes des 90 derniers jours) */
    private function recent(int $dossierId, string $type, int $days, int $limit): array
    {
        $stmt = $this->db->prepare(
            'SELECT * FROM entree_medicale WHERE dossier_id = :d AND type = :t AND date_entree >= :since
             ORDER BY date_entree DESC, id DESC LIMIT ' . (int) $limit
        );
        $stmt->execute(['d' => $dossierId, 't' => $type, 'since' => date('Y-m-d', strtotime('-' . $days . ' days'))]);
        return array_map([EntreeModel::class, 'fromArray'], $stmt->fetchAll());
    }

    /**
     * Chronologie filtrée et paginée.
     * @return array{rows: EntreeModel[], total: int, pages: int, page: int}
     */
    public function timeline(int $dossierId, string $type, string $period, string $q, int $page, int $perPage = self::PER_PAGE): array
    {
        $where = ['dossier_id = :d'];
        $params = ['d' => $dossierId];
        if ($type === 'lifestyle') {
            $where[] = "type IN ('sommeil','alimentation','sport')";
        } elseif (in_array($type, self::TYPES, true)) {
            $where[] = 'type = :ty';
            $params['ty'] = $type;
        }
        $since = self::periodStart($period);
        if ($since !== null) {
            $where[] = 'date_entree >= :since';
            $params['since'] = $since;
        }
        if ($q !== '') {
            $where[] = 'titre LIKE :q';
            $params['q'] = '%' . addcslashes($q, '%_\\') . '%';
        }
        $sqlWhere = implode(' AND ', $where);

        $stmt = $this->db->prepare('SELECT COUNT(*) FROM entree_medicale WHERE ' . $sqlWhere);
        $stmt->execute($params);
        $total = (int) $stmt->fetchColumn();

        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $stmt = $this->db->prepare(
            'SELECT * FROM entree_medicale WHERE ' . $sqlWhere
            . ' ORDER BY date_entree DESC, id DESC LIMIT ' . (int) $perPage . ' OFFSET ' . (int) (($page - 1) * $perPage)
        );
        $stmt->execute($params);

        return [
            'rows'  => array_map([EntreeModel::class, 'fromArray'], $stmt->fetchAll()),
            'total' => $total,
            'pages' => $pages,
            'page'  => $page,
        ];
    }

    /** Sommeil moyen (30 jours) et minutes de sport (7 jours) */
    public function lifestyleStats(int $dossierId): array
    {
        $stmt = $this->db->prepare("SELECT AVG(valeur) FROM entree_medicale WHERE dossier_id = :d AND type = 'sommeil' AND date_entree >= :since");
        $stmt->execute(['d' => $dossierId, 'since' => date('Y-m-d', strtotime('-30 days'))]);
        $sleep = $stmt->fetchColumn();

        $stmt = $this->db->prepare("SELECT COALESCE(SUM(valeur), 0) FROM entree_medicale WHERE dossier_id = :d AND type = 'sport' AND date_entree >= :since");
        $stmt->execute(['d' => $dossierId, 'since' => date('Y-m-d', strtotime('-7 days'))]);
        $sport = $stmt->fetchColumn();

        return [
            'sleep_avg'  => ($sleep === null || $sleep === false) ? null : round((float) $sleep, 1),
            'sport_week' => (int) $sport,
        ];
    }

    /** A5 - Score de complétude du dossier (6 éléments) */
    public function completude(DossierModel $d, int $nbEntrees): array
    {
        $checks = [
            'groupe_sanguin'      => $d->getGroupeSanguin() !== null,
            'date_naissance'      => $d->getDateNaissance() !== null,
            'allergies'           => $d->getAllergies() !== null,
            'maladies_chroniques' => $d->getMaladiesChroniques() !== null,
            'contact'             => $d->getContactNom() !== null && $d->getContactTel() !== null,
            'entrees'             => $nbEntrees > 0,
        ];
        $done = count(array_filter($checks));
        return [
            'pct'     => (int) round($done * 100 / count($checks)),
            'missing' => array_keys(array_filter($checks, fn(bool $ok) => !$ok)),
        ];
    }

    // ==============================================================
    // DONNÉES DU BACKOFFICE
    // ==============================================================

    /**
     * Liste des dossiers (JOINTURE dossier_medical + utilisateur + entree_medicale),
     * avec recherche par nom / email, filtre par groupe sanguin et par résultats hors plage.
     * @return array[] lignes (tableaux) : le dossier, le patient, et des totaux calculés
     */
    public function searchDossiers(string $q = '', string $groupe = '', bool $onlyAbnormal = false): array
    {
        $sql = 'SELECT d.id, d.user_id, d.membre_id, d.groupe_sanguin, d.date_naissance, d.updated_at,
                       COALESCE(u.nom, m.nom) AS patient_nom, u.email AS patient_email, u.avatar AS patient_avatar,
                       COUNT(e.id) AS nb_entrees,
                       MAX(e.date_entree) AS derniere_entree,
                       SUM(CASE WHEN ' . self::SQL_HORS_NORMES . ' THEN 1 ELSE 0 END) AS nb_hors_normes
                FROM dossier_medical d
                LEFT JOIN utilisateur u ON u.id = d.user_id
                LEFT JOIN famille_membre m ON m.id = d.membre_id
                LEFT JOIN entree_medicale e ON e.dossier_id = d.id';
        $where = [];
        $params = [];
        if ($q !== '') {
            $where[] = '(u.nom LIKE :q1 OR u.email LIKE :q2 OR m.nom LIKE :q3)';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $params['q1'] = $like;
            $params['q2'] = $like;
            $params['q3'] = $like;
        }
        if (in_array($groupe, self::GROUPES, true)) {
            $where[] = 'd.groupe_sanguin = :g';
            $params['g'] = $groupe;
        }
        if ($where) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' GROUP BY d.id';
        if ($onlyAbnormal) {
            $sql .= ' HAVING nb_hors_normes > 0';
        }
        $sql .= ' ORDER BY d.updated_at DESC';

        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function countDossiers(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM dossier_medical')->fetchColumn();
    }

    public function countEntries(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM entree_medicale')->fetchColumn();
    }

    /** Nombre de résultats d'analyse hors de leur plage normale */
    public function countOutOfRange(): int
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM entree_medicale e WHERE ' . self::SQL_HORS_NORMES)->fetchColumn();
    }

    /** Patients qui n'ont pas encore de dossier : [id => 'Nom (email)'] */
    public function patientsWithoutDossier(): array
    {
        $stmt = $this->db->query(
            "SELECT u.id, u.nom, u.email FROM utilisateur u
             LEFT JOIN dossier_medical d ON d.user_id = u.id
             WHERE d.id IS NULL AND u.role = 'patient' ORDER BY u.nom"
        );
        $list = [];
        foreach ($stmt->fetchAll() as $row) {
            $list[(int) $row['id']] = $row['nom'] . ' (' . $row['email'] . ')';
        }
        return $list;
    }

    // ==============================================================
    // OUTILS INTERNES
    // ==============================================================

    /** Le patient connecté (sinon redirection vers la connexion) */
    private function currentUser(): UserModel
    {
        AuthController::requireAuth();
        $auth = new AuthController();
        $user = $auth->findById((int) $_SESSION['user_id']);
        if (!$user) {
            $auth->logoutAction();
        }
        return $user;
    }

    // ----- Valeurs des formulaires -----
    private static function dossierToForm(DossierModel $d): array
    {
        return [
            'groupe_sanguin'      => (string) $d->getGroupeSanguin(),
            'date_naissance'      => (string) $d->getDateNaissance(),
            'allergies'           => (string) $d->getAllergies(),
            'maladies_chroniques' => (string) $d->getMaladiesChroniques(),
            'contact_urgence_nom' => (string) $d->getContactNom(),
            'contact_urgence_tel' => (string) $d->getContactTel(),
        ];
    }

    public static function postToDossierForm(array $post): array
    {
        $out = [];
        foreach (['groupe_sanguin', 'date_naissance', 'allergies', 'maladies_chroniques', 'contact_urgence_nom', 'contact_urgence_tel'] as $k) {
            $out[$k] = trim((string) ($post[$k] ?? ''));
        }
        return $out;
    }

    public static function entryToForm(EntreeModel $e): array
    {
        return [
            'type'        => $e->getType(),
            'titre'       => $e->getTitre(),
            'date_entree' => $e->getDateEntree(),
            'valeur'      => self::fmt($e->getValeur()),
            'unite'       => (string) $e->getUnite(),
            'ref_min'     => self::fmt($e->getRefMin()),
            'ref_max'     => self::fmt($e->getRefMax()),
            'intensite'   => $e->getIntensite() === null ? '' : (string) $e->getIntensite(),
            'date_fin'    => (string) $e->getDateFin(),
            'notes'       => (string) $e->getNotes(),
        ];
    }

    public static function postToEntryForm(array $post): array
    {
        $out = [];
        foreach (['type', 'titre', 'date_entree', 'unite', 'ref_min', 'ref_max', 'intensite', 'date_fin', 'notes'] as $k) {
            $out[$k] = trim((string) ($post[$k] ?? ''));
        }
        $out['valeur'] = self::valueField($post, $out['type']);
        return $out;
    }

    /**
     * Le formulaire a un champ "valeur" par type (valeur_analyse, valeur_sommeil, valeur_sport) :
     * on lit celui du type choisi, même si le JavaScript est désactivé.
     */
    private static function valueField(array $post, string $type): string
    {
        return trim((string) ($post['valeur_' . $type] ?? ($post['valeur'] ?? '')));
    }

    public static function emptyEntryForm(string $type): array
    {
        $form = self::postToEntryForm([]);
        $form['type'] = $type;
        $form['date_entree'] = date('Y-m-d');
        return $form;
    }
}
