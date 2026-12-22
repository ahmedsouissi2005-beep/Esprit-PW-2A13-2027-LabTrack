<?php
/**
 * config/Mailer.php
 * Envoi d'emails sans bibliothèque externe.
 *
 * - Si un serveur SMTP est configuré dans config/mail.local.php (ex : Gmail avec un
 *   "mot de passe d'application"), l'email est vraiment envoyé.
 * - Sinon, sur l'ordinateur de développement (XAMPP n'envoie pas d'emails), il est enregistré dans storage/mails/
 *   sous forme de fichier .eml que l'on ouvre avec Outlook ou le Bloc-notes.
 *   Ce dossier est interdit d'accès depuis le navigateur (storage/.htaccess).
 * - Site en ligne sans config/mail.local.php : l'envoi échoue et l'erreur est journalisée.
 * - Chaque envoi SMTP laisse une ligne (réussite ou cause de l'échec, sans adresse ni
 *   contenu) dans storage/mails/journal.log, à ouvrir avec le gestionnaire de fichiers.
 *
 * config/mail.local.php contient un mot de passe : il n'est JAMAIS publié (.gitignore).
 * Modèle : config/mail.example.php
 */
class Mailer
{
    private array $config;

    public function __construct()
    {
        $local = __DIR__ . '/mail.local.php';
        $this->config = array_merge([
            'host'       => '',          // vide = mode local (fichiers .eml)
            'port'       => 587,
            'encryption' => 'tls',       // 'tls' (port 587) ou 'ssl' (port 465)
            'username'   => '',
            'password'   => '',
            'from'       => 'no-reply@labtrack.tn',
            'from_name'  => 'LabTrack',
        ], is_file($local) ? (array) require $local : []);
        // Google affiche le mot de passe d'application en 4 groupes : les espaces n'en font pas partie
        if ($this->config['host'] === 'smtp.gmail.com') {
            $this->config['password'] = preg_replace('/\s+/', '', (string) $this->config['password']);
        }
    }

    /** Un email peut-il partir ? Oui avec un serveur SMTP, ou en local (fichiers .eml) */
    public function isReady(): bool
    {
        return $this->config['host'] !== '' || self::isLocalSite();
    }

    /** Ordinateur de développement : ligne de commande, localhost ou adresse du réseau local */
    private static function isLocalSite(): bool
    {
        if (PHP_SAPI === 'cli') {
            return true;
        }
        $host = strtolower((string) preg_replace('/:\d+$/', '', $_SERVER['HTTP_HOST'] ?? ''));
        if ($host === 'localhost' || $host === '[::1]' || preg_match('/\.(localhost|test|local)$/', $host)) {
            return true;
        }
        return filter_var($host, FILTER_VALIDATE_IP) !== false
            && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    /** Envoie un email texte (UTF-8). Retourne false en cas d'échec. */
    public function send(string $to, string $subject, string $body): bool
    {
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }
        if (!$this->isReady()) {
            $this->log('ECHEC : config/mail.local.php absent');
            return false;
        }
        $message = $this->buildMessage($to, $subject, $body);
        try {
            return $this->config['host'] === ''
                ? $this->saveToOutbox($message)
                : $this->sendSmtp($to, $message);
        } catch (Throwable $e) {
            $this->log('ECHEC : ' . $e->getMessage());
            return false;
        }
    }

    /** Message complet : en-têtes + corps encodé en base64 (accents et arabe) */
    private function buildMessage(string $to, string $subject, string $body): string
    {
        $from = $this->config['username'] !== '' ? $this->config['username'] : $this->config['from'];
        $headers = [
            'Date: ' . date('r'),
            'From: ' . $this->encodeHeader($this->config['from_name']) . ' <' . $from . '>',
            'To: <' . $to . '>',
            'Subject: ' . $this->encodeHeader($subject),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@labtrack.tn>',
            'MIME-Version: 1.0',
            'Content-Type: text/plain; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        $body = str_replace(["\r\n", "\r"], "\n", $body);
        $body = str_replace("\n", "\r\n", $body);
        return implode("\r\n", $headers) . "\r\n\r\n" . rtrim(chunk_split(base64_encode($body), 76, "\r\n"));
    }

    private function encodeHeader(string $text): string
    {
        return '=?UTF-8?B?' . base64_encode($text) . '?=';
    }

    /** Mode local : storage/mails/AAAAMMJJ-HHMMSS-xxxx.eml */
    private function saveToOutbox(string $message): bool
    {
        $dir = __DIR__ . '/../storage/mails';
        if (!is_dir($dir) && !mkdir($dir, 0700, true)) {
            return false;
        }
        $file = $dir . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(4)) . '.eml';
        return file_put_contents($file, $message) !== false;
    }

