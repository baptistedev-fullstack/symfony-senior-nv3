<?php

namespace App\Tests\Contract;

use App\Catalog\Application\Products;
use App\Catalog\Infrastructure\Persistence\ProductRecord;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineProductsTest extends KernelTestCase
{
    use DoctrineAdapter;
    use ProductsContract;

    public function testALockedProductIsReadAgain(): void
    {
        $products = $this->products();
        $this->transaction()->run(static fn () => $products->add(self::product('TASSE', 'Tasse', 800)));

        $product = $this->transaction()->run(function () use ($products) {
            $this->manager()->find(ProductRecord::class, 'TASSE');
            $this->changeElsewhere('UPDATE catalog.product SET cents = 950');

            return $products->getForChange('TASSE');
        });

        self::assertSame(950, $product?->price->cents);
    }

    private function products(): Products
    {
        return $this->ports()->products;
    }
}
