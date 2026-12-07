<?php
/**
 * What-If/config/lang/module_ar.php - Module What-If : navigation entre l'assistant et le programme,
 * valeurs reprises du dossier médical et formulaire « Préparer mon programme », en arabe.
 * Chargé par What-If/config/lang/ar.php.
 */
return [
    // التنقل داخل الوحدة
    'etsi_tab_assistant'   => 'مساعد « ماذا لو »',
    'etsi_tab_programme'   => 'برنامجي',

    // قيم مأخوذة من الملف الطبي (قراءة فقط)
    'etsi_med_none'        => 'ليس لديك ملف طبي بعد. عندما تملؤه (الحساسية، الأمراض، العلاجات) ستُملأ هذه الاستمارة مسبقًا من أجلك.',
    'etsi_med_create'      => 'فتح ملفي الطبي',
    'etsi_med_caution'     => 'يذكر ملفك علاجًا أو مرضًا مزمنًا أو أعراضًا حديثة: قبل أي تغيير كبير (رياضة مكثفة، حمية) اطلب نصيحة طبيبك.',
    'etsi_med_badge'       => 'الملف',
    'etsi_med_badge_help'  => 'قيمة مأخوذة من ملفك الطبي',
    'etsi_med_prefilled'   => 'القيم التي تحمل علامة « الملف » مأخوذة من ملفك الطبي. تحقّق منها وعدّلها عند الحاجة.',

    // استمارة « إعداد برنامجي »
    'etsi_f_title'          => 'إعداد برنامجي',
    'etsi_f_intro'          => 'أجب عن هذه الأسئلة: يحسب LabTrack احتياجاتك ثم يُعدّ لك برنامجًا للوجبات والرياضة والنوم تتابعه يومًا بعد يوم.',
    'etsi_f_new'            => 'برنامج جديد',
    'etsi_f_back'           => 'العودة إلى برنامجي',
    'etsi_f_lists_help'     => 'ضع علامة على ما يخصّك. إن لم تضع أي علامة: لا شيء.',
    'etsi_f_other'          => 'أخرى (يرجى التحديد)',
    'etsi_f_duree'          => 'مدة البرنامج',
    'etsi_f_weeks'          => 'أسابيع',
    'etsi_f_duree_help'     => 'من 4 إلى 26 أسبوعًا: ستسجّل تقدّمك كل يوم خلال هذه الفترة.',
    'etsi_f_section_ai'     => 'الإعداد',
    'etsi_f_ai'             => 'إعداد البرنامج بواسطة Gemini (الذكاء الاصطناعي من Google)',
    'etsi_f_ai_help'        => 'تُرسَل إجاباتك على هذه الاستمارة (وليس اسمك أو بريدك الإلكتروني أبدًا) إلى Google Gemini، العرض المجاني: قد تحتفظ Google بها وتراجعها. بدون هذه الخانة يُعَدّ البرنامج حسب قواعد LabTrack.',
    'etsi_f_ai_off'         => 'لم يتم إعداد Gemini على هذا الخادم: سيُعَدّ البرنامج حسب قواعد LabTrack.',
    'etsi_f_submit'         => 'إعداد برنامجي',
    'etsi_f_loading_title'  => 'جارٍ إعداد برنامجك…',
    'etsi_f_loading_text'   => 'مع Gemini قد يستغرق ذلك دقيقة أو دقيقتين. أبقِ هذه الصفحة مفتوحة.',
    'etsi_f_errors'         => 'بعض الحقول تحتاج إلى تصحيح: هي مُشار إليها أدناه.',
    'etsi_f_err_required'   => 'هذا الحقل إلزامي.',
    'etsi_f_err_duree'      => 'اختر مدة بين %d و%d أسبوعًا.',
    'etsi_f_ready_ai'       => 'برنامجك جاهز: أُعِدّ بواسطة Gemini ثم تحقّق منه LabTrack.',
    'etsi_f_ready_rules'    => 'برنامجك جاهز: أُعِدّ حسب قواعد LabTrack.',
    'etsi_f_ready_fallback' => 'برنامجك جاهز. لم يتمكن Gemini من الإجابة (غير متاح أو بلوغ الحد اليومي)، لذلك أُعِدّ حسب قواعد LabTrack.',
    'etsi_f_help_genre'     => 'يُستعمل فقط لتقدير احتياجاتك من الطاقة.',
    'etsi_f_help_eau'       => 'كأس واحدة ≈ 0,25 لتر',
    'etsi_f_help_activite'  => 'قليل: مرة إلى مرتين في الأسبوع · معتدل: 3 إلى 4 مرات · مكثف: 5 مرات أو أكثر.',
    'etsi_f_help_assis'     => 'بما في ذلك العمل والشاشات والتنقّل.',
    'etsi_f_help_tca'       => 'فقدان الشهية، الشره المرضي… تبقى إجابتك سرّية.',
    'etsi_f_help_climat'    => 'هل تعيش أو تمارس الرياضة في الحرّ غالبًا؟',
];
