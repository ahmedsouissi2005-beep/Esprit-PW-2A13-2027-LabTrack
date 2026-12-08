<?php
/**
 * What-If/backend/models/CoachRuleGenerator.php
 * Mode « règles » du programme bien-être : prépare le programme SANS Gemini quand aucune clé n'est
 * configurée, quand le patient ne l'a pas demandé ou quand l'appel échoue. Il produit exactement la même
 * structure que Gemini (ProgrammeGenerator::schema), donc la page « Mon programme » l'affiche de la même
 * façon, avec la mention « préparé avec les règles ».
 *
 *  - Repas sur 7 jours : composés à partir du catalogue d'aliments (déjà filtré pour les allergies,
 *    intolérances et aliments détestés), selon le rôle de chaque catégorie dans l'assiette
 *    (féculent, protéine, légume, fruit, laitage, matière grasse) et le régime (végétarien,
 *    végétalien, pescétarien). Portions calculées en grammes pour atteindre les calories visées,
 *    aliments qui changent d'un jour à l'autre.
 *  - Sport sur 7 jours : bibliothèque d'exercices (What-If/config/coach_exercices.php) filtrée selon
 *    l'équipement, la salle et les blessures ; séries et répétitions selon le niveau.
 *  - Sommeil, tabac, habitudes, étapes hebdomadaires : phrases traduites (config/lang/etsi/)
 *    complétées avec les estimations de CoachCalculator.
 */
class CoachRuleGenerator
{
    /** Moments de la journée selon le nombre de repas */
    private const MOMENTS = [
        2 => ['dejeuner', 'diner'],
        3 => ['petit_dej', 'dejeuner', 'diner'],
        4 => ['petit_dej', 'dejeuner', 'collation', 'diner'],
        5 => ['petit_dej', 'collation', 'dejeuner', 'collation', 'diner'],
        6 => ['petit_dej', 'collation', 'dejeuner', 'collation', 'diner', 'collation'],
    ];
    /** Part des calories de la journée par moment (normalisée selon les repas choisis) */
    private const SHARE = ['petit_dej' => 25, 'dejeuner' => 35, 'diner' => 30, 'collation' => 10];
    /** Portions raisonnables par rôle, en grammes : [minimum, maximum] */
    private const GRAMS = ['legumes' => [100, 300], 'fruits' => [80, 250], 'cereales' => [30, 300], 'legumineuses' => [100, 300],
                           'proteines' => [60, 220], 'laitiers' => [100, 300], 'graisses' => [5, 30]];
    /** Jours d'entraînement (0 = lundi) selon le nombre de séances par semaine */
    private const TRAINING_DAYS = [0 => [], 1 => [2], 2 => [0, 3], 3 => [0, 2, 4], 4 => [0, 1, 3, 4], 5 => [0, 1, 2, 4, 5],
                                   6 => [0, 1, 2, 3, 4, 5], 7 => [0, 1, 2, 3, 4, 5, 6]];
    /** Types de séances qui alternent selon l'objectif */
    private const SESSION_TYPES = ['muscle' => ['haut', 'bas', 'complet'], 'perte' => ['cardio_renfo', 'complet', 'cardio'],
                                   'maintien' => ['complet', 'cardio', 'mobilite'], 'forme' => ['complet', 'cardio', 'mobilite']];
    /** Séries, répétitions et récupération (s) selon le niveau */
    private const SETS = ['debutant' => [2, '10-12', 75, '20-30'], 'intermediaire' => [3, '10-12', 60, '30-40'], 'avance' => [4, '8-12', 60, '40-60']];
    /** Mots qui signalent une zone à ménager (français, anglais, arabe) */
    private const ZONES = ['genou' => ['genou', 'knee', 'ركب'], 'dos' => ['dos', 'back', 'lomb', 'ظهر'],
                           'epaule' => ['épaule', 'epaule', 'shoulder', 'كتف'], 'poignet' => ['poignet', 'wrist', 'معصم']];

    private array $t;
    private string $lang;
    private int $langIndex;

