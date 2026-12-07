<?php
/**
 * What-If/backend/controllers/ProgrammeController.php
 * « Mon programme » du module What-If : programme bien-être personnalisé (repas, sport, hydratation,
 * sommeil, tabac, étapes de chaque semaine) et suivi quotidien des progrès.
 *
 *  1. Formulaire (What-If/config/coach_questions.php) : mêmes questions pour tous, pré-remplies avec le
 *     dossier médical du compte (MedicalContext, lecture seule) ; chaque réponse est revérifiée par PHP.
 *  2. Préparation (ProgrammeGenerator) : estimations PHP, puis rédaction par Gemini si l'utilisateur l'accepte,
 *     sinon (ou si Gemini ne répond pas) par les règles de LabTrack.
 *  3. Tableau de bord du programme et suivi (etsi_coach_suivi : CRUD de la journée d'aujourd'hui).
 *
 * Sécurité : connexion obligatoire, chaque programme et chaque journée relus avec « appartient au compte
 * connecté », CSRF sur chaque POST, requêtes préparées, clé API uniquement côté serveur.
 * Conseils généraux de bien-être : jamais de diagnostic ni de traitement.
 */
require_once LABTRACK_PATH . '/config/database.php';
require_once WHATIF_PATH . '/backend/services/GeminiClient.php';
require_once WHATIF_PATH . '/backend/services/ProgrammeGenerator.php';
require_once WHATIF_PATH . '/backend/services/MedicalContext.php';
require_once __DIR__ . '/../models/ProgrammeModel.php';
require_once __DIR__ . '/../models/SuiviModel.php';

class ProgrammeController extends WhatIfController
{
    public const DUREE_MIN = 4;
    public const DUREE_MAX = 26;
    private const TEXT_MAX = 200;
    private const TIMEZONE = 'Africa/Tunis';   // dates du suivi : jour local de LabTrack (PHP de XAMPP est réglé sur Europe/Berlin)

    private PDO $db;
    private array $t;
    private string $lang;
    private array $questions;
    private GeminiClient $gemini;

    /** @param GeminiClient|null $gemini client Gemini (remplaçable dans les tests) */
    public function __construct(?GeminiClient $gemini = null)
    {
        $this->db = Database::getConnexion();
        $this->t = AuthController::loadTranslations();
        $this->lang = AuthController::getLang();
        $this->questions = require WHATIF_PATH . '/config/coach_questions.php';
        $this->gemini = $gemini ?? GeminiClient::forServer();
        $this->ensureTables();
    }

    // ==============================================================
    // PAGES
    // ==============================================================

    /**
     * Page « Mon programme », en 2 parties affichées une à la fois (What-If/assets/js/etsi-parties.js) :
     *  1. le tableau de bord du programme (?id=, sinon le plus récent) ;
     *  2. le suivi : étapes hebdomadaires et journée d'aujourd'hui (formulaire envoyé sur cette même page).
     * Sans programme : invitation à remplir le formulaire.
     */
    public function page(): void
    {
        AuthController::requireAuth();
        $programmes = $this->programmesOf($this->me());
        $id = (int) ($_GET['id'] ?? 0);
        $programme = $id > 0 ? $this->findProgramme($id, $this->me()) : ($programmes[0] ?? null);
        if ($id > 0 && !$programme) {
            AuthController::setFlash('error', 'etsi_p_not_found');
            $this->redirect('etsi_programme');
        }
        $suivis = $programme ? $this->suivisOf($programme->getId()) : [];
        // Suivi : seule la journée d'aujourd'hui se remplit (une fois, corrigeable jusqu'à minuit),
        // et seulement pendant la période du défi
        $period = $programme ? $this->trackingPeriod($programme) : null;
        $todayEntry = null;
        foreach ($suivis as $s) {
            if ($period && $s->getDate() === $period['today']) {
                $todayEntry = $s;
            }
        }
        $old = $this->suiviValues($todayEntry);
        $errors = [];
        if ($programme && $_SERVER['REQUEST_METHOD'] === 'POST') {
            $old = array_merge($old, array_map(fn($v) => is_string($v) ? trim($v) : '', array_intersect_key($_POST, $old)));
            $errors = $this->saveSuivi($programme, $todayEntry, $period, $_POST);
            if (empty($errors)) {
                AuthController::setFlash('success', $todayEntry ? 'etsi_p_msg_suivi_updated' : 'etsi_p_msg_suivi_added');
                $this->redirect('etsi_programme', 'id=' . $programme->getId() . '#suivi');
            }
        }
        $part = in_array($_GET['tab'] ?? '', ['programme', 'suivi'], true) ? $_GET['tab'] : 'programme';
        if ($errors || isset($_GET['suivi'])) {
            $part = 'suivi';
        }
        $this->renderFront('etsi_programme_page', [
            'pageTitle'   => $this->t['etsi_p_title'] . ' - LabTrack',
            'currentPage' => 'etsi_programme',
            'part'        => $part,
            'programme'   => $programme,
            'programmes'  => $programmes,
            'suivis'      => $suivis,
            'period'      => $period,
            'editing'     => $todayEntry,
            'old'         => $old,
            'errors'      => $errors,
            'flash'       => AuthController::pullFlash(),
        ]);
    }

