<?php

namespace App\Tests\Contract;

use App\Cart\Application\Carts;
use App\Tests\Support\Memory\InMemoryCarts;
use App\Tests\Support\Memory\InMemoryTransaction;
use PHPUnit\Framework\TestCase;

final class InMemoryCartsTest extends TestCase
{
    use CartsContract;

    private ?InMemoryTransaction $transaction = null;

    private function carts(): Carts
    {
        return new InMemoryCarts($this->transaction());
    }

    private function transaction(): InMemoryTransaction
    {
        return $this->transaction ??= new InMemoryTransaction();
    }
}
