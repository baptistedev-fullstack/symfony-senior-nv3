<?php

namespace App\Cart\Domain;

use App\Cart\Domain\Refusal\InvalidPercentage;
use App\Shared\Money;
use BcMath\Number;

/**
 * Un pourcentage de réduction, de 1 à 50, à deux décimales au plus.
 */
final readonly class Percentage
{
    private function __construct(public Number $value)
    {
    }

    public static function of(Number $value): self
    {
        // Comparer à sa valeur arrondie : « 7.500 » est permis, « 7.505 » non.
        if ($value < 1 || $value > 50 || $value != $value->round(2)) {
            throw new InvalidPercentage();
        }

        return new self($value);
    }

    /**
     * Arrondi au centime le plus proche, le demi-centime vers le haut, une seule fois.
     */
    public function discountOn(Money $amount): Money
    {
        $cents = ($this->value * $amount->cents / 100)->round(0, \RoundingMode::HalfAwayFromZero);

        return Money::ofCents((int) (string) $cents);
    }
}