    /** Journal privé des envois, limité à 50 Ko : aide à comprendre une panne chez l'hébergeur */
    private function log(string $line): void
    {
        error_log('LabTrack Mailer: ' . $line);
        $dir = __DIR__ . '/../storage/mails';
        if (!is_dir($dir) && !@mkdir($dir, 0700, true)) {
            return;
        }
        $file = $dir . '/journal.log';
        $append = is_file($file) && filesize($file) < 50000 ? FILE_APPEND : 0;
        $line = trim((string) preg_replace(['/\s+/', '/\S+@[^\s>]+/'], [' ', '(adresse)'], $line));
        @file_put_contents($file, date('Y-m-d H:i:s') . ' ' . $line . "\n", $append | LOCK_EX);
    }

    /**
     * Ouvre la connexion chiffrée au serveur SMTP. Certains hébergeurs bloquent un des deux
     * ports : si le port configuré ne répond pas, on essaie l'autre (587 en TLS, 465 en SSL).
     * @return array [connexion, port utilisé]
     */
    private function connect(): array
    {
        $c = $this->config;
        $tries = [[(int) $c['port'], $c['encryption']]];
        if (in_array($c['encryption'], ['tls', 'ssl'], true)) {
            $tries[] = $c['encryption'] === 'ssl' ? [587, 'tls'] : [465, 'ssl'];
        }
        $errors = [];
        foreach ($tries as [$port, $encryption]) {
            $smtp = null;
            try {
                $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $c['host'] . ':' . $port;
                $smtp = @stream_socket_client($remote, $errno, $errstr, 10);
                if (!$smtp) {
                    throw new RuntimeException('connexion impossible (' . $errno . ' ' . $errstr . ')');
                }
                stream_set_timeout($smtp, 10);
                $this->expect($smtp, 220);
                $this->command($smtp, 'EHLO labtrack.local', 250);
                if ($encryption === 'tls') {
                    $this->command($smtp, 'STARTTLS', 220);
                    if (!@stream_socket_enable_crypto($smtp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                        throw new RuntimeException('STARTTLS refusé');
                    }
                    $this->command($smtp, 'EHLO labtrack.local', 250);
                }
                return [$smtp, $port];
            } catch (Throwable $e) {
                if (is_resource($smtp)) {
                    fclose($smtp);
                }
                $errors[] = 'port ' . $port . ' : ' . $e->getMessage();
            }
        }
        throw new RuntimeException(implode(' | ', $errors));
    }

    /** Client SMTP minimal : connexion chiffrée, AUTH LOGIN, puis envoi du message */
    private function sendSmtp(string $to, string $message): bool
    {
        $c = $this->config;
        [$smtp, $port] = $this->connect();
        try {
            if ($c['username'] !== '') {
                $this->command($smtp, 'AUTH LOGIN', 334);
                $this->command($smtp, base64_encode($c['username']), 334);
                $this->command($smtp, base64_encode($c['password']), 235);
            }
            $from = $c['username'] !== '' ? $c['username'] : $c['from'];
            $this->command($smtp, 'MAIL FROM:<' . $from . '>', 250);
            $this->command($smtp, 'RCPT TO:<' . $to . '>', 250);
            $this->command($smtp, 'DATA', 354);
            // une ligne commençant par "." doit être doublée (règle SMTP)
            $data = preg_replace('/^\./m', '..', $message);
            $this->command($smtp, $data . "\r\n.", 250);
            $this->log('ENVOYE (port ' . $port . ')');
            fwrite($smtp, "QUIT\r\n"); // le message est déjà accepté : la réponse n'a plus d'importance
            return true;
        } finally {
            fclose($smtp);
        }
    }

    private function command($smtp, string $line, int $expected): void
    {
        fwrite($smtp, $line . "\r\n");
        $this->expect($smtp, $expected);
    }

    /** Lit la réponse (éventuellement sur plusieurs lignes "250-...") et vérifie son code */
    private function expect($smtp, int $expected): void
    {
        $response = '';
        while (($line = fgets($smtp, 515)) !== false) {
            $response .= $line;
            if (isset($line[3]) && $line[3] === ' ') {
                break;
            }
        }
        if ((int) substr($response, 0, 3) !== $expected) {
            throw new RuntimeException('réponse SMTP inattendue : ' . trim($response));
        }
    }
}
