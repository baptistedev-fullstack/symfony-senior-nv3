<?php

namespace App\Catalog\Infrastructure;

use App\Catalog\Application\Products;
use App\Catalog\Domain\Product;
use App\Platform\ShopInstaller;
use App\Shared\Money;

final readonly class CatalogInstaller implements ShopInstaller
{
    private const PRODUCTS = [
        'THEIERE' => ['Théière', 3000],
        'TASSE' => ['Tasse', 800],
        'BOITE' => ['Boîte à thé', 1250],
        'INFUSEUR' => ['Infuseur', 690],
    ];

    public function __construct(private Products $products)
    {
    }

    public function install(): void
    {
        foreach (self::PRODUCTS as $ref => [$name, $cents]) {
            if (null === $this->products->find($ref)) {
                $this->products->add(Product::list($ref, $name, Money::ofCents($cents)));
            }
        }
    }
}
