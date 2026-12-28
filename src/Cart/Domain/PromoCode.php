<?php

namespace App\Cart\Domain;

use App\Cart\Domain\Refusal\InvalidCode;
use App\Cart\Domain\Refusal\LastDayInPast;
use App\Shared\Money;

/**
 * Un code de réduction : un pourcentage, un minimum d'achat et un dernier jour de validité.
 */
final readonly class PromoCode
{
    private function __construct(
        public string $code,
        public Percentage $percentage,
        public Money $minimum,
        public \DateTimeImmutable $lastDay,
    ) {
    }

    public static function create(string $code, Percentage $percentage, Money $minimum, \DateTimeImmutable $lastDay, \DateTimeImmutable $today): self
    {
        $promoCode = new self(self::normalize($code), $percentage, $minimum, self::dateOnly($lastDay));
        if ($promoCode->isExpired($today)) {
            throw new LastDayInPast();
        }

        return $promoCode;
    }

    /**
     * Relit un code enregistré : un code périmé se relit, il est seulement sans effet.
     */
    public static function restore(string $code, Percentage $percentage, Money $minimum, \DateTimeImmutable $lastDay): self
    {
        self::assertNormalized($code);

        return new self($code, $percentage, $minimum, self::dateOnly($lastDay));
    }

    /**
     * La façon de lire un code tapé : sans espaces autour et sans casse.
     */
    public static function normalize(string $typed): string
    {
        // mb_trim retire aussi les espaces insécables d'un copier-coller, mais ne lit que de l'UTF-8.
        if (!mb_check_encoding($typed, 'UTF-8')) {
            throw new InvalidCode();
        }
        $code = strtoupper(mb_trim($typed));
        if (1 !== preg_match('/^[A-Z0-9]{3,20}$/D', $code)) {
            throw new InvalidCode();
        }

        return $code;
    }

    public static function assertNormalized(string $code): void
    {
        if (self::normalize($code) !== $code) {
            throw new InvalidCode();
        }
    }

    /**
     * Le dernier jour compte encore.
     */
    public function isExpired(\DateTimeImmutable $today): bool
    {
        return self::dateOnly($today) > $this->lastDay;
    }

    private static function dateOnly(\DateTimeImmutable $day): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day->format('Y-m-d'), new \DateTimeZone('UTC'));
    }
}