    public function __construct(array $t, string $lang)
    {
        $this->t = $t;
        $this->lang = in_array($lang, ['fr', 'ar', 'en'], true) ? $lang : 'fr';
        $this->langIndex = ['fr' => 0, 'ar' => 1, 'en' => 2][$this->lang];
    }

    /**
     * @param array          $a     réponses du questionnaire
     * @param array          $est   CoachCalculator::estimate()
     * @param int            $weeks durée du programme
     * @param AlimentModel[] $foods aliments actifs, déjà sans ceux que le patient doit éviter
     */
    public function build(array $a, array $est, int $weeks, array $foods): array
    {
        $sportDays = (int) ($a['jours_sport'] ?? 0);
        return [
            'mode'         => 'regles',
            'resume'       => sprintf($this->t['etsi_r_resume'], $weeks, $this->t['etsi_o_objectif_' . ($est['objectif_effectif'] ?? 'forme')] ?? '',
                                      $sportDays, (int) ($a['repas'] ?? 3), $est['coucher_conseille'] ?? ''),
            'explications' => $this->explications($est),
            'precautions'  => $this->precautions($a, $est),
            'nutrition'    => $this->nutrition($a, $est, $foods),
            'hydratation'  => ['conseils' => $this->hydratation($est)],
            'sport'        => $this->sport($a),
            'sommeil'      => $this->sommeil($est),
            'tabac'        => $this->tabac($a, $est),
            'habitudes'    => $this->habitudes($est),
            'semaines'     => $this->semaines($a, $est, $weeks),
        ];
    }

    // ==============================================================
    // REPAS
    // ==============================================================

    private function nutrition(array $a, array $est, array $foods): array
    {
        // Aliments par rôle, selon le régime
        $byRole = [];
        foreach ($foods as $f) {
            if ($f->getKcal() > 0 && $this->dietAllows($f, (string) ($a['regime'] ?? 'omnivore'))) {
                $byRole[$f->getCategorieRole()][] = $f;
            }
        }
        // Listes dérivées : œufs (petit-déjeuner), oléagineux sans l'huile (collations), féculents du
        // matin (pain, flocons : aliments secs de plus de 200 kcal / 100 g, sinon tous les féculents)
        $byRole['oeufs'] = array_values(array_filter($byRole['proteines'] ?? [], fn(AlimentModel $f) => $f->estOeuf()));
        $byRole['viandes'] = array_values(array_filter($byRole['proteines'] ?? [], fn(AlimentModel $f) => !$f->estOeuf()));
        $byRole['noix'] = array_values(array_filter($byRole['graisses'] ?? [], fn(AlimentModel $f) => !$this->isOil($f)));
        $morning = array_values(array_filter($byRole['cereales'] ?? [], fn(AlimentModel $f) => $f->getKcal() >= 200));
        $byRole['cereales_matin'] = $morning ?: ($byRole['cereales'] ?? []);
        // Féculents des repas : cuits ou pain (moins de 300 kcal / 100 g), pas les flocons secs du matin
        $meals = array_values(array_filter($byRole['cereales'] ?? [], fn(AlimentModel $f) => $f->getKcal() < 300));
        $byRole['cereales_repas'] = $meals ?: ($byRole['cereales'] ?? []);
        $kcalDay = !empty($est['show_calories']) ? (int) $est['kcal'] : (int) $est['tdee'];
        $moments = self::MOMENTS[max(2, min(6, (int) ($a['repas'] ?? 3)))];
        $totalShare = array_sum(array_map(fn($m) => self::SHARE[$m], $moments));

        $days = [];
        for ($d = 0; $d < 7; $d++) {
            $repas = [];
            $used = [];   // aliments déjà servis ce jour-là : pas deux fois le même plat dans la journée
            foreach ($moments as $i => $m) {
                $repas[] = $this->meal($m, $kcalDay * self::SHARE[$m] / $totalShare, $byRole, $d, $i, !empty($est['show_calories']), $used);
            }
            $days[] = ['jour' => $this->t['etsi_r_day_' . $d], 'repas' => $repas];
        }

        $principes = [$this->t['etsi_r_nut_1'], $this->t['etsi_r_nut_2'], $this->t['etsi_r_nut_3']];
        if (!empty($est['show_calories'])) {
            array_unshift($principes, sprintf($this->t['etsi_r_nut_kcal'], (int) $est['kcal'], (int) $est['proteines_g']));
        }
        $snacks = [];
        $fruits = $byRole['fruits'] ?? [];
        $extras = array_merge($byRole['noix'], $byRole['laitiers'] ?? []);
        for ($i = 0; $i < 3 && $fruits && $extras; $i++) {
            $snacks[] = sprintf($this->t['etsi_r_snack'], $fruits[$i % count($fruits)]->getNomCourt($this->lang), $extras[$i % count($extras)]->getNomCourt($this->lang));
        }
        return ['principes' => $principes, 'jours' => $days, 'collations' => $snacks];
    }

