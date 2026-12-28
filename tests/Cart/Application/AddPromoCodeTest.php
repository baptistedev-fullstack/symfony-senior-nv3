<?php

namespace App\Tests\Cart\Application;

use App\Cart\Application\AddPromoCode;
use App\Cart\Application\Refusal\CodeAlreadyExists;
use App\Cart\Domain\Percentage;
use App\Cart\Domain\Refusal\LastDayInPast;
use App\Shared\Money;
use App\Tests\Support\Shop;
use BcMath\Number;
use PHPUnit\Framework\TestCase;

final class AddPromoCodeTest extends TestCase
{
    public function testACodeIsAddedOnce(): void
    {
        $shop = new Shop();
        $add = new AddPromoCode($shop->promotions, $shop->transaction, $shop->clock);
        $add(' bienvenue', Percentage::of(new Number('10')), Money::ofCents(5000), new \DateTimeImmutable('2027-06-30'));

        try {
            // Le même code, tapé autrement.
            $add('BIENVENUE', Percentage::of(new Number('20')), Money::ofCents(0), new \DateTimeImmutable('2027-06-30'));
            self::fail('CodeAlreadyExists attendu');
        } catch (CodeAlreadyExists) {
            self::assertSame(5000, $shop->promotions->code('BIENVENUE')?->minimum->cents);
        }
    }

    public function testTodayIsTheDayInParis(): void
    {
        $shop = new Shop();
        $shop->clock->moveTo('2026-12-28 23:30:00 UTC');
        $add = new AddPromoCode($shop->promotions, $shop->transaction, $shop->clock);

        $this->expectException(LastDayInPast::class);
        $add('BIENVENUE', Percentage::of(new Number('10')), Money::ofCents(0), new \DateTimeImmutable('2026-12-28'));
    }
}
