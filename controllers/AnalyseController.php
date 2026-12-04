<?php
/**
 * controllers/AnalyseController.php
 * Module "Analyses sanguines" de LabTrack (Ismail) : bilans de sang expliqués simplement.
 *
 * Deux entités liées (jointure) :
 *   bilan_sanguin (1)  ----<  bilan_resultat (N)
 *
 * Parcours du patient :
 *   1. "Lire un bilan" (route scan_bilan) : il colle le texte du compte rendu du laboratoire ;
 *      BilanParser retrouve les analyses, valeurs, unités et plages normales.
 *   2. Il vérifie / corrige le tableau, ajoute la photo ou le PDF du bilan s'il veut, enregistre.
 *   3. Page du bilan : chaque résultat avec sa jauge, une explication simple (ce que c'est,
 *      ce que veut dire trop haut / trop bas), et la liste des questions à poser au médecin.
 *   4. Comparaison de deux bilans : flèches, pourcentage, "se rapproche de la normale" ou non.
 *
 * Règles métiers SIMPLES (vérifiées côté serveur, doublées en JavaScript) :
 *   R1  titre (2 à 150 caractères) et date obligatoires ; date jamais dans le futur
 *   R2  au moins 1 résultat, au plus 40 ; chaque résultat : nom, valeur numérique, unité
 *   R3  plage normale : bornes facultatives, mais min < max quand les deux sont données
 *   R4  la même analyse n'apparaît qu'une fois dans un bilan
 *   R5  fichier joint facultatif : PDF, JPEG, PNG ou WebP de 5 Mo au plus (type vérifié dans le fichier)
 *   R6  un patient ne voit et ne modifie que SES bilans et ceux des profils à charge qu'il gère
 *
 * Règles métiers AVANCÉES :
 *   A1  lecture automatique du compte rendu (BilanParser)
 *   A2  statut de chaque résultat (bas / normal / élevé) et "hors norme" du bilan (lu par l'Espace famille)
 *   A3  explications simples et questions au médecin selon les résultats anormaux
 *   A4  comparaison de deux bilans : évolution et rapprochement de la zone normale
 *   A5  chaque résultat est aussi écrit dans le Dossier médical (Fatma) : graphique d'évolution,
 *       tendance, mode consultation (accord dans docs/family_modules_contract.sql)
 *   A6  bilans des profils à charge de l'Espace famille (même règle que les Rappels et le Dossier)
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/BilanModel.php';
require_once __DIR__ . '/../models/ResultatModel.php';
require_once __DIR__ . '/BilanParser.php';
require_once __DIR__ . '/AiAssistant.php';
require_once __DIR__ . '/../views/analyses_helpers.php';

class AnalyseController extends Controller
{
    public const MAX_RESULTS   = 40;
    public const PER_PAGE      = 10;
    public const FILE_MAX_BYTES = 5 * 1024 * 1024;
    public const FILE_TYPES    = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    /** Marque des lignes écrites dans le Dossier médical : "[Bilan #12]" en tête des notes */
    public const DOSSIER_MARK  = '[Bilan #';
    /** Appels à l'assistant IA par compte et par jour (le coût est payé par le propriétaire de la clé) */
    public const AI_DAILY_LIMIT = 20;
    /** Une image envoyée à l'IA est réduite à ce côté maximum (lisible, et moins coûteuse) */
    public const AI_IMAGE_MAX_SIDE = 2000;

    protected string $page = 'analyses';
    protected string $title = 'LabTrack';

    private PDO $db;
    private array $t;
    private static ?array $catalog = null;

    public function __construct()
    {
        $this->db = Database::getConnexion();
        $this->t = AuthController::loadTranslations();
        // Les profils à charge viennent de l'Espace famille : ses tables doivent exister
        if (empty($_SESSION['family_tables_v1']) && class_exists('FamilyController')) {
            new FamilyController();
        }
        $this->ensureTables();
        $this->ensureAiTables();
    }

    /** L'assistant IA (désactivé sans clé : voir config/ai.example.php) */
    private ?AiAssistant $ai = null;

    private function ai(): AiAssistant
    {
        return $this->ai ??= new AiAssistant();
    }

    /**
     * Tables de l'assistant IA : ses réponses (gardées avec le bilan, pour ne pas payer deux fois la
     * même explication) et le journal des appels (limite quotidienne, chiffres du backoffice).
     */
    private function ensureAiTables(): void
    {
        if (!empty($_SESSION['analyses_ai_tables_v1'])) {
            return;
        }
        $this->db->exec("CREATE TABLE IF NOT EXISTS bilan_ia (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    bilan_id   INT NOT NULL,
    user_id    INT NULL,
    langue     CHAR(2) NOT NULL,
    question   VARCHAR(300) NULL DEFAULT NULL,
    reponse    TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ia_bilan (bilan_id, created_at),
    CONSTRAINT fk_ia_bilan FOREIGN KEY (bilan_id) REFERENCES bilan_sanguin(id) ON DELETE CASCADE,
    CONSTRAINT fk_ia_user FOREIGN KEY (user_id) REFERENCES utilisateur(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $this->db->exec("CREATE TABLE IF NOT EXISTS ia_appel (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    user_id    INT NULL,
    type       ENUM('lecture','explication','question') NOT NULL,
    reussi     TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_appel_user (user_id, created_at),
    CONSTRAINT fk_appel_user FOREIGN KEY (user_id) REFERENCES utilisateur(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $_SESSION['analyses_ai_tables_v1'] = true;
    }

    /** Appels IA du compte connecté aujourd'hui (réussis ou non : chaque appel compte dans la limite du jour et le quota gratuit) */
    private function aiCallsToday(): int
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM ia_appel WHERE user_id = :u AND created_at >= CURDATE()');
        $stmt->execute(['u' => (int) $_SESSION['user_id']]);
        return (int) $stmt->fetchColumn();
    }

    private function logAiCall(string $type, bool $ok): void
    {
        $this->db->prepare('INSERT INTO ia_appel (user_id, type, reussi) VALUES (:u, :t, :r)')
            ->execute(['u' => (int) $_SESSION['user_id'], 't' => $type, 'r' => (int) $ok]);
    }

    /** Réponses de l'IA pour un bilan, des plus récentes aux plus anciennes */
    private function aiNotes(int $bilanId): array
    {
        $stmt = $this->db->prepare('SELECT langue, question, reponse, created_at FROM bilan_ia WHERE bilan_id = :b ORDER BY created_at DESC, id DESC');
        $stmt->execute(['b' => $bilanId]);
        return $stmt->fetchAll();
    }

    /**
     * Fichier à envoyer à l'IA : un PDF tel quel ; une image redessinée en JPEG, réduite à
     * AI_IMAGE_MAX_SIDE (métadonnées comme la position GPS effacées au passage).
     * [octets, type] ou null.
     */
    private static function aiPayload(string $tmp, string $mime): ?array
    {
        if ($mime === 'application/pdf' || !function_exists('imagecreatefromstring')) {
            return [(string) file_get_contents($tmp), $mime];
        }
        $img = @imagecreatefromstring((string) file_get_contents($tmp));
        if ($img === false) {
            return null;
        }
        [$w, $h] = [imagesx($img), imagesy($img)];
        $scale = min(1, self::AI_IMAGE_MAX_SIDE / max($w, $h));
        if ($scale < 1) {
            $img = imagescale($img, (int) round($w * $scale), (int) round($h * $scale)) ?: $img;
        }
        $flat = imagecreatetruecolor(imagesx($img), imagesy($img));
        imagefill($flat, 0, 0, imagecolorallocate($flat, 255, 255, 255)); // fond blanc sous la transparence
        imagecopy($flat, $img, 0, 0, 0, 0, imagesx($img), imagesy($img));
        ob_start();
        imagejpeg($flat, null, 85);
        return [(string) ob_get_clean(), 'image/jpeg'];
    }

    public static function catalog(): array
    {
        return self::$catalog ??= require __DIR__ . '/../config/analytes.php';
    }

    /**
     * Tables du module, créées au premier usage (une fois par session). Une base qui a déjà
     * la version courte de bilan_sanguin (docs/family_modules_contract.sql) reçoit les colonnes en plus.
     */
    private function ensureTables(): void
    {
        if (!empty($_SESSION['analyses_tables_v1'])) {
            return;
        }
        $this->db->exec("CREATE TABLE IF NOT EXISTS bilan_sanguin (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    user_id     INT NULL,
    membre_id   INT NULL,
    titre       VARCHAR(150) NOT NULL,
    date_bilan  DATE NOT NULL,
    hors_norme  TINYINT(1) NOT NULL DEFAULT 0,
    laboratoire VARCHAR(120) NULL DEFAULT NULL,
    notes       VARCHAR(1000) NULL DEFAULT NULL,
    fichier     VARCHAR(64) NULL DEFAULT NULL,
    created_by  INT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_bilan_owner (user_id, membre_id, date_bilan),
    CONSTRAINT fk_bilan_user FOREIGN KEY (user_id) REFERENCES utilisateur(id) ON DELETE CASCADE,
    CONSTRAINT fk_bilan_membre FOREIGN KEY (membre_id) REFERENCES famille_membre(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $have = $this->db->query("SELECT column_name FROM information_schema.columns
            WHERE table_schema = DATABASE() AND table_name = 'bilan_sanguin'")->fetchAll(PDO::FETCH_COLUMN);
        $have = array_map('strtolower', $have);
        $add = [
            'laboratoire' => 'ADD COLUMN laboratoire VARCHAR(120) NULL DEFAULT NULL',
            'notes'       => 'ADD COLUMN notes VARCHAR(1000) NULL DEFAULT NULL',
            'fichier'     => 'ADD COLUMN fichier VARCHAR(64) NULL DEFAULT NULL',
            'created_by'  => 'ADD COLUMN created_by INT NULL',
            'created_at'  => 'ADD COLUMN created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP',
        ];
        $missing = array_diff_key($add, array_flip($have));
        if ($missing) {
            $this->db->exec('ALTER TABLE bilan_sanguin ' . implode(', ', $missing));
        }
        $this->db->exec("CREATE TABLE IF NOT EXISTS bilan_resultat (
    id        INT AUTO_INCREMENT PRIMARY KEY,
    bilan_id  INT NOT NULL,
    code      VARCHAR(30) NULL DEFAULT NULL,
    nom       VARCHAR(120) NOT NULL,
    valeur    DECIMAL(12,3) NOT NULL,
    unite     VARCHAR(20) NOT NULL,
    ref_min   DECIMAL(12,3) NULL DEFAULT NULL,
    ref_max   DECIMAL(12,3) NULL DEFAULT NULL,
    KEY idx_resultat_code (code),
    CONSTRAINT fk_resultat_bilan FOREIGN KEY (bilan_id) REFERENCES bilan_sanguin(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $_SESSION['analyses_tables_v1'] = true;
    }

    // ==============================================================
    // TITULAIRE DES BILANS : moi, ou un profil à charge que je gère
    // ==============================================================

    /** Moi + les profils à charge des familles où je suis gestionnaire ou aidant. Clé "u<id>" / "m<id>". */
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
     * Titulaire affiché : ?owner= (vérifié) le change et il est gardé en session ; sinon celui
     * ouvert dans le Dossier médical ; sinon moi. Les vues reçoivent owners, ownerKey, patientName.
     */
    private function currentOwner(): array
    {
        $owners = $this->ownersFor((int) $_SESSION['user_id']);
        $key = (string) ($_GET['owner'] ?? '');
        if ($key !== '' && isset($owners[$key])) {
            $_SESSION['analyses_owner'] = $key;
        }
        $current = (string) ($_SESSION['analyses_owner'] ?? $_SESSION['dossier_owner'] ?? '');
        if (!isset($owners[$current])) {
            $current = 'u' . (int) $_SESSION['user_id'];
        }
        self::share(['owners' => $owners, 'ownerKey' => $current, 'patientName' => $owners[$current]['label']]);
        return $owners[$current];
    }

    /** [colonne, valeur] du titulaire (colonne prise dans une liste fixe) */
    private static function ownerCol(array $owner): array
    {
        return $owner['membre_id'] !== null ? ['membre_id', (int) $owner['membre_id']] : ['user_id', (int) $owner['user_id']];
    }

    /** Un bilan, seulement s'il appartient à une personne que je gère (R6) */
    private function findOwnBilan(int $id): ?BilanModel
    {
        $b = $this->findBilan($id);
        if ($b === null) {
            return null;
        }
        $owners = $this->ownersFor((int) $_SESSION['user_id']);
        return isset($owners[$b->getOwnerKey()]) ? $b : null;
    }

    // ==============================================================
    // RÈGLES MÉTIERS PURES (sans base de données)
    // ==============================================================

    /** Nom affiché d'une analyse : traduit pour le catalogue, sinon le nom enregistré */
    public static function displayName(ResultatModel $r, array $t): string
    {
        $code = $r->getCode();
        return $code !== null && isset($t['an_' . $code . '_name']) ? $t['an_' . $code . '_name'] : $r->getNom();
    }

    /** Texte simple pour un résultat : ce que c'est + ce que veut dire sa position */
    public static function explanation(ResultatModel $r, array $t): array
    {
        $code = $r->getCode();
        if ($code === null || !isset($t['an_' . $code . '_what'])) {
            return ['what' => $t['an_unknown_what'] ?? '', 'meaning' => '', 'question' => ''];
        }
        $statut = $r->getStatut();
        $meaning = ['bas' => $t['an_' . $code . '_low'] ?? '', 'eleve' => $t['an_' . $code . '_high'] ?? '',
                    'normal' => $t['an_normal_meaning'] ?? '', 'inconnu' => $t['an_no_range'] ?? ''][$statut];
        $question = in_array($statut, ['bas', 'eleve'], true) ? (string) ($t['an_' . $code . '_question'] ?? '') : '';
        return ['what' => $t['an_' . $code . '_what'], 'meaning' => $meaning, 'question' => $question];
    }

    /**
     * Évolution d'une analyse entre deux bilans : variation en %, sens, et "mieux" / "moins bien"
     * selon que la valeur se rapproche ou s'éloigne de la zone normale.
     */
    public static function evolution(ResultatModel $old, ResultatModel $new): array
    {
        $a = $old->getValeur();
        $b = $new->getValeur();
        $pct = $a != 0.0 ? ($b - $a) / abs($a) * 100 : null;
        $dir = abs($b - $a) < 1e-9 ? 'same' : ($b > $a ? 'up' : 'down');
        $dist = function (ResultatModel $r): ?float {
            $min = $r->getRefMin();
            $max = $r->getRefMax();
            if ($min === null && $max === null) {
                return null;
            }
            $v = $r->getValeur();
            if ($min !== null && $v < $min) {
                return $min - $v;
            }
            if ($max !== null && $v > $max) {
                return $v - $max;
            }
            return 0.0;
        };
        $d1 = $dist($old);
        $d2 = $dist($new);
        $verdict = 'neutral';
        if ($d1 !== null && $d2 !== null) {
            if ($d2 < $d1 - 1e-9) {
                $verdict = 'better';
            } elseif ($d2 > $d1 + 1e-9) {
                $verdict = 'worse';
            } elseif ($d2 == 0.0) {
                $verdict = 'stable';
            }
        }
        return ['pct' => $pct, 'dir' => $dir, 'verdict' => $verdict];
    }

    public static function csrfOk(?string $token): bool
    {
        return is_string($token) && $token !== '' && !empty($_SESSION['csrf_token'])
            && hash_equals($_SESSION['csrf_token'], $token);
    }

    /** "1,34" / "1.34" / "250 000" -> float ; null si ce n'est pas un nombre */
    public static function parseNumber(string $s): ?float
    {
        $s = str_replace([' ', "\u{00A0}", ','], ['', '', '.'], trim($s));
        return preg_match('/^\d{1,9}(\.\d{1,3})?$/', $s) ? (float) $s : null;
    }

    private static function parseDate(string $s): ?string
    {
        $d = DateTime::createFromFormat('!Y-m-d', $s);
        return $d && $d->format('Y-m-d') === $s ? $s : null;
    }

    /**
     * Validation d'un bilan envoyé par le formulaire de vérification (R1 à R4).
     * Renvoie [erreurs, champs propres, résultats propres].
     */
    public function validate(array $post): array
    {
        $t = $this->t;
        $errors = [];
        $titre = trim((string) ($post['titre'] ?? ''));
        $labo = trim((string) ($post['laboratoire'] ?? ''));
        $notes = trim((string) ($post['notes'] ?? ''));
        $date = self::parseDate((string) ($post['date_bilan'] ?? ''));

        if (mb_strlen($titre) < 2 || mb_strlen($titre) > 150) {
            $errors['titre'] = $t['an_err_titre'];
        }
        if ($date === null) {
            $errors['date_bilan'] = $t['an_err_date'];
        } elseif ($date > date('Y-m-d')) {
            $errors['date_bilan'] = $t['an_err_date_future'];
        } elseif ($date < '1950-01-01') {
            $errors['date_bilan'] = $t['an_err_date'];
        }
        if (mb_strlen($labo) > 120) {
            $errors['laboratoire'] = $t['an_err_labo'];
        }
        if (mb_strlen($notes) > 1000) {
            $errors['notes'] = $t['an_err_notes'];
        }

        $catalog = self::catalog();
        $rows = is_array($post['r'] ?? null) ? $post['r'] : [];
        $results = [];
        $rowErrors = [];
        $names = [];
        $i = 0;
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $nom = trim((string) ($row['nom'] ?? ''));
            $val = trim((string) ($row['valeur'] ?? ''));
            $unite = trim((string) ($row['unite'] ?? ''));
            $min = trim((string) ($row['ref_min'] ?? ''));
            $max = trim((string) ($row['ref_max'] ?? ''));
            $code = (string) ($row['code'] ?? '');
            if ($nom === '' && $val === '' && $unite === '' && $min === '' && $max === '') {
                continue; // ligne vide laissée dans le tableau
            }
            $code = isset($catalog[$code]) ? $code : null;
            if ($code !== null && $nom === '') {
                $nom = $catalog[$code]['label'];
            }
            $e = [];
            if ($nom === '' || mb_strlen($nom) > 120) {
                $e[] = $t['an_err_row_nom'];
            }
            $v = self::parseNumber($val);
            if ($v === null) {
                $e[] = $t['an_err_row_valeur'];
            }
            if ($unite === '' || mb_strlen($unite) > 20) {
                $e[] = $t['an_err_row_unite'];
            }
            $mn = $min === '' ? null : self::parseNumber($min);
            $mx = $max === '' ? null : self::parseNumber($max);
            if (($min !== '' && $mn === null) || ($max !== '' && $mx === null)) {
                $e[] = $t['an_err_row_ref'];
            } elseif ($mn !== null && $mx !== null && $mn >= $mx) {
                $e[] = $t['an_err_row_refpair'];
            }
            $key = $code ?? BilanParser::normalize($nom);
            if ($nom !== '' && isset($names[$key])) {
                $e[] = $t['an_err_row_double'];
            }
            $names[$key] = true;
            $i++;
            if ($e) {
                $rowErrors[$i] = implode(' ', $e);
            }
            $results[] = ['code' => $code, 'nom' => $nom, 'valeur' => $v ?? 0.0, 'unite' => $unite, 'ref_min' => $mn, 'ref_max' => $mx,
                          'raw' => ['valeur' => $val, 'ref_min' => $min, 'ref_max' => $max]];
        }
        if (count($results) === 0) {
            $errors['rows'] = $t['an_err_no_result'];
        } elseif (count($results) > self::MAX_RESULTS) {
            $errors['rows'] = sprintf($t['an_err_too_many'], self::MAX_RESULTS);
        }
        if ($rowErrors) {
            $errors['row'] = $rowErrors;
        }
        return [$errors, ['titre' => $titre, 'date_bilan' => (string) ($post['date_bilan'] ?? ''), 'laboratoire' => $labo, 'notes' => $notes], $results];
    }

    /** Fichier joint (R5) : [erreur ou null, ['tmp', 'mime'] ou null s'il n'y a pas de fichier] */
    private function checkUpload(?array $file): array
    {
        if (!is_array($file) || !isset($file['error']) || is_array($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return [null, null];
        }
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE
            || ($file['error'] === UPLOAD_ERR_OK && ($file['size'] <= 0 || $file['size'] > self::FILE_MAX_BYTES))) {
            return [$this->t['an_err_file_size'], null];
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            return [$this->t['an_err_file'], null];
        }
        // Le vrai type, lu dans les octets du fichier (jamais l'extension ni ce que dit le navigateur)
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!isset(self::FILE_TYPES[$mime])) {
            return [$this->t['an_err_file_type'], null];
        }
        if ($mime === 'application/pdf') {
            $head = (string) file_get_contents($file['tmp_name'], false, null, 0, 5);
            if ($head !== '%PDF-') {
                return [$this->t['an_err_file_type'], null];
            }
        } else {
            $info = @getimagesize($file['tmp_name']);
            if ($info === false || $info['mime'] !== $mime || $info[0] < 1 || $info[1] < 1 || $info[0] > 8000 || $info[1] > 8000) {
                return [$this->t['an_err_file_type'], null];
            }
        }
        return [null, ['tmp' => $file['tmp_name'], 'mime' => $mime]];
    }

    /** Enregistre le fichier sous un nom aléatoire dans storage/bilans (dossier fermé au web) */
    private function storeUpload(array $up): ?string
    {
        $dir = self::fileDir();
        if (!is_dir($dir) && !mkdir($dir, 0750, true)) {
            return null;
        }
        $name = bin2hex(random_bytes(16)) . '.' . self::FILE_TYPES[$up['mime']];
        $target = $dir . '/' . $name;
        $encoders = ['image/jpeg' => 'imagejpeg', 'image/png' => 'imagepng', 'image/webp' => 'imagewebp'];
        // Une image est redessinée (métadonnées et contenu caché effacés), comme la photo de profil
        if (isset($encoders[$up['mime']]) && function_exists('imagecreatefromstring') && function_exists($encoders[$up['mime']])) {
            $img = @imagecreatefromstring((string) file_get_contents($up['tmp']));
            if ($img === false) {
                return null;
            }
            $ok = $encoders[$up['mime']]($img, $target);
            imagedestroy($img);
            return $ok ? $name : null;
        }
        return move_uploaded_file($up['tmp'], $target) ? $name : null;
    }

    private static function fileDir(): string
    {
        return dirname(__DIR__) . '/storage/bilans';
    }

    private static function deleteFile(?string $name): void
    {
        if ($name !== null && preg_match('/^[a-f0-9]{32}\.(pdf|jpg|png|webp)$/', $name) && is_file(self::fileDir() . '/' . $name)) {
            unlink(self::fileDir() . '/' . $name);
        }
    }

    // ==============================================================
    // PAGES DU FRONTOFFICE (appelées par le routeur)
    // ==============================================================

    /** Page principale : les bilans de la personne choisie, ses dernières valeurs, comparaison */
    public function index(): void
    {
        $this->requireUser();
        $owner = $this->currentOwner();
        $onlyAbnormal = ($_GET['f'] ?? '') === 'abnormal';
        $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 60);
        $page = max(1, (int) ($_GET['p'] ?? 1));
        [$bilans, $total] = $this->bilansOf($owner, $q, $onlyAbnormal, $page);
        $all = $this->bilansOf($owner, '', false, 1, 1000)[0];

        $this->renderFront('analyses', [
            'pageTitle'   => $this->t['mod_analyses'] . ' - LabTrack',
            'currentPage' => 'analyses',
            'flash'       => AuthController::pullFlash(),
            'bilans'      => $bilans,
            'allBilans'   => $all,
            'counts'      => $this->resultCounts(array_map(fn(BilanModel $b) => $b->getId(), $bilans)),
            'latest'      => $this->latestValues($owner),
            'stats'       => $this->ownerStats($owner),
            'filters'     => ['q' => $q, 'f' => $onlyAbnormal ? 'abnormal' : ''],
            'page'        => $page,
            'pages'       => max(1, (int) ceil($total / self::PER_PAGE)),
            'total'       => $total,
            'dossierLink' => $this->routeExists('dossier_analysis'),
        ]);
    }

    /**
     * "Lire un bilan" : GET = zone de texte ; POST (bouton "Lire") = tableau pré-rempli à vérifier.
     * ?manual=1 ouvre directement le tableau vide (saisie à la main).
     */
    public function scan(): void
    {
        $this->requireUser();
        $owner = $this->currentOwner();
        $data = [
            'pageTitle'   => $this->t['an_scan_title'] . ' - LabTrack',
            'currentPage' => 'analyses',
            'flash'       => AuthController::pullFlash(),
            'text'        => '',
            'errors'      => [],
        ];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!self::csrfOk($_POST['csrf_token'] ?? null)) {
                AuthController::setFlash('error', 'err_csrf');
                $this->redirect('scan_bilan');
            }
            if (($_POST['mode'] ?? '') === 'ai') {
                $data['errors']['ai'] = $this->scanWithAi();   // affiche le tableau et s'arrête en cas de succès
                $data['aiEnabled'] = $this->ai()->isEnabled();
                $this->renderFront('analyse_scan', $data);
                return;
            }
            $text = (string) ($_POST['texte'] ?? '');
            $data['text'] = mb_substr($text, 0, 20000);
            $parsed = (new BilanParser(self::catalog()))->parse($text);
            if (trim($text) === '') {
                $data['errors']['texte'] = $this->t['an_err_text_empty'];
            } elseif (!$parsed['results']) {
                $data['errors']['texte'] = $this->t['an_err_text_none'];
            } else {
                $this->renderForm(null, [
                    'titre'       => $this->t['an_default_title'],
                    'date_bilan'  => $parsed['date'] ?? date('Y-m-d'),
                    'laboratoire' => $parsed['labo'],
                    'notes'       => '',
                ], array_map(fn(array $r) => $r + ['raw' => []], $parsed['results']), [], $parsed);
                return;
            }
        } elseif (($_GET['manual'] ?? '') === '1') {
            $this->renderForm(null, ['titre' => $this->t['an_default_title'], 'date_bilan' => date('Y-m-d'), 'laboratoire' => '', 'notes' => ''],
                [['code' => null, 'nom' => '', 'valeur' => null, 'unite' => '', 'ref_min' => null, 'ref_max' => null, 'raw' => []]], [], null);
            return;
        }
        $data['aiEnabled'] = $this->ai()->isEnabled();
        $this->renderFront('analyse_scan', $data);
    }

    /**
     * Lecture d'une PHOTO ou d'un PDF par l'IA (accord du patient obligatoire). En cas de succès, affiche
     * le tableau à vérifier et garde le fichier pour l'attacher au bilan ; sinon renvoie le message d'erreur.
     */
    private function scanWithAi(): string
    {
        if (!$this->ai()->isEnabled()) {
            return $this->t['an_ai_err_off'];
        }
        if (empty($_POST['ai_consent'])) {
            return $this->t['an_ai_err_consent'];
        }
        [$fileError, $upload] = $this->checkUpload($_FILES['photo'] ?? null);
        if ($fileError !== null) {
            return $fileError;
        }
        if ($upload === null) {
            return $this->t['an_ai_err_nofile'];
        }
        if ($this->aiCallsToday() >= self::AI_DAILY_LIMIT) {
            return sprintf($this->t['an_ai_err_limit'], self::AI_DAILY_LIMIT);
        }
        $payload = self::aiPayload($upload['tmp'], $upload['mime']);
        if ($payload === null) {
            return $this->t['an_err_file_type'];
        }
        @set_time_limit(150);
        try {
            $parsed = $this->ai()->readReport($payload[0], $payload[1], self::catalog());
            $this->logAiCall('lecture', true);
        } catch (AiException $e) {
            $this->logAiCall('lecture', false);
            return $this->t[$e->getMessage()] ?? $this->t['an_ai_err_failed'];
        }
        if (!$parsed['results']) {
            return $this->t['an_ai_err_none'];
        }
        // Le fichier lu sera joint au bilan à l'enregistrement (un seul fichier en attente à la fois)
        self::deleteFile($_SESSION['an_pending_file'] ?? null);
        $_SESSION['an_pending_file'] = $this->storeUpload($upload);
        $parsed['ai'] = true;
        $this->renderForm(null, [
            'titre'       => $this->t['an_default_title'],
            'date_bilan'  => $parsed['date'] ?? date('Y-m-d'),
            'laboratoire' => $parsed['labo'],
            'notes'       => '',
        ], array_map(fn(array $r) => $r + ['raw' => []], $parsed['results']), [], $parsed);
        exit;
    }

    /**
     * POST : l'assistant IA explique le bilan (action=summary) ou répond à une question (action=question).
     * Accord du patient obligatoire ; seuls les résultats chiffrés sont envoyés (ni nom, ni email, ni code).
     */
    public function aiAsk(): void
    {
        $this->requireUser();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !self::csrfOk($_POST['csrf_token'] ?? null)) {
            AuthController::setFlash('error', 'err_csrf');
            $this->redirect('analyses');
        }
        $b = $this->findOwnBilan((int) ($_POST['id'] ?? 0));
        if ($b === null) {
            AuthController::setFlash('error', 'an_msg_not_found');
            $this->redirect('analyses');
        }
        $back = 'id=' . $b->getId() . '#ai';
        $isQuestion = ($_POST['action'] ?? '') === 'question';
        $question = $isQuestion ? trim((string) preg_replace('/\s+/u', ' ', (string) ($_POST['question'] ?? ''))) : '';
        $error = null;
        if (!$this->ai()->isEnabled()) {
            $error = 'an_ai_err_off';
        } elseif (empty($_POST['ai_consent'])) {
            $error = 'an_ai_err_consent';
        } elseif ($isQuestion && (mb_strlen($question) < 3 || mb_strlen($question) > 300)) {
            $error = 'an_ai_err_question';
        } elseif ($this->aiCallsToday() >= self::AI_DAILY_LIMIT) {
            $error = 'an_ai_err_limit_short';
        }
        if ($error !== null) {
            AuthController::setFlash('error', $error);
            $this->redirect('analyse_bilan', $back);
        }

        $lang = AuthController::getLang();
        if (!$isQuestion) {
            // Explication déjà demandée dans cette langue : pas de deuxième appel payant
            $stmt = $this->db->prepare('SELECT COUNT(*) FROM bilan_ia WHERE bilan_id = :b AND langue = :l AND question IS NULL');
            $stmt->execute(['b' => $b->getId(), 'l' => $lang]);
            if ((int) $stmt->fetchColumn() > 0) {
                $this->redirect('analyse_bilan', $back);
            }
        }
        $rows = fn(int $id): array => array_map(fn(ResultatModel $r) => [
            'nom' => $r->getNom(), 'valeur' => $r->getValeur(), 'unite' => $r->getUnite(),
            'ref_min' => $r->getRefMin(), 'ref_max' => $r->getRefMax(),
            'statut' => ['bas' => 'bas', 'eleve' => 'élevé', 'normal' => 'normal', 'inconnu' => 'sans plage'][$r->getStatut()],
        ], $this->resultsOf($id));
        $prev = $this->previousBilan($b);
        $context = ['titre' => $b->getTitre(), 'date' => $b->getDateBilan(),
                    'previous' => $prev ? $rows($prev->getId()) : [], 'previous_date' => $prev ? $prev->getDateBilan() : ''];

        @set_time_limit(150);
        try {
            $answer = $this->ai()->explain($rows($b->getId()), $context, $lang, $question);
            $this->logAiCall($isQuestion ? 'question' : 'explication', true);
        } catch (AiException $e) {
            $this->logAiCall($isQuestion ? 'question' : 'explication', false);
            AuthController::setFlash('error', $e->getMessage());
            $this->redirect('analyse_bilan', $back);
        }
        $this->db->prepare('INSERT INTO bilan_ia (bilan_id, user_id, langue, question, reponse) VALUES (:b, :u, :l, :q, :r)')
            ->execute(['b' => $b->getId(), 'u' => (int) $_SESSION['user_id'], 'l' => $lang,
                       'q' => $isQuestion ? $question : null, 'r' => mb_substr($answer, 0, 6000)]);
        $this->redirect('analyse_bilan', $back);
    }

    /** Modifier un bilan enregistré (même tableau que la vérification) */
    public function edit(): void
    {
        $this->requireUser();
        $this->currentOwner();
        $b = $this->findOwnBilan((int) ($_GET['id'] ?? 0));
        if ($b === null) {
            AuthController::setFlash('error', 'an_msg_not_found');
            $this->redirect('analyses');
        }
        $rows = array_map(fn(ResultatModel $r) => ['code' => $r->getCode(), 'nom' => $r->getNom(), 'valeur' => $r->getValeur(), 'unite' => $r->getUnite(),
                                                   'ref_min' => $r->getRefMin(), 'ref_max' => $r->getRefMax(), 'raw' => []], $this->resultsOf($b->getId()));
        $this->renderForm($b, ['titre' => $b->getTitre(), 'date_bilan' => $b->getDateBilan(), 'laboratoire' => $b->getLaboratoire(), 'notes' => $b->getNotes()], $rows, [], null);
    }

    private function renderForm(?BilanModel $b, array $form, array $rows, array $errors, ?array $parsed): void
    {
        $this->renderFront('analyse_form', [
            'pageTitle'   => ($b ? $this->t['an_edit_title'] : $this->t['an_check_title']) . ' - LabTrack',
            'currentPage' => 'analyses',
            'bilan'       => $b,
            'form'        => $form,
            'rows'        => $rows,
            'errors'      => $errors,
            'parsed'      => $parsed,
            'catalog'     => self::catalog(),
            'pendingFile' => $b === null && !empty($_SESSION['an_pending_file']),
        ]);
    }

    /** POST : enregistrer un nouveau bilan (vérifié par le patient) ou les changements d'un bilan */
    public function save(): void
    {
        $this->requireUser();
        $owner = $this->currentOwner();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->redirect('analyses');
        }
        if (!self::csrfOk($_POST['csrf_token'] ?? null)) {
            AuthController::setFlash('error', 'err_csrf');
            $this->redirect('analyses');
        }
        $id = (int) ($_POST['id'] ?? 0);
        $existing = null;
        if ($id > 0) {
            $existing = $this->findOwnBilan($id);
            if ($existing === null) {
                AuthController::setFlash('error', 'an_msg_not_found');
                $this->redirect('analyses');
            }
        }
        [$errors, $form, $results] = $this->validate($_POST);
        [$fileError, $upload] = $this->checkUpload($_FILES['fichier'] ?? null);
        if ($fileError !== null) {
            $errors['fichier'] = $fileError;
        }
        if ($errors) {
            $this->renderForm($existing, $form, $results ?: [['code' => null, 'nom' => '', 'valeur' => null, 'unite' => '', 'ref_min' => null, 'ref_max' => null, 'raw' => []]], $errors, null);
            return;
        }

        $fichier = $existing ? $existing->getFichier() : null;
        if ($upload !== null) {
            $stored = $this->storeUpload($upload);
            if ($stored === null) {
                $errors['fichier'] = $this->t['an_err_file'];
                $this->renderForm($existing, $form, $results, $errors, null);
                return;
            }
            self::deleteFile($fichier);
            $fichier = $stored;
        } elseif ($existing && !empty($_POST['remove_file'])) {
            self::deleteFile($fichier);
            $fichier = null;
        } elseif (!$existing && !empty($_SESSION['an_pending_file'])) {
            $fichier = (string) $_SESSION['an_pending_file'];   // photo / PDF lu par l'IA
        }
        if (!$existing && !empty($_SESSION['an_pending_file']) && $fichier !== $_SESSION['an_pending_file']) {
            self::deleteFile((string) $_SESSION['an_pending_file']); // remplacé par un autre fichier
        }
        unset($_SESSION['an_pending_file']);

        $models = array_map(function (array $r): ResultatModel {
            $m = new ResultatModel();
            $m->setCode($r['code']);
            $m->setNom($r['nom']);
            $m->setValeur($r['valeur']);
            $m->setUnite($r['unite']);
            $m->setRefMin($r['ref_min']);
            $m->setRefMax($r['ref_max']);
            return $m;
        }, $results);
        $horsNorme = (bool) array_filter($models, fn(ResultatModel $m) => in_array($m->getStatut(), ['bas', 'eleve'], true));

        $this->db->beginTransaction();
        try {
            if ($existing) {
                $this->db->prepare('UPDATE bilan_sanguin SET titre = :t, date_bilan = :d, laboratoire = :l, notes = :n, fichier = :f, hors_norme = :h WHERE id = :id')
                    ->execute(['t' => $form['titre'], 'd' => $form['date_bilan'], 'l' => $form['laboratoire'] ?: null, 'n' => $form['notes'] ?: null,
                               'f' => $fichier, 'h' => (int) $horsNorme, 'id' => $existing->getId()]);
                $this->db->prepare('DELETE FROM bilan_resultat WHERE bilan_id = :id')->execute(['id' => $existing->getId()]);
                // Les résultats ont pu changer : les anciennes explications de l'IA ne valent plus
                $this->db->prepare('DELETE FROM bilan_ia WHERE bilan_id = :id')->execute(['id' => $existing->getId()]);
                $bilanId = $existing->getId();
                $ownerRow = $this->ownersFor((int) $_SESSION['user_id'])[$existing->getOwnerKey()];
            } else {
                $this->db->prepare('INSERT INTO bilan_sanguin (user_id, membre_id, titre, date_bilan, laboratoire, notes, fichier, hors_norme, created_by)
                                    VALUES (:u, :m, :t, :d, :l, :n, :f, :h, :c)')
                    ->execute(['u' => $owner['user_id'], 'm' => $owner['membre_id'], 't' => $form['titre'], 'd' => $form['date_bilan'],
                               'l' => $form['laboratoire'] ?: null, 'n' => $form['notes'] ?: null, 'f' => $fichier, 'h' => (int) $horsNorme,
                               'c' => (int) $_SESSION['user_id']]);
                $bilanId = (int) $this->db->lastInsertId();
                $ownerRow = $owner;
            }
            $ins = $this->db->prepare('INSERT INTO bilan_resultat (bilan_id, code, nom, valeur, unite, ref_min, ref_max) VALUES (:b, :c, :n, :v, :u, :mn, :mx)');
            foreach ($models as $m) {
                $ins->execute(['b' => $bilanId, 'c' => $m->getCode(), 'n' => $m->getNom(), 'v' => $m->getValeur(), 'u' => $m->getUnite(),
                               'mn' => $m->getRefMin(), 'mx' => $m->getRefMax()]);
            }
            $this->syncDossier($bilanId, $ownerRow, $form['date_bilan'], $form['laboratoire'], $models);
            $this->db->commit();
        } catch (Throwable $e) {
            $this->db->rollBack();
            if ($upload !== null) {
                self::deleteFile($fichier);
            }
            throw $e;
        }
        AuthController::setFlash('success', $existing ? 'an_msg_updated' : 'an_msg_saved');
        $this->redirect('analyse_bilan', 'id=' . $bilanId);
    }

    /** Page d'un bilan : jauges, explications, questions au médecin */
    public function show(): void
    {
        $this->requireUser();
        $this->currentOwner();
        $b = $this->findOwnBilan((int) ($_GET['id'] ?? 0));
        if ($b === null) {
            AuthController::setFlash('error', 'an_msg_not_found');
            $this->redirect('analyses');
        }
        $owners = $this->ownersFor((int) $_SESSION['user_id']);
        $results = $this->resultsOf($b->getId());
        $previous = $this->previousBilan($b);
        $this->renderFront('analyse_bilan', [
            'pageTitle'   => $b->getTitre() . ' - LabTrack',
            'currentPage' => 'analyses',
            'flash'       => AuthController::pullFlash(),
            'bilan'       => $b,
            'results'     => $results,
            'person'      => $owners[$b->getOwnerKey()]['label'],
            'previous'    => $previous,
            'inDossier'   => $this->tableExists('entree_medicale'),
            'aiEnabled'   => $this->ai()->isEnabled(),
            'aiNotes'     => $this->aiNotes($b->getId()),
            'aiLeft'      => max(0, self::AI_DAILY_LIMIT - $this->aiCallsToday()),
        ]);
    }

    /** Comparer deux bilans de la même personne (par défaut : celui-ci et le précédent) */
    public function compare(): void
    {
        $this->requireUser();
        $this->currentOwner();
        $b = $this->findOwnBilan((int) ($_GET['b'] ?? 0));
        $a = isset($_GET['a']) && (int) $_GET['a'] > 0 ? $this->findOwnBilan((int) $_GET['a']) : ($b ? $this->previousBilan($b) : null);
        if ($a === null || $b === null || $a->getId() === $b->getId() || $a->getOwnerKey() !== $b->getOwnerKey()) {
            AuthController::setFlash('error', 'an_msg_compare_need');
            $this->redirect('analyses');
        }
        if ($a->getDateBilan() > $b->getDateBilan()) {
            [$a, $b] = [$b, $a]; // toujours de l'ancien vers le récent
        }
        $key = fn(ResultatModel $r): string => $r->getCode() ?? BilanParser::normalize($r->getNom());
        $old = [];
        foreach ($this->resultsOf($a->getId()) as $r) {
            $old[$key($r)] = $r;
        }
        $rows = [];
        foreach ($this->resultsOf($b->getId()) as $r) {
            $o = $old[$key($r)] ?? null;
            unset($old[$key($r)]);
            $rows[] = ['old' => $o, 'new' => $r, 'evo' => $o && mb_strtolower($o->getUnite()) === mb_strtolower($r->getUnite()) ? self::evolution($o, $r) : null];
        }
        foreach ($old as $o) {
            $rows[] = ['old' => $o, 'new' => null, 'evo' => null];
        }
        $summary = ['better' => 0, 'worse' => 0, 'stable' => 0];
        foreach ($rows as $row) {
            if ($row['evo'] && isset($summary[$row['evo']['verdict']])) {
                $summary[$row['evo']['verdict']]++;
            }
        }
        $owners = $this->ownersFor((int) $_SESSION['user_id']);
        $this->renderFront('analyse_compare', [
            'pageTitle'   => $this->t['an_compare_title'] . ' - LabTrack',
            'currentPage' => 'analyses',
            'a'           => $a,
            'b'           => $b,
            'rows'        => $rows,
            'summary'     => $summary,
            'person'      => $owners[$b->getOwnerKey()]['label'],
            'choices'     => $this->bilansOf($owners[$b->getOwnerKey()], '', false, 1, 1000)[0],
        ]);
    }

    /** POST : supprimer un bilan (ses résultats, son fichier et ses lignes dans le Dossier médical) */
    public function delete(): void
    {
        $this->requireUser();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !self::csrfOk($_POST['csrf_token'] ?? null)) {
            AuthController::setFlash('error', 'err_csrf');
            $this->redirect('analyses');
        }
        $b = $this->findOwnBilan((int) ($_POST['id'] ?? 0));
        if ($b === null) {
            AuthController::setFlash('error', 'an_msg_not_found');
            $this->redirect('analyses');
        }
        $this->removeFromDossier($b->getId());
        $this->db->prepare('DELETE FROM bilan_sanguin WHERE id = :id')->execute(['id' => $b->getId()]);
        self::deleteFile($b->getFichier());
        AuthController::setFlash('success', 'an_msg_deleted');
        $this->redirect('analyses');
    }

    /** Fichier joint d'un bilan, envoyé par PHP après contrôle du titulaire (storage/ est fermé au web) */
    public function file(): void
    {
        $this->requireUser();
        $b = $this->findOwnBilan((int) ($_GET['id'] ?? 0));
        $name = $b ? $b->getFichier() : null;
        if ($name === null || !preg_match('/^[a-f0-9]{32}\.(pdf|jpg|png|webp)$/', $name, $m) || !is_file(self::fileDir() . '/' . $name)) {
            http_response_code(404);
            exit;
        }
        $path = self::fileDir() . '/' . $name;
        header('Content-Type: ' . array_search($m[1], self::FILE_TYPES, true));
        header('Content-Length: ' . filesize($path));
        header('Content-Disposition: inline; filename="bilan-' . $b->getDateBilan() . '.' . $m[1] . '"');
        header('Cache-Control: private, no-store');
        if ($m[1] !== 'pdf') {
            header("Content-Security-Policy: default-src 'none'; sandbox"); // une image, rien d'autre
        } // un PDF garde la CSP du site : avec "sandbox", le lecteur PDF du navigateur refuse de l'ouvrir
        readfile($path);
        exit;
    }

    // ==============================================================
    // BACKOFFICE : chiffres seulement (aucun nom de patient ni résultat individuel)
    // ==============================================================

    public function admin(): void
    {
        AuthController::requireRole('admin');
        $count = fn(string $sql): int => (int) $this->db->query($sql)->fetchColumn();
        $catalog = self::catalog();

        $byCode = $this->db->query(
            "SELECT r.code, COUNT(*) AS n,
                    SUM((r.ref_min IS NOT NULL AND r.valeur < r.ref_min) OR (r.ref_max IS NOT NULL AND r.valeur > r.ref_max)) AS hors
             FROM bilan_resultat r WHERE r.code IS NOT NULL GROUP BY r.code ORDER BY n DESC"
        )->fetchAll();
        $unknown = $this->db->query(
            "SELECT r.nom, COUNT(*) AS n FROM bilan_resultat r WHERE r.code IS NULL GROUP BY r.nom ORDER BY n DESC, r.nom LIMIT 10"
        )->fetchAll();
        $months = [];
        for ($i = 5; $i >= 0; $i--) {
            $months[date('Y-m', strtotime("first day of -$i month"))] = 0;
        }
        foreach ($this->db->query("SELECT DATE_FORMAT(created_at, '%Y-%m') AS m, COUNT(*) AS n FROM bilan_sanguin
                 WHERE created_at >= DATE_FORMAT(CURDATE() - INTERVAL 5 MONTH, '%Y-%m-01') GROUP BY m")->fetchAll() as $row) {
            if (isset($months[$row['m']])) {
                $months[$row['m']] = (int) $row['n'];
            }
        }
        $results = $count('SELECT COUNT(*) FROM bilan_resultat');
        $aiMonth = [];
        foreach ($this->db->query("SELECT type, COUNT(*) AS n, SUM(reussi = 0) AS echecs FROM ia_appel
                 WHERE created_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01') GROUP BY type")->fetchAll() as $row) {
            $aiMonth[$row['type']] = ['n' => (int) $row['n'], 'fail' => (int) $row['echecs']];
        }

        $auth = new AuthController();
        $this->render('analyses_admin', [
            'title'       => $this->t['an_admin_title'] . ' · LabTrack Admin',
            'heading'     => $this->t['an_admin_title'],
            'currentPage' => 'admin_analyses',
            'admin'       => $auth->findById((int) $_SESSION['user_id']),
            'flash'       => AuthController::pullFlash(),
            'stats'       => [
                'bilans'     => $count('SELECT COUNT(*) FROM bilan_sanguin'),
                'results'    => $results,
                'abnormal'   => $count('SELECT COUNT(*) FROM bilan_sanguin WHERE hors_norme = 1'),
                'people'     => $count('SELECT COUNT(DISTINCT COALESCE(CONCAT("u", user_id), CONCAT("m", membre_id))) FROM bilan_sanguin'),
                'files'      => $count('SELECT COUNT(*) FROM bilan_sanguin WHERE fichier IS NOT NULL'),
                'dependents' => $count('SELECT COUNT(*) FROM bilan_sanguin WHERE membre_id IS NOT NULL'),
                'catalogPct' => $results > 0 ? (int) round($count('SELECT COUNT(*) FROM bilan_resultat WHERE code IS NOT NULL') / $results * 100) : 0,
            ],
            'byCode'      => $byCode,
            'unknown'     => $unknown,
            'months'      => $months,
            'catalog'     => $catalog,
            'aiEnabled'   => $this->ai()->isEnabled(),
            'aiKeys'      => $this->ai()->keyStatus(),    // clés configurées / disponibles maintenant (jamais les clés)
            'aiMonth'     => $aiMonth,
            'aiLimit'     => self::AI_DAILY_LIMIT,
        ]);
    }

    // ==============================================================
    // LIEN AVEC LE DOSSIER MÉDICAL (Fatma) - accord dans docs/family_modules_contract.sql
    // ==============================================================

    /**
     * Chaque résultat est aussi écrit dans entree_medicale (type 'analyse'), avec "[Bilan #id]" en
     * tête des notes : le dossier en tire graphique, tendance et alertes. Les lignes d'un bilan sont
     * remplacées à chaque enregistrement (pas de doublon) et retirées quand le bilan est supprimé.
     * Si le module Dossier n'est pas installé, rien n'est fait.
     */
    private function syncDossier(int $bilanId, array $owner, string $date, string $labo, array $models): void
    {
        if (!$this->tableExists('entree_medicale') || !$this->tableExists('dossier_medical')) {
            return;
        }
        [$col, $val] = self::ownerCol($owner);
        if ($col === 'membre_id' && !$this->columnExists('dossier_medical', 'membre_id')) {
            return; // ancienne version du Dossier, sans dossiers pour les profils à charge
        }
        $this->removeFromDossier($bilanId);
        $stmt = $this->db->prepare("SELECT id FROM dossier_medical WHERE $col = :v LIMIT 1");
        $stmt->execute(['v' => $val]);
        $dossierId = (int) $stmt->fetchColumn();
        if ($dossierId === 0) {
            $this->db->prepare("INSERT INTO dossier_medical ($col) VALUES (:v)")->execute(['v' => $val]);
            $dossierId = (int) $this->db->lastInsertId();
        }
        $mark = self::DOSSIER_MARK . $bilanId . ']';
        $note = mb_substr($mark . ($labo !== '' ? ' ' . $labo : ''), 0, 1000);
        $ins = $this->db->prepare("INSERT INTO entree_medicale (dossier_id, type, titre, date_entree, valeur, unite, ref_min, ref_max, notes)
                                   VALUES (:d, 'analyse', :t, :dt, :v, :u, :mn, :mx, :n)");
        foreach ($models as $m) {
            // entree_medicale garde 2 décimales (DECIMAL(10,2)) : les grands nombres (plaquettes) y tiennent
            $ins->execute(['d' => $dossierId, 't' => mb_substr($m->getNom(), 0, 120), 'dt' => $date, 'v' => round($m->getValeur(), 2),
                           'u' => mb_substr($m->getUnite(), 0, 20), 'mn' => $m->getRefMin() !== null ? round($m->getRefMin(), 2) : null,
                           'mx' => $m->getRefMax() !== null ? round($m->getRefMax(), 2) : null, 'n' => $note]);
        }
    }

    private function removeFromDossier(int $bilanId): void
    {
        if (!$this->tableExists('entree_medicale')) {
            return;
        }
        $this->db->prepare("DELETE FROM entree_medicale WHERE type = 'analyse' AND (notes = :a OR notes LIKE :b)")
            ->execute(['a' => self::DOSSIER_MARK . $bilanId . ']', 'b' => self::DOSSIER_MARK . $bilanId . '] %']);
    }

    // ==============================================================
    // ACCÈS AUX DONNÉES (requêtes préparées)
    // ==============================================================

    public function findBilan(int $id): ?BilanModel
    {
        $stmt = $this->db->prepare('SELECT * FROM bilan_sanguin WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $row = $stmt->fetch();
        return $row ? BilanModel::fromArray($row) : null;
    }

    /** @return ResultatModel[] dans l'ordre du bilan */
    public function resultsOf(int $bilanId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM bilan_resultat WHERE bilan_id = :b ORDER BY id');
        $stmt->execute(['b' => $bilanId]);
        return array_map([ResultatModel::class, 'fromArray'], $stmt->fetchAll());
    }

    /** [BilanModel[], total] du plus récent au plus ancien, avec recherche et filtre "hors norme" */
    private function bilansOf(array $owner, string $q, bool $onlyAbnormal, int $page, int $perPage = self::PER_PAGE): array
    {
        [$col, $val] = self::ownerCol($owner);
        $where = "b.$col = :v";
        $params = ['v' => $val];
        if ($onlyAbnormal) {
            $where .= ' AND b.hors_norme = 1';
        }
        if ($q !== '') {
            $where .= ' AND (b.titre LIKE :q OR b.laboratoire LIKE :q2 OR EXISTS (SELECT 1 FROM bilan_resultat r WHERE r.bilan_id = b.id AND r.nom LIKE :q3))';
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $params += ['q' => $like, 'q2' => $like, 'q3' => $like];
        }
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM bilan_sanguin b WHERE $where");
        $stmt->execute($params);
        $total = (int) $stmt->fetchColumn();
        $stmt = $this->db->prepare("SELECT b.* FROM bilan_sanguin b WHERE $where ORDER BY b.date_bilan DESC, b.id DESC LIMIT "
            . (int) $perPage . ' OFFSET ' . (int) (($page - 1) * $perPage));
        $stmt->execute($params);
        return [array_map([BilanModel::class, 'fromArray'], $stmt->fetchAll()), $total];
    }

    /** Pour chaque bilan : nombre de résultats et nombre hors norme */
    private function resultCounts(array $ids): array
    {
        if (!$ids) {
            return [];
        }
        $in = implode(',', array_map('intval', $ids));
        $out = [];
        foreach ($this->db->query("SELECT bilan_id, COUNT(*) AS n,
                SUM((ref_min IS NOT NULL AND valeur < ref_min) OR (ref_max IS NOT NULL AND valeur > ref_max)) AS hors
                FROM bilan_resultat WHERE bilan_id IN ($in) GROUP BY bilan_id")->fetchAll() as $row) {
            $out[(int) $row['bilan_id']] = ['n' => (int) $row['n'], 'hors' => (int) $row['hors']];
        }
        return $out;
    }

    /**
     * Dernière valeur de chaque analyse de la personne, avec l'historique (pour la mini-courbe)
     * et la tendance par rapport à la valeur précédente. Les anormales d'abord.
     */
    private function latestValues(array $owner): array
    {
        [$col, $val] = self::ownerCol($owner);
        $stmt = $this->db->prepare("SELECT r.*, b.date_bilan FROM bilan_resultat r JOIN bilan_sanguin b ON b.id = r.bilan_id
                                    WHERE b.$col = :v ORDER BY b.date_bilan, b.id, r.id");
        $stmt->execute(['v' => $val]);
        $groups = [];
        foreach ($stmt->fetchAll() as $row) {
            $r = ResultatModel::fromArray($row);
            $k = $r->getCode() ?? BilanParser::normalize($r->getNom());
            $groups[$k]['items'][] = ['r' => $r, 'date' => $row['date_bilan'], 'bilan' => (int) $row['bilan_id']];
        }
        $out = [];
        foreach ($groups as $k => $g) {
            $items = $g['items'];
            $last = end($items);
            $prev = count($items) > 1 ? $items[count($items) - 2] : null;
            $out[] = ['key' => $k, 'last' => $last['r'], 'date' => $last['date'], 'bilan' => $last['bilan'],
                      'values' => array_map(fn($i) => $i['r']->getValeur(), $items),
                      'evo' => $prev && mb_strtolower($prev['r']->getUnite()) === mb_strtolower($last['r']->getUnite()) ? self::evolution($prev['r'], $last['r']) : null];
        }
        $rank = fn(array $x): int => in_array($x['last']->getStatut(), ['bas', 'eleve'], true) ? 0 : 1;
        usort($out, fn($x, $y) => [$rank($x), $y['date']] <=> [$rank($y), $x['date']]);
        return $out;
    }

    private function ownerStats(array $owner): array
    {
        [$col, $val] = self::ownerCol($owner);
        $stmt = $this->db->prepare("SELECT COUNT(*) AS n, MAX(date_bilan) AS last, SUM(hors_norme) AS hors FROM bilan_sanguin WHERE $col = :v");
        $stmt->execute(['v' => $val]);
        $row = $stmt->fetch() ?: [];
        return ['n' => (int) ($row['n'] ?? 0), 'last' => $row['last'] ?? null, 'hors' => (int) ($row['hors'] ?? 0)];
    }

    /** Bilan précédent de la même personne (pour la comparaison) */
    private function previousBilan(BilanModel $b): ?BilanModel
    {
        [$col, $val] = $b->getMembreId() !== null ? ['membre_id', $b->getMembreId()] : ['user_id', $b->getUserId()];
        $stmt = $this->db->prepare("SELECT * FROM bilan_sanguin WHERE $col = :v AND id <> :id
            AND (date_bilan < :d OR (date_bilan = :d2 AND id < :id2)) ORDER BY date_bilan DESC, id DESC LIMIT 1");
        $stmt->execute(['v' => $val, 'id' => $b->getId(), 'd' => $b->getDateBilan(), 'd2' => $b->getDateBilan(), 'id2' => $b->getId()]);
        $row = $stmt->fetch();
        return $row ? BilanModel::fromArray($row) : null;
    }

    private function tableExists(string $name): bool
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t');
        $stmt->execute(['t' => $name]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function columnExists(string $table, string $column): bool
    {
        $stmt = $this->db->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :t AND column_name = :c');
        $stmt->execute(['t' => $table, 'c' => $column]);
        return (int) $stmt->fetchColumn() > 0;
    }

    private function routeExists(string $page): bool
    {
        $routes = require __DIR__ . '/../config/routes.php';
        return isset($routes[$page]);
    }

    /** Patient connecté (un administrateur garde son backoffice) */
    private function requireUser(): void
    {
        AuthController::requireAuth();
    }
}