    /** Formulaire du programme (GET : pré-rempli avec le dossier médical ; POST : vérification puis préparation) */
    public function form(): void
    {
        AuthController::requireAuth();
        [$values, $medical] = $this->prefill($this->me());
        $prefilled = array_keys($values);
        $values += ['duree' => '8', 'ai' => '1'];
        $errors = [];
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!$this->checkCsrf()) {
                $errors['_form'] = $this->t['err_csrf'];
            } else {
                [$answers, $errors, $values] = $this->readForm($_POST);
                $prefilled = [];
                if (!$errors) {
                    $id = $this->create($answers, !empty($_POST['ai']) && $this->gemini->isConfigured());
                    $this->redirect('etsi_programme', 'id=' . $id);
                }
            }
        }
        $this->renderFront('etsi_programme_form', [
            'pageTitle'   => $this->t['etsi_f_title'] . ' - LabTrack',
            'currentPage' => 'etsi_programme_form',
            'questions'   => $this->questions,
            'values'      => $values,
            'errors'      => $errors,
            'prefilled'   => $prefilled,
            'medical'     => $medical,
            'aiReady'     => $this->gemini->isConfigured(),
        ]);
    }

    /** Version imprimable du programme (ou PDF avec le navigateur) */
    public function printProgramme(): void
    {
        AuthController::requireAuth();
        $programme = $this->findProgramme((int) ($_GET['id'] ?? 0), $this->me());
        if (!$programme) {
            AuthController::setFlash('error', 'etsi_p_not_found');
            $this->redirect('etsi_programme');
        }
        $user = (new AuthController())->findById($this->me());
        $this->renderFront('etsi_programme_print', [
            'pageTitle'   => $this->t['etsi_p_title'] . ' - LabTrack',
            'currentPage' => 'etsi_programme_print',
            'programme'   => $programme,
            'userName'    => $user ? $user->getNom() : '',
        ]);
    }

    /** POST : cocher / décocher une semaine du programme */
    public function weekToggle(): void
    {
        $programme = $this->postProgramme();
        $week = (int) ($_POST['semaine'] ?? 0);
        if ($week >= 1 && $week <= $programme->getDureeSemaines()) {
            $weeks = $programme->getSemainesFaites();
            $weeks = in_array($week, $weeks, true) ? array_diff($weeks, [$week]) : array_merge($weeks, [$week]);
            sort($weeks);
            $this->db->prepare('UPDATE etsi_coach_programme SET semaines_faites = :w WHERE id = :id AND user_id = :u')
                ->execute(['w' => implode(',', $weeks), 'id' => $programme->getId(), 'u' => $this->me()]);
        }
        $this->redirect('etsi_programme', 'id=' . $programme->getId() . '#semaines');
    }

    /** POST : supprimer un programme (son suivi est supprimé avec lui) */
    public function deleteProgramme(): void
    {
        $programme = $this->postProgramme();
        $this->db->prepare('DELETE FROM etsi_coach_programme WHERE id = :id AND user_id = :u')->execute(['id' => $programme->getId(), 'u' => $this->me()]);
        AuthController::setFlash('success', 'etsi_p_msg_deleted');
        $this->redirect('etsi_programme');
    }

    /** POST : supprimer la journée de suivi d'aujourd'hui */
    public function suiviDelete(): void
    {
        AuthController::requireAuth();
        $stmt = $this->db->prepare(
            'SELECT s.id, s.programme_id, s.date_suivi FROM etsi_coach_suivi s JOIN etsi_coach_programme p ON p.id = s.programme_id
             WHERE s.id = :id AND p.user_id = :u'
        );
        $stmt->execute(['id' => (int) ($_POST['id'] ?? 0), 'u' => $this->me()]);
        $row = $stmt->fetch();
        if (!$row || $_SERVER['REQUEST_METHOD'] !== 'POST' || !$this->checkCsrf()) {
            $this->redirect('etsi_programme');
        }
        // Une journée passée est fermée : seule celle d'aujourd'hui peut encore être supprimée
        if ($row['date_suivi'] !== $this->today()) {
            AuthController::setFlash('error', 'etsi_p_err_locked');
            $this->redirect('etsi_programme', 'id=' . (int) $row['programme_id'] . '#suivi');
        }
        $this->db->prepare('DELETE FROM etsi_coach_suivi WHERE id = :id')->execute(['id' => (int) $row['id']]);
        AuthController::setFlash('success', 'etsi_p_msg_suivi_deleted');
        $this->redirect('etsi_programme', 'id=' . (int) $row['programme_id'] . '#suivi');
    }

    /** Programme du compte connecté désigné par un formulaire POST (avec jeton CSRF) */
    private function postProgramme(): ProgrammeModel
    {
        AuthController::requireAuth();
        $programme = $this->findProgramme((int) ($_POST['id'] ?? 0), $this->me());
        if (!$programme || $_SERVER['REQUEST_METHOD'] !== 'POST' || !$this->checkCsrf()) {
            AuthController::setFlash('error', 'etsi_p_not_found');
            $this->redirect('etsi_programme');
        }
        return $programme;
    }

    /** Statistiques des programmes pour le backoffice (CoachAdminController) : chiffres globaux uniquement */
    public function adminStats(): array
    {
        $count = fn(string $sql): int => (int) $this->db->query($sql)->fetchColumn();
        $goals = array_fill_keys(['perte', 'muscle', 'maintien', 'forme'], 0);
        foreach ($this->db->query('SELECT objectif, COUNT(*) n FROM etsi_coach_programme GROUP BY objectif')->fetchAll() as $row) {
            $goals[$row['objectif']] = (int) $row['n'];
        }
        return [
            'programmes'    => $count('SELECT COUNT(*) FROM etsi_coach_programme'),
            'programmes_ai' => $count("SELECT COUNT(*) FROM etsi_coach_programme WHERE modele <> 'regles'"),
            'users'         => $count('SELECT COUNT(DISTINCT user_id) FROM etsi_coach_programme'),
            'avg_weeks'     => (int) round((float) $this->db->query('SELECT COALESCE(AVG(duree_semaines), 0) FROM etsi_coach_programme')->fetchColumn()),
            'suivis'        => $count('SELECT COUNT(*) FROM etsi_coach_suivi'),
            'goals'         => $goals,
            'categories'    => $count('SELECT COUNT(*) FROM etsi_coach_categorie'),
            'aliments'      => $count('SELECT COUNT(*) FROM etsi_coach_aliment'),
            'aliments_on'   => $count('SELECT COUNT(*) FROM etsi_coach_aliment WHERE actif = 1'),
        ];
    }

    // ==============================================================
    // FORMULAIRE
    // ==============================================================

    /**
     * Lit et vérifie le formulaire. Les listes (allergies, maladies...) sont des cases à cocher, plus un champ
     * « autre » ; les mots enregistrés sont ceux de coach_questions.php (lus par les règles et la vérification).
     * @return array{0: array, 1: array, 2: array} [réponses normalisées, erreurs par champ, valeurs à réafficher]
     */
    private function readForm(array $post): array
    {
        $answers = [];
        $errors = [];
        $values = ['ai' => !empty($post['ai']) ? '1' : ''];
        foreach ($this->questions as $key => $def) {
            if (!$this->applies($key, $answers)) {
                continue;   // ex : grossesse pour un homme, nombre de cigarettes pour un non-fumeur
            }
            if ($def['type'] === 'text') {
                $checked = array_values(array_intersect(array_keys($def['answers'] ?? []), array_filter((array) ($post[$key] ?? []), 'is_string')));
                $other = trim(preg_replace('/\s+/u', ' ', strip_tags(is_string($post[$key . '_autre'] ?? null) ? $post[$key . '_autre'] : '')));
                $values[$key] = $checked;
                $values[$key . '_autre'] = $other;
                if (mb_strlen($other) > self::TEXT_MAX) {
                    $errors[$key] = sprintf($this->t['etsi_c_err_text'], self::TEXT_MAX);
                    continue;
                }
                $words = [];
                if (!in_array('none', $checked, true)) {
                    foreach ($checked as $option) {
                        $words = array_merge($words, $def['answers'][$option]);
                    }
                    if ($other !== '' && !in_array(mb_strtolower($other), ProgrammeGenerator::NONE_WORDS, true)) {
                        $words[] = $other;
                    }
                }
                $answers[$key] = implode(', ', array_unique($words));
                continue;
            }
            $raw = trim(is_string($post[$key] ?? null) ? $post[$key] : '');
            $values[$key] = $raw;
            if ($raw === '') {
                $errors[$key] = $this->t['etsi_f_err_required'];
                continue;
            }
            $parsed = $this->parse($key, $raw);
            if ($parsed['ok']) {
                $answers[$key] = $parsed['value'];
            } else {
                $errors[$key] = $parsed['error'];
            }
        }
        $raw = trim(is_string($post['duree'] ?? null) ? $post['duree'] : '');
        $values['duree'] = $raw;
        if (preg_match('/^\d{1,2}$/', $raw) && (int) $raw >= self::DUREE_MIN && (int) $raw <= self::DUREE_MAX) {
            $answers['duree'] = (string) (int) $raw;
        } else {
            $errors['duree'] = sprintf($this->t['etsi_f_err_duree'], self::DUREE_MIN, self::DUREE_MAX);
        }
        return [$answers, $errors, $values];
    }

    /**
     * Réponse à un champ nombre, choix ou heure : ['ok' => true, 'value' => valeur normalisée]
     * ou ['ok' => false, 'error' => message expliquant la règle].
     */
    public function parse(string $key, string $raw): array
    {
        $def = $this->questions[$key] ?? null;
        if ($def === null) {
            return ['ok' => false, 'error' => ''];
        }
        $low = mb_strtolower(trim($raw));
        switch ($def['type']) {
            case 'number':
                $text = str_replace(',', '.', $low);
                if ($key === 'taille') {
                    $text = preg_replace('/(\d)\s*m\s*(\d{1,2})\b/u', '$1.$2', $text);   // 1m68 -> 1.68
                }
                if (!preg_match('/^\d+(\.\d+)?/', $text, $m)) {
                    break;
                }
                $n = (float) $m[0];
                if ($key === 'taille' && $n > 0 && $n < 3) {
                    $n = round($n * 100);                                   // 1.75 m -> 175 cm
                }
                $n = $def['decimal'] ? round($n, 1) : $n;
                if ((!$def['decimal'] && floor($n) != $n) || $n < $def['min'] || $n > $def['max']) {
                    break;
                }
                return ['ok' => true, 'value' => $def['decimal'] ? rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.') : (string) (int) $n];
            case 'choice':
                if (in_array($low, array_map('strval', $def['options']), true)) {
                    return ['ok' => true, 'value' => $low];
                }
                break;
            case 'time':
                if (preg_match('/^(\d{1,2})\s*[h:.]\s*(\d{2})$/u', $low, $m) && (int) $m[1] <= 23 && (int) $m[2] <= 59) {
                    return ['ok' => true, 'value' => sprintf('%02d:%02d', (int) $m[1], (int) $m[2])];
                }
                break;
        }
        return ['ok' => false, 'error' => match ($def['type']) {
            'number' => sprintf($this->t['etsi_c_err_number'], $def['min'], $def['max'], $this->t['etsi_qu_' . $key] ?? ''),
            'choice' => $this->t['etsi_c_err_choice'],
            'time'   => $this->t['etsi_c_err_time'],
            default  => $this->t['etsi_f_err_required'],
        }];
    }

    /**
     * La question s'applique-t-elle, vu les réponses déjà lues ? (règle « when » de coach_questions.php,
     * aussi lue par le formulaire pour afficher ou masquer la question : ex. grossesse)
     */
    private function applies(string $key, array $answers): bool
    {
        $def = $this->questions[$key] ?? null;
        if ($def === null) {
            return false;
        }
        foreach ($def['when'] ?? [] as $field => $rule) {
            $value = (string) ($answers[$field] ?? '');
            if ((isset($rule['in']) && !in_array($value, $rule['in'], true))
                    || (isset($rule['min']) && (float) $value < $rule['min'])
                    || (isset($rule['max']) && (float) $value > $rule['max'])) {
                return false;
            }
        }
        return true;
    }

    /**
     * Valeurs proposées depuis le dossier médical du compte (lecture seule) : âge, allergies, maladies chroniques,
     * traitements en cours. Une valeur qui correspond à une case la coche ; le reste va dans le champ « autre ».
     * @return array{0: array, 1: array} [valeurs du formulaire, résumé du dossier (MedicalContext)]
     */
    private function prefill(int $userId): array
    {
        $medical = MedicalContext::forUser($userId);
        $values = [];
        if ($medical['age'] !== null && $medical['age'] >= $this->questions['age']['min'] && $medical['age'] <= $this->questions['age']['max']) {
            $values['age'] = (string) $medical['age'];
        }
        $lists = ['allergies' => $medical['allergies'], 'maladies' => $medical['chroniques'], 'medicaments' => MedicalContext::medicamentsText($medical)];
        foreach ($lists as $key => $text) {
            if (trim($text) === '') {
                continue;
            }
            $checked = [];
            $rest = [];
            foreach (preg_split('/[,;\n]+/u', $text) as $item) {
                $item = trim($item);
                $option = $item !== '' ? $this->optionFor($key, $item) : null;
                if ($option !== null) {
                    $checked[] = $option;
                } elseif ($item !== '') {
                    $rest[] = $item;
                }
            }
            $values[$key] = array_values(array_unique($checked));
            $values[$key . '_autre'] = mb_substr(implode(', ', $rest), 0, self::TEXT_MAX);
        }
        return [$values, $medical];
    }

    /** Case d'une liste qui correspond à un mot du dossier (mot enregistré ou libellé traduit), ou null */
    private function optionFor(string $key, string $item): ?string
    {
        $item = ProgrammeGenerator::normalize(mb_strtolower($item));
        foreach ($this->questions[$key]['answers'] ?? [] as $option => $words) {
            foreach (array_merge($words, [$this->t['etsi_o_' . $key . '_' . $option] ?? '']) as $word) {
                if ($option !== 'none' && $word !== '' && ProgrammeGenerator::normalize(mb_strtolower($word)) === $item) {
                    return $option;
                }
            }
        }
        return null;
    }

    /**
     * Prépare et enregistre le programme, puis renvoie son identifiant. La session est libérée pendant la
     * préparation (jusqu'à quelques minutes avec Gemini) : les autres pages du site restent utilisables.
     */
    private function create(array $answers, bool $useAi): int
    {
        @set_time_limit(420);
        $userId = $this->me();
        session_write_close();
        $generator = new ProgrammeGenerator($this->db, $this->t, $this->lang, $this->questions, $this->gemini);
        $result = $generator->build($userId, $answers, (int) $answers['duree'], $useAi);
        $this->db->prepare(
            'INSERT INTO etsi_coach_programme (user_id, objectif, duree_semaines, profil, estimations, contenu, modele)
             VALUES (:user, :objectif, :duree, :profil, :estimations, :contenu, :modele)'
        )->execute([
            'user'        => $userId,
            'objectif'    => $result['estimations']['objectif_effectif'],
            'duree'       => (int) $answers['duree'],
            'profil'      => json_encode($answers, JSON_UNESCAPED_UNICODE),
            'estimations' => json_encode($result['estimations'], JSON_UNESCAPED_UNICODE),
            'contenu'     => json_encode($result['programme'], JSON_UNESCAPED_UNICODE),
            'modele'      => $result['modele'],
        ]);
        $id = (int) $this->db->lastInsertId();
        session_start();
        AuthController::setFlash('success', $result['modele'] !== 'regles' ? 'etsi_f_ready_ai' : ($result['fallback'] ? 'etsi_f_ready_fallback' : 'etsi_f_ready_rules'));
        return $id;
    }

    // ==============================================================
    // ACCÈS AUX DONNÉES (toujours limité au compte connecté)
    // ==============================================================

    /** Programmes du compte, du plus récent au plus ancien, avec le nombre de jours suivis (jointure) */
    public function programmesOf(int $userId): array
    {
        $stmt = $this->db->prepare(
            'SELECT p.*, COUNT(s.id) AS suivis FROM etsi_coach_programme p
             LEFT JOIN etsi_coach_suivi s ON s.programme_id = p.id
             WHERE p.user_id = :u GROUP BY p.id ORDER BY p.id DESC'
        );
        $stmt->execute(['u' => $userId]);
        return array_map([ProgrammeModel::class, 'fromArray'], $stmt->fetchAll());
    }

    private function findProgramme(int $id, int $userId): ?ProgrammeModel
    {
        $stmt = $this->db->prepare('SELECT * FROM etsi_coach_programme WHERE id = :id AND user_id = :u');
        $stmt->execute(['id' => $id, 'u' => $userId]);
        $row = $stmt->fetch();
        return $row ? ProgrammeModel::fromArray($row) : null;
    }

    /** Journal de suivi d'un programme, du plus ancien au plus récent (pour la courbe) */
    private function suivisOf(int $programmeId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM etsi_coach_suivi WHERE programme_id = :p ORDER BY date_suivi, id');
        $stmt->execute(['p' => $programmeId]);
        return array_map([SuiviModel::class, 'fromArray'], $stmt->fetchAll());
    }

    /** Date du jour (Y-m-d) dans le fuseau de LabTrack */
    private function today(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone(self::TIMEZONE)))->format('Y-m-d');
    }

    /**
     * Période du défi pour le suivi : du jour de création du programme jusqu'à la fin des semaines
     * choisies (7 semaines = 49 jours). La saisie n'est ouverte que pendant cette période.
     * @return array{start: string, end: string, today: string, days: int, day: int, open: bool, ended: bool}
     */
    private function trackingPeriod(ProgrammeModel $p): array
    {
        $start = new DateTimeImmutable(substr($p->getCreatedAt(), 0, 10));
        $days = $p->getDureeSemaines() * 7;
        $today = $this->today();
        $day = (int) $start->diff(new DateTimeImmutable($today))->format('%r%a') + 1;   // 1 = premier jour du défi
        return [
            'start' => $start->format('Y-m-d'),
            'end'   => $start->modify('+' . ($days - 1) . ' days')->format('Y-m-d'),
            'today' => $today,
            'days'  => $days,
            'day'   => $day,
            'open'  => $day >= 1 && $day <= $days,
            'ended' => $day > $days,
        ];
    }

    /** Valeurs du formulaire de suivi (la journée d'aujourd'hui si elle est déjà remplie, sinon vide) */
    private function suiviValues(?SuiviModel $s): array
    {
        $num = fn(?float $v): string => $v === null ? '' : rtrim(rtrim(number_format($v, 1, '.', ''), '0'), '.');
        return [
            'poids'     => $s ? $num($s->getPoids()) : '',
            'eau_l'     => $s ? $num($s->getEau()) : '',
            'sommeil_h' => $s ? $num($s->getSommeil()) : '',
            'seances'   => $s && $s->getSeances() !== null ? (string) $s->getSeances() : '',
            'humeur'    => $s && $s->getHumeur() !== null ? (string) $s->getHumeur() : '',
            'note'      => $s ? $s->getNote() : '',
        ];
    }

    /**
     * Remplit ou corrige la journée d'aujourd'hui (règles métier du suivi) :
     *  - la date n'est pas choisie par l'utilisateur : c'est toujours aujourd'hui (fuseau de LabTrack) ;
     *  - une seule journée par jour (UNIQUE programme + date), corrigeable jusqu'à minuit, puis fermée ;
     *  - seulement pendant la période du défi (du début du programme à la fin des semaines choisies) ;
     *  - chaque mesure est facultative, mais au moins une mesure ou une note est demandée.
     * @param SuiviModel|null $todayEntry la journée d'aujourd'hui si elle est déjà remplie
     */
    private function saveSuivi(ProgrammeModel $p, ?SuiviModel $todayEntry, array $period, array $post): array
    {
        if (!$this->checkCsrf()) {
            return [$this->t['err_csrf']];
        }
        if (!$period['open']) {
            $fmt = fn(string $ymd): string => date('d/m/Y', strtotime($ymd));
            return [$period['ended'] ? sprintf($this->t['etsi_p_err_ended'], $fmt($period['end'])) : sprintf($this->t['etsi_p_err_not_started'], $fmt($period['start']))];
        }
        $errors = [];
        $rules = ['poids' => [30, 250, true], 'eau_l' => [0, 8, true], 'sommeil_h' => [0, 16, true], 'seances' => [0, 5, false], 'humeur' => [1, 5, false]];
        $values = [];
        foreach ($rules as $field => [$min, $max, $decimal]) {
            $raw = str_replace(',', '.', trim(is_string($post[$field] ?? null) ? $post[$field] : ''));
            if ($raw === '') {
                $values[$field] = null;
                continue;
            }
            $ok = preg_match($decimal ? '/^\d{1,3}(\.\d)?$/' : '/^\d{1,2}$/', $raw) && (float) $raw >= $min && (float) $raw <= $max;
            if (!$ok) {
                $errors[] = sprintf($this->t['etsi_p_err_range'], $this->t['etsi_p_f_' . $field], $min, $max);
            }
            $values[$field] = $ok ? ($decimal ? (float) $raw : (int) $raw) : null;
        }
        $note = trim(strip_tags(is_string($post['note'] ?? null) ? $post['note'] : ''));
        if (mb_strlen($note) > self::TEXT_MAX) {
            $errors[] = sprintf($this->t['etsi_c_err_text'], self::TEXT_MAX);
        }
        if (!$errors && count(array_filter($values, fn($v) => $v !== null)) === 0 && $note === '') {
            $errors[] = $this->t['etsi_p_err_empty'];
        }
        if ($errors) {
            return $errors;
        }
        $params = $values + ['note' => $note !== '' ? $note : null, 'date_suivi' => $period['today'], 'p' => $p->getId()];
        if ($todayEntry) {
            // Correction de la journée d'aujourd'hui (la condition sur la date garantit qu'un jour passé reste fermé)
            $this->db->prepare('UPDATE etsi_coach_suivi SET poids = :poids, eau_l = :eau_l, sommeil_h = :sommeil_h, seances = :seances,
                                humeur = :humeur, note = :note WHERE id = :id AND programme_id = :p AND date_suivi = :date_suivi')
                ->execute($params + ['id' => $todayEntry->getId()]);
        } else {
            // Première saisie du jour (si une autre page l'a déjà créée entre-temps, elle est remplacée)
            $this->db->prepare('INSERT INTO etsi_coach_suivi (programme_id, date_suivi, poids, eau_l, sommeil_h, seances, humeur, note)
                                VALUES (:p, :date_suivi, :poids, :eau_l, :sommeil_h, :seances, :humeur, :note)
                                ON DUPLICATE KEY UPDATE poids = VALUES(poids), eau_l = VALUES(eau_l), sommeil_h = VALUES(sommeil_h),
                                    seances = VALUES(seances), humeur = VALUES(humeur), note = VALUES(note)')
                ->execute($params);
        }
        return [];
    }

    private function checkCsrf(): bool
    {
        $token = $_POST['csrf_token'] ?? null;
        return is_string($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }

    private function me(): int
    {
        return (int) ($_SESSION['user_id'] ?? 0);
    }

    /** Tables du programme et du catalogue (même schéma dans What-If/database/schema.sql), créées au premier usage */
    private function ensureTables(): void
    {
        if (!empty($_SESSION['etsi_programme_tables_v4'])) {
            return;
        }
        $this->db->exec(
            "CREATE TABLE IF NOT EXISTS etsi_coach_programme (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                objectif VARCHAR(20) NOT NULL,
                duree_semaines TINYINT UNSIGNED NOT NULL,
                profil TEXT NOT NULL,
                estimations TEXT NOT NULL,
                contenu MEDIUMTEXT NOT NULL,
                semaines_faites VARCHAR(255) NOT NULL DEFAULT '',
                modele VARCHAR(60) NOT NULL DEFAULT '',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
                KEY idx_coach_prog_user (user_id),
                CONSTRAINT fk_coach_prog_user FOREIGN KEY (user_id) REFERENCES utilisateur(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $this->db->exec(
            "CREATE TABLE IF NOT EXISTS etsi_coach_suivi (
                id INT AUTO_INCREMENT PRIMARY KEY,
                programme_id INT NOT NULL,
                date_suivi DATE NOT NULL,
                poids DECIMAL(4,1) NULL,
                eau_l DECIMAL(3,1) NULL,
                sommeil_h DECIMAL(3,1) NULL,
                seances TINYINT UNSIGNED NULL,
                humeur TINYINT UNSIGNED NULL,
                note VARCHAR(200) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_coach_suivi (programme_id, date_suivi),
                CONSTRAINT fk_coach_suivi_prog FOREIGN KEY (programme_id) REFERENCES etsi_coach_programme(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        // Catalogue d'aliments (CRUD du backoffice) : catégories (1) -> aliments (N)
        $this->db->exec(
            "CREATE TABLE IF NOT EXISTS etsi_coach_categorie (
                id INT AUTO_INCREMENT PRIMARY KEY,
                nom_fr VARCHAR(60) NOT NULL,
                nom_ar VARCHAR(60) NOT NULL DEFAULT '',
                nom_en VARCHAR(60) NOT NULL DEFAULT '',
                role ENUM('legumes','fruits','cereales','legumineuses','proteines','laitiers','graisses','boissons','autre') NOT NULL DEFAULT 'autre',
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_coach_categorie (nom_fr)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        $this->db->exec(
            "CREATE TABLE IF NOT EXISTS etsi_coach_aliment (
                id INT AUTO_INCREMENT PRIMARY KEY,
                categorie_id INT NOT NULL,
                nom_fr VARCHAR(80) NOT NULL,
                nom_ar VARCHAR(80) NOT NULL DEFAULT '',
                nom_en VARCHAR(80) NOT NULL DEFAULT '',
                kcal SMALLINT UNSIGNED NOT NULL,
                proteines DECIMAL(4,1) NOT NULL,
                glucides DECIMAL(4,1) NOT NULL,
                lipides DECIMAL(4,1) NOT NULL,
                portion_habituelle VARCHAR(60) NULL,
                allergenes VARCHAR(120) NULL,
                est_local TINYINT(1) NOT NULL DEFAULT 1,
                actif TINYINT(1) NOT NULL DEFAULT 1,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY uq_coach_aliment (nom_fr),
                KEY idx_coach_aliment_cat (categorie_id, actif),
                CONSTRAINT fk_coach_aliment_cat FOREIGN KEY (categorie_id) REFERENCES etsi_coach_categorie(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        // Catalogue créé avant le mode « règles » : ajout du rôle des catégories (MariaDB),
        // puis rôle des catégories de départ retrouvées par leur nom français
        $this->db->exec("ALTER TABLE etsi_coach_categorie ADD COLUMN IF NOT EXISTS
            role ENUM('legumes','fruits','cereales','legumineuses','proteines','laitiers','graisses','boissons','autre') NOT NULL DEFAULT 'autre' AFTER nom_en");
        $seed = require WHATIF_PATH . '/config/coach_aliments.php';
        $setRole = $this->db->prepare("UPDATE etsi_coach_categorie SET role = :role WHERE nom_fr = :fr AND role = 'autre'");
        foreach ($seed['categories'] as $role => [$fr]) {
            $setRole->execute(['role' => $role, 'fr' => $fr]);
        }
        if ((int) $this->db->query('SELECT COUNT(*) FROM etsi_coach_categorie')->fetchColumn() === 0) {
            $cat = $this->db->prepare('INSERT INTO etsi_coach_categorie (nom_fr, nom_ar, nom_en, role) VALUES (:fr, :ar, :en, :role)');
            $ids = [];
            foreach ($seed['categories'] as $key => [$fr, $ar, $en]) {
                $cat->execute(['fr' => $fr, 'ar' => $ar, 'en' => $en, 'role' => $key]);
                $ids[$key] = (int) $this->db->lastInsertId();
            }
            $food = $this->db->prepare(
                'INSERT INTO etsi_coach_aliment (categorie_id, nom_fr, nom_ar, nom_en, kcal, proteines, glucides, lipides, portion_habituelle, allergenes, est_local)
                 VALUES (:c, :fr, :ar, :en, :kcal, :p, :g, :l, :portion, :allergenes, :local)'
            );
            foreach ($seed['aliments'] as [$key, $fr, $ar, $en, $kcal, $p, $g, $l, $portion, $allergenes, $local]) {
                $food->execute(['c' => $ids[$key], 'fr' => $fr, 'ar' => $ar, 'en' => $en, 'kcal' => $kcal, 'p' => $p, 'g' => $g, 'l' => $l,
                                'portion' => $portion, 'allergenes' => $allergenes !== '' ? $allergenes : null, 'local' => $local ? 1 : 0]);
            }
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['etsi_programme_tables_v4'] = true;
        }
    }
}
