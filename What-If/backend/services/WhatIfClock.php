<?php
/**
 * What-If/backend/services/WhatIfClock.php
 * Horloge du module « Et si… » : la date et l'heure de LabTrack sont celles de la Tunisie (Africa/Tunis,
 * UTC+1 toute l'année), quel que soit le fuseau réglé pour PHP (Europe/Berlin dans XAMPP, UTC+2 en été)
 * ou pour MariaDB (heure du système).
 *
 * Tout ce qui dépend du jour passe par cette classe : période du défi et journée de suivi, semaine en cours
 * du programme, symptômes récents du dossier médical, date du jour donnée à l'assistant. Un seul fuseau,
 * donc plus d'écart d'une heure entre deux calculs autour de minuit.
 *
 * Les tests peuvent fixer l'heure (freeze) pour vérifier les cas limites (minuit, été en Europe).
 */
final class WhatIfClock
{
    public const TIMEZONE = 'Africa/Tunis';

    private static ?DateTimeImmutable $frozen = null;

    public static function zone(): DateTimeZone
    {
        return new DateTimeZone(self::TIMEZONE);
    }

    /** Maintenant, en heure de Tunis */
    public static function now(): DateTimeImmutable
    {
        return self::$frozen ?? new DateTimeImmutable('now', self::zone());
    }

    /** Date du jour en Tunisie (Y-m-d) */
    public static function today(): string
    {
        return self::now()->format('Y-m-d');
    }

    /** Date (Y-m-d) d'il y a $days jours, en Tunisie */
    public static function daysAgo(int $days): string
    {
        return self::now()->modify('-' . $days . ' days')->format('Y-m-d');
    }

    /** Nombre de jours entre deux dates Y-m-d (négatif si $to est avant $from) */
    public static function daysBetween(string $from, string $to): int
    {
        return (int) (new DateTimeImmutable($from, self::zone()))->diff(new DateTimeImmutable($to, self::zone()))->format('%r%a');
    }

    /** Tests uniquement : fixe l'heure (« 2026-07-15 23:30 », heure de Tunis) ; null revient à l'heure réelle */
    public static function freeze(?string $datetime): void
    {
        self::$frozen = $datetime === null ? null : new DateTimeImmutable($datetime, self::zone());
    }
}
