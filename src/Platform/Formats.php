<?php

namespace App\Platform;

use Twig\Attribute\AsTwigFilter;

/**
 * Ce que les entrées acceptent dans une adresse ou un champ, et ce que les pages affichent.
 */
final class Formats
{
    /** La forme d'une référence de produit : contrôlée avant de la chercher en base, qui refuserait des octets invalides. */
    public const REF = '/^[A-Z][A-Z0-9]{1,19}$/D';

    /**
     * Sans nombre flottant, comme partout.
     */
    #[AsTwigFilter('euros')]
    public static function euros(int $cents): string
    {
        return \sprintf("%s,%02d\u{00A0}€", number_format(intdiv($cents, 100), 0, ',', "\u{202F}"), $cents % 100);
    }

    /**
     * « 12 », « 12,5 » ou « 12.50 » en centimes, sinon rien.
     */
    public static function parseCents(string $typed): ?int
    {
        if (1 !== preg_match('/^(\d{1,7})(?:[.,](\d{1,2}))?$/D', $typed, $parts)) {
            return null;
        }

        return 100 * (int) $parts[1] + (int) str_pad($parts[2] ?? '', 2, '0');
    }

    /**
     * AAAA-MM-JJ exactement, sinon rien : PHP seul ferait du 30 février le 2 mars.
     */
    public static function parseDate(string $typed): ?\DateTimeImmutable
    {
        $date = 1 === preg_match('/^\d{4}-\d{2}-\d{2}$/D', $typed)
            ? \DateTimeImmutable::createFromFormat('!Y-m-d', $typed, new \DateTimeZone('UTC'))
            : false;

        return false !== $date && $date->format('Y-m-d') === $typed ? $date : null;
    }
}
