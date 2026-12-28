<?php

namespace App\Tests\Contract;

use App\Cart\Application\Promotions;
use App\Tests\Support\Memory\InMemoryPromotions;
use App\Tests\Support\Memory\InMemoryTransaction;
use PHPUnit\Framework\TestCase;

final class InMemoryPromotionsTest extends TestCase
{
    use PromotionsContract;

    private ?InMemoryTransaction $transaction = null;

    private function promotions(): Promotions
    {
        return new InMemoryPromotions($this->transaction());
    }

    private function transaction(): InMemoryTransaction
    {
        return $this->transaction ??= new InMemoryTransaction();
    }

    private function duplicateError(): string
    {
        return \LogicException::class;
    }
}
