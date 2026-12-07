-- ============================================================
-- LabTrack - Module 5 « Et si… » (What If)
-- Tables du module, base de données : labtrack
--
-- Ces tables sont aussi créées automatiquement au premier passage sur le
-- module (ConversationService::ensureTables et ProgrammeController::ensureTables) :
-- ce fichier sert de référence et peut être exécuté dans phpMyAdmin (onglet
-- SQL) APRÈS le database.sql commun, qui crée la table utilisateur.
--
-- Données de départ, insérées par le PHP au premier usage si les tables sont vides :
--   - etsi_coach_categorie <- What-If/config/coach_aliments.php
--   - etsi_coach_aliment   <- What-If/config/coach_aliments.php
--
-- Confidentialité : chaque conversation, chaque programme et chaque appel à
-- Gemini appartient à un utilisateur (user_id). Les contrôleurs ne lisent et ne
-- modifient que les lignes du compte connecté ; la suppression d'un compte
-- supprime ses données (ON DELETE CASCADE).
-- ============================================================

USE labtrack;

-- ------------------------------------------------------------
-- Assistant What-If (Google Gemini)
-- ------------------------------------------------------------

-- Conversations : titre, mémoire courte (faits utiles donnés par l'utilisateur,
-- tenue à jour par Gemini) et indicateur « urgence signalée »
CREATE TABLE IF NOT EXISTS etsi_ia_conversation (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    titre VARCHAR(80) NOT NULL DEFAULT '',
    memoire TEXT NULL,
    urgence TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ia_conv_user (user_id, updated_at),
    CONSTRAINT fk_ia_conv_user FOREIGN KEY (user_id) REFERENCES utilisateur(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Messages d'une conversation (meta : urgence, suggestions et modèle d'une réponse, en JSON)
CREATE TABLE IF NOT EXISTS etsi_ia_message (
    id INT AUTO_INCREMENT PRIMARY KEY,
    conversation_id INT NOT NULL,
    role ENUM('user','assistant') NOT NULL,
    contenu MEDIUMTEXT NOT NULL,
    meta TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ia_msg_conv (conversation_id, id),
    CONSTRAINT fk_ia_msg_conv FOREIGN KEY (conversation_id) REFERENCES etsi_ia_conversation(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Journal des appels à Gemini (assistant, programmes et dictée vocale) : limites par compte et
-- statistiques du backoffice. Aucun texte de question ni de réponse n'y est gardé.
CREATE TABLE IF NOT EXISTS etsi_ia_appel (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    type ENUM('assistant','programme','voix') NOT NULL,
    statut VARCHAR(20) NOT NULL,
    modele VARCHAR(60) NOT NULL DEFAULT '',
    duree_ms INT UNSIGNED NOT NULL DEFAULT 0,
    jetons INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_ia_appel_user (user_id, type, created_at),
    KEY idx_ia_appel_date (created_at),
    CONSTRAINT fk_ia_appel_user FOREIGN KEY (user_id) REFERENCES utilisateur(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Accord donné avant le premier message (version du texte d'information acceptée)
CREATE TABLE IF NOT EXISTS etsi_ia_accord (
    user_id INT PRIMARY KEY,
    version SMALLINT UNSIGNED NOT NULL,
    accepted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_ia_accord_user FOREIGN KEY (user_id) REFERENCES utilisateur(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- Programme bien-être (formulaire, programme, suivi)
-- ------------------------------------------------------------

CREATE TABLE IF NOT EXISTS etsi_coach_programme (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    objectif VARCHAR(20) NOT NULL,
    duree_semaines TINYINT UNSIGNED NOT NULL,
    profil TEXT NOT NULL,
    estimations TEXT NOT NULL,
    contenu MEDIUMTEXT NOT NULL,
    semaines_faites VARCHAR(255) NOT NULL DEFAULT '',
    modele VARCHAR(60) NOT NULL DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_coach_prog_user (user_id),
    CONSTRAINT fk_coach_prog_user FOREIGN KEY (user_id) REFERENCES utilisateur(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Suivi quotidien d'un programme (un relevé par jour)
CREATE TABLE IF NOT EXISTS etsi_coach_suivi (
    id INT AUTO_INCREMENT PRIMARY KEY,
    programme_id INT NOT NULL,
    date_suivi DATE NOT NULL,
    poids DECIMAL(4,1) NULL,
    eau_l DECIMAL(3,1) NULL,
    sommeil_h DECIMAL(3,1) NULL,
    seances TINYINT UNSIGNED NULL,
    humeur TINYINT UNSIGNED NULL,
    note VARCHAR(200) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_coach_suivi (programme_id, date_suivi),
    CONSTRAINT fk_coach_suivi_prog FOREIGN KEY (programme_id) REFERENCES etsi_coach_programme(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Catalogue d'aliments (CRUD du backoffice) : catégories (1) -> aliments (N)
CREATE TABLE IF NOT EXISTS etsi_coach_categorie (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nom_fr VARCHAR(60) NOT NULL,
    nom_ar VARCHAR(60) NOT NULL DEFAULT '',
    nom_en VARCHAR(60) NOT NULL DEFAULT '',
    role ENUM('legumes','fruits','cereales','legumineuses','proteines','laitiers','graisses','boissons','autre') NOT NULL DEFAULT 'autre',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_coach_categorie (nom_fr)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS etsi_coach_aliment (
    id INT AUTO_INCREMENT PRIMARY KEY,
    categorie_id INT NOT NULL,
    nom_fr VARCHAR(80) NOT NULL,
    nom_ar VARCHAR(80) NOT NULL DEFAULT '',
    nom_en VARCHAR(80) NOT NULL DEFAULT '',
    kcal SMALLINT UNSIGNED NOT NULL,
    proteines DECIMAL(4,1) NOT NULL,
    glucides DECIMAL(4,1) NOT NULL,
    lipides DECIMAL(4,1) NOT NULL,
    portion_habituelle VARCHAR(60) NULL,
    allergenes VARCHAR(120) NULL,
    est_local TINYINT(1) NOT NULL DEFAULT 1,
    actif TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_coach_aliment (nom_fr),
    KEY idx_coach_aliment_cat (categorie_id, actif),
    CONSTRAINT fk_coach_aliment_cat FOREIGN KEY (categorie_id) REFERENCES etsi_coach_categorie(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
