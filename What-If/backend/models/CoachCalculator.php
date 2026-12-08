<?php
/**
 * What-If/backend/models/CoachCalculator.php
 * Estimations du Coach IA, calculées en PHP (et non par l'IA) pour qu'elles soient exactes,
 * expliquées et identiques à chaque fois. L'IA reçoit ces chiffres et construit le programme
 * autour d'eux. Ce sont des ESTIMATIONS de bien-être, jamais un diagnostic.
 *
 *  - Métabolisme de base : formule de Mifflin-St Jeor ; besoins = base x facteur d'activité.
 *  - Objectif calorique prudent : déficit de 20 % au plus (500 kcal max) pour une perte de poids,
 *    jamais sous le métabolisme de base ni sous un minimum ; surplus de 10 % (300 kcal max)
 *    pour la prise de muscle.
 *  - Protéines selon l'objectif (g/kg), lipides 28 % des calories, glucides = le reste.
 *  - Eau : 33 ml/kg (30 avant 18 ans), plus l'entraînement, la chaleur, la grossesse.
 *  - Sommeil : durée recommandée selon l'âge, heure de coucher conseillée.
 *
 * Garde-fous : pas de chiffres caloriques pour un mineur, une grossesse / un allaitement ou un
 * trouble du comportement alimentaire ; pas de perte de poids si l'IMC est déjà bas ; pas
 * d'objectif d'eau si une maladie du rein ou du cœur est signalée (avis médical).
 */
class CoachCalculator
{
    private const ACTIVITY = ['sedentaire' => 1.2, 'legere' => 1.375, 'moderee' => 1.55, 'intense' => 1.725];
    private const PROTEIN_PER_KG = ['perte' => 1.6, 'muscle' => 1.8, 'maintien' => 1.2, 'forme' => 1.4];
    private const KCAL_FLOOR = ['femme' => 1200, 'homme' => 1500, 'autre' => 1350];
    /** Mots qui signalent une restriction d'eau possible (rein, cœur) en français, anglais et arabe */
    private const WATER_RISK_WORDS = ['rein', 'rénal', 'renal', 'dialyse', 'cardiaque', 'insuffisance', 'kidney', 'heart',
                                      'cardiac', 'dialysis', 'كلى', 'كلية', 'قلب', 'غسيل'];