    /**
     * Un repas : liste d'emplacements [rôles possibles, part des calories restantes].
     * Le jour ($day) avance d'un aliment dans chaque liste : le menu change chaque jour et
     * parcourt tout le catalogue ; $index décale les repas d'une même journée.
     */
    private function meal(string $moment, float $target, array $byRole, int $day, int $index, bool $showCalories, array &$used): array
    {
        $seed = $day + $index * 2;
        $parts = [];       // [AlimentModel, grammes]
        $alternative = '';
        if ($moment === 'petit_dej') {
            $slots = [[['cereales_matin'], 0.45], [['laitiers', 'oeufs', 'noix', 'legumineuses'], 0.35], [['fruits'], 0.20]];
        } elseif ($moment === 'collation') {
            $slots = [[['fruits'], 0.55], [['laitiers', 'noix'], 0.45]];
        } else {
            // Déjeuner / dîner : légumes (200 g) et un peu d'huile d'olive, puis protéine et féculent
            $fixed = 0.0;
            if ($veg = $this->pickFresh($byRole['legumes'] ?? [], $seed + ($moment === 'diner' ? 3 : 0), $used)) {
                $parts[] = [$veg, 200];
                $fixed += $veg->getKcal() * 2;
            }
            $oil = null;
            foreach ($byRole['graisses'] ?? [] as $g) {
                if (mb_stripos($g->getNom('fr'), 'huile') !== false) {
                    $oil = $g;
                    break;
                }
            }
            if ($oil) {
                $parts[] = [$oil, 10];
                $fixed += $oil->getKcal() / 10;
            }
            $target = max($target * 0.5, $target - $fixed);
            // Protéines : viande ou poisson surtout au déjeuner (légumineuses un jour sur trois),
            // au dîner légumineuses et œufs un jour sur deux ; les œufs ne reviennent pas à chaque repas
            if ($moment === 'dejeuner') {
                $proteinRoles = $day % 3 === 2 ? ['legumineuses', 'viandes', 'oeufs'] : ['viandes', 'legumineuses', 'oeufs'];
            } else {
                $proteinRoles = $day % 2 === 1 ? ['oeufs', 'legumineuses', 'viandes'] : ['legumineuses', 'viandes', 'oeufs'];
            }
            $slots = [[$proteinRoles, 0.45], [['cereales_repas'], 0.55]];
        }
        foreach ($slots as $k => [$roles, $share]) {
            foreach ($roles as $role) {
                $list = $byRole[$role] ?? [];
                if (!$list) {
                    continue;
                }
                $food = $this->pickFresh($list, $seed + $k, $used);
                $realRole = ['oeufs' => 'proteines', 'viandes' => 'proteines', 'noix' => 'graisses', 'cereales_matin' => 'cereales',
                             'cereales_repas' => 'cereales'][$role] ?? $role;
                [$min, $max] = self::GRAMS[$realRole] ?? [50, 200];
                $grams = (int) max($min, min($max, round($target * $share / $food->getKcal() * 100 / 10) * 10));
                $parts[] = [$food, $grams];
                if ($k === 0 && count($list) > 1 && $alternative === '') {
                    // L'aliment suivant de la même liste, jamais le même que celui proposé
                    $pos = array_search($food, $list, true);
                    $other = $list[($pos + 1) % count($list)];
                    $alternative = sprintf($this->t['etsi_r_alt'], $other->getNomCourt($this->lang), $food->getNomCourt($this->lang));
                }
                break;
            }
        }
        // Le plat principal en premier dans le nom (protéine / féculent), les légumes et l'huile ensuite
        usort($parts, fn($x, $y) => $this->rank($x[0]) <=> $this->rank($y[0]));
        $names = array_map(fn($p) => $p[0]->getNomCourt($this->lang), array_filter($parts, fn($p) => !$this->isOil($p[0])));
        $kcal = 0.0;
        $prot = 0.0;
        $portions = [];
        foreach ($parts as [$food, $grams]) {
            $kcal += $food->getKcal() * $grams / 100;
            $prot += $food->getProteines() * $grams / 100;
            $portions[] = $this->isOil($food) ? sprintf($this->t['etsi_r_oil'], $food->getNomCourt($this->lang)) : $food->getNomCourt($this->lang) . ' ' . $grams . ' g';
        }
        return [
            'moment'      => $this->t['etsi_r_moment_' . $moment],
            'plat'        => $this->joinNames(array_values($names)),
            'portions'    => implode(' · ', $portions),
            'kcal'        => $showCalories ? (int) round($kcal) : 0,
            'proteines_g' => $showCalories ? (int) round($prot) : 0,
            'alternative' => $alternative,
        ];
    }

