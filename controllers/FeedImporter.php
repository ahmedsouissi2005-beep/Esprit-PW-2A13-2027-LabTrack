<?php
/**
 * controllers/FeedImporter.php
 * Importe de nouveaux articles de santé depuis plusieurs flux RSS/Atom officiels (config/import.php).
 * Chaque article garde son lien vers la page officielle (source_url) : le patient peut vérifier.
 * Les doublons sont évités : un article n'est ajouté que si (lien, langue) n'existe pas déjà.
 */
class FeedImporter
{
    /** Mots-clés (anglais, français, arabe) -> catégorie ; le premier qui correspond gagne */
    private const KEYWORDS = [
        'diabete'     => ['diabet', 'diabète', 'insulin', 'السكري'],
        'tension'     => ['hypertension', 'blood pressure', 'tension artérielle', 'ضغط الدم'],
        'cholesterol' => ['cholesterol', 'cholestérol', 'cardiovascular', 'cardiovasculaire', 'heart disease', 'infarctus', 'القلب'],
        'cancer'      => ['cancer', 'tumour', 'tumor', 'oncolog', 'سرطان'],
        'nutrition'   => ['nutrition', 'diet', 'obesity', 'food', 'alimentation', 'obésité', 'تغذية', 'السمنة'],
        'prevention'  => ['vaccin', 'immuniz', 'screening', 'dépistage', 'prevention', 'prévention', 'tobacco', 'tabac', 'لقاح', 'تطعيم'],
    ];

    /** Pour les flux généraux (option 'filtre') : on ne garde que les articles qui parlent de santé */
    private const HEALTH_WORDS = [
        'en' => ['health', 'disease', 'medical', 'vaccin', 'outbreak', 'patient', 'hospital', 'cancer', 'diabet', 'epidemic', 'virus', 'nutrition', 'malaria', 'polio'],
        'fr' => ['santé', 'maladie', 'médic', 'vaccin', 'épidémie', 'patient', 'hôpital', 'cancer', 'diabète', 'virus', 'nutrition', 'paludisme'],
        'ar' => ['الصحة', 'صحي', 'صحية', 'مرض', 'أمراض', 'وباء', 'لقاح', 'علاج', 'سرطان', 'السكري', 'مستشفى', 'مستشفيات', 'فيروس', 'تغذية'],
    ];

    /** Phrase ajoutée au texte importé (le formulaire admin exige 50 caractères au minimum) ; %s = nom de la source */
    private const FOOTER = [
        'en' => 'Source: %s (official feed). Read the full text on the official website using the source link.',
        'fr' => 'Source : %s (flux officiel). Lisez le texte complet sur le site officiel grâce au lien source.',
        'ar' => 'المصدر: %s (الخلاصة الرسمية). اقرأ النص الكامل على الموقع الرسمي عبر رابط المصدر.',
    ];

    public static function config(): array
    {
        return require __DIR__ . '/../config/import.php';
    }

    // ------------------------------------------------------------------
    // Import automatique (au plus une fois toutes les N heures)
    // ------------------------------------------------------------------

