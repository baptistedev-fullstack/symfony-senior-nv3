<?php

namespace App\Tests\Contract;

use App\Stock\Application\StockItems;
use App\Stock\Domain\StockItem;
use App\Stock\Infrastructure\Persistence\StockItemRecord;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineStockItemsTest extends KernelTestCase
{
    use DoctrineAdapter;
    use StockItemsContract;

    public function testALockedItemIsReadAgain(): void
    {
        $items = $this->stockItems();
        $this->transaction()->run(static fn () => $items->add(StockItem::open('TASSE', 5)));

        $item = $this->transaction()->run(function () use ($items) {
            $this->manager()->find(StockItemRecord::class, 'TASSE');
            $this->changeElsewhere('UPDATE stock.stock_item SET available = 1');

            return $items->getForChange(['TASSE'])['TASSE'];
        });

        self::assertSame(1, $item->available());
    }

    private function stockItems(): StockItems
    {
        return $this->ports()->stockItems;
    }
}
