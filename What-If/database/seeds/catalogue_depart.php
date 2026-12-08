<?php
/**
 * What-If/database/seeds/catalogue_depart.php
 * Catalogue d'aliments de départ du programme bien-être (tables etsi_categorie et etsi_aliment), inséré une
 * seule fois par la migration What-If/database/migrations/004_catalogue_depart.php, si le catalogue est vide
 * à ce moment-là. Ensuite, seul l'administrateur le gère dans le backoffice (ajout, modification,
 * suppression, activation) : ses changements ne sont jamais annulés par une nouvelle insertion.
 *
 * Valeurs nutritionnelles APPROXIMATIVES pour 100 g (aliment prêt à manger), tables de
 * composition courantes. Allergènes : mots simples séparés par des virgules (gluten, lactose,
 * œuf, poisson, arachides, fruits à coque…), comparés aux allergies et intolérances du patient.
 *
 * categories : clé => [nom FR, nom AR, nom EN]
 * aliments   : [catégorie, nom FR, nom AR, nom EN, kcal, protéines, glucides, lipides, portion, allergènes, local]
 */
return [
    'categories' => [
        'legumes'     => ['Légumes', 'خضروات', 'Vegetables'],
        'fruits'      => ['Fruits', 'فواكه', 'Fruit'],
        'cereales'    => ['Céréales et féculents', 'حبوب ونشويات', 'Grains and starches'],
        'legumineuses' => ['Légumineuses', 'بقول', 'Legumes'],
        'proteines'   => ['Viandes, poissons et œufs', 'لحوم وأسماك وبيض', 'Meat, fish and eggs'],
        'laitiers'    => ['Produits laitiers', 'مشتقات الحليب', 'Dairy'],
        'graisses'    => ['Matières grasses et oléagineux', 'دهون ومكسرات', 'Fats, nuts and seeds'],
        'boissons'    => ['Boissons', 'مشروبات', 'Drinks'],
    ],
    'aliments' => [
        ['legumes', 'Tomate', 'طماطم', 'Tomato', 18, 0.9, 3.9, 0.2, '1 tomate moyenne (120 g)', '', true],
        ['legumes', 'Poivron', 'فلفل', 'Bell pepper', 20, 0.9, 4.6, 0.2, '1 poivron (150 g)', '', true],
        ['legumes', 'Courgette', 'قرع', 'Courgette', 17, 1.2, 3.1, 0.3, '1 courgette (200 g)', '', true],
        ['legumes', 'Carotte', 'جزر', 'Carrot', 41, 0.9, 9.6, 0.2, '1 carotte (80 g)', '', true],
        ['legumes', 'Épinards', 'سبانخ', 'Spinach', 23, 2.9, 3.6, 0.4, '1 assiette (150 g)', '', true],
        ['legumes', 'Salade méchouia', 'سلطة مشوية', 'Grilled pepper salad (mechouia)', 60, 1.3, 6.0, 3.5, '1 assiette (150 g)', '', true],
        ['fruits', 'Orange', 'برتقال', 'Orange', 47, 0.9, 12.0, 0.1, '1 orange (150 g)', '', true],
        ['fruits', 'Pomme', 'تفاح', 'Apple', 52, 0.3, 14.0, 0.2, '1 pomme (150 g)', '', true],
        ['fruits', 'Dattes (deglet nour)', 'تمر (دقلة نور)', 'Dates (deglet nour)', 282, 2.5, 75.0, 0.4, '3 dattes (25 g)', '', true],
        ['fruits', 'Figue', 'تين', 'Fig', 74, 0.8, 19.0, 0.3, '2 figues (100 g)', '', true],
        ['fruits', 'Pastèque', 'دلاع', 'Watermelon', 30, 0.6, 7.6, 0.2, '1 tranche (250 g)', '', true],
        ['fruits', 'Banane', 'موز', 'Banana', 89, 1.1, 23.0, 0.3, '1 banane (120 g)', '', false],
        ['cereales', 'Couscous complet (cuit)', 'كسكسي كامل (مطبوخ)', 'Wholegrain couscous (cooked)', 112, 3.8, 23.0, 0.2, '1 assiette (200 g)', 'gluten', true],
        ['cereales', 'Pain complet', 'خبز كامل', 'Wholemeal bread', 247, 13.0, 41.0, 3.4, '1 tranche (40 g)', 'gluten', true],
        ['cereales', 'Flocons d’avoine', 'رقائق الشوفان', 'Rolled oats', 389, 16.9, 66.0, 6.9, '40 g', 'gluten', false],
        ['cereales', 'Riz complet (cuit)', 'أرز كامل (مطبوخ)', 'Brown rice (cooked)', 123, 2.7, 26.0, 1.0, '1 assiette (180 g)', '', false],
        ['cereales', 'Pâtes complètes (cuites)', 'معكرونة كاملة (مطبوخة)', 'Wholewheat pasta (cooked)', 124, 5.3, 27.0, 0.5, '1 assiette (200 g)', 'gluten', true],
        ['cereales', 'Pomme de terre (cuite)', 'بطاطا (مطبوخة)', 'Potato (cooked)', 87, 1.9, 20.0, 0.1, '2 pommes de terre (200 g)', '', true],
        ['legumineuses', 'Pois chiches (lablabi)', 'حمص (لبلابي)', 'Chickpeas (lablabi)', 164, 8.9, 27.0, 2.6, '1 bol (200 g)', '', true],
        ['legumineuses', 'Lentilles (cuites)', 'عدس (مطبوخ)', 'Lentils (cooked)', 116, 9.0, 20.0, 0.4, '1 assiette (200 g)', '', true],
        ['legumineuses', 'Fèves (cuites)', 'فول (مطبوخ)', 'Broad beans (cooked)', 110, 7.6, 19.6, 0.4, '1 bol (200 g)', '', true],
        ['legumineuses', 'Haricots blancs (cuits)', 'فاصوليا بيضاء (مطبوخة)', 'White beans (cooked)', 139, 9.7, 25.0, 0.4, '1 assiette (200 g)', '', true],
        ['proteines', 'Œufs', 'بيض', 'Eggs', 155, 13.0, 1.1, 11.0, '2 œufs (100 g)', 'œuf', true],
        ['proteines', 'Sardines', 'سردينة', 'Sardines', 208, 25.0, 0.0, 11.0, '1 portion (120 g)', 'poisson', true],
        ['proteines', 'Thon au naturel', 'تن طبيعي', 'Tuna in water', 116, 26.0, 0.0, 1.0, '1 boîte (80 g)', 'poisson', true],
        ['proteines', 'Daurade grillée', 'وراطة مشوية', 'Grilled sea bream', 128, 24.0, 0.0, 3.0, '1 poisson (150 g)', 'poisson', true],
        ['proteines', 'Blanc de poulet (cuit)', 'صدر دجاج (مطبوخ)', 'Chicken breast (cooked)', 165, 31.0, 0.0, 3.6, '1 filet (120 g)', '', true],
        ['proteines', 'Agneau maigre (cuit)', 'لحم علوش قليل الدهن (مطبوخ)', 'Lean lamb (cooked)', 258, 25.0, 0.0, 17.0, '100 g', '', true],
        ['laitiers', 'Lait demi-écrémé', 'حليب نصف دسم', 'Semi-skimmed milk', 46, 3.4, 4.8, 1.6, '1 verre (250 ml)', 'lactose', true],
        ['laitiers', 'Yaourt nature', 'ياغورت طبيعي', 'Plain yogurt', 61, 3.5, 4.7, 3.3, '1 pot (125 g)', 'lactose', true],
        ['laitiers', 'Leben', 'لبن', 'Leben (fermented milk)', 40, 3.3, 4.8, 1.0, '1 verre (250 ml)', 'lactose', true],
        ['laitiers', 'Ricotta', 'ريكوتا', 'Ricotta', 174, 11.0, 3.0, 13.0, '2 c. à soupe (50 g)', 'lactose', true],
        ['graisses', 'Huile d’olive', 'زيت زيتون', 'Olive oil', 884, 0.0, 0.0, 100.0, '1 c. à soupe (10 g)', '', true],
        ['graisses', 'Amandes', 'لوز', 'Almonds', 579, 21.0, 22.0, 50.0, '10 amandes (15 g)', 'fruits à coque', true],
        ['graisses', 'Noix', 'جوز', 'Walnuts', 654, 15.0, 14.0, 65.0, '5 cerneaux (15 g)', 'fruits à coque', false],
        ['graisses', 'Arachides grillées', 'كاكاوية محمصة', 'Roasted peanuts', 567, 26.0, 16.0, 49.0, '1 poignée (20 g)', 'arachides', true],
        ['boissons', 'Eau', 'ماء', 'Water', 0, 0.0, 0.0, 0.0, '1 verre (250 ml)', '', true],
        ['boissons', 'Thé vert sans sucre', 'شاي أخضر بدون سكر', 'Unsweetened green tea', 1, 0.0, 0.2, 0.0, '1 tasse (200 ml)', '', true],
        ['boissons', 'Jus d’orange frais', 'عصير برتقال طازج', 'Fresh orange juice', 45, 0.7, 10.0, 0.2, '1 verre (200 ml)', '', true],
    ],
];
