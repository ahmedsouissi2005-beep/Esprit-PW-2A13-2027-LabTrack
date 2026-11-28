-- ============================================================
-- LabTrack - Données de démonstration du Dossier médical (FACULTATIF)
-- Crée un dossier pour le PREMIER compte patient (il doit en exister un) et lui ajoute un historique réaliste.
-- À exécuter après database.sql (ou après avoir ouvert une fois la page Dossier). Les dates sont relatives à aujourd'hui.
-- À exécuter UNE SEULE fois (sinon les entrées seraient ajoutées en double).
-- ============================================================
USE labtrack;

INSERT INTO dossier_medical (user_id, groupe_sanguin, date_naissance, allergies, maladies_chroniques, contact_urgence_nom, contact_urgence_tel)
SELECT u.id, 'O+', '1990-05-14', 'Pénicilline', 'Diabète de type 2', 'Sami Ben Ali', '98123456'
FROM utilisateur u
WHERE u.role = 'patient'
  AND NOT EXISTS (SELECT 1 FROM dossier_medical d WHERE d.user_id = u.id)
ORDER BY u.id ASC
LIMIT 1;

SET @dossier := (SELECT d.id FROM dossier_medical d JOIN utilisateur u ON u.id = d.user_id WHERE u.role = 'patient' ORDER BY u.id ASC LIMIT 1);

-- Glycémie à jeun : en hausse puis hors plage (g/L, normale 0,70 - 1,10)
INSERT INTO entree_medicale (dossier_id, type, titre, date_entree, valeur, unite, ref_min, ref_max, notes) VALUES
(@dossier, 'analyse', 'Glycémie à jeun', DATE_SUB(CURDATE(), INTERVAL 400 DAY), 0.98, 'g/L', 0.70, 1.10, NULL),
(@dossier, 'analyse', 'Glycémie à jeun', DATE_SUB(CURDATE(), INTERVAL 270 DAY), 1.04, 'g/L', 0.70, 1.10, NULL),
(@dossier, 'analyse', 'Glycémie à jeun', DATE_SUB(CURDATE(), INTERVAL 150 DAY), 1.18, 'g/L', 0.70, 1.10, 'Contrôle conseillé par le médecin'),
(@dossier, 'analyse', 'Glycémie à jeun', DATE_SUB(CURDATE(), INTERVAL 30 DAY), 1.32, 'g/L', 0.70, 1.10, NULL),
-- HbA1c
(@dossier, 'analyse', 'HbA1c', DATE_SUB(CURDATE(), INTERVAL 150 DAY), 6.4, '%', 4.0, 5.6, NULL),
(@dossier, 'analyse', 'HbA1c', DATE_SUB(CURDATE(), INTERVAL 30 DAY), 6.9, '%', 4.0, 5.6, NULL),
-- Cholestérol total : normal
(@dossier, 'analyse', 'Cholestérol total', DATE_SUB(CURDATE(), INTERVAL 270 DAY), 1.85, 'g/L', 1.20, 2.00, NULL),
(@dossier, 'analyse', 'Cholestérol total', DATE_SUB(CURDATE(), INTERVAL 30 DAY), 1.78, 'g/L', 1.20, 2.00, NULL),
-- Hémoglobine : légèrement basse
(@dossier, 'analyse', 'Hémoglobine', DATE_SUB(CURDATE(), INTERVAL 30 DAY), 11.8, 'g/dL', 12.0, 16.0, NULL),
-- Traitement en cours et traitement terminé
(@dossier, 'medicament', 'Metformine 850 mg', DATE_SUB(CURDATE(), INTERVAL 150 DAY), NULL, NULL, NULL, NULL, NULL),
(@dossier, 'medicament', 'Amoxicilline', DATE_SUB(CURDATE(), INTERVAL 200 DAY), NULL, NULL, NULL, NULL, '1 comprimé matin et soir');
UPDATE entree_medicale SET notes = '1 comprimé matin et soir' WHERE dossier_id = @dossier AND titre = 'Metformine 850 mg';
UPDATE entree_medicale SET date_fin = DATE_SUB(CURDATE(), INTERVAL 193 DAY) WHERE dossier_id = @dossier AND titre = 'Amoxicilline';

-- Symptômes, mode de vie, visite
INSERT INTO entree_medicale (dossier_id, type, titre, date_entree, valeur, unite, intensite, notes) VALUES
(@dossier, 'symptome', 'Maux de tête', DATE_SUB(CURDATE(), INTERVAL 12 DAY), NULL, NULL, 2, NULL),
(@dossier, 'symptome', 'Fatigue', DATE_SUB(CURDATE(), INTERVAL 5 DAY), NULL, NULL, 3, 'Surtout l’après-midi'),
(@dossier, 'sommeil', 'Sommeil', DATE_SUB(CURDATE(), INTERVAL 3 DAY), 6.5, 'h', NULL, NULL),
(@dossier, 'sommeil', 'Sommeil', DATE_SUB(CURDATE(), INTERVAL 2 DAY), 7.5, 'h', NULL, NULL),
(@dossier, 'sommeil', 'Sommeil', DATE_SUB(CURDATE(), INTERVAL 1 DAY), 7, 'h', NULL, NULL),
(@dossier, 'sport', 'Marche rapide', DATE_SUB(CURDATE(), INTERVAL 2 DAY), 40, 'min', NULL, NULL),
(@dossier, 'sport', 'Natation', DATE_SUB(CURDATE(), INTERVAL 4 DAY), 30, 'min', NULL, NULL),
(@dossier, 'visite', 'Consultation endocrinologue', DATE_SUB(CURDATE(), INTERVAL 28 DAY), NULL, NULL, NULL, 'Ajustement du traitement, régime pauvre en sucres rapides');
