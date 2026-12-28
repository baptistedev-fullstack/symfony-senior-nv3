<?php

namespace App\Catalog\Domain;

use App\Catalog\Domain\Refusal\InvalidName;
use App\Catalog\Domain\Refusal\InvalidPrice;
use App\Catalog\Domain\Refusal\InvalidRef;
use App\Shared\Money;

/**
 * Une chose à vendre : un nom et un prix.
 */
final class Product
{
    private const MAX_PRICE_CENTS = 1_000_000;

    private function __construct(
        public readonly string $ref,
        public readonly string $name,
        public private(set) Money $price,
    ) {
    }

    public static function list(string $ref, string $name, Money $price): self
    {
        // Une lettre d'abord : PHP changerait une référence « 12 » en clé entière dans les tableaux.
        if (1 !== preg_match('/^[A-Z][A-Z0-9]{1,19}$/D', $ref)) {
            throw new InvalidRef();
        }
        self::checkPrice($price);

        return new self($ref, self::name($name), $price);
    }

    /**
     * Relit un produit enregistré : tous ses invariants sont revérifiés.
     */
    public static function restore(string $ref, string $name, Money $price): self
    {
        return self::list($ref, $name, $price);
    }

    public function changePrice(Money $price): void
    {
        self::checkPrice($price);
        $this->price = $price;
    }

    private static function checkPrice(Money $price): void
    {
        if ($price->cents < 1 || $price->cents > self::MAX_PRICE_CENTS) {
            throw new InvalidPrice();
        }
    }

    private static function name(string $name): string
    {
        if (!mb_check_encoding($name, 'UTF-8')) {
            throw new InvalidName();
        }
        $name = mb_trim($name);
        // Sur une ligne : ni caractère de contrôle (Cc), ni séparateur de ligne (Zl) ou de paragraphe (Zp).
        if (1 !== preg_match('/^[^\p{Cc}\p{Zl}\p{Zp}]{1,80}$/uD', $name)) {
            throw new InvalidName();
        }

        return $name;
    }
}
