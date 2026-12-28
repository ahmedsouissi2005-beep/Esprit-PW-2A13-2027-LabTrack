<?php
/**
 * tests/etsi/texts_test.php - textes du module en français, en anglais et en arabe (sans base de données).
 *
 * 1. Toutes les clés utilisées par le module, et par les fichiers communs qu'il a modifiés, existent dans les
 *    3 langues, chargées comme le fait AuthController.
 * 2. Les fichiers de textes du module ont les mêmes clés et les mêmes marqueurs (%s, %d, %1$s…) dans les 3 langues,
 *    sans clé en double ni clé déjà définie par un autre module.
 * 3. Les clés construites par le code (erreurs de l'assistant, questions et réponses du formulaire, programme des
 *    règles, pages du programme, backoffice) et les textes lus par le JavaScript existent dans les 3 langues.
 *
 * Lancer : php tests/etsi/texts_test.php
 */
declare(strict_types=1);
require __DIR__ . '/lib.php';

$root = str_replace('\\', '/', WI_TESTS_ROOT);
$wi = $root;
$langs = ['fr', 'ar', 'en'];

// Position => type de chaque marqueur : « %s %d » et « %2$d … %1$s » se comparent correctement
$sig = function (string $s): array {
    preg_match_all('/%(?:(\d+)\$)?([sd])/', str_replace('%%', '', $s), $m, PREG_SET_ORDER);
    $out = [];
    $next = 1;
    foreach ($m as $x) {
        $out[$x[1] !== '' ? (int) $x[1] : $next++] = $x[2];
    }
    ksort($out);
    return $out;
};

// ================= 1. Clés utilisées =================
echo "--- Clés utilisées par le module et par les fichiers communs modifiés ---\n";
$all = [];
foreach ($langs as $lang) {
    // Même chargement que AuthController::translationsFor
    $merged = require "$root/config/lang/$lang.php";
    foreach (glob("$root/config/lang/*/$lang.php") ?: [] as $f) {
        $arr = require $f;
        if (is_array($arr)) {
            $merged += $arr;
        }
    }
    $all[$lang] = $merged;
}
$scan = [];
// Fichiers du module qui affichent des textes (les fichiers de langue et les tests n'en font pas partie)
foreach ([
    'config/coach_exercices.php',
    'config/coach_questions.php',
    'controllers/AssistantController.php',
    'controllers/AssistantException.php',
    'controllers/AssistantPrompt.php',
    'controllers/CoachAdminController.php',
    'controllers/ConversationService.php',
    'controllers/GeminiClient.php',
    'controllers/GeminiConfig.php',
    'controllers/GeminiException.php',
    'controllers/MedicalContext.php',
    'controllers/ProgrammeController.php',
    'controllers/ProgrammeGenerator.php',
    'controllers/WhatIfClock.php',
    'controllers/WhatIfController.php',
    'controllers/WhatIfMigrator.php',
    'controllers/WhatIfSchema.php',
    'models/AlimentModel.php',
    'models/CategorieModel.php',
    'models/CoachCalculator.php',
    'models/CoachRuleGenerator.php',
    'models/ConversationModel.php',
    'models/MessageModel.php',
    'models/ProgrammeModel.php',
    'models/RepasIngredients.php',
    'models/SuiviModel.php',
    'views/back/pages/etsi_admin.php',
    'views/back/pages/etsi_aliment_form.php',
    'views/back/pages/etsi_categorie_form.php',
    'views/front/etsi/etsi_assistant.php',
    'views/front/etsi/etsi_programme.php',
    'views/front/etsi/etsi_programme_form.php',
    'views/front/etsi/etsi_programme_page.php',
    'views/front/etsi/etsi_programme_print.php',
    'views/front/etsi/etsi_repas.php',
    'views/front/etsi/etsi_suivi.php',
    'views/front/etsi/module_nav.php',
] as $rel) {
    $scan[$rel] = "$root/$rel";
}
foreach (['views/front/includes/navbar.php', 'views/back/partials/sidebar.php', 'views/front/user_space.php', 'views/helpers.php'] as $common) {
    $scan[$common] = "$root/$common";
}
$used = [];
foreach ($scan as $name => $path) {
    $src = (string) file_get_contents($path);
    if (preg_match_all("/\\\$(?:this->)?t\\['([a-zA-Z0-9_]+)'\\]/", $src, $m)) {
        foreach ($m[1] as $k) {
            $used[$k][] = $name;
        }
    }
    if (preg_match_all("/'((?:etsi|mod)_[a-zA-Z0-9_]+)'/", $src, $m)) {
        foreach ($m[1] as $k) {
            // Valeurs qui ressemblent à des clés de texte (pas les noms de routes ni de tables)
            if (isset($all['fr'][$k]) || preg_match('/^(etsi_(c|p|s|err|msg|med|admin|tab|o|q|r|h)_|mod_)/', $k)) {
                $used[$k][] = $name;
            }
        }
    }
}
// Les débuts de clés complétés par le code (« etsi_ql_ » . $cle) sont vérifiés plus bas
$used = array_filter($used, fn(string $k): bool => !str_ends_with($k, '_'), ARRAY_FILTER_USE_KEY);
foreach ($langs as $lang) {
    $missing = [];
    foreach ($used as $k => $where) {
        if (!array_key_exists($k, $all[$lang])) {
            $missing[] = "$k (" . implode(', ', array_unique($where)) . ')';
        }
    }
    check("$lang : les " . count($used) . ' clés utilisées existent', !$missing, implode(' ; ', $missing));
}