    private function pick(array $list, int $seed): ?AlimentModel
    {
        return $list ? $list[$seed % count($list)] : null;
    }

    /** Comme pick(), mais en évitant un aliment déjà servi le même jour (si la liste le permet) */
    private function pickFresh(array $list, int $seed, array &$used): ?AlimentModel
    {
        if (!$list) {
            return null;
        }
        for ($i = 0; $i < count($list); $i++) {
            $food = $list[($seed + $i) % count($list)];
            if (!in_array($food->getId(), $used, true)) {
                $used[] = $food->getId();
                return $food;
            }
        }
        return $this->pick($list, $seed);
    }

    private function rank(AlimentModel $f): int
    {
        return ['proteines' => 0, 'legumineuses' => 0, 'cereales' => 1, 'laitiers' => 1, 'legumes' => 2, 'fruits' => 3, 'graisses' => 4][$f->getCategorieRole()] ?? 5;
    }

    private function isOil(AlimentModel $f): bool
    {
        return $f->getCategorieRole() === 'graisses' && mb_stripos($f->getNom('fr'), 'huile') !== false;
    }

    /** « A, B et C » dans la langue de l'interface */
    private function joinNames(array $names): string
    {
        if (count($names) <= 1) {
            return $names[0] ?? '';
        }
        $last = array_pop($names);
        return implode($this->t['etsi_r_sep'], $names) . $this->t['etsi_r_and'] . $last;   // virgule arabe « ، » en arabe
    }

    /** Régime : végétalien (rien d'animal), végétarien (œufs et laitages), pescétarien (+ poisson) */
    private function dietAllows(AlimentModel $f, string $regime): bool
    {
        $role = $f->getCategorieRole();
        return match ($regime) {
            'vegetalien'  => !in_array($role, ['proteines', 'laitiers'], true),
            'vegetarien'  => $role !== 'proteines' || $f->estOeuf(),
            'pescetarien' => $role !== 'proteines' || $f->estOeuf() || $f->estPoisson(),
            default       => true,
        };
    }

    // ==============================================================
    // SPORT
    // ==============================================================

