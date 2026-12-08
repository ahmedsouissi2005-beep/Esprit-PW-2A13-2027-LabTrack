<?php
/**
 * What-If/backend/services/WhatIfSchema.php
 * Structure réelle de la base (information_schema de la base courante), lue par les migrations du module :
 * chaque étape n'est faite que si elle est encore nécessaire, et une migration interrompue peut être rejouée.
 */
final class WhatIfSchema
{
    public static function tableExists(PDO $db, string $table): bool
    {
        return self::count($db, 'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t',
            ['t' => $table]) > 0;
    }

    /** Type complet d'une colonne (« enum('a','b') », « int(11) »…), ou null si la colonne n'existe pas */
    public static function columnType(PDO $db, string $table, string $column): ?string
    {
        $stmt = $db->prepare('SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND COLUMN_NAME = :c');
        $stmt->execute(['t' => $table, 'c' => $column]);
        $type = $stmt->fetchColumn();
        return $type === false ? null : (string) $type;
    }

    public static function indexExists(PDO $db, string $table, string $index): bool
    {
        return self::count($db, 'SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :t AND INDEX_NAME = :i',
            ['t' => $table, 'i' => $index]) > 0;
    }

    public static function foreignKeyExists(PDO $db, string $table, string $name): bool
    {
        return self::count($db, "SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
                                 WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = :t AND CONSTRAINT_NAME = :n AND CONSTRAINT_TYPE = 'FOREIGN KEY'",
            ['t' => $table, 'n' => $name]) > 0;
    }

    private static function count(PDO $db, string $sql, array $params): int
    {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return (int) $stmt->fetchColumn();
    }
}
