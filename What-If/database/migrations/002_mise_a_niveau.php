<?php
/**
 * What-If/database/migrations/002_mise_a_niveau.php
 * Met au format actuel les tables créées par d'anciennes versions du module (avant les migrations, les tables
 * étaient créées au premier passage sur le module, puis complétées au fil des versions) :
 *  - catégories d'aliments sans colonne « role » (créées avant le programme préparé avec les règles) :
 *    la colonne est ajoutée et les 8 catégories de départ retrouvent leur rôle d'après leur nom français.
 *    Cette correction n'a lieu qu'au moment où la colonne est ajoutée : un rôle choisi ensuite par
 *    l'administrateur n'est plus jamais modifié ;
 *  - journal des appels à Gemini sans le type « voix » (créé avant la dictée vocale) : le type est ajouté.
 * Sur une base créée par la migration 001, tout est déjà au bon format : rien n'est fait.
 */
return static function (PDO $db): void {
    if (WhatIfSchema::columnType($db, 'etsi_coach_categorie', 'role') === null) {
        $db->exec("ALTER TABLE etsi_coach_categorie ADD COLUMN role
            ENUM('legumes','fruits','cereales','legumineuses','proteines','laitiers','graisses','boissons','autre') NOT NULL DEFAULT 'autre' AFTER nom_en");
        // Noms français des catégories de départ, tels que les versions précédentes du module les inséraient
        $starting = [
            'legumes'      => 'Légumes',
            'fruits'       => 'Fruits',
            'cereales'     => 'Céréales et féculents',
            'legumineuses' => 'Légumineuses',
            'proteines'    => 'Viandes, poissons et œufs',
            'laitiers'     => 'Produits laitiers',
            'graisses'     => 'Matières grasses et oléagineux',
            'boissons'     => 'Boissons',
        ];
        $setRole = $db->prepare("UPDATE etsi_coach_categorie SET role = :role WHERE nom_fr = :fr AND role = 'autre'");
        foreach ($starting as $role => $fr) {
            $setRole->execute(['role' => $role, 'fr' => $fr]);
        }
    }
    if (!str_contains((string) WhatIfSchema::columnType($db, 'etsi_ia_appel', 'type'), "'voix'")) {
        $db->exec("ALTER TABLE etsi_ia_appel MODIFY type ENUM('assistant','programme','voix') NOT NULL");
    }
};
