<?php

namespace App\Tests\Catalog\Application;

use App\Catalog\Application\ListProducts;
use App\Catalog\Application\Refusal\UnknownProduct;
use App\Catalog\Domain\Product;
use App\Catalog\Domain\Refusal\InvalidPrice;
use App\Shared\Money;
use App\Tests\Support\Shop;
use PHPUnit\Framework\TestCase;

final class ProductsUseCasesTest extends TestCase
{
    public function testProductsAreListedByName(): void
    {
        $shop = new Shop();

        $names = array_map(static fn (Product $product): string => $product->name, (new ListProducts($shop->products))());

        self::assertSame(['Assiette', 'Tasse', 'Théière'], $names);
    }

    public function testANewPriceIsSaved(): void
    {
        $shop = new Shop();

        ($shop->changePrice)('TASSE', Money::ofCents(950));

        self::assertSame(950, $shop->products->find('TASSE')?->price->cents);
    }

    public function testThePriceOfAnUnknownProductCannotChange(): void
    {
        $this->expectException(UnknownProduct::class);
        (new Shop()->changePrice)('ABSENT', Money::ofCents(950));
    }

    public function testAnImpossiblePriceIsRefusedAndNotSaved(): void
    {
        $shop = new Shop();

        try {
            ($shop->changePrice)('TASSE', Money::ofCents(0));
            self::fail('InvalidPrice attendu');
        } catch (InvalidPrice) {
            self::assertSame(800, $shop->products->find('TASSE')?->price->cents);
        }
    }
}
