<?php
/**
 * controllers/AlertCalendar.php
 * Crée automatiquement des alertes santé d'après la DATE DU JOUR, à partir du calendrier des journées
 * internationales de la santé (config/health_days.php). Une alerte est créée en français, en arabe et en anglais,
 * visible de quelques jours avant la journée jusqu'à la fin de la journée (ou de la semaine / du mois).
 *
 * Chaque journée n'est créée qu'UNE fois par an (table alerte_calendrier) : si l'admin supprime une alerte,
 * elle n'est pas recréée le lendemain.
 */
class AlertCalendar
{
    private const LANGS = ['fr', 'ar', 'en'];
    /** Catégories dont on sait relier l'alerte à un article du site */
    private const LINKABLE = ['diabete', 'tension', 'cholesterol', 'cancer', 'nutrition'];

    public static function days(): array
    {
        return require __DIR__ . '/../config/health_days.php';
    }

    // ------------------------------------------------------------------
    // Une fois par jour, automatiquement (appelé par InfoController)
    // ------------------------------------------------------------------

    public static function maybeRun(PDO $db): void
    {
        try {
            $db->exec('CREATE TABLE IF NOT EXISTS import_meta (
                           cle VARCHAR(50) NOT NULL PRIMARY KEY,
                           valeur BIGINT NOT NULL DEFAULT 0
                       ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            $db->exec("INSERT IGNORE INTO import_meta (cle, valeur) VALUES ('alertes_jour', 0)");

            $today = (int) self::today()->format('Ymd');
            $stmt  = $db->prepare("UPDATE import_meta SET valeur = :t WHERE cle = 'alertes_jour' AND valeur <> :t2");
            $stmt->execute(['t' => $today, 't2' => $today]);
            if ($stmt->rowCount() !== 1) {
                return;     // déjà fait aujourd'hui
            }
            self::run($db);
        } catch (Throwable $e) {
            // Un problème de calendrier ne doit jamais empêcher la page de s'afficher
        }
    }

    // ------------------------------------------------------------------
    // Création des alertes du jour
    // ------------------------------------------------------------------

    /** @return int nombre d'alertes créées (3 par journée : fr, ar, en) */
    public static function run(PDO $db, ?DateTimeImmutable $today = null): int
    {
        $today = $today ?? self::today();
        $db->exec('CREATE TABLE IF NOT EXISTS alerte_calendrier (
                       cle VARCHAR(60) NOT NULL,
                       annee SMALLINT NOT NULL,
                       created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                       PRIMARY KEY (cle, annee)
                   ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

        $claim  = $db->prepare('INSERT IGNORE INTO alerte_calendrier (cle, annee) VALUES (:cle, :annee)');
        $link   = $db->prepare("SELECT id FROM article WHERE categorie = :c AND langue = :l AND publie = 1 ORDER BY id ASC LIMIT 1");
        $insert = $db->prepare(
            'INSERT INTO alerte (type, titre, message, langue, public, date_debut, date_fin, article_id)
             VALUES (:type, :titre, :message, :langue, :public, :debut, :fin, :article)'
        );
        $created = 0;
        $year    = (int) $today->format('Y');

        foreach (self::days() as $day) {
            $avant = max(0, (int) ($day['avant'] ?? 3));
            foreach ([$year, $year + 1] as $y) {   // l'année suivante : fenêtre qui commence avant le 1er janvier
                $occ = self::occurrence($day, $y);
                if ($occ === null) {
                    continue;
                }
                [$start, $end] = $occ;
                $debut = $start->modify('-' . $avant . ' days');
                if ($today < $debut || $today > $end) {
                    continue;                      // pas encore / plus d'actualité
                }

                // « Réserver » cette journée pour cette année : une seule création, même si l'admin supprime l'alerte
                $claim->execute(['cle' => (string) $day['cle'], 'annee' => $y]);
                if ($claim->rowCount() !== 1) {
                    continue;
                }

                $type = in_array($day['type'] ?? 'campagne', ['campagne', 'depistage'], true) ? ($day['type'] ?? 'campagne') : 'campagne';
                foreach (self::LANGS as $l) {
                    $articleId = null;
                    if (($day['lier'] ?? true) && in_array($day['categorie'] ?? '', self::LINKABLE, true)) {
                        $link->execute(['c' => $day['categorie'], 'l' => $l]);
                        $found = $link->fetchColumn();
                        $articleId = $found !== false ? (int) $found : null;
                    }
                    $insert->execute([
                        'type'    => $type,
                        'titre'   => mb_substr((string) $day['titre'][$l], 0, 150),
                        'message' => mb_substr((string) $day['message'][$l], 0, 500),
                        'langue'  => $l,
                        'public'  => in_array($day['public'] ?? 'tous', ['tous', 'enfants', 'aines'], true) ? ($day['public'] ?? 'tous') : 'tous',
                        'debut'   => $debut->format('Y-m-d'),
                        'fin'     => $end->format('Y-m-d'),
                        'article' => $articleId,
                    ]);
                    $created++;
                }
            }
        }
        return $created;
    }

    // ------------------------------------------------------------------

    /** Date du jour à Tunis (le projet est tunisien) */
    private static function today(): DateTimeImmutable
    {
        return new DateTimeImmutable('today', new DateTimeZone('Africa/Tunis'));
    }

    /** @return array{0:DateTimeImmutable,1:DateTimeImmutable}|null début et fin de la journée pour l'année donnée */
    private static function occurrence(array $day, int $year): ?array
    {
        $tz = new DateTimeZone('Africa/Tunis');
        if (isset($day['regle'])) {                 // ex : 2e jeudi de mars
            $r     = $day['regle'];
            $first = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, (int) $r['mois']), $tz);
            $delta = (((int) $r['jour_semaine']) - (int) $first->format('N') + 7) % 7;
            $date  = $first->modify('+' . ($delta + 7 * (((int) $r['rang']) - 1)) . ' days');
            return [$date, $date];
        }
        if (!checkdate((int) $day['mois'], (int) $day['jour'], $year)) {
            return null;
        }
        $start = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, (int) $day['mois'], (int) $day['jour']), $tz);
        $end   = $start;
        if (isset($day['fin_mois'], $day['fin_jour']) && checkdate((int) $day['fin_mois'], (int) $day['fin_jour'], $year)) {
            $end = new DateTimeImmutable(sprintf('%04d-%02d-%02d', $year, (int) $day['fin_mois'], (int) $day['fin_jour']), $tz);
        }
        return [$start, $end];
    }
}
