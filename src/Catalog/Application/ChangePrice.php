<?php

namespace App\Catalog\Application;

use App\Catalog\Application\Refusal\UnknownProduct;
use App\Shared\Money;
use App\Shared\Transaction;

final readonly class ChangePrice
{
    public function __construct(
        private Products $products,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $ref, Money $price): void
    {
        $this->transaction->run(function () use ($ref, $price): void {
            $product = $this->products->getForChange($ref) ?? throw new UnknownProduct();
            $product->changePrice($price);
            $this->products->save($product);
        });
    }
}
