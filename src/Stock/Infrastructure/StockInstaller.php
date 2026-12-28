<?php

namespace App\Stock\Infrastructure;

use App\Platform\ShopInstaller;
use App\Stock\Application\StockItems;
use App\Stock\Domain\StockItem;

final readonly class StockInstaller implements ShopInstaller
{
    private const STOCK = ['THEIERE' => 20, 'TASSE' => 50, 'BOITE' => 10, 'INFUSEUR' => 1];

    public function __construct(private StockItems $items)
    {
    }

    public function install(): void
    {
        $known = $this->items->getForChange(array_keys(self::STOCK));
        foreach (self::STOCK as $ref => $available) {
            if (!isset($known[$ref])) {
                $this->items->add(StockItem::open($ref, $available));
            }
        }
    }
}
