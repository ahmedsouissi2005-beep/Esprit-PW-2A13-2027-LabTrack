<?php
/**
 * config/health_days.php
 * Calendrier des journées, semaines et mois internationaux de la santé (dates de l'OMS et de l'ONU).
 * Le site en fait des ALERTES automatiques, en français, arabe et anglais, quand la date approche.
 *
 * Chaque ligne :
 *   cle        : identifiant unique (jamais modifié : évite de recréer deux fois la même alerte)
 *   mois, jour : date fixe de la journée (ou DÉBUT de la semaine / du mois)
 *   fin_mois, fin_jour : (facultatif) fin d'une semaine ou d'un mois
 *   regle      : (à la place de mois/jour) jour variable : ['mois' => 3, 'jour_semaine' => 4, 'rang' => 2]
 *                = 2e jeudi de mars (jour_semaine : 1 = lundi ... 7 = dimanche)
 *   avant      : (facultatif, défaut 3) l'alerte apparaît N jours AVANT la date
 *   categorie  : catégorie des articles du site ; pour diabète, tension, cholestérol, cancer et nutrition,
 *                l'alerte est liée à un article de même catégorie et de même langue
 *   lier       : (facultatif) false = ne pas relier l'alerte à un article (si aucun article du site ne correspond au sujet)
 *   type       : (facultatif) campagne (défaut) | depistage
 *   titre, message : textes [fr, ar, en]  (titre : 150 caractères max, message : 500 max)
 * Pour ajouter une journée, copiez une ligne et changez la cle, la date et les textes.
 */
