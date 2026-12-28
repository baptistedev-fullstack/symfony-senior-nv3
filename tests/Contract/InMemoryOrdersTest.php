<?php

namespace App\Tests\Contract;

use App\Ordering\Application\Orders;
use App\Tests\Support\Memory\InMemoryOrders;
use App\Tests\Support\Memory\InMemoryTransaction;
use PHPUnit\Framework\TestCase;

final class InMemoryOrdersTest extends TestCase
{
    use OrdersContract;

    private ?InMemoryTransaction $transaction = null;

    private function orders(): Orders
    {
        return new InMemoryOrders($this->transaction());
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
