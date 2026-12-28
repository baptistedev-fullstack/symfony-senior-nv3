<?php

namespace App\Cart\Domain;

use App\Cart\Domain\Refusal\TooManyProducts;

/**
 * Des références voulues, en une quantité. Jamais de prix : il suit celui du Catalogue.
 *
 * La version augmente à chaque vrai changement : elle prouve à la commande que le panier n'a pas bougé.
 */
final class Cart
{
    private const MAX_PRODUCTS = 20;

    /** @var array<string, int> */
    private array $quantities = [];

    /**
     * @param array<string, int> $quantities
     */
    private function __construct(
        public readonly string $id,
        array $quantities,
        private ?string $code,
        private int $version,
    ) {
        if ('' === $id) {
            throw new \InvalidArgumentException('Un panier a un identifiant.');
        }
        if (\count($quantities) > self::MAX_PRODUCTS) {
            throw new TooManyProducts();
        }
        // Recopiées une à une : une référence PHP gardée par l'appelant changerait le panier sans passer par lui.
        foreach ($quantities as $ref => $quantity) {
            self::assertRef($ref);
            $this->quantities[$ref] = Quantity::of($quantity)->value;
        }
        if (null !== $code) {
            PromoCode::assertNormalized($code);
        }
        if ($version < 1) {
            throw new \InvalidArgumentException('La version d\'un panier commence à 1.');
        }
    }

    public static function start(string $id): self
    {
        return new self($id, [], null, 1);
    }

    /**
     * @param array<string, int> $quantities
     */
    public static function restore(string $id, array $quantities, ?string $code, int $version): self
    {
        return new self($id, $quantities, $code, $version);
    }

    public function add(string $ref, Quantity $quantity): void
    {
        self::assertRef($ref);
        $total = Quantity::of(($this->quantities[$ref] ?? 0) + $quantity->value);
        if (!isset($this->quantities[$ref]) && \count($this->quantities) >= self::MAX_PRODUCTS) {
            throw new TooManyProducts();
        }

        $this->quantities[$ref] = $total->value;
        ++$this->version;
    }

    /**
     * Sans effet sur un produit absent : une page périmée ne doit pas le faire revenir.
     */
    public function change(string $ref, Quantity $quantity): void
    {
        if (!isset($this->quantities[$ref]) || $this->quantities[$ref] === $quantity->value) {
            return;
        }

        $this->quantities[$ref] = $quantity->value;
        ++$this->version;
    }

    public function remove(string $ref): void
    {
        if (!isset($this->quantities[$ref])) {
            return;
        }

        unset($this->quantities[$ref]);
        ++$this->version;
    }

    public function useCode(string $code): void
    {
        $this->replaceCode(PromoCode::normalize($code));
    }

    public function dropCode(): void
    {
        $this->replaceCode(null);
    }

    /**
     * @return array<string, int>
     */
    public function quantities(): array
    {
        return $this->quantities;
    }

    public function code(): ?string
    {
        return $this->code;
    }

    public function version(): int
    {
        return $this->version;
    }

    public function isEmpty(): bool
    {
        return [] === $this->quantities;
    }

    private static function assertRef(string $ref): void
    {
        if ('' === $ref) {
            throw new \InvalidArgumentException('Un produit du panier a une référence.');
        }
    }

    private function replaceCode(?string $code): void
    {
        if ($code === $this->code) {
            return;
        }

        $this->code = $code;
        ++$this->version;
    }
}
