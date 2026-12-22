<?php
/**
 * models/RepasIngredients.php
 * Ingrédients d'un repas du programme bien-être, avec leur photo, pour l'animation « Voir détails »
 * (views/front/etsi/etsi_repas.php, assets/front/js/etsi-repas.js).
 *
 * Un programme garde chaque repas en texte (« Lentilles 200 g · Tomate 200 g · Huile d'olive : 1 cuillère à soupe »
 * avec les règles, texte libre avec Gemini), en français, en anglais ou en arabe. Cette classe découpe ce texte et
 * cherche la photo de chaque ingrédient dans config/etsi_photos.php : les programmes déjà enregistrés sont donc
 * animés eux aussi, sans changement dans la base. Rien n'est recalculé : calories et protéines restent celles du repas.
 * Un ingrédient inconnu garde son nom et sa quantité, sans photo (photo = null).
 */
final class RepasIngredients
{
    /** Au-delà, l'animation deviendrait illisible */
    private const MAX = 10;
    private const DOSSIER = 'assets/front/images/aliments/';

    /** Mesures placées avant ou après le nom de l'ingrédient */
    private const UNITES = 'kg|g|gr|grammes?|grams?|mg|ml|cl|l|litres?|liters?|c\.\s?(?:à|a)\s?(?:soupe|s\.?|café|cafe|c\.?)'
        . '|cuill[èe]res? (?:à|a) (?:soupe|café|cafe)|cuill[èe]res?|tablespoons?|teaspoons?|tbsp\.?|tsp\.?|tranches?|slices?|verres?|glass(?:es)?|bols?|bowls?'
        . '|assiettes?|plates?|poign[ée]es?|handfuls?|pots?|tasses?|cups?|portions?|servings?|bo[îi]tes?|cans?|filets?|fillets?|morceaux?|pieces?|pi[èe]ces?'
        . '|غ|غرام(?:ا|ات)?|غم|كغ|مل|ل|ملعقة كبيرة|ملعقة صغيرة|ملاعق كبيرة|ملاعق صغيرة|ملعقة|ملاعق|شريحة|شرائح|كوب|أكواب|كأس|صحن|حفنة|علبة|قطعة|قطع|وعاء|طبق';

    private static ?array $photos = null;

    /**
     * Ingrédients d'un repas, dans l'ordre du texte.
     * @param array $meal repas du programme (ProgrammeGenerator::schema : plat, portions…)
     * @return array<int, array{nom: string, quantite: string, photo: ?string, type: string}>
     */
    public static function duRepas(array $meal): array
    {
        $items = self::lire((string) ($meal['portions'] ?? ''));
        // Portions sans aliment reconnu (« 1 assiette ») : le nom du plat en dit plus
        if (!array_filter($items, fn(array $i): bool => $i['photo'] !== null)) {
            $dish = self::lire((string) ($meal['plat'] ?? ''));
            if (!$items || array_filter($dish, fn(array $i): bool => $i['photo'] !== null)) {
                $items = $dish;
            }
        }
        return array_slice($items, 0, self::MAX);
    }

    private static function lire(string $text): array
    {
        $items = [];
        $seen = [];
        foreach (self::decouper($text) as $part) {
            [$name, $quantity] = self::nomEtQuantite($part);
            if ($name === '') {
                continue;
            }
            $slug = self::photoDe($name);
            $key = $slug ?? self::normaliser($name);
            if (isset($seen[$key])) {
                continue;   // le même ingrédient cité deux fois ne vole pas deux fois vers l'assiette
            }
            $seen[$key] = true;
            $items[] = [
                'nom'      => mb_strtoupper(mb_substr($name, 0, 1)) . mb_substr($name, 1),
                'quantite' => $quantity,
                'photo'    => $slug !== null ? self::DOSSIER . $slug . '.webp' : null,
                'type'     => $slug !== null ? self::photos()[$slug]['type'] : '',
            ];
        }
        return $items;
    }

    /** Un morceau de texte par ingrédient ; les virgules des nombres (1,5) et des parenthèses ne coupent pas */
    private static function decouper(string $text): array
    {
        $parts = preg_split('/(?:\s*[·•;+\n،]\s*|,(?!\d)\s*)(?![^()]*\))/u', $text) ?: [];
        $out = [];
        foreach ($parts as $part) {
            // « tomates et concombres » : deux ingrédients, seulement si chacun a sa propre photo
            $halves = preg_split('/\s+(?:et|and|avec|with|aux?|مع)\s+|\s+و(?=\p{Arabic})/u', $part) ?: [];
            $slugs = array_map([self::class, 'photoDe'], $halves);
            if (count($halves) > 1 && !in_array(null, $slugs, true) && count(array_unique($slugs)) === count($slugs)) {
                array_push($out, ...$halves);
            } else {
                $out[] = $part;
            }
        }
        return array_values(array_filter(array_map(fn(string $p): string => trim($p, " \t\n\r.:-"), $out), 'strlen'));
    }

