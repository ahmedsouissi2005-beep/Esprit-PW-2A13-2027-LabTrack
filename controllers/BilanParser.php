<?php
/**
 * controllers/BilanParser.php
 * Lecteur de compte rendu de laboratoire (module Analyses, Ismail).
 *
 * Le patient colle le texte de son bilan (copié depuis le PDF du laboratoire, ou tapé) ;
 * le lecteur y retrouve, ligne par ligne :
 *   - les analyses du catalogue (config/analytes.php), par leurs noms habituels ;
 *   - la valeur (virgule ou point décimal, milliers séparés par des espaces : "250 000") ;
 *   - l'unité ("g/L", "/mm3", "%") ;
 *   - la plage normale imprimée ("0,70 - 1,10", "< 5", "> 30"). Sans plage imprimée, celle du
 *     catalogue est reprise si l'unité est la même ;
 *   - les autres lignes "Nom  valeur  unité  min - max" (analyse hors catalogue) ;
 *   - la date du prélèvement et le nom du laboratoire.
 * Rien n'est enregistré ici : le résultat est montré au patient, qui vérifie et corrige avant
 * d'enregistrer. Classe sans base de données : elle se teste seule.
 */
class BilanParser
{
    /** Un nombre : "1,34", "0.7", "250 000", "7500" */
    private const NUM = '(?:\d{1,3}(?: \d{3})+|\d+)(?:[.,]\d+)?';

    /** Unités reconnues (écrites en minuscules sans accents) => forme affichée */
    public const UNITS = [
        'g/l' => 'g/L', 'mg/l' => 'mg/L', 'g/dl' => 'g/dL', 'mg/dl' => 'mg/dL', 'ng/ml' => 'ng/mL', 'pg/ml' => 'pg/mL',
        'mui/l' => 'mUI/L', 'µui/ml' => 'mUI/L', 'uui/ml' => 'mUI/L', 'ui/l' => 'UI/L', 'u/l' => 'UI/L',
        'mmol/l' => 'mmol/L', 'µmol/l' => 'µmol/L', 'umol/l' => 'µmol/L', '%' => '%',
        '/mm3' => '/mm³', '/mm³' => '/mm³', 'elements/mm3' => '/mm³', 'mm3' => '/mm³',
    ];

    private array $catalog;
    /** [alias normalisé, code], du plus long au plus court ("hemoglobine glyquee" avant "hemoglobine") */
    private array $aliases = [];

    public function __construct(array $catalog)
    {
        $this->catalog = $catalog;
        foreach ($catalog as $code => $a) {
            foreach ($a['aliases'] as $alias) {
                $this->aliases[] = [$alias, $code];
            }
        }
        usort($this->aliases, fn(array $x, array $y): int => mb_strlen($y[0]) <=> mb_strlen($x[0]));
    }

    /** Minuscules, sans accents, espaces simples (µ et ³ gardés pour les unités) */
    public static function normalize(string $s): string
    {
        $s = mb_strtolower($s, 'UTF-8');
        $s = strtr($s, [
            'à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
            'î' => 'i', 'ï' => 'i', 'í' => 'i', 'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ù' => 'u', 'û' => 'u',
            'ü' => 'u', 'ú' => 'u', 'ç' => 'c', 'œ' => 'oe', '–' => '-', '—' => '-', "\u{00A0}" => ' ',
            "\u{202F}" => ' ', "\t" => ' ', '≤' => '<', '≥' => '>',
        ]);
        return trim((string) preg_replace('/ {2,}/', ' ', $s));
    }

    /** "1,34" -> 1.34 ; "250 000" -> 250000 */
    public static function toFloat(string $n): float
    {
        return (float) str_replace([' ', ','], ['', '.'], $n);
    }

    /** Unité lue -> forme affichée ("G/L" -> "g/L"), ou telle quelle si elle ressemble à une unité */
    public static function unit(string $u): string
    {
        $k = self::normalize($u);
        if (isset(self::UNITS[$k])) {
            return self::UNITS[$k];
        }
        return preg_match('~[/%]~', $k) ? mb_substr($u, 0, 20) : '';
    }

