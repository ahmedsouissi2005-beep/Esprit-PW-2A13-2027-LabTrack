-- ============================================================
-- LabTrack - Module "Infos et alertes santé" (Fadi)
-- A executer dans phpMyAdmin : cliquer d'abord sur la base de LabTrack (colonne de gauche),
-- puis onglet SQL, coller, Executer. A lancer APRES database.sql (table utilisateur requise).
-- Le script peut etre relance sans danger : il ne cree pas de doublons.
-- ============================================================

-- ARTICLE : un article de santé fiable.
-- source     : institution d'origine (OMS, Ministère de la Santé, autre institution officielle)
-- source_url : lien obligatoire vers la page officielle (https), pour que le patient puisse vérifier
-- langue     : langue de l'article (fr | ar | en)
-- publie     : 0 = brouillon (invisible pour les patients), 1 = publié (0 par défaut, par sécurité)
-- auteur_id  : l'admin qui l'a créé (NULL si son compte est supprimé)
CREATE TABLE IF NOT EXISTS article (
    id          INT AUTO_INCREMENT PRIMARY KEY,
    titre       VARCHAR(200) NOT NULL,
    resume      VARCHAR(300) NOT NULL,
    contenu     MEDIUMTEXT NOT NULL,
    categorie   ENUM('diabete','tension','cholesterol','cancer','nutrition','prevention','autre') NOT NULL DEFAULT 'prevention',
    source      ENUM('oms','ministere','autre') NOT NULL DEFAULT 'oms',
    source_url  VARCHAR(255) NOT NULL,
    langue      ENUM('fr','ar','en') NOT NULL DEFAULT 'fr',
    publie      TINYINT(1) NOT NULL DEFAULT 0,
    auteur_id   INT NULL DEFAULT NULL,
    created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_article_auteur FOREIGN KEY (auteur_id) REFERENCES utilisateur(id) ON DELETE SET NULL,
    INDEX idx_article_filtre (publie, langue, categorie)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- FAVORI : un patient garde un article utile (relation N:N utilisateur <-> article).
-- La clé primaire (user_id, article_id) empêche les doublons.
-- ON DELETE CASCADE : si le compte ou l'article est supprimé, le favori disparaît.
CREATE TABLE IF NOT EXISTS favori (
    user_id    INT NOT NULL,
    article_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, article_id),
    CONSTRAINT fk_favori_user    FOREIGN KEY (user_id)    REFERENCES utilisateur(id) ON DELETE CASCADE,
    CONSTRAINT fk_favori_article FOREIGN KEY (article_id) REFERENCES article(id)     ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ALERTE : message publié par l'admin pour tous les patients.
-- type       : article (nouvel article) | campagne | depistage
-- date_debut / date_fin : période d'affichage (NULL = sans limite)
-- article_id : article lié (facultatif)
CREATE TABLE IF NOT EXISTS alerte (
    id         INT AUTO_INCREMENT PRIMARY KEY,
    type       ENUM('article','campagne','depistage') NOT NULL DEFAULT 'campagne',
    titre      VARCHAR(150) NOT NULL,
    message    VARCHAR(500) NOT NULL,
    langue     ENUM('fr','ar','en') NOT NULL DEFAULT 'fr',
    public     ENUM('tous','enfants','aines') NOT NULL DEFAULT 'tous',   -- lu par l'Espace famille
    date_debut DATE NULL DEFAULT NULL,
    date_fin   DATE NULL DEFAULT NULL,
    article_id INT NULL DEFAULT NULL,
    active     TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_alerte_article FOREIGN KEY (article_id) REFERENCES article(id) ON DELETE SET NULL,
    INDEX idx_alerte_filtre (active, langue, date_fin)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ALERTE_LUE : quel patient a déjà lu quelle alerte (pour le compteur « non lues »).
CREATE TABLE IF NOT EXISTS alerte_lue (
    user_id   INT NOT NULL,
    alerte_id INT NOT NULL,
    lue_le    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, alerte_id),
    CONSTRAINT fk_lue_user   FOREIGN KEY (user_id)   REFERENCES utilisateur(id) ON DELETE CASCADE,
    CONSTRAINT fk_lue_alerte FOREIGN KEY (alerte_id) REFERENCES alerte(id)      ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Données de démonstration (résumés rédigés pour LabTrack, liens vers les pages officielles).
-- À relire avec un médecin avant la soutenance : ce sont des conseils généraux, pas un diagnostic.
-- ------------------------------------------------------------

CREATE TEMPORARY TABLE tmp_article LIKE article;

INSERT INTO tmp_article (titre, resume, contenu, categorie, source, source_url, langue, publie) VALUES
('Diabète : comprendre la glycémie et se faire suivre',
 'Le diabète se surveille surtout avec la glycémie à jeun et l’HbA1c. Un suivi régulier évite beaucoup de complications.',
 'Le diabète survient quand le corps ne produit pas assez d’insuline ou ne l’utilise pas bien, ce qui fait monter le sucre dans le sang.\n\nLes examens les plus utilisés sont la glycémie à jeun et l’hémoglobine glyquée (HbA1c), qui reflète la moyenne des trois derniers mois. Une valeur isolée ne suffit pas pour conclure : seul le médecin pose le diagnostic.\n\nCe qui aide au quotidien : une alimentation équilibrée avec moins de sucres rapides, au moins 30 minutes d’activité physique la plupart des jours, et un contrôle régulier chez le médecin. Parlez-en à votre médecin si vous avez des antécédents familiaux, du surpoids ou plus de 40 ans.',
 'diabete', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/diabetes', 'fr', 1),
('Hypertension : le tueur silencieux à surveiller',
 'La tension élevée se sent rarement. Mesurer sa tension régulièrement permet de la repérer tôt.',
 'L’hypertension artérielle donne souvent peu ou pas de symptômes, d’où son surnom de « tueur silencieux ». Non traitée, elle augmente le risque d’infarctus, d’accident vasculaire cérébral et d’atteinte des reins.\n\nLe seul moyen de la repérer est de mesurer sa tension, au repos, plusieurs fois et à des moments différents.\n\nRéduire le sel, bouger davantage, éviter le tabac et limiter l’alcool font baisser la tension. Si votre médecin vous a prescrit un traitement, ne l’arrêtez pas de vous-même, même si vous vous sentez bien.',
 'tension', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/hypertension', 'fr', 1),
('Cholestérol et maladies du cœur : les bons réflexes',
 'Un bilan lipidique permet de repérer un excès de cholestérol avant qu’il n’abîme les artères.',
 'Le cholestérol est nécessaire au corps, mais un excès de LDL (le « mauvais » cholestérol) peut se déposer dans les artères.\n\nLe bilan lipidique (cholestérol total, LDL, HDL, triglycérides) se fait par prise de sang, parfois à jeun selon le laboratoire. Les valeurs de référence varient d’un laboratoire à l’autre : comparez toujours avec la plage indiquée sur votre bilan.\n\nUne alimentation riche en légumes, fruits et fibres, peu de graisses saturées, de l’activité physique et l’arrêt du tabac aident à améliorer ces chiffres.',
 'cholesterol', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/cardiovascular-diseases-(cvds)', 'fr', 1),
('Cancer du sein : l’intérêt du dépistage précoce',
 'Détecté tôt, le cancer du sein se soigne beaucoup mieux. Renseignez-vous sur le dépistage proposé près de chez vous.',
 'Le cancer du sein est le cancer le plus fréquent chez la femme. Plus il est repéré tôt, plus les chances de guérison sont élevées.\n\nL’auto-examen et la consultation en cas de changement inhabituel (boule, écoulement, modification de la peau) sont importants, et la mammographie est recommandée selon l’âge et les facteurs de risque.\n\nDemandez conseil à votre médecin ou à votre centre de santé de proximité pour savoir quand et où faire votre dépistage.',
 'cancer', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/breast-cancer', 'fr', 1),
('Portail du ministère de la Santé : campagnes et informations officielles',
 'Retrouvez les communiqués, campagnes de vaccination et de dépistage du ministère de la Santé tunisien.',
 'Le site du ministère de la Santé publie les communiqués officiels, les calendriers de vaccination et les campagnes nationales de prévention et de dépistage.\n\nAvant de partager une information santé vue sur les réseaux sociaux, comparez-la avec ces sources officielles. En cas de doute, demandez à votre médecin.',
 'prevention', 'ministere', 'http://www.santetunisie.rns.tn/', 'fr', 1),
('السكري: فهم نسبة السكر في الدم والمتابعة الدورية',
 'يُتابَع السكري أساساً بتحليل السكر في الدم صائماً وبتحليل الهيموغلوبين السكري. المتابعة المنتظمة تحمي من المضاعفات.',
 'يحدث السكري عندما لا ينتج الجسم ما يكفي من الأنسولين أو لا يستعمله بشكل جيد، فيرتفع السكر في الدم.\n\nأكثر التحاليل استعمالاً هي نسبة السكر في الدم صائماً والهيموغلوبين السكري الذي يعكس المعدل خلال الأشهر الثلاثة الأخيرة. نتيجة واحدة لا تكفي للتشخيص، والطبيب وحده هو من يقرر.\n\nمن الأشياء المفيدة: غذاء متوازن بسكريات أقل، نشاط بدني نحو 30 دقيقة في أغلب الأيام، ومراجعة الطبيب بانتظام.',
 'diabete', 'oms', 'https://www.who.int/ar/news-room/fact-sheets/detail/diabetes', 'ar', 1),
('ارتفاع ضغط الدم: راقب ضغطك بانتظام',
 'نادراً ما نشعر بارتفاع الضغط، لذلك يساعد قياسه بانتظام على اكتشافه مبكراً.',
 'غالباً لا يسبب ارتفاع ضغط الدم أعراضاً واضحة، لكنه يزيد خطر الجلطة القلبية والسكتة الدماغية وتضرر الكلى.\n\nالطريقة الوحيدة لاكتشافه هي قياس الضغط في حالة راحة وفي أوقات مختلفة.\n\nتقليل الملح والحركة والإقلاع عن التدخين تساعد على خفضه. وإذا وصف لك الطبيب دواءً فلا توقفه من تلقاء نفسك.',
 'tension', 'oms', 'https://www.who.int/ar/news-room/fact-sheets/detail/hypertension', 'ar', 1),
('Diabetes: understanding blood sugar and regular check-ups',
 'Diabetes is mainly followed with fasting blood glucose and HbA1c. Regular follow-up prevents many complications.',
 'Diabetes occurs when the body does not make enough insulin or cannot use it well, so blood sugar rises.\n\nThe most common tests are fasting blood glucose and HbA1c, which reflects the average of the last three months. One result alone is not enough to conclude: only your doctor makes the diagnosis.\n\nWhat helps every day: a balanced diet with fewer fast sugars, about 30 minutes of physical activity most days, and regular check-ups. Talk to your doctor if diabetes runs in your family or if you are over 40 or overweight.',
 'diabete', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/diabetes', 'en', 1),
('High blood pressure: check it regularly',
 'High blood pressure rarely gives symptoms. Measuring it regularly is the best way to catch it early.',
 'High blood pressure often has no symptoms, yet it raises the risk of heart attack, stroke and kidney damage.\n\nThe only way to detect it is to measure it, at rest, several times and on different days.\n\nLess salt, more movement and quitting tobacco all help. If your doctor prescribed a treatment, do not stop it on your own, even if you feel fine.',
 'tension', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/hypertension', 'en', 1),
('Activité physique : bouger un peu chaque jour protège la santé',
 'Marcher, pédaler ou jouer : une activité régulière protège le cœur, le moral et réduit le risque de plusieurs maladies.',
 'Une activité physique régulière diminue le risque de maladies du cœur, de diabète de type 2 et de certains cancers. Elle aide aussi le sommeil et le moral.\n\nLes recommandations générales pour un adulte sont d’au moins 150 minutes d’activité d’intensité modérée par semaine (marche rapide, vélo, natation), avec des exercices de renforcement musculaire deux jours par semaine. Les enfants et les adolescents devraient bouger environ une heure par jour.\n\nCommencez doucement et augmentez petit à petit. Si vous avez une maladie chronique, des douleurs dans la poitrine ou si vous reprenez le sport après une longue pause, demandez conseil à votre médecin.',
 'prevention', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/physical-activity', 'fr', 1),
('النشاط البدني: القليل من الحركة كل يوم يحمي صحتك',
 'المشي أو ركوب الدراجة أو اللعب: النشاط المنتظم يحمي القلب والمعنويات ويقلل خطر أمراض عدة.',
 'يقلل النشاط البدني المنتظم من خطر أمراض القلب والسكري من النوع الثاني وبعض أنواع السرطان، كما يحسن النوم والحالة النفسية.\n\nتوصي الإرشادات العامة بما لا يقل عن 150 دقيقة أسبوعياً من النشاط المعتدل للكبار (مثل المشي السريع أو السباحة أو ركوب الدراجة)، مع تمارين لتقوية العضلات يومين في الأسبوع. أما الأطفال والمراهقون فيحتاجون إلى نحو ساعة من الحركة يومياً.\n\nابدأ تدريجياً وزد المدة شيئاً فشيئاً. وإذا كنت تعاني من مرض مزمن أو ألم في الصدر أو تعود إلى الرياضة بعد انقطاع طويل، فاستشر طبيبك.',
 'prevention', 'oms', 'https://www.who.int/ar/news-room/fact-sheets/detail/physical-activity', 'ar', 1),
('Physical activity: a little movement every day protects your health',
 'Walking, cycling or playing: regular activity protects the heart, lifts mood and lowers the risk of several diseases.',
 'Regular physical activity lowers the risk of heart disease, type 2 diabetes and some cancers. It also improves sleep and mood.\n\nGeneral advice for adults is at least 150 minutes of moderate activity per week (brisk walking, cycling, swimming), plus muscle-strengthening exercises on two days. Children and teenagers should move for about an hour a day.\n\nStart gently and build up gradually. If you have a chronic condition, chest pain, or are returning to exercise after a long break, ask your doctor first.',
 'prevention', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/physical-activity', 'en', 1),
('Alimentation saine : les repères simples à retenir',
 'Plus de fruits, de légumes et de fibres, moins de sel, de sucre et de graisses saturées : les bases d’une assiette équilibrée.',
 'Une alimentation saine protège contre le diabète, les maladies du cœur et certains cancers.\n\nLes repères généraux : au moins 400 g de fruits et légumes par jour (environ cinq portions), des céréales complètes et des légumineuses, peu de sucres ajoutés, moins de 5 g de sel par jour et peu de graisses saturées. Préférez l’eau aux boissons sucrées.\n\nPrivilégiez les produits peu transformés et lisez les étiquettes. Pour un régime adapté à une maladie (diabète, tension, cholestérol), suivez les conseils de votre médecin ou d’un diététicien.',
 'nutrition', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/healthy-diet', 'fr', 1),
('التغذية السليمة: مبادئ بسيطة يجب تذكرها',
 'مزيد من الخضر والفواكه والألياف، وأقل من الملح والسكر والدهون المشبعة: أساس الطبق المتوازن.',
 'تحمي التغذية السليمة من السكري وأمراض القلب وبعض أنواع السرطان.\n\nمن المبادئ العامة: تناول 400 غرام على الأقل من الخضر والفواكه يومياً (نحو خمس حصص)، مع الحبوب الكاملة والبقوليات، وتقليل السكر المضاف، وأقل من 5 غرامات من الملح في اليوم، وقليل من الدهون المشبعة. وفضّل الماء على المشروبات المحلاة.\n\nاختر الأغذية الأقل تصنيعاً واقرأ الملصقات الغذائية. وفي حال المرض (السكري أو الضغط أو الكوليسترول) اتبع نصائح طبيبك أو اختصاصي التغذية.',
 'nutrition', 'oms', 'https://www.who.int/ar/news-room/fact-sheets/detail/healthy-diet', 'ar', 1),
('Healthy diet: simple guidelines to remember',
 'More fruit, vegetables and fibre; less salt, sugar and saturated fat: the basics of a balanced plate.',
 'A healthy diet helps protect against diabetes, heart disease and some cancers.\n\nGeneral guidelines: at least 400 g of fruit and vegetables a day (about five portions), whole grains and legumes, little added sugar, less than 5 g of salt a day and little saturated fat. Choose water over sugary drinks.\n\nFavour minimally processed foods and read food labels. If you have a condition such as diabetes, high blood pressure or high cholesterol, follow the advice of your doctor or a dietitian.',
 'nutrition', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/healthy-diet', 'en', 1),
('Tabac : arrêter, c’est possible et utile à tout âge',
 'Le tabac est une cause majeure de cancers et de maladies du cœur et des poumons. Arrêter réduit les risques, quel que soit l’âge.',
 'Fumer augmente fortement le risque de cancer du poumon, de maladies du cœur, d’accident vasculaire cérébral et de maladies respiratoires. La fumée des autres (tabagisme passif) est aussi dangereuse, surtout pour les enfants.\n\nArrêter est bénéfique à tout âge : les risques diminuent peu à peu après l’arrêt. C’est difficile, mais on est plus efficace avec de l’aide.\n\nParlez-en à votre médecin ou à un centre d’aide à l’arrêt du tabac : des conseils, un suivi et des substituts nicotiniques peuvent doubler vos chances de réussir.',
 'prevention', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/tobacco', 'fr', 1),
('التدخين: الإقلاع ممكن ومفيد في أي عمر',
 'التبغ سبب رئيسي للسرطان وأمراض القلب والرئة. والإقلاع عنه يقلل الخطر مهما كان العمر.',
 'يزيد التدخين بشكل كبير من خطر سرطان الرئة وأمراض القلب والسكتة الدماغية وأمراض الجهاز التنفسي. كما أن التدخين السلبي خطير أيضاً، خاصة على الأطفال.\n\nالإقلاع مفيد في أي عمر، فالمخاطر تنخفض تدريجياً بعد التوقف. والأمر صعب لكنه أسهل بالمساعدة.\n\nتحدث إلى طبيبك أو إلى مركز مساعدة على الإقلاع عن التدخين: فالنصائح والمتابعة والبدائل النيكوتينية قد تضاعف فرص نجاحك.',
 'prevention', 'oms', 'https://www.who.int/ar/news-room/fact-sheets/detail/tobacco', 'ar', 1),
('Tobacco: quitting is possible and worthwhile at any age',
 'Tobacco is a major cause of cancer and of heart and lung disease. Quitting lowers the risk at any age.',
 'Smoking greatly increases the risk of lung cancer, heart disease, stroke and respiratory illness. Secondhand smoke is also harmful, especially for children.\n\nQuitting helps at any age: the risks fall gradually after you stop. It is hard, but much easier with support.\n\nTalk to your doctor or a stop-smoking service: advice, follow-up and nicotine replacement can greatly improve your chances of success.',
 'prevention', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/tobacco', 'en', 1),
('Surpoids et obésité : mieux comprendre pour mieux agir',
 'Un poids trop élevé augmente le risque de diabète, de tension et de maladies du cœur. De petits changements durables aident.',
 'On parle de surpoids chez l’adulte quand l’indice de masse corporelle (IMC) atteint 25, et d’obésité à partir de 30. L’IMC se calcule en divisant le poids (kg) par la taille au carré (m).\n\nUn excès de poids augmente le risque de diabète de type 2, d’hypertension, de maladies du cœur et de certains cancers.\n\nLes bases : une alimentation équilibrée avec moins de sucres et de graisses, plus d’activité physique et un bon sommeil. Évitez les régimes extrêmes. Un médecin ou un diététicien peut vous proposer un programme adapté à votre situation.',
 'nutrition', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/obesity-and-overweight', 'fr', 1),
('زيادة الوزن والسمنة: فهم أفضل لتصرف أفضل',
 'الوزن الزائد يرفع خطر السكري وارتفاع الضغط وأمراض القلب. وتغييرات صغيرة ومستمرة تساعد.',
 'يُعتبر البالغ مصاباً بزيادة الوزن عندما يبلغ مؤشر كتلة الجسم 25، وبالسمنة عندما يبلغ 30 أو أكثر. ويُحسب المؤشر بقسمة الوزن بالكيلوغرام على مربع الطول بالمتر.\n\nتزيد الكيلوغرامات الزائدة من خطر السكري من النوع الثاني وارتفاع الضغط وأمراض القلب وبعض أنواع السرطان.\n\nالأساس هو غذاء متوازن بسكر ودهون أقل، ونشاط بدني أكثر، ونوم جيد. وتجنب الحميات القاسية. ويمكن للطبيب أو اختصاصي التغذية اقتراح برنامج يناسب حالتك.',
 'nutrition', 'oms', 'https://www.who.int/ar/news-room/fact-sheets/detail/obesity-and-overweight', 'ar', 1),
('Overweight and obesity: understand to act better',
 'Excess weight raises the risk of diabetes, high blood pressure and heart disease. Small lasting changes help.',
 'In adults, overweight starts at a body mass index (BMI) of 25 and obesity at 30. BMI is your weight in kilograms divided by your height in metres squared.\n\nExcess weight raises the risk of type 2 diabetes, high blood pressure, heart disease and some cancers.\n\nThe basics: a balanced diet with less sugar and fat, more physical activity and good sleep. Avoid extreme diets. A doctor or dietitian can suggest a plan that suits your situation.',
 'nutrition', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/obesity-and-overweight', 'en', 1),
('Cancer du col de l’utérus : vaccination et dépistage protègent',
 'Presque tous les cas sont liés à un virus (HPV). Le vaccin et le dépistage régulier permettent de s’en protéger.',
 'Le cancer du col de l’utérus est dans la grande majorité des cas causé par une infection persistante par le papillomavirus humain (HPV).\n\nIl peut être largement évité grâce à la vaccination contre le HPV, proposée avant le début de la vie sexuelle, et au dépistage régulier (frottis ou test HPV), qui repère des anomalies avant qu’elles ne deviennent un cancer.\n\nDemandez à votre médecin ou à votre centre de santé à quel âge et à quelle fréquence vous devez faire le dépistage. Consultez sans attendre en cas de saignements inhabituels ou de douleurs pelviennes.',
 'cancer', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/cervical-cancer', 'fr', 1),
('سرطان عنق الرحم: التطعيم والفحص يحميان',
 'تقريباً كل الحالات مرتبطة بفيروس (HPV). واللقاح والفحص المنتظم يوفران الحماية.',
 'ينتج سرطان عنق الرحم في أغلب الحالات عن عدوى مستمرة بفيروس الورم الحليمي البشري (HPV).\n\nيمكن تفاديه إلى حد كبير بفضل التطعيم ضد هذا الفيروس، قبل بدء الحياة الجنسية عادة، وبالفحص الدوري (مسحة عنق الرحم أو اختبار HPV) الذي يكشف التغيرات قبل أن تتحول إلى سرطان.\n\nاسألي طبيبك أو مركزك الصحي عن العمر والوتيرة المناسبين للفحص. وراجعي الطبيب فوراً عند حدوث نزيف غير معتاد أو ألم في الحوض.',
 'cancer', 'oms', 'https://www.who.int/ar/news-room/fact-sheets/detail/cervical-cancer', 'ar', 1),
('Cervical cancer: vaccination and screening protect you',
 'Almost all cases are linked to a virus (HPV). The vaccine and regular screening offer real protection.',
 'Cervical cancer is, in the vast majority of cases, caused by a persistent infection with the human papillomavirus (HPV).\n\nIt can largely be prevented by HPV vaccination, ideally before sexual activity begins, and by regular screening (smear test or HPV test), which finds abnormalities before they turn into cancer.\n\nAsk your doctor or health centre when and how often you should be screened. See a doctor promptly for unusual bleeding or pelvic pain.',
 'cancer', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/cervical-cancer', 'en', 1),
('Dépression : en parler et se faire aider',
 'La dépression est fréquente et se soigne. Une tristesse qui dure et une perte d’intérêt sont des signes qui méritent une consultation.',
 'La dépression est une maladie fréquente, pas une faiblesse. Elle se traduit par une tristesse persistante ou une perte d’intérêt pendant au moins deux semaines, avec souvent de la fatigue, des troubles du sommeil ou de l’appétit et des difficultés à se concentrer.\n\nElle se soigne bien, par le dialogue avec un professionnel, parfois avec un traitement, et avec le soutien des proches.\n\nParlez-en à votre médecin. Si vous avez des pensées de vous faire du mal, parlez-en immédiatement à une personne de confiance ou rendez-vous aux urgences.',
 'autre', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/depression', 'fr', 1),
('الاكتئاب: تحدث واطلب المساعدة',
 'الاكتئاب شائع وقابل للعلاج. الحزن المستمر وفقدان الاهتمام علامتان تستدعيان استشارة طبية.',
 'الاكتئاب مرض شائع وليس ضعفاً. يظهر في شكل حزن مستمر أو فقدان للاهتمام لمدة أسبوعين على الأقل، وغالباً مع التعب واضطراب النوم أو الشهية وصعوبة التركيز.\n\nيمكن علاجه بشكل جيد بالحوار مع مختص وأحياناً بالدواء، وبدعم المقربين.\n\nتحدث إلى طبيبك. وإذا راودتك أفكار بإيذاء نفسك فتحدث فوراً إلى شخص تثق به أو توجه إلى الاستعجالي.',
 'autre', 'oms', 'https://www.who.int/ar/news-room/fact-sheets/detail/depression', 'ar', 1),
('Depression: talk about it and get help',
 'Depression is common and treatable. Lasting sadness and loss of interest are signs worth discussing with a doctor.',
 'Depression is a common illness, not a weakness. It shows up as persistent sadness or loss of interest for at least two weeks, often with tiredness, sleep or appetite changes and difficulty concentrating.\n\nIt can be treated well, through talking with a professional, sometimes with medication, and with the support of those close to you.\n\nTalk to your doctor. If you have thoughts of harming yourself, tell someone you trust straight away or go to the emergency department.',
 'autre', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/depression', 'en', 1),
('Cancer colorectal : le dépistage peut le repérer tôt',
 'Détecté tôt, le cancer du côlon et du rectum se soigne bien. Du sang dans les selles ou un changement durable du transit doivent faire consulter.',
 'Le cancer colorectal touche le côlon ou le rectum. Il débute souvent par de petits polypes qui peuvent être repérés et retirés avant de devenir cancéreux.\n\nParlez à votre médecin si vous remarquez du sang dans les selles, un changement durable du transit, des douleurs au ventre persistantes ou une perte de poids inexpliquée. Un test de dépistage est souvent proposé à partir de 50 ans environ, plus tôt en cas d’antécédents familiaux : demandez ce qui s’applique à vous.\n\nPour réduire le risque : manger plus de fibres, moins de viandes rouges et transformées, bouger régulièrement, ne pas fumer et limiter l’alcool.',
 'cancer', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/colorectal-cancer', 'fr', 1),
('سرطان القولون والمستقيم: الفحص قد يكشفه مبكراً',
 'عند اكتشافه مبكراً يمكن علاجه جيداً. وجود دم في البراز أو تغير مستمر في عادات الإخراج يستدعي استشارة الطبيب.',
 'يصيب سرطان القولون والمستقيم الأمعاء الغليظة أو المستقيم. وغالباً ما يبدأ بزوائد صغيرة (سلائل) يمكن اكتشافها واستئصالها قبل أن تتحول إلى سرطان.\n\nتحدث إلى طبيبك إذا لاحظت دماً في البراز أو تغيراً مستمراً في عادات الإخراج أو ألماً متواصلاً في البطن أو نقصاً غير مبرر في الوزن. وكثيراً ما يُقترح فحص الكشف انطلاقاً من نحو سن الخمسين، وقبل ذلك عند وجود حالات في العائلة، فاسأل عما يناسبك.\n\nللتقليل من الخطر: تناول مزيداً من الألياف وكمية أقل من اللحوم الحمراء والمصنعة، وتحرك بانتظام، وتجنب التدخين، وقلل من الكحول.',
 'cancer', 'oms', 'https://www.who.int/ar/news-room/fact-sheets/detail/colorectal-cancer', 'ar', 1),
('Colorectal cancer: screening can catch it early',
 'Found early, bowel cancer is very treatable. Blood in the stool or a lasting change in bowel habits should prompt a visit.',
 'Colorectal cancer affects the colon or rectum. It often starts as small growths called polyps, which can be found and removed before they turn cancerous.\n\nSee your doctor if you notice blood in your stool, a lasting change in bowel habits, persistent abdominal pain or unexplained weight loss. A screening test is often offered from around age 50, earlier if it runs in your family: ask what applies to you.\n\nTo lower your risk: eat more fibre and less red and processed meat, stay active, do not smoke and limit alcohol.',
 'cancer', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/colorectal-cancer', 'en', 1),
('Hépatite B : un vaccin sûr protège le foie',
 'L’hépatite B est une infection du foie souvent silencieuse. Un vaccin et une prise de sang permettent de se protéger et de se faire dépister.',
 'L’hépatite B est une infection virale du foie. Elle se transmet par le sang, par voie sexuelle et de la mère à l’enfant à la naissance. Elle passe souvent inaperçue, mais peut devenir chronique et mener à une cirrhose ou à un cancer du foie.\n\nLe vaccin est sûr et très efficace ; il fait partie des vaccinations de base. Une simple prise de sang permet de savoir si l’on est infecté ou protégé.\n\nParlez à votre médecin de votre statut vaccinal et du dépistage. Les personnes atteintes peuvent être suivies et traitées pour limiter les complications.',
 'prevention', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/hepatitis-b', 'fr', 1),
('التهاب الكبد B: لقاح آمن يحمي الكبد',
 'التهاب الكبد B عدوى كبدية غالباً بلا أعراض. يوجد لقاح وتحليل دم يتيحان الوقاية والكشف.',
 'التهاب الكبد B عدوى فيروسية تصيب الكبد، وتنتقل عبر الدم والاتصال الجنسي ومن الأم إلى طفلها عند الولادة. وكثيراً ما يمر دون أعراض، لكنه قد يصبح مزمناً ويؤدي إلى تليف الكبد أو سرطانه.\n\nاللقاح آمن وفعال جداً وهو ضمن التطعيمات الأساسية. ويكفي تحليل دم بسيط لمعرفة ما إذا كنت مصاباً أو محمياً.\n\nاسأل طبيبك عن وضعك التطعيمي وعن الفحص. ويمكن متابعة المصابين وعلاجهم للحد من المضاعفات.',
 'prevention', 'oms', 'https://www.who.int/ar/news-room/fact-sheets/detail/hepatitis-b', 'ar', 1),
('Hepatitis B: a safe vaccine protects the liver',
 'Hepatitis B is a liver infection that is often silent. A vaccine and a simple blood test help you stay protected and get tested.',
 'Hepatitis B is a viral infection of the liver. It spreads through blood, sexual contact and from mother to child at birth. It often causes no symptoms, but can become chronic and lead to cirrhosis or liver cancer.\n\nThe vaccine is safe and highly effective, and is part of routine immunisation. A simple blood test shows whether you are infected or protected.\n\nAsk your doctor about your vaccination status and testing. People living with hepatitis B can be monitored and treated to limit complications.',
 'prevention', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/hepatitis-b', 'en', 1),
('Vaccination : suivre le calendrier protège toute la famille',
 'Les vaccins préviennent de nombreuses maladies graves. Gardez le carnet de vaccination à jour, pour les enfants comme pour les adultes.',
 'Les vaccins protègent contre des maladies graves comme la rougeole, la polio, le tétanos ou la coqueluche. Quand beaucoup de personnes sont vaccinées, les plus fragiles sont aussi protégées.\n\nSuivez le calendrier vaccinal national pour vos enfants et gardez leur carnet de vaccination à portée de main. Les adultes ont aussi des rappels (par exemple contre le tétanos) et certains vaccins selon l’âge, la grossesse ou une maladie chronique.\n\nEn cas de doute sur vos vaccins ou ceux de votre enfant, demandez à votre médecin ou à votre centre de santé.',
 'prevention', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/immunization-coverage', 'fr', 1),
('التطعيم: اتباع الرزنامة يحمي العائلة كلها',
 'تقي اللقاحات من أمراض خطيرة كثيرة. حافظ على دفتر التطعيم محدّثاً للأطفال والكبار.',
 'تحمي اللقاحات من أمراض خطيرة مثل الحصبة وشلل الأطفال والكزاز والسعال الديكي. وعندما يكون عدد كبير من الناس ملقحين يحصل الأضعف منهم على حماية أيضاً.\n\nاتبع رزنامة التطعيم الوطنية لأطفالك واحتفظ بدفتر التطعيم. وللكبار أيضاً جرعات منشطة (مثل الكزاز) ولقاحات أخرى حسب العمر أو الحمل أو وجود مرض مزمن.\n\nإذا ساورك شك في تطعيماتك أو تطعيمات طفلك فاسأل طبيبك أو مركزك الصحي.',
 'prevention', 'oms', 'https://www.who.int/ar/news-room/fact-sheets/detail/immunization-coverage', 'ar', 1),
('Vaccination: following the schedule protects the whole family',
 'Vaccines prevent many serious diseases. Keep vaccination records up to date, for children and adults alike.',
 'Vaccines protect against serious diseases such as measles, polio, tetanus and whooping cough. When many people are vaccinated, the most vulnerable are protected too.\n\nFollow the national vaccination schedule for your children and keep their vaccination record to hand. Adults also need boosters (for example against tetanus) and some vaccines depending on age, pregnancy or a chronic condition.\n\nIf you are unsure about your vaccines or your child’s, ask your doctor or health centre.',
 'prevention', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/immunization-coverage', 'en', 1),
('Asthme : bien le contrôler pour vivre normalement',
 'L’asthme est une maladie chronique des bronches. Avec un bon traitement et en évitant les déclencheurs, il se contrôle bien.',
 'L’asthme provoque des sifflements, une toux, une gêne respiratoire ou une oppression dans la poitrine, souvent la nuit ou à l’effort.\n\nLes crises peuvent être déclenchées par les allergènes (acariens, pollens), la fumée de tabac, l’air froid ou des infections. Le traitement associe souvent un traitement de fond, à prendre régulièrement même sans symptômes, et un traitement de secours à garder sur soi.\n\nSuivez le plan défini avec votre médecin et ne le modifiez pas seul. Si la gêne respiratoire est importante et ne cède pas au traitement de secours, appelez les urgences.',
 'autre', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/asthma', 'fr', 1),
('الربو: السيطرة عليه تتيح حياة طبيعية',
 'الربو مرض مزمن في الشعب الهوائية. مع علاج جيد وتجنب المحفزات يمكن التحكم فيه.',
 'يسبب الربو صفيراً في الصدر وسعالاً وضيقاً في التنفس أو إحساساً بانضغاط الصدر، وغالباً ليلاً أو عند بذل مجهود.\n\nقد تثيره مسببات الحساسية (الغبار والحبوب اللقاحية) ودخان التبغ والهواء البارد والعدوى. ويجمع العلاج غالباً بين دواء أساسي يؤخذ بانتظام حتى دون أعراض ودواء إسعافي يُحمل دائماً.\n\nاتبع الخطة التي حددها طبيبك ولا تغيرها بنفسك. وإذا اشتد ضيق التنفس ولم يتحسن بالدواء الإسعافي فاتصل بالإسعاف.',
 'autre', 'oms', 'https://www.who.int/ar/news-room/fact-sheets/detail/asthma', 'ar', 1),
('Asthma: good control means a normal life',
 'Asthma is a long-term lung condition. With the right treatment and by avoiding triggers, it can be well controlled.',
 'Asthma causes wheezing, coughing, shortness of breath or chest tightness, often at night or during exercise.\n\nAttacks can be triggered by allergens (dust mites, pollen), tobacco smoke, cold air or infections. Treatment often combines a controller medicine, taken regularly even without symptoms, and a reliever you keep with you.\n\nFollow the plan agreed with your doctor and do not change it on your own. If breathing is severely difficult and the reliever does not help, call emergency services.',
 'autre', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/asthma', 'en', 1),
('Réduire le sel : un geste simple pour la tension',
 'Trop de sel fait monter la tension. Moins de 5 g par jour, et surtout moins d’aliments transformés, protège le cœur.',
 'Un excès de sel augmente la tension artérielle et le risque de maladies du cœur et d’AVC. Les recommandations générales sont de rester sous 5 g de sel par jour, soit environ une petite cuillère à café.\n\nLe sel se cache surtout dans le pain, les fromages, les charcuteries, les conserves, les plats préparés et les sauces. Lisez les étiquettes.\n\nCuisinez avec des herbes, des épices, du citron ou de l’ail, goûtez avant de saler et ne laissez pas la salière sur la table. Si vous avez de la tension, suivez les conseils de votre médecin.',
 'tension', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/salt-reduction', 'fr', 1),
('تقليل الملح: خطوة بسيطة لضغط الدم',
 'الإفراط في الملح يرفع ضغط الدم. أقل من 5 غرامات يومياً، مع تقليل الأغذية المصنعة، يحمي القلب.',
 'يرفع الإفراط في الملح ضغط الدم ويزيد خطر أمراض القلب والسكتة الدماغية. وتوصي الإرشادات العامة بألا يتجاوز الاستهلاك 5 غرامات من الملح يومياً، أي نحو ملعقة صغيرة.\n\nيختبئ الملح خصوصاً في الخبز والأجبان واللحوم المقددة والمعلبات والأطباق الجاهزة والصلصات. فاقرأ الملصقات الغذائية.\n\nاستعمل الأعشاب والتوابل والليمون والثوم في الطبخ، وتذوق الطعام قبل إضافة الملح، ولا تضع المملحة على المائدة. وإذا كنت مصاباً بارتفاع الضغط فاتبع نصائح طبيبك.',
 'tension', 'oms', 'https://www.who.int/ar/news-room/fact-sheets/detail/salt-reduction', 'ar', 1),
('Cutting salt: a simple step for blood pressure',
 'Too much salt raises blood pressure. Under 5 g a day, and fewer processed foods, protects the heart.',
 'Eating too much salt raises blood pressure and the risk of heart disease and stroke. General guidance is to stay under 5 g of salt a day, about one level teaspoon.\n\nSalt hides mostly in bread, cheese, cured meats, canned food, ready meals and sauces. Read the labels.\n\nCook with herbs, spices, lemon or garlic, taste before adding salt and keep the salt shaker off the table. If you have high blood pressure, follow your doctor’s advice.',
 'tension', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/salt-reduction', 'en', 1),
('Alcool : des risques pour le foie, le cœur et la route',
 'L’alcool augmente le risque de maladies du foie, de certains cancers et d’accidents. Moins on en consomme, mieux c’est.',
 'L’alcool peut abîmer le foie, le cœur et le cerveau, augmente le risque de plusieurs cancers et provoque de nombreux accidents. Selon l’OMS, aucun niveau de consommation n’est totalement sans risque pour la santé.\n\nNe buvez jamais avant de conduire, pendant la grossesse ou avec certains médicaments. Si vous avez du mal à contrôler votre consommation, ce n’est pas une faiblesse : c’est un problème de santé qui se soigne.\n\nParlez-en à votre médecin, qui peut vous orienter vers une aide adaptée.',
 'prevention', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/alcohol', 'fr', 1),
('الكحول: مخاطر على الكبد والقلب والطريق',
 'يزيد الكحول خطر أمراض الكبد وبعض أنواع السرطان والحوادث. وكلما قلّ تناوله كان أفضل.',
 'قد يضر الكحول بالكبد والقلب والدماغ، ويزيد خطر عدة أنواع من السرطان، ويتسبب في حوادث كثيرة. وبحسب منظمة الصحة العالمية لا يوجد مستوى استهلاك خالٍ تماماً من المخاطر على الصحة.\n\nلا تتناوله أبداً قبل القيادة أو أثناء الحمل أو مع بعض الأدوية. وإذا وجدت صعوبة في التحكم في استهلاكك فليس ذلك ضعفاً بل مشكلة صحية يمكن علاجها.\n\nتحدث إلى طبيبك ليوجهك إلى المساعدة المناسبة.',
 'prevention', 'oms', 'https://www.who.int/ar/news-room/fact-sheets/detail/alcohol', 'ar', 1),
('Alcohol: risks for the liver, heart and road',
 'Alcohol raises the risk of liver disease, some cancers and accidents. The less you drink, the better.',
 'Alcohol can damage the liver, heart and brain, raises the risk of several cancers and causes many accidents. According to WHO, no level of alcohol consumption is completely free of health risk.\n\nNever drink before driving, during pregnancy or with certain medicines. If you find it hard to control your drinking, that is not a weakness: it is a health problem that can be treated.\n\nTalk to your doctor, who can point you to suitable help.',
 'prevention', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/alcohol', 'en', 1),
('Sécurité routière : ceinture, casque et vitesse sauvent des vies',
 'Les accidents de la route sont une cause majeure de décès chez les jeunes. Quelques réflexes réduisent fortement le risque.',
 'Les accidents de la route sont une cause majeure de décès et de handicap, surtout chez les jeunes.\n\nLes gestes qui protègent : attacher sa ceinture, à l’avant comme à l’arrière ; porter un casque à moto, à scooter et à vélo ; installer les enfants dans un siège adapté ; respecter les limitations de vitesse ; ne jamais conduire après avoir bu ni fatigué ; ne pas utiliser le téléphone au volant.\n\nPiétons, cyclistes et motocyclistes sont les plus exposés : soyez visible et prudent aux traversées.',
 'prevention', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/road-traffic-injuries', 'fr', 1),
('السلامة المرورية: الحزام والخوذة والسرعة تنقذ الأرواح',
 'حوادث الطرق سبب رئيسي للوفاة لدى الشباب. وبعض السلوكيات تقلل الخطر كثيراً.',
 'تُعدّ حوادث الطرق سبباً رئيسياً للوفاة والإعاقة، خاصة لدى الشباب.\n\nمن السلوكيات الواقية: ربط حزام الأمان في المقعدين الأمامي والخلفي، وارتداء الخوذة على الدراجة النارية والدراجة الهوائية، ووضع الأطفال في مقعد مناسب، واحترام حدود السرعة، وعدم القيادة بعد شرب الكحول أو مع التعب، وعدم استعمال الهاتف أثناء السياقة.\n\nالمشاة وراكبو الدراجات هم الأكثر عرضة للخطر، فكن مرئياً وحذراً عند العبور.',
 'prevention', 'oms', 'https://www.who.int/ar/news-room/fact-sheets/detail/road-traffic-injuries', 'ar', 1),
('Road safety: seat belts, helmets and speed save lives',
 'Road crashes are a leading cause of death among young people. A few habits greatly reduce the risk.',
 'Road crashes are a major cause of death and disability, especially among young people.\n\nHabits that protect: wearing a seat belt in the front and back; wearing a helmet on motorbikes, scooters and bicycles; using a suitable child seat; respecting speed limits; never driving after drinking or when tired; not using a phone while driving.\n\nPedestrians, cyclists and motorcyclists are most at risk: be visible and careful at crossings.',
 'prevention', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/road-traffic-injuries', 'en', 1),
('Santé bucco-dentaire : des dents saines, un corps en meilleure santé',
 'Se brosser les dents deux fois par jour, limiter le sucre et consulter un dentiste évitent caries et maladies des gencives.',
 'Les caries et les maladies des gencives sont très fréquentes mais largement évitables.\n\nBrossez-vous les dents deux fois par jour avec un dentifrice fluoré, pendant environ deux minutes. Limitez les boissons et aliments sucrés, surtout entre les repas, et ne fumez pas. Consultez un dentiste régulièrement, au moins une fois par an.\n\nDes gencives qui saignent souvent, une douleur dentaire ou une plaie dans la bouche qui ne guérit pas doivent être montrées à un professionnel.',
 'prevention', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/oral-health', 'fr', 1),
('صحة الفم والأسنان: أسنان سليمة وجسم أفضل صحة',
 'تفريش الأسنان مرتين يومياً وتقليل السكر وزيارة طبيب الأسنان تقي من التسوس وأمراض اللثة.',
 'التسوس وأمراض اللثة شائعة جداً لكن يمكن تفاديها إلى حد كبير.\n\nنظف أسنانك مرتين يومياً بمعجون يحتوي على الفلورايد لمدة دقيقتين تقريباً. وقلل المشروبات والأطعمة السكرية خاصة بين الوجبات، وتجنب التدخين. وزر طبيب الأسنان بانتظام، مرة في السنة على الأقل.\n\nإذا تكرر نزيف اللثة أو شعرت بألم في الأسنان أو ظهر جرح في الفم لا يلتئم فاعرض نفسك على مختص.',
 'prevention', 'oms', 'https://www.who.int/ar/news-room/fact-sheets/detail/oral-health', 'ar', 1),
('Oral health: healthy teeth, a healthier body',
 'Brushing twice a day, cutting back on sugar and seeing a dentist help prevent cavities and gum disease.',
 'Cavities and gum disease are very common but largely preventable.\n\nBrush your teeth twice a day with fluoride toothpaste for about two minutes. Limit sugary food and drinks, especially between meals, and do not smoke. See a dentist regularly, at least once a year.\n\nGums that bleed often, tooth pain or a mouth sore that does not heal should be checked by a professional.',
 'prevention', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/oral-health', 'en', 1),
('Sécurité des aliments : cinq gestes pour éviter les intoxications',
 'Hygiène, séparation du cru et du cuit, cuisson, bonne température et eau sûre : les bases pour bien manger sans risque.',
 'Des aliments contaminés peuvent provoquer des diarrhées, des vomissements et des infections parfois graves, surtout chez les enfants, les femmes enceintes et les personnes âgées.\n\nCinq règles simples : se laver les mains et garder les surfaces propres ; séparer les aliments crus et cuits ; bien cuire, surtout la viande, la volaille, les œufs et le poisson ; conserver les aliments à bonne température, réfrigérateur en dessous de 5 °C ; utiliser de l’eau et des produits sûrs.\n\nNe laissez pas les plats cuits longtemps à température ambiante, surtout en été.',
 'nutrition', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/food-safety', 'fr', 1),
('سلامة الغذاء: خمس خطوات لتفادي التسمم الغذائي',
 'النظافة وفصل النيء عن المطبوخ والطهي الجيد والحرارة المناسبة والماء الآمن: أساس الأكل بلا مخاطر.',
 'قد تسبب الأطعمة الملوثة إسهالاً وقيئاً وعدوى خطيرة أحياناً، خاصة عند الأطفال والحوامل وكبار السن.\n\nخمس قواعد بسيطة: غسل اليدين وإبقاء الأسطح نظيفة، وفصل الأطعمة النيئة عن المطبوخة، والطهي الجيد خصوصاً للحوم والدواجن والبيض والسمك، وحفظ الطعام في درجة حرارة مناسبة بحيث يكون الثلاجة أقل من 5 درجات مئوية، واستعمال ماء ومواد آمنة.\n\nلا تترك الأطباق المطبوخة طويلاً في درجة حرارة الغرفة، خاصة في الصيف.',
 'nutrition', 'oms', 'https://www.who.int/ar/news-room/fact-sheets/detail/food-safety', 'ar', 1),
('Food safety: five habits to avoid food poisoning',
 'Cleanliness, keeping raw and cooked apart, thorough cooking, safe temperatures and safe water: the basics of eating without risk.',
 'Contaminated food can cause diarrhoea, vomiting and sometimes serious infections, especially in children, pregnant women and older people.\n\nFive simple rules: wash your hands and keep surfaces clean; keep raw and cooked food apart; cook thoroughly, especially meat, poultry, eggs and fish; keep food at safe temperatures, with the fridge below 5 °C; use safe water and ingredients.\n\nDo not leave cooked dishes at room temperature for long, especially in summer.',
 'nutrition', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/food-safety', 'en', 1),
('Grippe saisonnière : se vacciner et limiter la contagion',
 'La grippe est fréquente en hiver. Le vaccin annuel et quelques gestes d’hygiène protègent, surtout les personnes fragiles.',
 'La grippe saisonnière provoque de la fièvre, de la toux, un mal de gorge, des courbatures et une grande fatigue. Elle guérit le plus souvent en quelques jours, mais peut être grave chez les personnes âgées, les femmes enceintes, les jeunes enfants et les personnes atteintes de maladies chroniques.\n\nLe vaccin annuel est recommandé en priorité pour ces personnes et pour les soignants. Lavez-vous souvent les mains, couvrez-vous la bouche quand vous toussez et restez chez vous si vous êtes malade.\n\nConsultez vite en cas de difficulté à respirer, de fièvre qui dure ou si vous faites partie des personnes à risque.',
 'prevention', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/influenza-(seasonal)', 'fr', 1),
('الإنفلونزا الموسمية: التطعيم وتقليل العدوى',
 'الإنفلونزا شائعة في الشتاء. اللقاح السنوي وبعض عادات النظافة يحميان خاصة الفئات الهشة.',
 'تسبب الإنفلونزا الموسمية حمى وسعالاً والتهاب الحلق وآلاماً في الجسم وتعباً شديداً. وتزول غالباً في أيام قليلة، لكنها قد تكون خطيرة عند كبار السن والحوامل والأطفال الصغار والمصابين بأمراض مزمنة.\n\nيُوصى باللقاح السنوي خصوصاً لهذه الفئات ولمقدمي الرعاية الصحية. اغسل يديك كثيراً، وغطِّ فمك عند السعال، وابقَ في البيت إذا كنت مريضاً.\n\nراجع الطبيب سريعاً عند صعوبة التنفس أو استمرار الحمى أو إذا كنت من الفئات المعرضة للخطر.',
 'prevention', 'oms', 'https://www.who.int/ar/news-room/fact-sheets/detail/influenza-(seasonal)', 'ar', 1),
('Seasonal flu: vaccination and limiting spread',
 'Flu is common in winter. The yearly vaccine and a few hygiene habits protect, especially vulnerable people.',
 'Seasonal flu causes fever, cough, sore throat, aches and heavy tiredness. Most people recover within days, but it can be serious in older adults, pregnant women, young children and people with chronic conditions.\n\nThe yearly vaccine is recommended first of all for these groups and for health workers. Wash your hands often, cover your mouth when you cough and stay home if you are ill.\n\nSee a doctor quickly if you have difficulty breathing, a fever that lasts, or if you are in an at-risk group.',
 'prevention', 'oms', 'https://www.who.int/news-room/fact-sheets/detail/influenza-(seasonal)', 'en', 1);

-- on n'ajoute que les articles absents (même titre + même langue)
INSERT INTO article (titre, resume, contenu, categorie, source, source_url, langue, publie)
SELECT t.titre, t.resume, t.contenu, t.categorie, t.source, t.source_url, t.langue, t.publie
FROM tmp_article t
WHERE NOT EXISTS (SELECT 1 FROM article a WHERE a.titre = t.titre AND a.langue = t.langue);

DROP TEMPORARY TABLE tmp_article;

-- Alertes de démonstration (aussi sans doublon). Les liens vers les articles se font par titre.
INSERT INTO alerte (type, titre, message, langue, article_id)
SELECT 'campagne', 'Journée mondiale du diabète',
 'Chaque année autour du 14 novembre, des actions de sensibilisation et de dépistage du diabète sont organisées. Renseignez-vous auprès de votre centre de santé.',
 'fr', (SELECT id FROM article WHERE titre = 'Diabète : comprendre la glycémie et se faire suivre' AND langue = 'fr' LIMIT 1)
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM alerte WHERE titre = 'Journée mondiale du diabète' AND langue = 'fr');

INSERT INTO alerte (type, titre, message, langue, article_id)
SELECT 'depistage', 'Dépistage : pensez à votre bilan annuel',
 'Glycémie, cholestérol, tension : un bilan régulier permet de repérer les problèmes tôt. Prenez rendez-vous avec votre médecin.',
 'fr', NULL
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM alerte WHERE titre = 'Dépistage : pensez à votre bilan annuel' AND langue = 'fr');

INSERT INTO alerte (type, titre, message, langue, article_id)
SELECT 'article', 'Nouvel article : Hypertension',
 'Un nouvel article explique pourquoi il faut mesurer sa tension régulièrement.',
 'fr', (SELECT id FROM article WHERE titre = 'Hypertension : le tueur silencieux à surveiller' AND langue = 'fr' LIMIT 1)
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM alerte WHERE titre = 'Nouvel article : Hypertension' AND langue = 'fr');

INSERT INTO alerte (type, titre, message, langue, article_id)
SELECT 'depistage', 'تذكير: افحص ضغطك وسكرك',
 'ينصح بإجراء فحص دوري للسكر والضغط والكوليسترول. خذ موعداً مع طبيبك.',
 'ar', NULL
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM alerte WHERE titre = 'تذكير: افحص ضغطك وسكرك' AND langue = 'ar');

INSERT INTO alerte (type, titre, message, langue, article_id)
SELECT 'campagne', 'Check your health this year',
 'Regular blood tests help detect diabetes, high blood pressure and cholesterol early. Book an appointment with your doctor.',
 'en', NULL
FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM alerte WHERE titre = 'Check your health this year' AND langue = 'en');