    /**
     * @param array $a réponses du questionnaire (chaînes normalisées)
     * @return array estimations, horaires et drapeaux de précaution
     */
    public static function estimate(array $a): array
    {
        $age = (int) ($a['age'] ?? 30);
        $genre = in_array($a['genre'] ?? '', ['femme', 'homme'], true) ? $a['genre'] : 'autre';
        $poids = (float) ($a['poids'] ?? 70);
        $taille = (int) ($a['taille'] ?? 170);
        $objectif = $a['objectif'] ?? 'forme';
        $activite = $a['activite'] ?? 'legere';

        $m = $taille / 100;
        $imc = round($poids / ($m * $m), 1);

        $flags = [];
        if ($age < 18) { $flags[] = 'mineur'; }
        if (in_array($a['grossesse'] ?? 'non', ['enceinte', 'allaitement'], true)) { $flags[] = 'grossesse'; }
        if (in_array($a['tca'] ?? 'non', ['oui', 'sans_reponse'], true)) { $flags[] = 'tca'; }
        if (($a['maladies'] ?? '') !== '') { $flags[] = 'maladie'; }
        if (($a['medicaments'] ?? '') !== '') { $flags[] = 'medicaments'; }
        if (($a['blessures'] ?? '') !== '') { $flags[] = 'blessure'; }
        if ($imc < 18.5) { $flags[] = 'imc_bas'; }
        if ($imc >= 30) { $flags[] = 'imc_eleve'; }
        if (in_array($a['tabac'] ?? 'non', ['occasionnel', 'quotidien', 'chicha'], true)) { $flags[] = 'fumeur'; }
        if ($activite === 'sedentaire' || (int) ($a['assis'] ?? 0) >= 8) { $flags[] = 'sedentaire'; }

        // Perte de poids refusée si l'IMC est déjà bas, ou pour un mineur / une grossesse / un TCA
        $objectifEffectif = $objectif;
        if ($objectif === 'perte' && (in_array('imc_bas', $flags, true) || in_array('mineur', $flags, true)
                || in_array('grossesse', $flags, true) || in_array('tca', $flags, true))) {
            $objectifEffectif = 'maintien';
            $flags[] = 'objectif_ajuste';
        }

        // Énergie (Mifflin-St Jeor)
        $base = 10 * $poids + 6.25 * $taille - 5 * $age + ['homme' => 5, 'femme' => -161, 'autre' => -78][$genre];
        $bmr = (int) round($base);
        $tdee = (int) round($base * (self::ACTIVITY[$activite] ?? 1.375));
        $kcal = $tdee;
        if ($objectifEffectif === 'perte') {
            $kcal = max($tdee - (int) min(500, round($tdee * 0.2)), $bmr, self::KCAL_FLOOR[$genre]);
        } elseif ($objectifEffectif === 'muscle') {
            $kcal = $tdee + (int) min(300, round($tdee * 0.1));
        }
        $kcal = (int) (round($kcal / 10) * 10);

        // Macros : protéines sur un poids de référence plafonné (IMC 27) en cas d'IMC élevé
        $poidsRef = $imc > 30 ? 27 * $m * $m : $poids;
        $proteines = (int) round((self::PROTEIN_PER_KG[$objectifEffectif] ?? 1.4) * $poidsRef);
        $lipides = (int) round($kcal * 0.28 / 9);
        $glucides = (int) max(100, round(($kcal - $proteines * 4 - $lipides * 9) / 4));

        $showCalories = !array_intersect(['mineur', 'grossesse', 'tca'], $flags);

        // Eau (ml / jour), restriction possible : avis médical
        $maladies = mb_strtolower(($a['maladies'] ?? '') . ' ' . ($a['medicaments'] ?? ''));
        $eauRestriction = false;
        foreach (self::WATER_RISK_WORDS as $word) {
            if ($word !== '' && str_contains($maladies, $word)) {
                $eauRestriction = true;
                break;
            }
        }
        $joursSport = (int) ($a['jours_sport'] ?? 0);
        $dureeSeance = (int) ($a['duree_seance'] ?? 0);
        $eauBase = $poids * ($age < 18 ? 30 : 33);
        if (($a['climat'] ?? '') === 'chaud') { $eauBase += 500; }
        if (($a['grossesse'] ?? '') === 'enceinte') { $eauBase += 300; }
        if (($a['grossesse'] ?? '') === 'allaitement') { $eauBase += 700; }
        $eauMl = (int) (round(min(4000, max(1500, $eauBase)) / 50) * 50);
        $eauSport = $joursSport > 0 ? (int) (round($dureeSeance / 60 * 500 / 50) * 50) : 0;

        // Sommeil : durée actuelle, durée conseillée selon l'âge, coucher conseillé
        $lever = self::minutes($a['lever'] ?? '07:00');
        $coucher = self::minutes($a['coucher'] ?? '23:00');
        $sommeilActuel = round((($lever - $coucher + 1440) % 1440) / 60, 1);
        [$min, $max] = $age < 18 ? [8, 10] : ($age >= 65 ? [7, 8] : [7, 9]);
        $cible = $sommeilActuel >= $min && $sommeilActuel <= $max ? $sommeilActuel : ($sommeilActuel < $min ? $min + 0.5 : $max);
        $coucherConseille = (int) (round((($lever - (int) round($cible * 60) - 15) + 1440) % 1440 / 15) * 15) % 1440;
        if ($sommeilActuel < $min) { $flags[] = 'sommeil_court'; }

        // Répartition de l'eau dans la journée : 8 prises entre le lever et 1 h 30 avant le coucher
        $horaires = [];
        if (!$eauRestriction) {
            $start = $lever + 30;
            $end = $coucher - 90;
            if ($end <= $start) { $end += 1440; }
            $parts = 8;
            $dose = (int) (round($eauMl / $parts / 50) * 50);
            for ($i = 0; $i < $parts; $i++) {
                $t = (int) (round(($start + ($end - $start) * $i / ($parts - 1)) / 15) * 15) % 1440;
                $horaires[] = ['heure' => self::hhmm($t), 'ml' => $dose];
            }
        }

        return [
            'imc'               => $imc,
            'bmr'               => $bmr,
            'tdee'              => $tdee,
            'objectif'          => $objectif,
            'objectif_effectif' => $objectifEffectif,
            'show_calories'     => $showCalories,
            'kcal'              => $showCalories ? $kcal : null,
            'proteines_g'       => $showCalories ? $proteines : null,
            'glucides_g'        => $showCalories ? $glucides : null,
            'lipides_g'         => $showCalories ? $lipides : null,
            'eau_restriction'   => $eauRestriction,
            'eau_ml'            => $eauRestriction ? null : $eauMl,
            'eau_sport_ml'      => $eauRestriction ? null : $eauSport,
            'eau_actuelle_ml'   => (int) round((float) ($a['eau'] ?? 0) * 1000),
            'hydratation'       => $horaires,
            'sommeil_actuel_h'  => $sommeilActuel,
            'sommeil_min_h'     => $min,
            'sommeil_max_h'     => $max,
            'sommeil_cible_h'   => $cible,
            'coucher_conseille' => self::hhmm($coucherConseille),
            'lever'             => self::hhmm($lever),
            'flags'             => array_values(array_unique($flags)),
        ];
    }

    /** "23:30" -> 1410 minutes depuis minuit */
    public static function minutes(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm . ':0'));
        return ($h % 24) * 60 + ($m % 60);
    }

    public static function hhmm(int $minutes): string
    {
        $minutes = (($minutes % 1440) + 1440) % 1440;
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
