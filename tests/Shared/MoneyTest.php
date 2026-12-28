<?php

namespace App\Tests\Shared;

use App\Shared\LocalTime;
use App\Shared\Money;
use PHPUnit\Framework\Attributes\TestWith;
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

    #[TestWith(['2026-12-28 22:59:59 UTC', '2026-12-28'])]
    #[TestWith(['2026-12-28 23:00:00 UTC', '2026-12-29'])]
    #[TestWith(['2026-06-30 22:00:00 UTC', '2026-07-01'])]
    public function testTodayIsTheDayInParis(string $now, string $day): void
    {
        $today = LocalTime::today(new \DateTimeImmutable($now));

        self::assertSame($day.' 00:00:00 UTC', $today->format('Y-m-d H:i:s T'));
    }
}
