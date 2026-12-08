<?php
/**
 * What-If/database/migrations/004_catalogue_depart.php
 * Catalogue d'aliments de départ (What-If/database/seeds/catalogue_depart.php : 8 catégories, 39 aliments),
 * inséré seulement si le catalogue est vide au moment où la migration est appliquée.
 * Comme toute migration, elle ne s'applique qu'une fois : les ajouts, modifications et suppressions de
 * l'administrateur ne sont jamais annulés ensuite (un catalogue vidé par l'administrateur reste vide).
 */
return static function (PDO $db): void {
    if ((int) $db->query('SELECT COUNT(*) FROM etsi_categorie')->fetchColumn() > 0) {
        return;
    }
    $seed = require dirname(__DIR__) . '/seeds/catalogue_depart.php';
    $db->beginTransaction();
    try {
        $category = $db->prepare('INSERT INTO etsi_categorie (nom_fr, nom_ar, nom_en, role) VALUES (:fr, :ar, :en, :role)');
        $ids = [];
        foreach ($seed['categories'] as $role => [$fr, $ar, $en]) {
            $category->execute(['fr' => $fr, 'ar' => $ar, 'en' => $en, 'role' => $role]);
            $ids[$role] = (int) $db->lastInsertId();
        }
        $food = $db->prepare(
            'INSERT INTO etsi_aliment (categorie_id, nom_fr, nom_ar, nom_en, kcal, proteines, glucides, lipides, portion_habituelle, allergenes, est_local)
             VALUES (:c, :fr, :ar, :en, :kcal, :p, :g, :l, :portion, :allergenes, :local)'
        );
        foreach ($seed['aliments'] as [$role, $fr, $ar, $en, $kcal, $p, $g, $l, $portion, $allergenes, $local]) {
            $food->execute(['c' => $ids[$role], 'fr' => $fr, 'ar' => $ar, 'en' => $en, 'kcal' => $kcal, 'p' => $p, 'g' => $g, 'l' => $l,
                            'portion' => $portion, 'allergenes' => $allergenes !== '' ? $allergenes : null, 'local' => $local ? 1 : 0]);
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }
};