// ================= 2. Fichiers de textes du module =================
echo "\n--- Fichiers de textes du module ---\n";
$mod = [];
$twice = [];
foreach ($langs as $lang) {
    $mod[$lang] = [];
    foreach (glob("$root/config/lang/etsi/*_$lang.php") ?: [] as $f) {
        foreach (require $f as $k => $v) {
            if (array_key_exists($k, $mod[$lang])) {
                $twice[] = "$k ($lang, " . basename($f) . ')';
            }
            $mod[$lang][$k] = $v;
        }
    }
}
check('aucune clé définie deux fois dans les fichiers du module', !$twice, implode(' ; ', $twice));
$missing = [];
$marks = [];
foreach ($mod['fr'] as $k => $v) {
    foreach (['ar', 'en'] as $lang) {
        if (!array_key_exists($k, $mod[$lang])) {
            $missing[] = "$k absente en $lang";
        } elseif (is_string($v) && is_string($mod[$lang][$k]) && $sig($v) !== $sig($mod[$lang][$k])) {
            $marks[] = "$k ($lang)";
        }
    }
}
foreach (['ar', 'en'] as $lang) {
    foreach (array_keys(array_diff_key($mod[$lang], $mod['fr'])) as $k) {
        $missing[] = "$k seulement en $lang";
    }
}
check(sprintf('mêmes clés dans les 3 langues (fr : %d, ar : %d, en : %d)', count($mod['fr']), count($mod['ar']), count($mod['en'])), !$missing, implode(' ; ', $missing));
check('mêmes marqueurs (%s, %d, %1$s…) dans les 3 langues', !$marks, implode(' ; ', $marks));
$team = require "$root/config/lang/fr.php";
foreach (glob("$root/config/lang/*/fr.php") ?: [] as $f) {
    if (basename(dirname($f)) === 'etsi') {
        continue;   // textes du module lui-même
    }
    $team += require $f;
}
$overlap = array_keys(array_intersect_key($mod['fr'], $team));
check('aucune clé du module déjà définie par un autre module', !$overlap, implode(', ', $overlap));

