<?php
/**
 * What-If/backend/services/WhatIfMigrator.php
 * Migrations de la base du module « Et si… ». Chaque changement de structure est un fichier numéroté de
 * What-If/database/migrations/ (001_….sql, 002_….php…), appliqué une seule fois, dans l'ordre, puis noté
 * dans la table etsi_migration. Aucune table n'est plus créée ni modifiée au fil des requêtes.
 *
 *  - Sur le site : au premier passage sur le module après une mise à jour (WhatIfController::database),
 *    les migrations en attente sont appliquées ; ensuite, une seule petite requête par page vérifie qu'il
 *    n'y en a pas de nouvelle.
 *  - En ligne de commande : php What-If/database/migrate.php (état, puis application).
 *  - Deux requêtes simultanées n'appliquent jamais la même migration : verrou MariaDB (GET_LOCK).
 *  - Fichier .sql : instructions séparées par « ; » (les chaînes et les commentaires sont respectés).
 *    Fichier .php : renvoie une fonction « static function (PDO $db): void ».
 *  - Une migration qui échoue n'est pas notée : l'erreur remonte et la migration sera retentée. MariaDB valide
 *    chaque changement de structure aussitôt (pas de retour en arrière possible) : chaque étape d'une migration
 *    est donc écrite pour pouvoir être rejouée sans dégât (IF NOT EXISTS, vérification de l'état réel).
 */
final class WhatIfMigrator
{
    public const TABLE = 'etsi_migration';
    private const LOCK = 'labtrack_etsi_migration';
    private const LOCK_WAIT = 30;                          // secondes d'attente si une autre requête migre déjà
    private const FILE = '/^(\d{3})_[a-z0-9_]+\.(sql|php)$/';

    /** Connexions déjà vérifiées pendant cette requête (une seule vérification par connexion) */
    private static ?WeakMap $checked = null;

    private string $dir;

    public function __construct(private PDO $db, ?string $dir = null)
    {
        $this->dir = $dir ?? WHATIF_PATH . '/database/migrations';
    }

    /** Applique les migrations en attente, une seule fois par requête et par connexion */
    public static function ensureUpToDate(PDO $db): void
    {
        self::$checked ??= new WeakMap();
        if (!isset(self::$checked[$db])) {
            (new self($db))->migrate();
            self::$checked[$db] = true;
        }
    }

    /**
     * Migrations présentes dans le dossier, dans l'ordre : [version => chemin du fichier].
     * La version est le nom du fichier sans son extension (« 001_tables_initiales »).
     */
    public function available(): array
    {
        $files = [];
        $numbers = [];
        foreach (scandir($this->dir) ?: [] as $name) {
            if (!preg_match(self::FILE, $name, $m)) {
                continue;
            }
            if (isset($numbers[$m[1]])) {
                throw new RuntimeException('Deux migrations portent le numéro ' . $m[1] . ' : ' . $numbers[$m[1]] . ' et ' . $name);
            }
            $numbers[$m[1]] = $name;
            $files[pathinfo($name, PATHINFO_FILENAME)] = $this->dir . DIRECTORY_SEPARATOR . $name;
        }
        ksort($files, SORT_STRING);
        return $files;
    }

    /** Versions déjà appliquées à la base (aucune si la table des migrations n'existe pas encore) */
    public function applied(): array
    {
        try {
            return $this->db->query('SELECT version FROM ' . self::TABLE . ' ORDER BY version')->fetchAll(PDO::FETCH_COLUMN);
        } catch (PDOException $e) {
            if ($e->getCode() === '42S02') {   // table inconnue : base jamais migrée
                return [];
            }
            throw $e;
        }
    }

    /** Migrations pas encore appliquées : [version => chemin du fichier] */
    public function pending(): array
    {
        return array_diff_key($this->available(), array_flip($this->applied()));
    }