    /**
     * Lit un compte rendu. Renvoie :
     *   date (Y-m-d ou null), labo (texte ou ''), results (liste), unread (lignes avec un nombre non comprises)
     * Chaque résultat : code (ou null), nom, valeur, unite, ref_min, ref_max, ref_source ('bilan' | 'catalogue' | ''),
     *                   check (true si l'unité diffère de celle du catalogue : plage à vérifier)
     */
    public function parse(string $text, ?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $lines = preg_split('/\R/u', mb_substr($text, 0, 20000)) ?: [];
        $out = ['date' => null, 'labo' => '', 'results' => [], 'unread' => []];
        $seen = [];
        $dateFallback = null;

        foreach ($lines as $orig) {
            $orig = trim((string) preg_replace('/\s+/u', ' ', $orig));
            if ($orig === '') {
                continue;
            }
            $line = self::normalize($orig);

            // Laboratoire et date du prélèvement
            if ($out['labo'] === '' && preg_match('/\blabo(?:ratoire)?\b/', $line) && !preg_match('/\d+[.,]\d+/', $line)) {
                $out['labo'] = mb_substr(trim((string) preg_replace('/^(?:laboratoire|labo)\s*:\s*/iu', '', $orig)), 0, 120);
                continue;
            }
            if (($d = self::findDate($line, $today)) !== null) {
                if ($out['date'] === null && preg_match('/prelev|date|edite|le /', $line)) {
                    $out['date'] = $d;
                }
                $dateFallback ??= $d;
                if (!preg_match('/[a-z]{4,}.*\d+[.,]\d+/', $line)) {
                    continue; // ligne d'en-tête (date seule), pas un résultat
                }
            }

            $r = $this->parseCatalogLine($line) ?? $this->parseOtherLine($line, $orig);
            if ($r === null) {
                if (preg_match('/[a-z]{3,}.*\d/', $line) && count($out['unread']) < 15) {
                    $out['unread'][] = mb_substr($orig, 0, 120);
                }
                continue;
            }
            $key = $r['code'] ?? self::normalize($r['nom']);
            if (isset($seen[$key])) {
                continue; // même analyse écrite deux fois (ex. valeur en g/L puis en mmol/L) : on garde la 1re
            }
            $seen[$key] = true;
            $out['results'][] = $r;
        }
        $out['date'] ??= $dateFallback;
        return $out;
    }

