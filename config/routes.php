<?php
/**
 * config/routes.php
 * Table de routage : ?page=clé  =>  [Contrôleur, méthode]
 * Pour ajouter une page : créer la vue, la méthode du contrôleur, puis une ligne ici.
 */
return [
    // ---------------- FRONTOFFICE (template Novena) ----------------
    'home'         => ['AuthController', 'home'],
    'login'        => ['AuthController', 'loginPage'],
    'register'     => ['AuthController', 'registerPage'],
    'forgot_password' => ['AuthController', 'forgotPasswordPage'], // mot de passe oublié : demande du code
    'reset_password'  => ['AuthController', 'resetPasswordPage'],  // code reçu (5 min) + nouveau mot de passe
    'logout'       => ['AuthController', 'logoutAction'],
    'dashboard'    => ['AuthController', 'dashboard'],
    'profile'      => ['AuthController', 'profile'],
    'set_lang'     => ['AuthController', 'changeLang'],
    'avatar'       => ['AuthController', 'avatar'],      // photo de profil (servie par PHP)

    // ---------------- DOSSIER MÉDICAL (Fatma) ----------------
    'dossier'               => ['DossierController', 'index'],         // page principale
    'dossier_edit'          => ['DossierController', 'editDossier'],   // créer / modifier l'essentiel
    'dossier_delete'        => ['DossierController', 'deleteDossier'], // POST
    'dossier_entry'         => ['DossierController', 'entryForm'],     // ajouter (sans id) / modifier (?id=)
    'dossier_entry_delete'  => ['DossierController', 'deleteEntry'],   // POST
    'dossier_analysis'      => ['DossierController', 'analysis'],      // évolution d'une analyse
    'dossier_consult_start' => ['DossierController', 'consultStart'],  // POST : active le mode consultation
    'dossier_consult'       => ['DossierController', 'consult'],       // vue médecin en lecture seule
    'dossier_consult_exit'  => ['DossierController', 'consultExit'],   // POST : sortie (mot de passe)

    // ---------------- ANALYSES SANGUINES (Ismail) ----------------
    'analyses'        => ['AnalyseController', 'index'],    // dernières valeurs, bilans, comparaison
    'scan_bilan'      => ['AnalyseController', 'scan'],     // lire un compte rendu (coller le texte) ; ?manual=1 : saisie à la main
    'analyse_save'    => ['AnalyseController', 'save'],     // POST : enregistrer après vérification (nouveau ou ?id=)
    'analyse_bilan'   => ['AnalyseController', 'show'],     // un bilan expliqué (?id=)
    'analyse_edit'    => ['AnalyseController', 'edit'],     // modifier un bilan (?id=)
    'analyse_delete'  => ['AnalyseController', 'delete'],   // POST
    'analyse_compare' => ['AnalyseController', 'compare'],  // comparer deux bilans (?a=&b=)
    'analyse_file'    => ['AnalyseController', 'file'],     // photo / PDF joint (servi par PHP après contrôle)
    'analyse_ai'      => ['AnalyseController', 'aiAsk'],    // POST : l'assistant IA explique le bilan ou répond à une question

    // ---------------- RAPPELS & VISITES ----------------
    'rappels'       => ['RappelController', 'home'],              // aujourd'hui, médicaments, rendez-vous, historique (?tab=)
    'rappel_form'   => ['RappelController', 'reminderForm'],      // rappel de médicament : ajout / modification (?id=)
    'rappel_delete' => ['RappelController', 'deleteReminder'],
    'rappel_take'   => ['RappelController', 'take'],              // POST : prise cochée "pris" / "oublié"
    'rdv_form'      => ['RappelController', 'appointmentForm'],   // rendez-vous : ajout / modification (?id=)
    'rdv_status'    => ['RappelController', 'appointmentStatus'], // POST : fait / annulé / prévu
    'rdv_delete'    => ['RappelController', 'deleteAppointment'],
    'rappels_print' => ['RappelController', 'printPlan'],         // plan de prise imprimable (?owner=)
    'rappel_stock'  => ['RappelController', 'refill'],            // POST : nouveau stock d'un médicament
    'rdv_ics'       => ['RappelController', 'exportCalendar'],    // agenda .ics : ?id= ou ?all=1
    'rappel_ai'     => ['RappelController', 'aiAssist'],          // POST : assistant IA (phrase dictée / tapée, ou photo d'ordonnance)

    // ---------------- INFOS ET ALERTES SANTÉ (Fadi) ----------------
    'infos'            => ['InfoController', 'index'],            // articles : recherche, filtres, pagination
    'info_article'     => ['InfoController', 'show'],             // un article (?id=) + lien vers la source officielle
    'info_favorites'   => ['InfoController', 'favorites'],        // mes favoris
    'info_favorite'    => ['InfoController', 'toggleFavorite'],   // POST : ajouter / retirer un favori
    'info_alerts'      => ['InfoController', 'alerts'],           // mes alertes (nouvel article, campagne, dépistage)
    'info_alert_read'  => ['InfoController', 'markAlertRead'],    // POST : alerte lue (ou toutes)
    'info_ai'          => ['InfoController', 'aiExplain'],        // POST : l'IA explique l'article simplement

    // ---------------- ESPACE FAMILLE (Ahmed) ----------------
    'family'             => ['FamilyController', 'familyHome'],       // mes familles, invitations reçues, créer
    'family_view'        => ['FamilyController', 'familyView'],       // tableau de bord (?id=&tab=)
    'family_invite'      => ['FamilyController', 'invite'],           // POST : inviter avec nom + code privé
    'family_invite_cancel' => ['FamilyController', 'cancelInvitation'],
    'family_member'      => ['FamilyController', 'memberForm'],       // profil à charge : ajout / modification
    'family_member_remove' => ['FamilyController', 'removeMember'],
    'family_role'        => ['FamilyController', 'changeRole'],
    'family_shares'      => ['FamilyController', 'updateShares'],     // consentement : ce que je partage
    'family_leave'       => ['FamilyController', 'leave'],
    'family_rename'      => ['FamilyController', 'rename'],
    'family_delete'      => ['FamilyController', 'deleteFamily'],
    'family_message'     => ['FamilyController', 'postMessage'],
    'family_message_delete' => ['FamilyController', 'deleteMessage'],
    'family_unread'      => ['FamilyController', 'unreadJson'],       // GET JSON : point rouge + notification (toutes les 15 s)
    'family_card'        => ['FamilyController', 'emergencyCard'],    // carte d'urgence + QR code
    'urgence'            => ['FamilyController', 'publicCard'],       // page ouverte par le QR code (?t=jeton)
    'family_ai_summary'  => ['FamilyController', 'aiSummary'],        // POST : résumé de la semaine par l'IA (gestionnaire, aidants)

    // ---------------- BACKOFFICE (template Registrar, rôle admin) ----------------
    'admin'        => ['AdminController', 'dashboard'],
    'admin_users'  => ['AdminController', 'users'],
    'admin_user_form' => ['AdminController', 'userForm'], // ajout (sans id) ou modification (?id=)
    'admin_role'   => ['AdminController', 'updateRole'],
    'admin_delete' => ['AdminController', 'deleteUser'],
    'admin_dossiers'       => ['AdminDossierController', 'dossiers'],      // dossiers médicaux : liste, recherche, filtres
    'admin_dossier'        => ['AdminDossierController', 'dossierView'],   // un dossier et ses entrées
    'admin_dossier_form'   => ['AdminDossierController', 'dossierForm'],   // ajout (sans id) / modification
    'admin_dossier_delete' => ['AdminDossierController', 'dossierDelete'], // POST
    'admin_entry_form'     => ['AdminDossierController', 'entryForm'],     // ajout (?dossier_id=) / modification (?id=)
    'admin_entry_delete'   => ['AdminDossierController', 'entryDelete'],   // POST
    'admin_analyses'       => ['AnalyseController', 'admin'],              // analyses sanguines : chiffres seulement
    'admin_rappels'       => ['RappelController', 'admin'],          // CRUD des rappels, prises et rendez-vous par propriétaire
    'admin_articles'       => ['AdminInfoController', 'articles'],         // infos santé : articles (CRUD)
    'admin_article_form'   => ['AdminInfoController', 'articleForm'],
    'admin_article_delete' => ['AdminInfoController', 'deleteArticle'],      // POST
    'admin_article_import' => ['AdminInfoController', 'importArticles'],     // POST : importer les flux officiels
    'admin_alerts'         => ['AdminInfoController', 'alerts'],           // infos santé : alertes (CRUD)
    'admin_alert_form'     => ['AdminInfoController', 'alertForm'],
    'admin_alert_delete'   => ['AdminInfoController', 'deleteAlert'],        // POST
    'admin_alert_calendar' => ['AdminInfoController', 'calendarAlerts'],     // POST : alertes des journées de la santé
    'admin_families'      => ['FamilyController', 'adminFamilies'],   // familles : liste, recherche, statistiques
    'admin_family'        => ['FamilyController', 'adminFamily'],     // membres d'une famille (sans données de santé)
    'admin_family_delete' => ['FamilyController', 'adminDeleteFamily'],
    'admin_family_member_remove' => ['FamilyController', 'adminRemoveMember'],
    'admin_family_form'   => ['FamilyController', 'adminFamilyForm'],  // famille : ajout (sans id) / modification (?id=)
    'admin_family_member_form' => ['FamilyController', 'adminMemberForm'], // membre : modification (?id=&member=)

    // ===== Module 5 « Et si… » (Yassine) =====
    // ----- Frontoffice : assistant What-If (Google Gemini) -----
    'etsi'     => ['AssistantController', 'page'],   // conversations (?id= : conversation ouverte au chargement)
    'etsi_api' => ['AssistantController', 'api'],    // POST JSON (X-CSRF-Token) : state, open, send, delete, consent, withdraw, transcribe (dictée)

    // ----- Frontoffice : mon programme bien-être et suivi -----
    'etsi_programme'        => ['ProgrammeController', 'page'],            // tableau de bord + suivi (?id=, ?tab=)
    'etsi_programme_form'   => ['ProgrammeController', 'form'],            // formulaire puis préparation du programme
    'etsi_programme_print'  => ['ProgrammeController', 'printProgramme'],  // programme imprimable (?id=)
    'etsi_programme_week'   => ['ProgrammeController', 'weekToggle'],      // POST : cocher / décocher une semaine
    'etsi_programme_delete' => ['ProgrammeController', 'deleteProgramme'], // POST : supprimer un programme
    'etsi_suivi_delete'     => ['ProgrammeController', 'suiviDelete'],     // POST : supprimer la journée d'aujourd'hui

    // ----- Backoffice (administrateur) -----
    'admin_etsi'                  => ['CoachAdminController', 'dashboard'],       // statistiques + catalogue d'aliments
    'admin_etsi_categorie'        => ['CoachAdminController', 'categorieForm'],   // catégorie : ajout / modification (?id=)
    'admin_etsi_categorie_delete' => ['CoachAdminController', 'categorieDelete'], // POST : supprimer (si elle est vide)
    'admin_etsi_aliment'          => ['CoachAdminController', 'alimentForm'],     // aliment : ajout / modification (?id=)
    'admin_etsi_aliment_toggle'   => ['CoachAdminController', 'alimentToggle'],   // POST : activer / désactiver
    'admin_etsi_aliment_delete'   => ['CoachAdminController', 'alimentDelete'],   // POST : supprimer
];
