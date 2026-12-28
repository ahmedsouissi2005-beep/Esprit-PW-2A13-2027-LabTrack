<?php
/**
 * tests/etsi/repas_ingredients_test.php - ingrédients et photos de « Voir détails » (RepasIngredients), sans base de données.
 *
 * 1. Photos : fichier, licence et source présents pour chaque aliment, poids raisonnable.
 * 2. Programmes des règles, dans les 3 langues, pour chaque régime et de 2 à 6 repas : chaque ingrédient est lu avec
 *    sa quantité et la photo de l'aliment du catalogue ; aucun n'est oublié.
 * 3. Textes libres : quantités avant ou après le nom, parenthèses, nombres à virgule, aliments inconnus, faux amis.
 *
 * Lancer : php tests/etsi/repas_ingredients_test.php
 */
declare(strict_types=1);
require __DIR__ . '/lib.php';

$slug = fn(array $i): string => $i['photo'] === null ? '-' : basename($i['photo'], '.webp');

// ================= 1. Photos =================
echo "--- Photos des aliments ---\n";
$photos = array_filter(require WI_TESTS_ROOT . '/config/etsi_photos.php', fn(array $p): bool => isset($p['source']));
$dir = WI_TESTS_ROOT . '/assets/front/images/aliments';
$bad = [];
foreach ($photos as $name => $p) {
    $size = is_file("$dir/$name.webp") ? getimagesize("$dir/$name.webp") : false;
    if (!$size || $size['mime'] !== 'image/webp' || $size[0] !== $size[1] || filesize("$dir/$name.webp") > 60 * 1024) {
        $bad[] = "$name (fichier)";
    }
    if (trim($p['auteur']) === '' || trim($p['licence']) === '' || !str_starts_with($p['source'], 'https://')) {
        $bad[] = "$name (source)";
    }
}
check(count($photos) . ' photos WebP carrées de moins de 60 Ko, avec auteur, licence et source', !$bad, implode(', ', $bad));
$orphans = array_diff(array_map(fn(string $f): string => basename($f, '.webp'), glob("$dir/*") ?: []), array_keys($photos));
check('aucun fichier sans fiche dans config/etsi_photos.php', !$orphans, implode(', ', $orphans));

// ================= 2. Programmes des règles =================
echo "\n--- Programmes des règles ---\n";
$seed = require WI_TESTS_ROOT . '/database/seeds/catalogue_depart.php';
$foods = [];
foreach ($seed['aliments'] as $n => [$role, $fr, $ar, $en, $kcal, $prot, $g, $l]) {
    $foods[] = AlimentModel::fromArray(['id' => $n + 1, 'categorie_id' => 1, 'categorie_role' => $role, 'nom_fr' => $fr, 'nom_ar' => $ar,
        'nom_en' => $en, 'kcal' => $kcal, 'proteines' => $prot, 'glucides' => $g, 'lipides' => $l, 'allergenes' => $seed['aliments'][$n][9]]);
}
foreach (['fr', 'en', 'ar'] as $lang) {
    $t = (require WI_TESTS_ROOT . "/config/lang/$lang.php") + (require WI_TESTS_ROOT . "/config/lang/etsi/$lang.php");
    $slugs = [];   // nom court dans cette langue => photo du nom français : les 3 langues donnent la même photo
    foreach ($foods as $f) {
        $slugs[$f->getNomCourt($lang)] = RepasIngredients::photoDe($f->getNomCourt('fr'));
    }
    check("$lang : les " . count($foods) . ' aliments du catalogue ont une photo', !in_array(null, $slugs, true),
        implode(', ', array_keys(array_filter($slugs, 'is_null'))));
    $meals = 0;
    $problems = [];
    foreach (['omnivore', 'vegetarien', 'vegetalien', 'pescetarien'] as $regime) {
        for ($count = 2; $count <= 6; $count++) {
            $answers = ['age' => '29', 'genre' => 'femme', 'grossesse' => 'non', 'poids' => '68.5', 'taille' => '166', 'objectif' => 'forme',
                'coucher' => '23:30', 'lever' => '07:00', 'eau' => '1.2', 'activite' => 'legere', 'niveau' => 'debutant', 'jours_sport' => '3',
                'duree_seance' => '30', 'tabac' => 'non', 'tca' => 'non', 'climat' => 'chaud', 'regime' => $regime, 'repas' => (string) $count];
            $programme = (new CoachRuleGenerator($t, $lang))->build($answers, CoachCalculator::estimate($answers), 6, $foods);
            foreach ($programme['nutrition']['jours'] as $day) {
                foreach ($day['repas'] as $meal) {
                    $meals++;
                    $items = RepasIngredients::duRepas($meal);
                    if (count($items) !== count(explode(' · ', $meal['portions']))) {
                        $problems[] = 'nombre : ' . $meal['portions'];
                    }
                    foreach ($items as $item) {
                        if ($item['quantite'] === '' || ($slugs[$item['nom']] ?? null) !== $slug($item)) {
                            $problems[] = $item['nom'] . ' / ' . $item['quantite'] . ' / ' . $slug($item);
                        }
                    }
                }
            }
        }
    }
    check("$lang : $meals repas, chaque ingrédient avec sa quantité et sa photo", !$problems, implode(' ; ', array_unique($problems)));
}