    private function sport(array $a): array
    {
        $count = max(0, min(7, (int) ($a['jours_sport'] ?? 0)));
        $duration = (int) ($a['duree_seance'] ?? 30) ?: 30;
        $level = in_array($a['niveau'] ?? '', array_keys(self::SETS), true) ? $a['niveau'] : 'debutant';
        $goal = $a['objectif'] ?? 'forme';
        $zones = $this->injuryZones((string) ($a['blessures'] ?? ''));
        $library = $this->library($a, $zones);
        $types = self::SESSION_TYPES[$goal] ?? self::SESSION_TYPES['forme'];
        $training = self::TRAINING_DAYS[$count];

        $days = [];
        $k = 0;
        for ($d = 0; $d < 7; $d++) {
            if (in_array($d, $training, true)) {
                $days[] = $this->session($types[$k % count($types)], $duration, $library, self::SETS[$level], $k) + ['jour' => $this->t['etsi_r_day_' . $d]];
                $k++;
            } else {
                $days[] = ['jour' => $this->t['etsi_r_day_' . $d], 'repos' => true, 'titre' => $this->t['etsi_r_rest_title'], 'duree_min' => 20,
                           'echauffement' => '', 'exercices' => [], 'retour_calme' => $this->t['etsi_r_rest_tip']];
            }
        }
        $principes = [$count > 0 ? sprintf($this->t['etsi_r_sport_1'], $count, $duration) : $this->t['etsi_r_sport_none'], $this->t['etsi_r_sport_2']];
        if ($zones) {
            $principes[] = $this->t['etsi_r_sport_injury'];
        }
        return ['principes' => $principes, 'jours' => $days,
                'progression' => [$this->t['etsi_r_prog_1'], $this->t['etsi_r_prog_2'], $this->t['etsi_r_prog_3']]];
    }

    /** Exercices possibles : équipement disponible et aucune zone blessée sollicitée */
    private function library(array $a, array $zones): array
    {
        $equipment = ['aucun'];
        $text = mb_strtolower((string) ($a['equipement'] ?? ''));
        if (preg_match('/halt|dumbbell|kettle|أثقال|ثقل/u', $text)) {
            $equipment[] = 'halteres';
        }
        if (preg_match('/[ée]last|band|مطاط/u', $text)) {
            $equipment[] = 'elastiques';
        }
        if (($a['salle'] ?? '') === 'oui') {
            $equipment[] = 'salle';
        }
        $library = [];
        foreach (require WHATIF_PATH . '/config/coach_exercices.php' as $key => $ex) {
            if (in_array($ex[1], $equipment, true) && !array_intersect($ex[2], $zones)) {
                $library[$ex[0]][] = $ex;
            }
        }
        return $library;
    }

    private function session(string $type, int $duration, array $library, array $sets, int $seed): array
    {
        [$series, $reps, $rest, $hold] = $sets;
        $main = max(5, $duration - 10);
        $exercises = [];
        if ($type === 'cardio' || $type === 'cardio_renfo') {
            // Effort régulier (marche, vélo…) pour la durée, efforts intenses (jumping jacks,
            // escaliers) seulement en courts intervalles : 5 fois 30 secondes
            $steady = array_values(array_filter($library['cardio'] ?? [], fn($ex) => $ex[3] === 'minutes'));
            $intense = array_values(array_filter($library['cardio'] ?? [], fn($ex) => $ex[3] === 'intervalles'));
            $cardioMinutes = $type === 'cardio' ? $main : max(5, intdiv($main, 3));
            $withIntervals = $intense && $cardioMinutes >= 20;
            if ($steady) {
                $minutes = $withIntervals ? $cardioMinutes - 5 : $cardioMinutes;
                $exercises[] = $this->exercise($steady[$seed % count($steady)], 1, sprintf($this->t['etsi_r_minutes'], $minutes), 0);
            }
            if ($withIntervals) {
                $exercises[] = $this->exercise($intense[$seed % count($intense)], 5, '30 s', 30);
            }
            if ($type === 'cardio_renfo') {
                $exercises = array_merge($exercises, $this->strength(['bas', 'haut', 'tronc'], max(5, $main - $cardioMinutes), $library, $sets, $seed));
            }
        } elseif ($type === 'mobilite') {
            foreach (array_slice($library['mobilite'] ?? [], 0, 4) as $ex) {
                $exercises[] = $this->exercise($ex, 2, '45 s', 15);
            }
        } else {
            $groups = ['haut' => ['haut', 'tronc', 'haut', 'haut', 'tronc', 'haut'], 'bas' => ['bas', 'tronc', 'bas', 'bas', 'tronc', 'bas'],
                       'complet' => ['bas', 'haut', 'tronc', 'bas', 'haut', 'tronc']][$type];
            $exercises = $this->strength($groups, $main, $library, $sets, $seed);
        }
        return ['repos' => false, 'titre' => $this->t['etsi_r_session_' . $type], 'duree_min' => $duration,
                'echauffement' => $this->t['etsi_r_warmup'], 'exercices' => $exercises, 'retour_calme' => $this->t['etsi_r_cooldown']];
    }

