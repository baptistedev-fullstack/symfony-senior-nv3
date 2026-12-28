<?php

namespace App\Tests\Cart\Application;

use App\Cart\Domain\ThreeForTwo;
use App\Shared\Money;
use App\Tests\Support\Shop;
use PHPUnit\Framework\TestCase;

final class ViewCartTest extends TestCase
{
    public function testAnUnknownCartIsEmptyAndNotCreated(): void
    {
        $shop = new Shop();

        $quote = ($shop->viewCart)(Shop::CART);

        self::assertSame([], $quote->lines);
        self::assertSame(0, $quote->total->cents);
        self::assertNull($shop->carts->find(Shop::CART));
    }

    public function testTheCartFollowsThePricesAndTheOffer(): void
    {
        $shop = new Shop();
        $shop->transaction->run(static fn () => $shop->promotions->replaceThreeForTwo(ThreeForTwo::on(['THEIERE'])));
        $shop->fillCart->add(Shop::CART, 'THEIERE', 3);
        self::assertSame(6000, ($shop->viewCart)(Shop::CART)->total->cents);

        ($shop->changePrice)('THEIERE', Money::ofCents(4000));

        self::assertSame(8000, ($shop->viewCart)(Shop::CART)->total->cents);
    }
}