// ================= 3. Textes libres =================
echo "\n--- Textes libres ---\n";
$cases = [
    ['150 g de poulet grillé, 1 assiette de couscous (200 g), 1,5 c. à soupe d’huile d’olive',
        'Poulet grillé=150 g=poulet|Couscous=1 assiette (200 g)=couscous|Huile d’olive=1,5 c. à soupe=huile-olive'],
    ['2 œufs, 1 tranche de pain complet, 1 orange', 'Œufs=2=oeufs|Pain complet=1 tranche=pain-complet|Orange=1=orange'],
    ['Salade de tomates et concombres (150 g) ; yaourt nature 125 g', 'Salade de tomates==tomate|Concombres=150 g=concombre|Yaourt nature=125 g=yaourt'],
    ['Pommes de terre 200 g + haricots verts (100 g)', 'Pommes de terre=200 g=pomme-de-terre|Haricots verts=100 g=haricots-verts'],
    ['150g daurade, 200g pdt, 150g tomates', 'Daurade=150g=daurade|Pdt=200g=pomme-de-terre|Tomates=150g=tomate'],
    ['Bol : 40 g de flocons d’avoine', 'Flocons d’avoine=40 g=flocons-avoine'],
    ['120 g grilled chicken breast, 1 cup of brown rice, 1 tbsp olive oil', 'Grilled chicken breast=120 g=poulet|Brown rice=1 cup=riz-complet|Olive oil=1 tbsp=huile-olive'],
    ['150 غ من الدجاج، 200 غ من الكسكسي، سلطة خضراء', 'الدجاج=150 غ=poulet|الكسكسي=200 غ=couscous|سلطة خضراء==laitue'],
    ['Patate douce 150 g, lait d’amande 200 ml, noix de cajou 20 g, riz blanc 100 g', 'Patate douce=150 g=-|Lait d’amande=200 ml=-|Noix de cajou=20 g=-|Riz blanc=100 g=-'],
    ['Jus d’orange 200 ml, fève 100 g, arachides 20 g', 'Jus d’orange=200 ml=jus-orange|Fève=100 g=feves|Arachides=20 g=arachides'],
    ['Quinoa 150 g, tofu (100 g)', 'Quinoa=150 g=-|Tofu=100 g=-'],
    ['بطاطا حلوة 150 غ، فول سوداني 20 غ', 'بطاطا حلوة=150 غ=-|فول سوداني=20 غ=arachides'],
];
foreach ($cases as [$text, $expected]) {
    $got = implode('|', array_map(fn(array $i): string => $i['nom'] . '=' . $i['quantite'] . '=' . $slug($i), RepasIngredients::duRepas(['plat' => '', 'portions' => $text])));
    check($text, $got === $expected, $got);
}
$dish = RepasIngredients::duRepas(['plat' => 'Couscous au poulet', 'portions' => '1 assiette (300 g)']);
check('portions sans aliment : ingrédients lus dans le nom du plat', array_map($slug, $dish) === ['couscous', 'poulet'], json_encode($dish, JSON_UNESCAPED_UNICODE));
check('repas vide : aucun ingrédient, aucune erreur', RepasIngredients::duRepas([]) === []);
check('10 ingrédients au plus', count(RepasIngredients::duRepas(['portions' => implode(', ', array_map(fn($n) => "aliment $n" . chr(97 + $n), range(0, 15)))])) === 10);

finish();
