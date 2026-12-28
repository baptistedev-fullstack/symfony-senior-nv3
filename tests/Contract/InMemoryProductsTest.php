<?php

namespace App\Tests\Contract;

use App\Catalog\Application\Products;
use App\Tests\Support\Memory\InMemoryProducts;
use App\Tests\Support\Memory\InMemoryTransaction;
use PHPUnit\Framework\TestCase;

final class InMemoryProductsTest extends TestCase
{
    use ProductsContract;

    private ?InMemoryTransaction $transaction = null;

    private function products(): Products
    {
        return new InMemoryProducts($this->transaction());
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
