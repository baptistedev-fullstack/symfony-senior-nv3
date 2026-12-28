<?php

namespace App\Tests\Support\Memory;

use App\Cart\Application\Promotions;
use App\Cart\Domain\PromoCode;
use App\Cart\Domain\ThreeForTwo;

/** Les promotions ne changent pas une fois créées : inutile de les copier. */
final class InMemoryPromotions implements Promotions
{
    /** @var array<string, PromoCode> */
    private array $codes = [];

    private ?ThreeForTwo $threeForTwo = null;

    public function __construct(private readonly InMemoryTransaction $transaction)
    {
    }

    public function code(string $code): ?PromoCode
    {
        return $this->codes[$code] ?? null;
    }

    public function threeForTwo(): ?ThreeForTwo
    {
        return $this->threeForTwo;
    }

    public function addCode(PromoCode $code): void
    {
        $this->transaction->requireOpen('add code');
        if (isset($this->codes[$code->code])) {
            throw new \LogicException("Le code {$code->code} existe déjà.");
        }
        $this->codes[$code->code] = $code;
    }

    public function replaceThreeForTwo(ThreeForTwo $offer): void
    {
        $this->transaction->requireOpen('replace offer');
        $this->threeForTwo = $offer;
    }
}
