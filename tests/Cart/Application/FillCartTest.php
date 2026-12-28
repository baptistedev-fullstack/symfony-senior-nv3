<?php

namespace App\Tests\Cart\Application;

use App\Cart\Application\AddPromoCode;
use App\Cart\Application\Refusal\UnknownCode;
use App\Cart\Application\Refusal\UnknownProduct;
use App\Cart\Domain\CodeStatus;
use App\Cart\Domain\Percentage;
use App\Cart\Domain\Refusal\InvalidCode;
use App\Cart\Domain\Refusal\InvalidQuantity;
use App\Shared\Money;
use App\Tests\Support\Shop;
use BcMath\Number;
use PHPUnit\Framework\TestCase;

final class FillCartTest extends TestCase
{
    public function testAnUnknownProductCannotBeAdded(): void
    {
        $shop = new Shop();

        try {
            $shop->fillCart->add(Shop::CART, 'ABSENT', 1);
            self::fail('UnknownProduct attendu');
        } catch (UnknownProduct) {
            self::assertNull($shop->carts->find(Shop::CART));
        }
    }

    public function testEveryChangeIsSaved(): void
    {
        $shop = new Shop();

        $shop->fillCart->add(Shop::CART, 'TASSE', 2);
        $shop->fillCart->add(Shop::CART, 'THEIERE', 1);
        self::assertSame(['TASSE' => 2, 'THEIERE' => 1], $shop->carts->find(Shop::CART)?->quantities());

        $shop->fillCart->change(Shop::CART, 'TASSE', 5);
        $shop->fillCart->remove(Shop::CART, 'THEIERE');
        self::assertSame(['TASSE' => 5], $shop->carts->find(Shop::CART)->quantities());
    }

    public function testARefusedQuantityLeavesTheCartAsItWas(): void
    {
        $shop = new Shop();
        $shop->fillCart->add(Shop::CART, 'TASSE', 8);

        foreach ([fn () => $shop->fillCart->add(Shop::CART, 'TASSE', 3), fn () => $shop->fillCart->change(Shop::CART, 'TASSE', 0)] as $action) {
            try {
                $action();
                self::fail('InvalidQuantity attendu');
            } catch (InvalidQuantity) {
                self::assertSame(['TASSE' => 8], $shop->carts->find(Shop::CART)?->quantities());
            }
        }
    }

    public function testAKnownCodeIsKeptThenDropped(): void
    {
        $shop = new Shop();
        $this->addCode($shop, '2027-06-30');
        $shop->fillCart->add(Shop::CART, 'TASSE', 1);

        $shop->fillCart->useCode(Shop::CART, ' bienvenue ');
        self::assertSame('BIENVENUE', $shop->carts->find(Shop::CART)?->code());
        self::assertSame(CodeStatus::Applied, ($shop->viewCart)(Shop::CART)->codeStatus);

        $shop->fillCart->dropCode(Shop::CART);
        self::assertNull($shop->carts->find(Shop::CART)->code());
    }

    public function testAnUnknownCodeIsRefused(): void
    {
        $shop = new Shop();

        $this->expectException(UnknownCode::class);
        $shop->fillCart->useCode(Shop::CART, 'ABSENT');
    }

    public function testAMalformedCodeIsRefused(): void
    {
        $this->expectException(InvalidCode::class);
        (new Shop())->fillCart->useCode(Shop::CART, 'a b');
    }

    /** Le dernier jour se compte à Paris : à 23 h UTC, le lendemain y a déjà commencé. */
    public function testAnExpiredCodeIsKeptAndShownAsSuch(): void
    {
        $shop = new Shop();
        $this->addCode($shop, '2026-12-28');
        $shop->fillCart->add(Shop::CART, 'TASSE', 1);
        $shop->clock->moveTo('2026-12-28 23:30:00 UTC');

        $shop->fillCart->useCode(Shop::CART, 'BIENVENUE');

        $quote = ($shop->viewCart)(Shop::CART);
        self::assertSame('BIENVENUE', $shop->carts->find(Shop::CART)?->code());
        self::assertSame('BIENVENUE', $quote->code);
        self::assertSame(CodeStatus::Expired, $quote->codeStatus);
        self::assertSame(800, $quote->total->cents);
    }

    private function addCode(Shop $shop, string $lastDay): void
    {
        $add = new AddPromoCode($shop->promotions, $shop->transaction, $shop->clock);
        $add('BIENVENUE', Percentage::of(new Number('10')), Money::ofCents(0), new \DateTimeImmutable($lastDay));
    }
}