    /**
     * Applique toutes les migrations en attente, dans l'ordre.
     * @return string[] versions appliquées par cet appel (vide si la base était déjà à jour)
     */
    public function migrate(): array
    {
        if ($this->pending() === []) {
            return [];
        }
        $lock = $this->db->prepare('SELECT GET_LOCK(:name, :wait)');
        $lock->execute(['name' => self::LOCK, 'wait' => self::LOCK_WAIT]);
        if ((int) $lock->fetchColumn() !== 1) {
            throw new RuntimeException('Migrations du module What-If : une autre mise à jour de la base est en cours.');
        }
        try {
            $this->db->exec(
                'CREATE TABLE IF NOT EXISTS ' . self::TABLE . ' (
                    version VARCHAR(100) NOT NULL PRIMARY KEY,
                    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
            );
            $done = [];
            foreach ($this->pending() as $version => $file) {   // relu sous verrou : une autre requête a pu migrer
                $this->apply($version, $file);
                $done[] = $version;
            }
            return $done;
        } finally {
            $this->db->prepare('SELECT RELEASE_LOCK(:name)')->execute(['name' => self::LOCK]);
        }
    }

    /** Applique une migration puis la note ; en cas d'échec, rien n'est noté et l'erreur remonte */
    private function apply(string $version, string $file): void
    {
        try {
            if (str_ends_with($file, '.sql')) {
                foreach (self::splitSql((string) file_get_contents($file)) as $statement) {
                    $this->db->exec($statement);
                }
            } else {
                $migration = require $file;
                if (!$migration instanceof Closure) {
                    throw new RuntimeException('le fichier doit renvoyer une fonction (PDO $db): void');
                }
                $migration($this->db);
            }
        } catch (Throwable $e) {
            throw new RuntimeException('Migration ' . $version . ' : ' . $e->getMessage(), 0, $e);
        }
        $this->db->prepare('INSERT INTO ' . self::TABLE . ' (version) VALUES (:v)')->execute(['v' => $version]);
    }

    /**
     * Instructions d'un fichier SQL, sans les commentaires (--, # et bloc). Un « ; » placé dans une chaîne
     * ou un nom entre accents graves ne coupe pas l'instruction.
     * @return string[]
     */
    public static function splitSql(string $sql): array
    {
        $statements = [];
        $current = '';
        $quote = null;
        $length = strlen($sql);
        for ($i = 0; $i < $length; $i++) {
            $c = $sql[$i];
            if ($quote !== null) {
                $current .= $c;
                if ($c === '\\' && $quote !== '`' && $i + 1 < $length) {
                    $current .= $sql[++$i];                       // caractère échappé : \' ou \\
                } elseif ($c === $quote) {
                    if ($i + 1 < $length && $sql[$i + 1] === $quote) {
                        $current .= $sql[++$i];                   // guillemet doublé : '' dans une chaîne
                    } else {
                        $quote = null;
                    }
                }
                continue;
            }
            if ($c === "'" || $c === '"' || $c === '`') {
                $quote = $c;
                $current .= $c;
            } elseif (($c === '-' && substr($sql, $i, 2) === '--' && ($i + 2 >= $length || ctype_space($sql[$i + 2]))) || $c === '#') {
                $end = strpos($sql, "\n", $i);                    // commentaire jusqu'à la fin de la ligne
                $i = $end === false ? $length : $end;
                $current .= "\n";
            } elseif ($c === '/' && substr($sql, $i, 2) === '/*') {
                $end = strpos($sql, '*/', $i + 2);
                if ($end === false) {
                    throw new RuntimeException('commentaire /* non fermé');
                }
                $i = $end + 1;
                $current .= ' ';
            } elseif ($c === ';') {
                if (trim($current) !== '') {
                    $statements[] = trim($current);
                }
                $current = '';
            } else {
                $current .= $c;
            }
        }
        if ($quote !== null) {
            throw new RuntimeException('chaîne ou nom non fermé (' . $quote . ')');
        }
        if (trim($current) !== '') {
            $statements[] = trim($current);
        }
        return $statements;
    }
}