    public static function maybeRun(PDO $db): void
    {
        try {
            $cfg   = self::config();
            $hours = (int) ($cfg['auto_heures'] ?? 0);
            if ($hours <= 0) {
                return;
            }
            $db->exec('CREATE TABLE IF NOT EXISTS import_meta (
                           cle VARCHAR(50) NOT NULL PRIMARY KEY,
                           valeur BIGINT NOT NULL DEFAULT 0
                       ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            $db->exec("INSERT IGNORE INTO import_meta (cle, valeur) VALUES ('derniere_tentative', 0)");

            // Une seule requête « gagne » le droit de lancer l'import (évite deux imports en même temps).
            // On note l'heure AVANT d'essayer : si un site est injoignable, on ne réessaie pas à chaque page.
            $now  = time();
            $stmt = $db->prepare("UPDATE import_meta SET valeur = :now WHERE cle = 'derniere_tentative' AND valeur <= :limite");
            $stmt->execute(['now' => $now, 'limite' => $now - $hours * 3600]);
            if ($stmt->rowCount() !== 1) {
                return;
            }
            self::run($db, (int) ($cfg['budget_auto'] ?? 10));
        } catch (Throwable $e) {
            // Un problème d'import ne doit jamais empêcher le patient de lire les articles
        }
    }

    /** Date (timestamp) du dernier import automatique ou manuel, 0 si jamais */
    public static function lastImport(PDO $db): int
    {
        try {
            return (int) $db->query("SELECT valeur FROM import_meta WHERE cle = 'derniere_tentative'")->fetchColumn();
        } catch (Throwable $e) {
            return 0;
        }
    }

    /** Un import manuel (bouton admin, script) relance le compteur de l'import automatique */
    public static function markImported(PDO $db): void
    {
        $db->exec('CREATE TABLE IF NOT EXISTS import_meta (
                       cle VARCHAR(50) NOT NULL PRIMARY KEY,
                       valeur BIGINT NOT NULL DEFAULT 0
                   ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $db->prepare("INSERT INTO import_meta (cle, valeur) VALUES ('derniere_tentative', :t) ON DUPLICATE KEY UPDATE valeur = :t2")
            ->execute(['t' => time(), 't2' => time()]);
    }

    // ------------------------------------------------------------------
    // Import (bouton admin, script, ou import automatique)
    // ------------------------------------------------------------------

    /**
     * @param int|null $budget secondes maximum pour l'ensemble des flux (null = réglage « budget_manuel »)
     * @return array{added:int, feeds_ok:int, errors:string[], report:string[]}
     */
    public static function run(PDO $db, ?int $budget = null): array
    {
        $cfg     = self::config();
        $budget  = max(1, $budget ?? (int) ($cfg['budget_manuel'] ?? 40));
        $start   = time();
        $added   = 0;
        $feedsOk = 0;
        $errors  = [];
        $report  = [];

        foreach ($cfg['feeds'] as $feed) {
            $url    = (string) ($feed['url'] ?? '');
            $langue = (string) ($feed['langue'] ?? '');
            $source = (string) ($feed['source'] ?? 'autre');
            $hotes  = (array) ($feed['hotes'] ?? []);
            $nom    = (string) ($feed['nom'] ?? basename($url));
            $label  = $nom . ' (' . $langue . ')';

            if (time() - $start >= $budget) {
                $errors[] = $label . ' : temps maximum atteint, repris au prochain import';
                continue;
            }
            if (!in_array($langue, ['fr', 'ar', 'en'], true) || !in_array($source, ['oms', 'ministere', 'autre'], true)) {
                $errors[] = $label . ' : configuration invalide';
                continue;
            }
            if (!self::hostAllowed($url, $hotes) || !self::sourceHostOk($source, $url)) {
                $errors[] = $label . ' : domaine non autorisé';
                continue;
            }

            $body = self::fetch($url, (int) $cfg['timeout'], (string) $cfg['ca_bundle'], $err);
            if ($body === null) {
                $errors[] = $label . ' : ' . $err;
                continue;
            }
            $items = self::parse($body);
            if ($items === null) {
                $errors[] = $label . ' : flux illisible (ce n’est pas du RSS)';
                continue;
            }

            $n = self::store($db, $items, $feed, $cfg);
            $added += $n;
            $feedsOk++;
            $report[] = $label . ' : +' . $n;
        }
        return ['added' => $added, 'feeds_ok' => $feedsOk, 'errors' => $errors, 'report' => $report];
    }

    // ------------------------------------------------------------------

    /** Télécharge le flux (HTTPS uniquement). Retourne null et remplit $error en cas d'échec. */
    private static function fetch(string $url, int $timeout, string $caBundle, ?string &$error = null): ?string
    {
        $error = null;
        if (stripos($url, 'https://') !== 0) {
            $error = 'seul HTTPS est accepté';
            return null;
        }
        $agent = 'LabTrack/1.0 (projet etudiant)';

        if (function_exists('curl_init')) {
            $ch  = curl_init($url);
            $opt = [
                CURLOPT_RETURNTRANSFER  => true,
                CURLOPT_TIMEOUT         => $timeout,
                CURLOPT_CONNECTTIMEOUT  => 5,
                CURLOPT_FOLLOWLOCATION  => true,
                CURLOPT_MAXREDIRS       => 3,
                CURLOPT_PROTOCOLS       => CURLPROTO_HTTPS,
                CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_USERAGENT       => $agent,
                CURLOPT_ENCODING        => '',
                CURLOPT_HTTPHEADER      => ['Accept: application/rss+xml, application/atom+xml, application/xml;q=0.9, */*;q=0.5'],
            ];
            if ($caBundle !== '' && is_file($caBundle)) {
                $opt[CURLOPT_CAINFO] = $caBundle;
            }
            curl_setopt_array($ch, $opt);
            $body = curl_exec($ch);
            $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($body === false) {
                $error = curl_error($ch);
                curl_close($ch);
                return null;
            }
            curl_close($ch);
            if ($code !== 200) {
                $error = 'réponse HTTP ' . $code;
                return null;
            }
            return (string) $body;
        }

        $ctx  = stream_context_create(['http' => ['timeout' => $timeout, 'header' => 'User-Agent: ' . $agent . "\r\n"]]);
        $body = @file_get_contents($url, false, $ctx);
        if ($body === false) {
            $error = 'téléchargement impossible (extension curl ou allow_url_fopen requis)';
            return null;
        }
        return $body;
    }

    /** @return array[]|null liste d'items ['titre','resume','lien','date'] ou null si ce n'est ni du RSS ni de l'Atom */
    private static function parse(string $xmlText): ?array
    {
        $prev = libxml_use_internal_errors(true);
        $xml  = simplexml_load_string($xmlText, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);
        if ($xml === false) {
            return null;
        }

        $items = [];
        if (isset($xml->channel->item)) {                       // RSS 2.0
            foreach ($xml->channel->item as $it) {
                $items[] = [
                    'titre'  => self::clean((string) $it->title),
                    'resume' => self::clean((string) $it->description),
                    'lien'   => trim((string) $it->link),
                    'date'   => self::pubDate((string) $it->pubDate),
                ];
            }
            return $items;
        }
        if ($xml->getName() === 'feed' && isset($xml->entry)) { // Atom
            foreach ($xml->entry as $e) {
                $lien = '';
                foreach ($e->link as $l) {
                    $a = $l->attributes();
                    if (!isset($a['rel']) || (string) $a['rel'] === 'alternate') {
                        $lien = trim((string) $a['href']);
                        break;
                    }
                }
                $resume = (string) $e->summary !== '' ? (string) $e->summary : (string) $e->content;
                $items[] = [
                    'titre'  => self::clean((string) $e->title),
                    'resume' => self::clean($resume),
                    'lien'   => $lien,
                    'date'   => self::pubDate((string) $e->published !== '' ? (string) $e->published : (string) $e->updated),
                ];
            }
            return $items;
        }
        return null;
    }

    /**
     * Date de publication donnée par le flux (RSS pubDate, Atom published/updated) au format SQL.
     * null si absente, illisible, dans le futur ou avant 2000 : l'article prend alors la date d'import.
     */
    private static function pubDate(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '') {
            return null;
        }
        try {
            $d = new DateTime($raw);
        } catch (Exception $e) {
            return null;
        }
        $d->setTimezone(new DateTimeZone(date_default_timezone_get()));
        if ($d->getTimestamp() > time() || (int) $d->format('Y') < 2000) {
            return null;
        }
        return $d->format('Y-m-d H:i:s');
    }

    /** Insère les articles absents. @return int nombre d'articles ajoutés */
    private static function store(PDO $db, array $items, array $feed, array $cfg): int
    {
        $langue = (string) $feed['langue'];
        $source = (string) $feed['source'];
        $hotes  = (array) ($feed['hotes'] ?? []);
        $nom    = (string) ($feed['nom'] ?? '');
        $forcee = (string) ($feed['categorie'] ?? '');
        $filtre = !empty($feed['filtre']);

        $exists = $db->prepare('SELECT 1 FROM article WHERE source_url = :u AND langue = :l LIMIT 1');
        $insert = $db->prepare(
            'INSERT INTO article (titre, resume, contenu, categorie, source, source_url, langue, publie, created_at)
             VALUES (:titre, :resume, :contenu, :cat, :source, :url, :langue, :publie, COALESCE(:pub, NOW()))'
        );
        $added = 0;
        $max   = max(1, (int) $cfg['max_par_flux']);

        foreach ($items as $it) {
            if ($added >= $max) {
                break;
            }
            $lien = $it['lien'];
            if (mb_strlen($it['titre']) < 5 || strlen($lien) > 255
                || !self::hostAllowed($lien, $hotes) || !self::sourceHostOk($source, $lien)) {
                continue;   // item inutilisable ou lien hors domaine officiel : on l'ignore
            }
            if ($filtre && !self::looksHealth($it['titre'] . ' ' . $it['resume'], $langue)) {
                continue;   // flux général : on ne garde que la santé
            }
            $exists->execute(['u' => $lien, 'l' => $langue]);
            if ($exists->fetchColumn()) {
                continue;   // déjà importé
            }

            $titre   = mb_substr($it['titre'], 0, 200);
            $resume  = $it['resume'] !== '' ? $it['resume'] : $titre;
            $contenu = $resume . "\n\n" . sprintf(self::FOOTER[$langue], $nom);
            if (mb_strlen($resume) > 300) {
                $resume = rtrim(mb_substr($resume, 0, 296)) . '...';
            }
            if (mb_strlen($resume) < 10) {
                $resume = $titre . ' ...';
            }
            $cat = in_array($forcee, array_keys(self::KEYWORDS), true) || $forcee === 'autre'
                ? $forcee
                : self::guessCategory($titre . ' ' . $it['resume']);

            $insert->execute([
                'titre'   => $titre,
                'resume'  => $resume,
                'contenu' => $contenu,
                'cat'     => $cat,
                'source'  => $source,
                'url'     => $lien,
                'langue'  => $langue,
                'publie'  => !empty($cfg['publie']) ? 1 : 0,
                'pub'     => $it['date'] ?? null,   // vraie date de l'article sur le site officiel
            ]);
            $added++;
        }
        return $added;
    }

    private static function guessCategory(string $text): string
    {
        $text = mb_strtolower($text);
        foreach (self::KEYWORDS as $cat => $words) {
            foreach ($words as $w) {
                if (mb_strpos($text, mb_strtolower($w)) !== false) {
                    return $cat;
                }
            }
        }
        return 'autre';
    }

    private static function looksHealth(string $text, string $langue): bool
    {
        $text = mb_strtolower($text);
        foreach (self::HEALTH_WORDS[$langue] ?? [] as $w) {
            if (mb_strpos($text, mb_strtolower($w)) !== false) {
                return true;
            }
        }
        return false;
    }

    /** Texte brut : plus de balises, entités décodées, espaces normalisés */
    private static function clean(string $html): string
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /** Le lien doit être en https et son domaine doit être (ou finir par) un des domaines autorisés */
    private static function hostAllowed(string $url, array $allowed): bool
    {
        if (stripos($url, 'https://') !== 0) {
            return false;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        foreach ($allowed as $d) {
            $d = strtolower((string) $d);
            if ($d !== '' && ($host === $d || substr($host, -strlen($d) - 1) === '.' . $d)) {
                return true;
            }
        }
        return false;
    }

    /** Même règle que le formulaire admin : « oms » exige who.int, « ministere » un domaine officiel du ministère */
    private static function sourceHostOk(string $source, string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if ($source === 'oms') {
            return $host === 'who.int' || substr($host, -8) === '.who.int';
        }
        if ($source === 'ministere') {
            return InfoController::isMinistryHost($host);   // domaines officiels, pas n'importe quel .tn
        }
        return true;
    }
}
