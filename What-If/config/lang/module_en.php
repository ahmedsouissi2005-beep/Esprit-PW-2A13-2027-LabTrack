<?php
/**
 * What-If/config/lang/module_en.php - What-If module: navigation between the assistant and the programme,
 * values taken from the medical record and the "Prepare my programme" form, in English.
 * Loaded by What-If/config/lang/en.php.
 */
return [
    // Module navigation
    'etsi_tab_assistant'   => 'What-If assistant',
    'etsi_tab_programme'   => 'My programme',

    // Values taken from the medical record (read-only)
    'etsi_med_none'        => 'You do not have a medical record yet. Once you fill it in (allergies, conditions, treatments), this form will be pre-filled for you.',
    'etsi_med_create'      => 'Open my medical record',
    'etsi_med_caution'     => 'Your record mentions a treatment, a chronic condition or recent symptoms: before a big change (intense exercise, diet), ask your doctor for advice.',
    'etsi_med_badge'       => 'Record',
    'etsi_med_badge_help'  => 'Value taken from your medical record',
    'etsi_med_prefilled'   => 'Values marked "Record" come from your medical record. Check them and change them if needed.',

    // "Prepare my programme" form
    'etsi_f_title'          => 'Prepare my programme',
    'etsi_f_intro'          => 'Answer these questions: LabTrack estimates your needs, then prepares a meal, exercise and sleep programme for you to follow day after day.',
    'etsi_f_new'            => 'New programme',
    'etsi_f_back'           => 'Back to my programme',
    'etsi_f_lists_help'     => 'Tick what applies to you. Nothing ticked: none.',
    'etsi_f_other'          => 'Other (please specify)',
    'etsi_f_duree'          => 'Programme length',
    'etsi_f_weeks'          => 'weeks',
    'etsi_f_duree_help'     => 'From 4 to 26 weeks: you will record your progress every day during this period.',
    'etsi_f_section_ai'     => 'Preparation',
    'etsi_f_ai'             => 'Prepare the programme with Gemini (Google AI)',
    'etsi_f_ai_help'        => 'Your answers to this form (never your name or e-mail) are sent to Google Gemini, free tier: Google may keep them and have them reviewed. Without this box, the programme is prepared with LabTrack rules.',
    'etsi_f_ai_off'         => 'Gemini is not configured on this server: the programme will be prepared with LabTrack rules.',
    'etsi_f_submit'         => 'Prepare my programme',
    'etsi_f_loading_title'  => 'Preparing your programme…',
    'etsi_f_loading_text'   => 'With Gemini, this can take one or two minutes. Keep this page open.',
    'etsi_f_errors'         => 'Some fields need to be corrected: they are marked below.',
    'etsi_f_err_required'   => 'This field is required.',
    'etsi_f_err_duree'      => 'Choose a length between %d and %d weeks.',
    'etsi_f_ready_ai'       => 'Your programme is ready: it was prepared with Gemini, then checked by LabTrack.',
    'etsi_f_ready_rules'    => 'Your programme is ready: it was prepared with LabTrack rules.',
    'etsi_f_ready_fallback' => 'Your programme is ready. Gemini could not answer (unavailable or daily limit reached), so it was prepared with LabTrack rules.',
    'etsi_f_help_genre'     => 'Only used to estimate your energy needs.',
    'etsi_f_help_eau'       => '1 glass ≈ 0.25 L',
    'etsi_f_help_activite'  => 'Light: 1 to 2 times a week · moderate: 3 to 4 times · intense: 5 times or more.',
    'etsi_f_help_assis'     => 'Including work, screens and transport.',
    'etsi_f_help_tca'       => 'Anorexia, bulimia… Your answer stays private.',
    'etsi_f_help_climat'    => 'Do you live or exercise in the heat often?',
];