// ================= 3. Textes construits par le code et textes du JavaScript =================
echo "\n--- Textes construits par le code, textes du JavaScript ---\n";
$questions = require "$wi/config/coach_questions.php";
$source = fn(string $rel): string => (string) file_get_contents("$wi/$rel");
$need = [];
// Assistant : une explication pour chaque code d'erreur que les services peuvent renvoyer (AssistantController::error)
$codes = ['login', 'action'];
foreach (['controllers/GeminiClient.php', 'controllers/ConversationService.php', 'controllers/ProgrammeGenerator.php'] as $rel) {
    preg_match_all('/(?:Gemini|Assistant)Exception\(([^,)]*)/', $source($rel), $m);
    foreach ($m[1] as $argument) {
        preg_match_all("/'([a-z_]+)'/", $argument, $names);
        $codes = array_merge($codes, $names[1]);
    }
}
$codes = array_values(array_diff(array_unique($codes), ['thinking']));   // « thinking » : nouvel essai interne, jamais montré
foreach ($codes as $code) {
    $need[] = "etsi_ai_err_$code";
}
check('codes d\'erreur de l\'assistant relevés dans le code (' . count($codes) . ')', count($codes) >= 15, implode(', ', $codes));
// Assistant : les textes lus par etsi-assistant.js et etsi-voice.js (t.etsi_...) doivent être envoyés par le contrôleur (JS_TEXTS)
preg_match('/JS_TEXTS = \[(.*?)\];/s', $source('controllers/AssistantController.php'), $m);
preg_match_all("/'([a-z0-9_]+)'/", $m[1] ?? '', $js);
$jsTexts = $js[1];
foreach (['etsi-assistant.js', 'etsi-voice.js'] as $script) {
    preg_match_all('/\bt\.(etsi_[a-z0-9_]+)/', $source("assets/front/js/$script"), $asked);
    $notSent = array_values(array_diff(array_unique($asked[1]), $jsTexts));
    check("textes lus par $script : tous envoyés par le contrôleur (JS_TEXTS)", $jsTexts !== [] && $asked[1] !== [] && !$notSent, implode(', ', $notSent));
}
$need = array_merge($need, $jsTexts);
// Formulaire « Mon programme » : libellé de chaque question, titre de chaque groupe, chaque réponse proposée
foreach ($questions as $k => $def) {
    array_push($need, "etsi_ql_$k", 'etsi_c_g_' . $def['group']);
    foreach (array_merge($def['options'] ?? [], array_keys($def['answers'] ?? [])) as $o) {
        $need[] = "etsi_o_{$k}_$o";
    }
}
// Programme des règles (CoachRuleGenerator) : jours, moments des repas, séances, objectifs, précautions
$constant = fn(string $name) => (new ReflectionClassConstant(CoachRuleGenerator::class, $name))->getValue();
foreach (range(0, 6) as $d) {
    $need[] = "etsi_r_day_$d";
}
foreach (array_unique(array_merge(...array_values($constant('MOMENTS')))) as $moment) {
    $need[] = "etsi_r_moment_$moment";
}
foreach (array_unique(array_merge(...array_values($constant('SESSION_TYPES')))) as $type) {
    $need[] = "etsi_r_session_$type";
}
preg_match('/foreach \(\[([^\]]+)\] as \$flag\)/', $source('models/CoachRuleGenerator.php'), $m);
preg_match_all("/'([a-z_]+)'/", $m[1] ?? '', $flags);
check('précautions du programme des règles relevées dans le code (' . count($flags[1]) . ')', count($flags[1]) >= 5);
foreach ($flags[1] as $flag) {
    $need[] = "etsi_r_flag_$flag";
}
foreach ($questions['objectif']['options'] as $goal) {
    $need[] = "etsi_r_exp_target_$goal";
}
// Pages du programme et du suivi
foreach (['programme', 'suivi'] as $part) {
    array_push($need, "etsi_part_$part", "etsi_part_{$part}_sub");
}
foreach (['p', 'g', 'l'] as $macro) {
    $need[] = "etsi_p_macro_$macro";
}
foreach (['poids', 'eau_l', 'sommeil_h', 'seances', 'humeur'] as $field) {
    $need[] = "etsi_p_f_$field";
}
foreach (range(1, 5) as $mood) {
    $need[] = "etsi_p_mood_$mood";
}
// Backoffice : rôles des catégories, tris et champs du catalogue
foreach (CategorieModel::ROLES as $role) {
    $need[] = "etsi_a_role_$role";
}
foreach (['nom', 'kcal', 'proteines', 'categorie'] as $sort) {
    $need[] = "etsi_a_sort_$sort";
}
foreach (['kcal', 'proteines', 'glucides', 'lipides', 'portion', 'allergenes'] as $field) {
    $need[] = "etsi_a_f_$field";
}
$need = array_values(array_unique($need));
foreach ($langs as $lang) {
    $own = require "$root/config/lang/etsi/$lang.php";   // textes du module seulement
    $absent = array_values(array_filter($need, fn(string $k): bool => !isset($own[$k])));
    check("$lang : les " . count($need) . ' textes construits par le code ou lus par le JavaScript existent', !$absent, implode(', ', $absent));
}
finish();