    /** Exercices de renforcement : environ un exercice par tranche de 6 minutes (3 à 6) */
    private function strength(array $groups, int $minutes, array $library, array $sets, int $seed): array
    {
        [$series, $reps, $rest, $hold] = $sets;
        $count = max(3, min(6, intdiv($minutes, 6)));
        $used = [];
        $exercises = [];
        for ($i = 0; $i < count($groups) && count($exercises) < $count; $i++) {
            $pool = $library[$groups[$i]] ?? ($library['tronc'] ?? ($library['mobilite'] ?? []));
            $pool = array_values(array_filter($pool, fn($ex) => !in_array($ex[4], $used, true)));
            if (!$pool) {
                continue;
            }
            $ex = $pool[($seed + $i) % count($pool)];
            $used[] = $ex[4];
            $exercises[] = $this->exercise($ex, $series, $ex[3] === 'temps' ? $hold . ' s' : $reps, $rest);
        }
        return $exercises;
    }

    private function exercise(array $ex, int $series, string $reps, int $rest): array
    {
        return ['nom' => $ex[4 + $this->langIndex], 'series' => $series, 'repetitions' => $reps, 'repos_s' => $rest,
                'consigne' => $ex[7 + $this->langIndex]];
    }

    private function injuryZones(string $text): array
    {
        $text = mb_strtolower($text);
        $zones = [];
        foreach (self::ZONES as $zone => $words) {
            foreach ($words as $w) {
                if ($text !== '' && str_contains($text, $w)) {
                    $zones[] = $zone;
                    break;
                }
            }
        }
        return $zones;
    }

    // ==============================================================
    // SOMMEIL, TABAC, HABITUDES, ÉTAPES, EXPLICATIONS
    // ==============================================================

    private function sommeil(array $est): array
    {
        $bed = CoachCalculator::minutes($est['coucher_conseille'] ?? '23:00');
        $routine = [
            sprintf($this->t['etsi_r_sleep_screens'], CoachCalculator::hhmm($bed - 60)),
            sprintf($this->t['etsi_r_sleep_dim'], CoachCalculator::hhmm($bed - 30)),
            sprintf($this->t['etsi_r_sleep_bed'], $est['coucher_conseille'] ?? ''),
            sprintf($this->t['etsi_r_sleep_wake'], $est['lever'] ?? ''),
        ];
        $tips = [$this->t['etsi_r_sleep_tip_1'], $this->t['etsi_r_sleep_tip_2'], $this->t['etsi_r_sleep_tip_3']];
        if (in_array('sommeil_court', (array) ($est['flags'] ?? []), true)) {
            array_unshift($tips, sprintf($this->t['etsi_r_sleep_short'], $this->num((float) $est['sommeil_actuel_h']), $this->num((float) $est['sommeil_cible_h'])));
        }
        return ['routine' => $routine, 'conseils' => $tips];
    }

    private function tabac(array $a, array $est): array
    {
        if (!in_array('fumeur', (array) ($est['flags'] ?? []), true)) {
            return ['concerne' => false, 'strategies' => [], 'orientation' => ''];
        }
        $strategies = [$this->t['etsi_r_tob_1'], $this->t['etsi_r_tob_2'], $this->t['etsi_r_tob_3'], $this->t['etsi_r_tob_4']];
        $cigs = (int) ($a['cigarettes'] ?? 0);
        if ($cigs > 0) {
            array_unshift($strategies, sprintf($this->t['etsi_r_tob_cut'], $cigs, max(0, $cigs - max(1, intdiv($cigs, 5)))));
        }
        return ['concerne' => true, 'strategies' => $strategies, 'orientation' => $this->t['etsi_r_tob_help']];
    }