return [
    ['cle' => 'cancer_monde', 'mois' => 2, 'jour' => 4, 'categorie' => 'cancer', 'type' => 'depistage',
     'titre'   => ['fr' => 'Journée mondiale contre le cancer', 'ar' => 'اليوم العالمي للسرطان', 'en' => 'World Cancer Day'],
     'message' => ['fr' => 'Le 4 février, on rappelle qu’un cancer détecté tôt se soigne mieux. Renseignez-vous sur les dépistages adaptés à votre âge auprès de votre médecin.',
                   'ar' => 'في 4 فبراير نذكّر بأن السرطان الذي يُكتشف مبكراً يسهل علاجه. اسأل طبيبك عن الفحوصات المناسبة لعمرك.',
                   'en' => 'On 4 February we remember that cancer found early is easier to treat. Ask your doctor which screenings suit your age.']],

    ['cle' => 'audition', 'mois' => 3, 'jour' => 3, 'categorie' => 'autre',
     'titre'   => ['fr' => 'Journée mondiale de l’audition', 'ar' => 'اليوم العالمي للسمع', 'en' => 'World Hearing Day'],
     'message' => ['fr' => 'Protégez votre audition : baissez le volume des casques et évitez les bruits forts. Consultez si vous entendez moins bien.',
                   'ar' => 'احمِ سمعك بخفض صوت السماعات وتجنب الضجيج العالي. راجع الطبيب إذا لاحظت تراجعاً في السمع.',
                   'en' => 'Protect your hearing: keep headphone volume low and avoid loud noise. See a doctor if you notice hearing loss.']],

    ['cle' => 'rein', 'regle' => ['mois' => 3, 'jour_semaine' => 4, 'rang' => 2], 'categorie' => 'autre',
     'titre'   => ['fr' => 'Journée mondiale du rein', 'ar' => 'اليوم العالمي للكلى', 'en' => 'World Kidney Day'],
     'message' => ['fr' => 'Vos reins filtrent le sang chaque jour. Faites contrôler votre tension et votre glycémie, et buvez assez d’eau : le diabète et l’hypertension sont des causes fréquentes de maladie rénale.',
                   'ar' => 'تقوم الكلى بتصفية الدم يومياً. افحص ضغطك ومستوى السكر واشرب الماء بكفاية: فالسكري وارتفاع الضغط من الأسباب الشائعة لأمراض الكلى.',
                   'en' => 'Your kidneys filter your blood every day. Have your blood pressure and blood sugar checked and drink enough water: diabetes and high blood pressure are common causes of kidney disease.']],

    ['cle' => 'bucco_dentaire', 'mois' => 3, 'jour' => 20, 'categorie' => 'prevention',
     'titre'   => ['fr' => 'Journée mondiale de la santé bucco-dentaire', 'ar' => 'اليوم العالمي لصحة الفم', 'en' => 'World Oral Health Day'],
     'message' => ['fr' => 'Brossez-vous les dents deux fois par jour avec un dentifrice fluoré et consultez un dentiste au moins une fois par an.',
                   'ar' => 'نظّف أسنانك مرتين يومياً بمعجون يحتوي على الفلورايد وزر طبيب الأسنان مرة في السنة على الأقل.',
                   'en' => 'Brush twice a day with fluoride toothpaste and see a dentist at least once a year.']],

    ['cle' => 'tuberculose', 'mois' => 3, 'jour' => 24, 'categorie' => 'prevention',
     'titre'   => ['fr' => 'Journée mondiale de la tuberculose', 'ar' => 'اليوم العالمي للسل', 'en' => 'World Tuberculosis Day'],
     'message' => ['fr' => 'Une toux qui dure plus de deux semaines, de la fièvre ou une perte de poids inexpliquée doivent faire consulter. La tuberculose se soigne.',
                   'ar' => 'السعال الذي يدوم أكثر من أسبوعين أو الحمى أو فقدان الوزن غير المبرر يستدعي استشارة الطبيب. السل مرض يمكن علاجه.',
                   'en' => 'A cough lasting more than two weeks, fever or unexplained weight loss should prompt a medical visit. Tuberculosis can be treated.']],

    ['cle' => 'sante_mondiale', 'mois' => 4, 'jour' => 7, 'categorie' => 'prevention',
     'titre'   => ['fr' => 'Journée mondiale de la santé', 'ar' => 'اليوم العالمي للصحة', 'en' => 'World Health Day'],
     'message' => ['fr' => 'Le 7 avril, l’OMS met la santé à l’honneur. Un bilan régulier chez votre médecin permet de repérer les problèmes tôt.',
                   'ar' => 'في 7 أبريل تسلّط منظمة الصحة العالمية الضوء على الصحة. الفحص الدوري عند الطبيب يساعد على اكتشاف المشاكل مبكراً.',
                   'en' => 'On 7 April WHO puts health in the spotlight. A regular check-up with your doctor helps spot problems early.']],

    ['cle' => 'semaine_vaccination', 'mois' => 4, 'jour' => 24, 'fin_mois' => 4, 'fin_jour' => 30, 'categorie' => 'prevention',
     'titre'   => ['fr' => 'Semaine mondiale de la vaccination', 'ar' => 'أسبوع التطعيم العالمي', 'en' => 'World Immunization Week'],
     'message' => ['fr' => 'Vérifiez votre carnet de vaccination et celui de vos enfants. Demandez à votre médecin ou à votre centre de santé quels vaccins sont à jour.',
                   'ar' => 'راجع دفتر التطعيم الخاص بك وبأطفالك. اسأل طبيبك أو مركزك الصحي عن اللقاحات المحدّثة.',
                   'en' => 'Check your vaccination record and your children’s. Ask your doctor or health centre which vaccines are up to date.']],

    ['cle' => 'paludisme', 'mois' => 4, 'jour' => 25, 'categorie' => 'prevention',
     'titre'   => ['fr' => 'Journée mondiale du paludisme', 'ar' => 'اليوم العالمي للملاريا', 'en' => 'World Malaria Day'],
     'message' => ['fr' => 'Avant de voyager en zone à risque, demandez conseil à un médecin : protection contre les moustiques et traitement préventif. Une fièvre au retour d’un voyage impose de consulter.',
                   'ar' => 'قبل السفر إلى منطقة معرّضة للخطر، اسأل طبيباً عن الوقاية من البعوض والعلاج الوقائي. وإذا أصبت بحمى بعد العودة فراجع الطبيب.',
                   'en' => 'Before travelling to an at-risk area, ask a doctor about mosquito protection and preventive treatment. Fever after a trip means you should see a doctor.']],

    ['cle' => 'hygiene_mains', 'mois' => 5, 'jour' => 5, 'categorie' => 'prevention',
     'titre'   => ['fr' => 'Journée mondiale de l’hygiène des mains', 'ar' => 'اليوم العالمي لنظافة اليدين', 'en' => 'World Hand Hygiene Day'],
     'message' => ['fr' => 'Se laver les mains à l’eau et au savon pendant 20 secondes limite la transmission de nombreuses infections.',
                   'ar' => 'غسل اليدين بالماء والصابون لمدة 20 ثانية يحدّ من انتقال كثير من العدوى.',
                   'en' => 'Washing your hands with soap and water for 20 seconds limits the spread of many infections.']],

    ['cle' => 'asthme', 'regle' => ['mois' => 5, 'jour_semaine' => 2, 'rang' => 1], 'categorie' => 'autre',
     'titre'   => ['fr' => 'Journée mondiale de l’asthme', 'ar' => 'اليوم العالمي للربو', 'en' => 'World Asthma Day'],
     'message' => ['fr' => 'Suivez le traitement prescrit même sans symptômes, gardez votre traitement de secours sur vous et évitez vos déclencheurs (fumée, allergènes).',
                   'ar' => 'التزم بالعلاج الموصوف حتى دون أعراض، واحمل دواء الإسعاف معك، وتجنب المحفزات مثل الدخان ومسببات الحساسية.',
                   'en' => 'Follow your prescribed treatment even without symptoms, keep your reliever with you and avoid your triggers (smoke, allergens).']],

    ['cle' => 'hypertension', 'mois' => 5, 'jour' => 17, 'categorie' => 'tension', 'type' => 'depistage',
     'titre'   => ['fr' => 'Journée mondiale de l’hypertension', 'ar' => 'اليوم العالمي لارتفاع ضغط الدم', 'en' => 'World Hypertension Day'],
     'message' => ['fr' => 'L’hypertension se sent rarement. Faites mesurer votre tension régulièrement et réduisez le sel.',
                   'ar' => 'نادراً ما نشعر بارتفاع الضغط. قِس ضغطك بانتظام وقلّل من الملح.',
                   'en' => 'High blood pressure rarely causes symptoms. Have your blood pressure checked regularly and cut down on salt.']],

    ['cle' => 'sans_tabac', 'mois' => 5, 'jour' => 31, 'categorie' => 'prevention',
     'titre'   => ['fr' => 'Journée mondiale sans tabac', 'ar' => 'اليوم العالمي للامتناع عن التدخين', 'en' => 'World No Tobacco Day'],
     'message' => ['fr' => 'Arrêter de fumer est bénéfique à tout âge. Parlez-en à votre médecin : un accompagnement double vos chances de réussir.',
                   'ar' => 'الإقلاع عن التدخين مفيد في أي عمر. تحدث إلى طبيبك: فالمرافقة قد تضاعف فرص نجاحك.',
                   'en' => 'Quitting smoking helps at any age. Talk to your doctor: support can double your chances of success.']],

    ['cle' => 'don_sang', 'mois' => 6, 'jour' => 14, 'categorie' => 'prevention',
     'titre'   => ['fr' => 'Journée mondiale du donneur de sang', 'ar' => 'اليوم العالمي للتبرع بالدم', 'en' => 'World Blood Donor Day'],
     'message' => ['fr' => 'Un don de sang peut sauver plusieurs vies. Renseignez-vous auprès du centre de transfusion sanguine le plus proche.',
                   'ar' => 'تبرّع واحد بالدم قد ينقذ عدة أرواح. اسأل أقرب مركز لنقل الدم عن كيفية التبرع.',
                   'en' => 'One blood donation can save several lives. Ask your nearest blood transfusion centre how to donate.']],

    ['cle' => 'hepatite', 'mois' => 7, 'jour' => 28, 'categorie' => 'prevention',
     'titre'   => ['fr' => 'Journée mondiale contre l’hépatite', 'ar' => 'اليوم العالمي للالتهاب الكبدي', 'en' => 'World Hepatitis Day'],
     'message' => ['fr' => 'L’hépatite B se prévient par un vaccin sûr. Une simple prise de sang permet de savoir si vous êtes protégé ou infecté.',
                   'ar' => 'يمكن الوقاية من التهاب الكبد B بلقاح آمن. يكفي تحليل دم بسيط لمعرفة ما إذا كنت محمياً أو مصاباً.',
                   'en' => 'Hepatitis B can be prevented with a safe vaccine. A simple blood test shows whether you are protected or infected.']],

    ['cle' => 'semaine_allaitement', 'mois' => 8, 'jour' => 1, 'fin_mois' => 8, 'fin_jour' => 7, 'categorie' => 'nutrition', 'lier' => false,
     'titre'   => ['fr' => 'Semaine mondiale de l’allaitement maternel', 'ar' => 'الأسبوع العالمي للرضاعة الطبيعية', 'en' => 'World Breastfeeding Week'],
     'message' => ['fr' => 'Le lait maternel est l’aliment idéal du nourrisson, notamment pendant les six premiers mois. Demandez conseil à une sage-femme ou à votre médecin.',
                   'ar' => 'حليب الأم هو الغذاء المثالي للرضيع، خاصة خلال الأشهر الستة الأولى. اطلبي النصح من القابلة أو الطبيب.',
                   'en' => 'Breast milk is the ideal food for infants, especially during the first six months. Ask a midwife or your doctor for support.']],

    ['cle' => 'prevention_suicide', 'mois' => 9, 'jour' => 10, 'categorie' => 'autre',
     'titre'   => ['fr' => 'Journée mondiale de la prévention du suicide', 'ar' => 'اليوم العالمي لمنع الانتحار', 'en' => 'World Suicide Prevention Day'],
     'message' => ['fr' => 'Parler peut sauver une vie. Si vous ou un proche traversez une période très difficile, parlez-en à une personne de confiance ou à un médecin, ou rendez-vous aux urgences.',
                   'ar' => 'الحديث قد ينقذ حياة. إذا كنت أنت أو أحد المقربين منك تمرّون بوقت صعب جداً، فتحدث إلى شخص تثق به أو إلى طبيب، أو توجّه إلى الاستعجالي.',
                   'en' => 'Talking can save a life. If you or someone close to you is going through a very hard time, talk to someone you trust or a doctor, or go to the emergency department.']],

    ['cle' => 'securite_patients', 'mois' => 9, 'jour' => 17, 'categorie' => 'prevention',
     'titre'   => ['fr' => 'Journée mondiale de la sécurité des patients', 'ar' => 'اليوم العالمي لسلامة المرضى', 'en' => 'World Patient Safety Day'],
     'message' => ['fr' => 'Posez des questions sur vos traitements, gardez la liste de vos médicaments et signalez tout effet inhabituel à votre médecin ou pharmacien.',
                   'ar' => 'اطرح أسئلة حول علاجك، واحتفظ بقائمة أدويتك، وأبلغ طبيبك أو الصيدلي بأي أثر غير معتاد.',
                   'en' => 'Ask questions about your treatments, keep a list of your medicines and report any unusual effect to your doctor or pharmacist.']],

    ['cle' => 'alzheimer', 'mois' => 9, 'jour' => 21, 'categorie' => 'autre',
     'titre'   => ['fr' => 'Journée mondiale Alzheimer', 'ar' => 'اليوم العالمي للزهايمر', 'en' => 'World Alzheimer’s Day'],
     'message' => ['fr' => 'Des oublis qui gênent la vie quotidienne méritent une consultation. Rester actif, garder des liens sociaux et surveiller sa tension protègent le cerveau.',
                   'ar' => 'النسيان الذي يعيق الحياة اليومية يستحق استشارة الطبيب. النشاط والعلاقات الاجتماعية ومراقبة الضغط تحمي الدماغ.',
                   'en' => 'Memory loss that gets in the way of daily life deserves a medical visit. Staying active, keeping social ties and checking blood pressure help protect the brain.']],

    ['cle' => 'coeur', 'mois' => 9, 'jour' => 29, 'categorie' => 'cholesterol',
     'titre'   => ['fr' => 'Journée mondiale du cœur', 'ar' => 'اليوم العالمي للقلب', 'en' => 'World Heart Day'],
     'message' => ['fr' => 'Faites contrôler votre tension et votre cholestérol, bougez au moins 30 minutes par jour et évitez le tabac pour protéger votre cœur.',
                   'ar' => 'افحص ضغطك والكوليسترول، وتحرّك 30 دقيقة على الأقل يومياً، وتجنب التدخين لحماية قلبك.',
                   'en' => 'Have your blood pressure and cholesterol checked, move at least 30 minutes a day and avoid tobacco to protect your heart.']],

    ['cle' => 'octobre_rose', 'mois' => 10, 'jour' => 1, 'fin_mois' => 10, 'fin_jour' => 31, 'avant' => 0, 'categorie' => 'cancer', 'type' => 'depistage',
     'titre'   => ['fr' => 'Octobre rose : sensibilisation au cancer du sein', 'ar' => 'أكتوبر الوردي: التوعية بسرطان الثدي', 'en' => 'Breast Cancer Awareness Month'],
     'message' => ['fr' => 'Tout le mois d’octobre : renseignez-vous sur le dépistage du cancer du sein et consultez en cas de boule ou de changement inhabituel.',
                   'ar' => 'طوال شهر أكتوبر: استعلمي عن الكشف المبكر عن سرطان الثدي وراجعي الطبيب عند ظهور كتلة أو تغيّر غير معتاد.',
                   'en' => 'All October: find out about breast cancer screening and see a doctor if you notice a lump or an unusual change.']],

    ['cle' => 'sante_mentale', 'mois' => 10, 'jour' => 10, 'categorie' => 'autre',
     'titre'   => ['fr' => 'Journée mondiale de la santé mentale', 'ar' => 'اليوم العالمي للصحة النفسية', 'en' => 'World Mental Health Day'],
     'message' => ['fr' => 'Votre santé mentale compte autant que votre santé physique. Un mal-être qui dure mérite d’être partagé avec un proche ou un professionnel.',
                   'ar' => 'صحتك النفسية لا تقل أهمية عن صحتك الجسدية. الضيق الذي يستمر يستحق أن تشاركه مع قريب أو مختص.',
                   'en' => 'Your mental health matters as much as your physical health. Distress that lasts is worth sharing with someone close or a professional.']],

    ['cle' => 'vue', 'regle' => ['mois' => 10, 'jour_semaine' => 4, 'rang' => 2], 'categorie' => 'autre',
     'titre'   => ['fr' => 'Journée mondiale de la vue', 'ar' => 'اليوم العالمي للنظر', 'en' => 'World Sight Day'],
     'message' => ['fr' => 'Faites contrôler votre vue régulièrement, surtout si vous êtes diabétique ou avez plus de 40 ans. Protégez vos yeux du soleil fort et des écrans prolongés.',
                   'ar' => 'افحص نظرك بانتظام، خاصة إذا كنت مصاباً بالسكري أو تجاوزت الأربعين. واحمِ عينيك من الشمس القوية ومن الشاشات لفترات طويلة.',
                   'en' => 'Have your eyes checked regularly, especially if you have diabetes or are over 40. Protect them from strong sun and long screen time.']],

    ['cle' => 'lavage_mains', 'mois' => 10, 'jour' => 15, 'categorie' => 'prevention',
     'titre'   => ['fr' => 'Journée mondiale du lavage des mains', 'ar' => 'اليوم العالمي لغسل اليدين', 'en' => 'Global Handwashing Day'],
     'message' => ['fr' => 'Un lavage des mains au savon avant les repas et après les toilettes protège de nombreuses maladies.',
                   'ar' => 'غسل اليدين بالصابون قبل الأكل وبعد استعمال المرحاض يقي من أمراض كثيرة.',
                   'en' => 'Washing hands with soap before meals and after using the toilet protects against many diseases.']],

    ['cle' => 'alimentation', 'mois' => 10, 'jour' => 16, 'categorie' => 'nutrition',
     'titre'   => ['fr' => 'Journée mondiale de l’alimentation', 'ar' => 'اليوم العالمي للأغذية', 'en' => 'World Food Day'],
     'message' => ['fr' => 'Plus de fruits, de légumes et de fibres, moins de sel, de sucre et de graisses saturées : une assiette équilibrée protège votre santé.',
                   'ar' => 'مزيد من الخضر والفواكه والألياف، وأقل من الملح والسكر والدهون المشبعة: الطبق المتوازن يحمي صحتك.',
                   'en' => 'More fruit, vegetables and fibre, less salt, sugar and saturated fat: a balanced plate protects your health.']],

    ['cle' => 'osteoporose', 'mois' => 10, 'jour' => 20, 'categorie' => 'autre',
     'titre'   => ['fr' => 'Journée mondiale de l’ostéoporose', 'ar' => 'اليوم العالمي لهشاشة العظام', 'en' => 'World Osteoporosis Day'],
     'message' => ['fr' => 'Calcium, vitamine D, activité physique et arrêt du tabac renforcent vos os. Parlez-en à votre médecin si vous avez plus de 50 ans ou des antécédents de fracture.',
                   'ar' => 'الكالسيوم وفيتامين د والنشاط البدني والإقلاع عن التدخين تقوّي العظام. تحدث إلى طبيبك إذا تجاوزت الخمسين أو سبق أن أصبت بكسر.',
                   'en' => 'Calcium, vitamin D, physical activity and quitting tobacco strengthen your bones. Talk to your doctor if you are over 50 or have had a fracture.']],

    ['cle' => 'poliomyelite', 'mois' => 10, 'jour' => 24, 'categorie' => 'prevention',
     'titre'   => ['fr' => 'Journée mondiale contre la poliomyélite', 'ar' => 'اليوم العالمي لشلل الأطفال', 'en' => 'World Polio Day'],
     'message' => ['fr' => 'Le vaccin protège efficacement contre la polio. Vérifiez que les vaccins de vos enfants sont à jour.',
                   'ar' => 'اللقاح يحمي بفعالية من شلل الأطفال. تأكد من أن تطعيمات أطفالك محدّثة.',
                   'en' => 'The vaccine protects effectively against polio. Check that your children’s vaccines are up to date.']],

    ['cle' => 'avc', 'mois' => 10, 'jour' => 29, 'categorie' => 'tension',
     'titre'   => ['fr' => 'Journée mondiale de l’AVC', 'ar' => 'اليوم العالمي للسكتة الدماغية', 'en' => 'World Stroke Day'],
     'message' => ['fr' => 'Visage qui s’affaisse, bras sans force, difficulté à parler : appelez immédiatement les urgences. Contrôler sa tension réduit le risque d’AVC.',
                   'ar' => 'تدلّي الوجه أو ضعف الذراع أو صعوبة الكلام: اتصل بالإسعاف فوراً. ضبط ضغط الدم يقلل خطر السكتة الدماغية.',
                   'en' => 'Drooping face, weak arm, difficulty speaking: call emergency services immediately. Keeping blood pressure under control lowers stroke risk.']],

    ['cle' => 'mois_cancer_poumon', 'mois' => 11, 'jour' => 1, 'fin_mois' => 11, 'fin_jour' => 30, 'avant' => 0, 'categorie' => 'cancer', 'lier' => false,
     'titre'   => ['fr' => 'Novembre : mois de sensibilisation au cancer du poumon', 'ar' => 'نوفمبر: شهر التوعية بسرطان الرئة', 'en' => 'Lung Cancer Awareness Month'],
     'message' => ['fr' => 'Le tabac est la première cause du cancer du poumon. Une toux persistante ou un essoufflement inhabituel doivent faire consulter.',
                   'ar' => 'التدخين هو السبب الأول لسرطان الرئة. السعال المستمر أو ضيق التنفس غير المعتاد يستدعي استشارة الطبيب.',
                   'en' => 'Tobacco is the leading cause of lung cancer. A lasting cough or unusual breathlessness should prompt a medical visit.']],

    ['cle' => 'pneumonie', 'mois' => 11, 'jour' => 12, 'categorie' => 'autre',
     'titre'   => ['fr' => 'Journée mondiale de la pneumonie', 'ar' => 'اليوم العالمي للالتهاب الرئوي', 'en' => 'World Pneumonia Day'],
     'message' => ['fr' => 'Toux, fièvre et difficultés à respirer, surtout chez un enfant ou une personne âgée, nécessitent un avis médical rapide. Les vaccins aident à la prévenir.',
                   'ar' => 'السعال والحمى وصعوبة التنفس، خاصة عند الطفل أو المسن، تستدعي استشارة طبية سريعة. اللقاحات تساعد على الوقاية.',
                   'en' => 'Cough, fever and breathing difficulty, especially in a child or an older person, need prompt medical advice. Vaccines help prevent it.']],

    ['cle' => 'diabete', 'mois' => 11, 'jour' => 14, 'categorie' => 'diabete', 'type' => 'depistage',
     'titre'   => ['fr' => 'Journée mondiale du diabète', 'ar' => 'اليوم العالمي للسكري', 'en' => 'World Diabetes Day'],
     'message' => ['fr' => 'Chaque 14 novembre, des actions de sensibilisation au diabète sont organisées. Faites mesurer votre glycémie, surtout si vous avez des antécédents familiaux, du surpoids ou plus de 40 ans.',
                   'ar' => 'في 14 نوفمبر من كل عام تُنظَّم حملات للتوعية بالسكري. افحص مستوى السكر، خاصة إذا كان في عائلتك مصابون به أو كنت تعاني من زيادة الوزن أو تجاوزت الأربعين.',
                   'en' => 'Every 14 November, diabetes awareness actions take place. Have your blood sugar checked, especially if diabetes runs in your family, you are overweight or over 40.']],

    ['cle' => 'prematurite', 'mois' => 11, 'jour' => 17, 'categorie' => 'autre',
     'titre'   => ['fr' => 'Journée mondiale de la prématurité', 'ar' => 'اليوم العالمي للأطفال الخُدّج', 'en' => 'World Prematurity Day'],
     'message' => ['fr' => 'Un suivi régulier de la grossesse permet de repérer les risques d’accouchement prématuré. Parlez-en à votre sage-femme ou à votre médecin.',
                   'ar' => 'المتابعة المنتظمة للحمل تساعد على اكتشاف خطر الولادة المبكرة. تحدثي إلى القابلة أو الطبيب.',
                   'en' => 'Regular pregnancy check-ups help spot the risk of premature birth. Talk to your midwife or doctor.']],

    ['cle' => 'semaine_antibiotiques', 'mois' => 11, 'jour' => 18, 'fin_mois' => 11, 'fin_jour' => 24, 'categorie' => 'prevention',
     'titre'   => ['fr' => 'Semaine mondiale pour un bon usage des antibiotiques', 'ar' => 'الأسبوع العالمي للتوعية بمضادات الميكروبات', 'en' => 'World Antimicrobial Awareness Week'],
     'message' => ['fr' => 'Les antibiotiques ne soignent pas les infections virales comme la grippe. Ne les prenez que sur ordonnance et respectez la durée du traitement.',
                   'ar' => 'المضادات الحيوية لا تعالج الالتهابات الفيروسية مثل الإنفلونزا. لا تتناولها إلا بوصفة طبية والتزم بمدة العلاج.',
                   'en' => 'Antibiotics do not treat viral infections such as the flu. Take them only when prescribed and finish the course.']],

    ['cle' => 'sida', 'mois' => 12, 'jour' => 1, 'categorie' => 'prevention', 'type' => 'depistage',
     'titre'   => ['fr' => 'Journée mondiale de lutte contre le sida', 'ar' => 'اليوم العالمي لمكافحة الإيدز', 'en' => 'World AIDS Day'],
     'message' => ['fr' => 'Le 1er décembre : le dépistage du VIH est simple et le traitement permet de vivre en bonne santé. Renseignez-vous auprès de votre médecin ou d’un centre de dépistage.',
                   'ar' => 'في 1 ديسمبر: فحص فيروس نقص المناعة البشرية بسيط، والعلاج يتيح حياة صحية. استعلم لدى طبيبك أو مركز الكشف.',
                   'en' => 'On 1 December: HIV testing is simple and treatment allows people to live healthy lives. Ask your doctor or a testing centre.']],

    ['cle' => 'couverture_sanitaire', 'mois' => 12, 'jour' => 12, 'categorie' => 'prevention',
     'titre'   => ['fr' => 'Journée de la couverture sanitaire universelle', 'ar' => 'اليوم الدولي للتغطية الصحية الشاملة', 'en' => 'Universal Health Coverage Day'],
     'message' => ['fr' => 'Chacun doit pouvoir se soigner sans difficulté financière. Renseignez-vous sur vos droits à la couverture santé.',
                   'ar' => 'يجب أن يتمكن كل شخص من العلاج دون صعوبة مالية. استعلم عن حقوقك في التغطية الصحية.',
                   'en' => 'Everyone should be able to get care without financial hardship. Find out about your health coverage rights.']],
];
