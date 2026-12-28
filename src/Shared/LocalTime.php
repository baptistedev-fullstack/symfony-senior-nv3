<?php

namespace App\Shared;

/**
 * Le calendrier de la personne, quel que soit le fuseau du serveur.
 */
final class LocalTime
{
    public const TIMEZONE = 'Europe/Paris';

    /**
     * Le jour courant à Paris. Comme tout jour, il est rendu à minuit UTC.
     */
    public static function today(\DateTimeImmutable $now): \DateTimeImmutable
    {
        $day = $now->setTimezone(new \DateTimeZone(self::TIMEZONE))->format('Y-m-d');

        return new \DateTimeImmutable($day, new \DateTimeZone('UTC'));
    }
}