    /** Une ligne qui commence par (ou contient) un nom du catalogue suivi d'une valeur */
    private function parseCatalogLine(string $line): ?array
    {
        foreach ($this->aliases as [$alias, $code]) {
            $re = '/(?<![a-z0-9])' . preg_quote($alias, '/') . '(?![a-z0-9])/u';
            if (!preg_match($re, $line, $m, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            $rest = substr($line, $m[0][1] + strlen($m[0][0]));
            $v = self::valueUnitRange($rest);
            if ($v === null) {
                return null; // le nom est là, mais pas de valeur lisible : ligne de titre
            }
            $a = $this->catalog[$code];
            $r = ['code' => $code, 'nom' => $a['label'], 'valeur' => $v['valeur'], 'unite' => $v['unite'],
                  'ref_min' => $v['min'], 'ref_max' => $v['max'], 'ref_source' => $v['min'] !== null || $v['max'] !== null ? 'bilan' : '', 'check' => false];
            $sameUnit = $r['unite'] === '' || mb_strtolower($r['unite']) === mb_strtolower($a['unit']);
            if ($r['unite'] === '') {
                $r['unite'] = $a['unit'];
            }
            if ($r['ref_source'] === '') {
                if ($sameUnit) {
                    $r['ref_min'] = (float) $a['min'];
                    $r['ref_max'] = (float) $a['max'];
                    $r['ref_source'] = 'catalogue';
                } else {
                    $r['check'] = true; // autre unité que celle du catalogue : plage à recopier depuis le bilan
                }
            }
            return $r;
        }
        return null;
    }

    /** Ligne hors catalogue : "Nom ... valeur unité min - max" (unité ET plage obligatoires, pour éviter les erreurs) */
    private function parseOtherLine(string $line, string $orig): ?array
    {
        $num = self::NUM;
        if (!preg_match('/^([a-z][a-z0-9 \'()\-]{1,48}?)\s*[:.]*\s+(?:[<>]\s*)?(' . $num . ')\s*([a-zµ%\/³][a-zµ%\/³0-9.]*)\s+\(?\s*(' . $num . ')\s*(?:-|a)\s*(' . $num . ')/u', $line, $m)) {
            return null;
        }
        $unit = self::unit($m[3]);
        if ($unit === '') {
            return null;
        }
        $nom = preg_match('/^([^\d:.(<>]+)/u', $orig, $n) ? trim($n[1]) : '';
        if (mb_strlen($nom) < 2) {
            return null;
        }
        $min = self::toFloat($m[4]);
        $max = self::toFloat($m[5]);
        if ($min >= $max) {
            return null;
        }
        return ['code' => null, 'nom' => mb_substr(mb_strtoupper(mb_substr($nom, 0, 1)) . mb_substr($nom, 1), 0, 120),
                'valeur' => self::toFloat($m[2]), 'unite' => $unit, 'ref_min' => $min, 'ref_max' => $max, 'ref_source' => 'bilan', 'check' => false];
    }

    /**
     * Ce qui suit le nom : séparateurs (" : ", "......", "(sang veineux)"), valeur, unité, plage.
     * null si la valeur n'est pas juste après le nom.
     */
    public static function valueUnitRange(string $rest): ?array
    {
        $num = self::NUM;
        if (!preg_match('/^\s*(?:\([^)]{0,40}\)\s*)?[:.=…\s]*(?:[<>]\s*)?(' . $num . ')\s*([a-zµ%\/³][a-zµ%\/³0-9.]*)?(.*)$/u', $rest, $m)) {
            return null;
        }
        $unit = isset($m[2]) && $m[2] !== '' ? self::unit($m[2]) : '';
        $tail = $unit === '' && isset($m[2]) ? $m[2] . ($m[3] ?? '') : ($m[3] ?? '');
        $min = $max = null;
        if (preg_match('/(' . $num . ')\s*(?:-|a|au)\s*(' . $num . ')/u', $tail, $r)) {
            $min = self::toFloat($r[1]);
            $max = self::toFloat($r[2]);
            if ($min >= $max) {
                $min = $max = null;
            }
        } elseif (preg_match('/(?:<|inf(?:erieur)?e?\.? a)\s*(' . $num . ')/u', $tail, $r)) {
            $max = self::toFloat($r[1]);
            $min = 0.0;
        } elseif (preg_match('/(?:>|sup(?:erieur)?e?\.? a)\s*(' . $num . ')/u', $tail, $r)) {
            $min = self::toFloat($r[1]);
        }
        return ['valeur' => self::toFloat($m[1]), 'unite' => $unit, 'min' => $min, 'max' => $max];
    }

    /** Première date jj/mm/aaaa (ou jj-mm-aaaa, jj.mm.aaaa) valide et pas dans le futur */
    public static function findDate(string $line, string $today): ?string
    {
        if (!preg_match_all('/(?<!\d)(\d{1,2})[\/.\-](\d{1,2})[\/.\-](\d{4})(?!\d)/', $line, $all, PREG_SET_ORDER)) {
            return null;
        }
        foreach ($all as $m) {
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            if ($y >= 1900 && checkdate($mo, $d, $y)) {
                $iso = sprintf('%04d-%02d-%02d', $y, $mo, $d);
                if ($iso <= $today) {
                    return $iso;
                }
            }
        }
        return null;
    }
}