    /** @return array{0: string, 1: string} nom de l'ingrédient, quantité telle qu'elle est écrite (ou '') */
    private static function nomEtQuantite(string $part): array
    {
        $number = '(?:\d+(?:[.,\/]\d+)?|[½¼¾])(?:\s?[-–]\s?\d+)?';
        // « Huile d'olive : 1 cuillère à soupe », ou « Bol : 40 g de flocons » quand l'aliment est après les deux-points
        if (preg_match('/^([^:]+?)\s*:\s*(.+)$/u', $part, $m)) {
            if (self::photoDe($m[1]) === null && self::photoDe($m[2]) !== null) {
                return self::nomEtQuantite($m[2]);
            }
            return [$m[1], $m[2]];
        }
        // « 150 g de poulet », « 2 œufs », « 1 tranche de pain complet (40 g) »
        if (preg_match('/^(' . $number . '(?:\s*(?:' . self::UNITES . ')(?![\p{L}]))?)\s*(?:de\s+|d[\'’]|of\s+|من\s+)?(\p{L}.*)$/ui', $part, $m)) {
            $quantity = trim($m[1]);
            if (preg_match('/^(.+?)\s*\(([^()]*\d[^()]*)\)$/u', $m[2], $n)) {
                return [$n[1], $quantity . ' (' . $n[2] . ')'];
            }
            return [$m[2], $quantity];
        }
        // « Poulet (150 g) », « Tomate 200 g »
        if (preg_match('/^(.+?)\s*\(([^()]*\d[^()]*)\)$/u', $part, $m)
                || preg_match('/^(\p{L}.*?)\s+(' . $number . '\s*(?:' . self::UNITES . ')(?![\p{L}]).*)$/ui', $part, $m)) {
            return [$m[1], $m[2]];
        }
        return [$part, ''];
    }

    /**
     * Nom de fichier (sans extension) de la photo qui correspond au texte, ou null.
     * Le premier aliment cité l'emporte, puis l'expression la plus longue : « pomme de terre » n'est pas une pomme.
     */
    public static function photoDe(string $text): ?string
    {
        $text = self::normaliser($text);
        $best = null;
        foreach (self::photos() as $slug => $photo) {
            foreach ($photo['mots'] as $word) {
                $w = preg_quote(self::normaliser($word), '/');
                $pattern = preg_match('/\p{Arabic}/u', $word)
                    ? '/(?<!\p{L})(?:و|ب|ل)?(?:ال|لل)?' . str_replace(' ', ' (?:ال)?', $w) . '(?:ات)?(?!\p{L})/u'
                    : '/(?<!\p{L})' . $w . '(?:s|x|es)?(?!\p{L})/u';
                if (preg_match($pattern, $text, $m, PREG_OFFSET_CAPTURE)) {
                    $rank = [$m[0][1], -strlen($m[0][0])];
                    if ($best === null || $rank < $best[0]) {
                        $best = [$rank, $slug];
                    }
                }
            }
        }
        // Sans fichier (« lait d'amande », volontairement sans photo) : pas d'image plutôt qu'une image fausse
        return $best !== null && self::photos()[$best[1]]['present'] ? $best[1] : null;
    }

    /** Minuscules, sans accents ; en arabe, sans voyelles et avec une seule forme d'alif, de ya et de ta marbouta */
    private static function normaliser(string $s): string
    {
        $s = ProgrammeGenerator::normalize(mb_strtolower($s));
        $s = strtr($s, ['œ' => 'oe', '’' => "'", 'أ' => 'ا', 'إ' => 'ا', 'آ' => 'ا', 'ى' => 'ي', 'ة' => 'ه']);
        return preg_replace(['/[\x{064B}-\x{0652}\x{0640}]/u', '/\s+/u'], ['', ' '], $s);
    }

    private static function photos(): array
    {
        if (self::$photos === null) {
            self::$photos = require LABTRACK_PATH . '/config/etsi_photos.php';
            foreach (self::$photos as $slug => $photo) {
                self::$photos[$slug] = $photo + ['type' => '', 'auteur' => '', 'licence' => '', 'source' => ''];
                self::$photos[$slug]['present'] = is_file(LABTRACK_PATH . '/' . self::DOSSIER . $slug . '.webp');
            }
        }
        return self::$photos;
    }
}
