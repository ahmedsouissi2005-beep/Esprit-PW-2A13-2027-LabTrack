<?php
/**
 * What-If/config/coach_exercices.php
 * Bibliothèque d'exercices du mode « règles » du Coach IA (programme généré sans IA,
 * models/CoachRuleGenerator.php). Exercices simples et courants, en français, arabe et anglais.
 *
 * Chaque exercice : [groupe, équipement, zones à ménager, mesure, nom FR, nom AR, nom EN, consigne FR, consigne AR, consigne EN]
 *  - groupe : bas, haut, tronc, cardio, mobilite
 *  - équipement : aucun, halteres, elastiques, salle (accès à une salle de sport)
 *  - zones à ménager : l'exercice n'est pas proposé si le patient signale une blessure à cet endroit
 *  - mesure : reps (répétitions), temps (secondes), minutes (cardio régulier), intervalles (cardio intense, 30 s)
 */
return [
    'squat' => ['bas', 'aucun', ['genou'], 'reps', 'Squats au poids du corps', 'القرفصاء بوزن الجسم', 'Bodyweight squats',
        'Dos droit, genoux dans l’axe des pieds', 'ظهر مستقيم والركبتان في اتجاه القدمين', 'Straight back, knees in line with your feet'],
    'pont' => ['bas', 'aucun', [], 'reps', 'Pont fessier', 'جسر الأرداف', 'Glute bridge',
        'Serrez les fessiers 2 secondes en haut', 'شد عضلات الأرداف ثانيتين في الأعلى', 'Squeeze your glutes for 2 seconds at the top'],
    'fentes' => ['bas', 'aucun', ['genou'], 'reps', 'Fentes avant alternées', 'الطعنات الأمامية بالتناوب', 'Alternating forward lunges',
        'Buste droit, genou arrière proche du sol', 'الجذع مستقيم والركبة الخلفية قريبة من الأرض', 'Upright chest, back knee close to the floor'],
    'mollets' => ['bas', 'aucun', [], 'reps', 'Montées sur la pointe des pieds', 'رفع الكعبين', 'Calf raises',
        'Montée et descente lentes', 'صعود ونزول ببطء', 'Slow up, slow down'],
    'squat_haltere' => ['bas', 'halteres', ['genou', 'dos'], 'reps', 'Squat goblet avec haltère', 'قرفصاء مع ثقل', 'Goblet squat with a dumbbell',
        'Haltère contre la poitrine, descente contrôlée', 'الثقل على الصدر والنزول بتحكم', 'Dumbbell against your chest, controlled descent'],
    'presse' => ['bas', 'salle', ['genou'], 'reps', 'Presse à cuisses', 'جهاز ضغط الأرجل', 'Leg press',
        'Ne verrouillez pas les genoux en haut', 'لا تقفل الركبتين في الأعلى', 'Do not lock your knees at the top'],
    'pompes_mur' => ['haut', 'aucun', [], 'reps', 'Pompes contre un mur', 'الضغط على الحائط', 'Wall push-ups',
        'Mains à hauteur des épaules, corps droit', 'اليدان في مستوى الكتفين والجسم مستقيم', 'Hands at shoulder height, straight body'],
    'pompes' => ['haut', 'aucun', ['epaule', 'poignet'], 'reps', 'Pompes (sur les genoux si besoin)', 'تمارين الضغط (على الركبتين عند الحاجة)', 'Push-ups (on your knees if needed)',
        'Corps gainé, coudes à 45°', 'الجسم مشدود والمرفقان بزاوية 45°', 'Braced body, elbows at 45°'],
    'rowing_elastique' => ['haut', 'elastiques', [], 'reps', 'Tirage horizontal à l’élastique', 'سحب أفقي بالشريط المطاطي', 'Band row',
        'Serrez les omoplates en fin de mouvement', 'شد لوحي الكتف في نهاية الحركة', 'Squeeze your shoulder blades at the end'],
    'rowing_haltere' => ['haut', 'halteres', ['dos'], 'reps', 'Rowing un bras avec haltère', 'تجديف بذراع واحدة مع ثقل', 'One-arm dumbbell row',
        'Dos plat, tirez le coude vers la hanche', 'ظهر مستقيم واسحب المرفق نحو الورك', 'Flat back, pull your elbow towards your hip'],
    'developpe' => ['haut', 'halteres', ['epaule'], 'reps', 'Développé épaules avec haltères', 'ضغط الكتفين بالأثقال', 'Dumbbell shoulder press',
        'Sans cambrer le bas du dos', 'دون تقويس أسفل الظهر', 'Without arching your lower back'],
    'curl' => ['haut', 'halteres', [], 'reps', 'Curl biceps avec haltères', 'ثني الذراعين بالأثقال', 'Dumbbell biceps curl',
        'Coudes collés au corps', 'المرفقان ملتصقان بالجسم', 'Elbows close to your body'],
    'tirage_poulie' => ['haut', 'salle', ['epaule'], 'reps', 'Tirage vertical à la poulie', 'سحب عمودي بالبكرة', 'Lat pulldown',
        'Tirez la barre vers le haut de la poitrine', 'اسحب العمود نحو أعلى الصدر', 'Pull the bar towards your upper chest'],
    'planche' => ['tronc', 'aucun', [], 'temps', 'Gainage (planche)', 'تمرين اللوح', 'Plank',
        'Corps aligné, respiration régulière', 'الجسم مستقيم والتنفس منتظم', 'Aligned body, steady breathing'],
    'bird_dog' => ['tronc', 'aucun', [], 'reps', 'Bird-dog (bras et jambe opposés)', 'تمرين الطائر والكلب', 'Bird dog',
        'Dos stable, mouvement lent', 'ظهر ثابت وحركة بطيئة', 'Stable back, slow movement'],
    'gainage_lateral' => ['tronc', 'aucun', ['epaule'], 'temps', 'Gainage latéral', 'اللوح الجانبي', 'Side plank',
        'Hanches hautes, genoux au sol si besoin', 'الوركان مرتفعان والركبتان على الأرض عند الحاجة', 'Hips up, knees on the floor if needed'],
    'marche' => ['cardio', 'aucun', [], 'minutes', 'Marche rapide', 'المشي السريع', 'Brisk walking',
        'Un rythme où l’on peut parler mais pas chanter', 'إيقاع يسمح بالكلام دون الغناء', 'A pace where you can talk but not sing'],
    'escaliers' => ['cardio', 'aucun', ['genou'], 'intervalles', 'Montée d’escaliers', 'صعود الدرج', 'Stair climbing',
        'Tenez la rampe si besoin', 'أمسك الدرابزين عند الحاجة', 'Hold the handrail if needed'],
    'jumping' => ['cardio', 'aucun', ['genou'], 'intervalles', 'Jumping jacks', 'القفز مع فتح الأطراف', 'Jumping jacks',
        'Atterrissage souple sur l’avant du pied', 'هبوط ناعم على مقدمة القدم', 'Soft landing on the balls of your feet'],
    'velo' => ['cardio', 'salle', [], 'minutes', 'Vélo d’appartement', 'الدراجة الثابتة', 'Stationary bike',
        'Résistance modérée, cadence régulière', 'مقاومة معتدلة وإيقاع منتظم', 'Moderate resistance, steady cadence'],
    'tapis' => ['cardio', 'salle', [], 'minutes', 'Tapis de marche incliné', 'المشي على البساط المائل', 'Incline treadmill walk',
        'Pente douce, sans tenir les barres', 'ميل خفيف دون الإمساك بالمقابض', 'Gentle slope, without holding the bars'],
    'rameur' => ['cardio', 'salle', ['dos'], 'minutes', 'Rameur', 'جهاز التجديف', 'Rowing machine',
        'Poussez d’abord avec les jambes', 'ادفع بالساقين أولًا', 'Push with your legs first'],
    'chat_vache' => ['mobilite', 'aucun', [], 'temps', 'Chat-vache', 'تمرين القط والبقرة', 'Cat-cow',
        'Mouvement lent, au rythme de la respiration', 'حركة بطيئة على إيقاع التنفس', 'Slow movement, in time with your breathing'],
    'epaules' => ['mobilite', 'aucun', [], 'temps', 'Rotations des épaules', 'تدوير الكتفين', 'Shoulder circles',
        'Grands cercles lents', 'دوائر كبيرة وبطيئة', 'Big, slow circles'],
    'etirements' => ['mobilite', 'aucun', [], 'temps', 'Étirements des jambes', 'تمارين تمديد الساقين', 'Leg stretches',
        '20 à 30 secondes par étirement, sans à-coups', 'من 20 إلى 30 ثانية لكل تمديد دون حركات مفاجئة', '20 to 30 seconds per stretch, no bouncing'],
    'respiration' => ['mobilite', 'aucun', [], 'temps', 'Respiration abdominale', 'التنفس البطني', 'Belly breathing',
        'Inspirez 4 secondes, expirez 6 secondes', 'شهيق 4 ثوانٍ وزفير 6 ثوانٍ', 'Breathe in for 4 seconds, out for 6 seconds'],
];
