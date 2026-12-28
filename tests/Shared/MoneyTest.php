<?php

namespace App\Tests\Shared;

use App\Shared\Money;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function testAmountsAddSubtractAndMultiply(): void
    {
        $price = Money::ofCents(800);

        self::assertSame(3800, $price->plus(Money::ofCents(3000))->cents);
        self::assertSame(500, $price->minus(Money::ofCents(300))->cents);
        self::assertSame(2400, $price->times(3)->cents);
        self::assertSame(0, $price->minus($price)->cents);
    }

    public function testAnAmountIsNeverNegative(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Money::ofCents(100)->minus(Money::ofCents(101));
    }

    public function testANegativeAmountCannotBeBuilt(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Money::ofCents(-1);
    }

    public function testAmountsCompare(): void
    {
        self::assertTrue(Money::ofCents(1)->isLessThan(Money::ofCents(2)));
        self::assertFalse(Money::ofCents(2)->isLessThan(Money::ofCents(2)));
        self::assertTrue(Money::ofCents(2)->equals(Money::ofCents(2)));
        self::assertFalse(Money::ofCents(2)->equals(Money::ofCents(3)));
    }
}