    private function hydratation(array $est): array
    {
        if (!empty($est['eau_restriction'])) {
            return [$this->t['etsi_r_water_med']];
        }
        $tips = [$this->t['etsi_r_water_1'], $this->t['etsi_r_water_2'], $this->t['etsi_r_water_3']];
        if (($est['eau_actuelle_ml'] ?? 0) < ($est['eau_ml'] ?? 0)) {
            array_unshift($tips, sprintf($this->t['etsi_r_water_more'], $this->num(($est['eau_actuelle_ml'] ?? 0) / 1000), $this->num(($est['eau_ml'] ?? 0) / 1000)));
        }
        return $tips;
    }

    private function habitudes(array $est): array
    {
        $tips = [$this->t['etsi_r_habit_1'], $this->t['etsi_r_habit_2'], $this->t['etsi_r_habit_3']];
        if (in_array('sedentaire', (array) ($est['flags'] ?? []), true)) {
            array_unshift($tips, $this->t['etsi_r_habit_sit']);
        }
        return $tips;
    }

    /** Étapes semaine par semaine : démarrage, thèmes qui alternent, bilan toutes les 4 semaines et à la fin */
    private function semaines(array $a, array $est, int $weeks): array
    {
        $sport = (int) ($a['jours_sport'] ?? 0);
        $water = empty($est['eau_restriction']) ? $this->num(($est['eau_ml'] ?? 2000) / 1000) : null;
        $themes = [
            ['etsi_r_w_meals', []], ['etsi_r_w_sleep', [$est['coucher_conseille'] ?? '']],
            [$sport > 0 ? 'etsi_r_w_sport' : 'etsi_r_w_walk', [$sport]], ['etsi_r_w_veg', []],
            ['etsi_r_w_sugar', []], ['etsi_r_w_more', []],
        ];
        $list = [];
        for ($w = 1; $w <= $weeks; $w++) {
            if ($w === 1) {
                $key = $water !== null ? 'etsi_r_w_start' : 'etsi_r_w_start_med';
                $params = [$water];
            } elseif ($w === $weeks || $w % 4 === 0) {
                $key = 'etsi_r_w_review';
                $params = [];
            } else {
                [$key, $params] = $themes[($w - 2) % count($themes)];
            }
            $list[] = ['semaine' => $w, 'objectif' => vsprintf($this->t[$key], $params), 'focus' => $this->t[$key . '_focus']];
        }
        return $list;
    }

    private function explications(array $est): array
    {
        $list = [];
        if (!empty($est['show_calories'])) {
            $list[] = sprintf($this->t['etsi_r_exp_energy'], (int) $est['bmr'], (int) $est['tdee']);
            $list[] = sprintf($this->t['etsi_r_exp_target_' . ($est['objectif_effectif'] ?? 'forme')], (int) $est['kcal']);
            $list[] = sprintf($this->t['etsi_r_exp_macros'], (int) $est['proteines_g'], (int) $est['glucides_g'], (int) $est['lipides_g']);
        } else {
            $list[] = $this->t['etsi_r_exp_no_cal'];
        }
        $list[] = !empty($est['eau_restriction']) ? $this->t['etsi_r_water_med'] : sprintf($this->t['etsi_r_exp_water'], $this->num(($est['eau_ml'] ?? 0) / 1000));
        $list[] = sprintf($this->t['etsi_r_exp_sleep'], (int) ($est['sommeil_min_h'] ?? 7), (int) ($est['sommeil_max_h'] ?? 9));
        $list[] = $this->t['etsi_r_exp_rules'];
        return $list;
    }

    private function precautions(array $a, array $est): array
    {
        $list = [];
        foreach (['mineur', 'grossesse', 'tca', 'maladie', 'medicaments', 'blessure', 'imc_bas', 'imc_eleve'] as $flag) {
            if (in_array($flag, (array) ($est['flags'] ?? []), true)) {
                $list[] = $this->t['etsi_r_flag_' . $flag];
            }
        }
        if (!empty($est['eau_restriction'])) {
            $list[] = $this->t['etsi_r_water_med'];
        }
        return $list;
    }

    private function num(float $v): string
    {
        return rtrim(rtrim(number_format($v, 1, $this->lang === 'fr' ? ',' : '.', ''), '0'), ',.');
    }
}
