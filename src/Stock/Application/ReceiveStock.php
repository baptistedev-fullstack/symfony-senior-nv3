<?php

namespace App\Stock\Application;

use App\Shared\Transaction;
use App\Stock\Application\Refusal\UnknownItem;

/**
 * Une livraison arrive.
 */
final readonly class ReceiveStock
{
    public function __construct(
        private StockItems $items,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(string $ref, int $count): void
    {
        $this->transaction->run(function () use ($ref, $count): void {
            $item = $this->items->getForChange([$ref])[$ref] ?? throw new UnknownItem();
            $item->receive($count);
            $this->items->save($item);
        });
    }
}
