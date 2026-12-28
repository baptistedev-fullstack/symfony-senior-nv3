<?php

namespace App\Tests\Cart\Domain;

use App\Cart\Domain\Percentage;
use App\Cart\Domain\Refusal\InvalidPercentage;
use App\Shared\Money;
use BcMath\Number;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PercentageTest extends TestCase
{
    /** @return iterable<string, array{string, bool}> */
    public static function percentages(): iterable
    {
        yield 'sous un' => ['0.99', false];
        yield 'un' => ['1', true];
        yield 'sept et demi' => ['7.5', true];
        yield 'deux décimales' => ['33.33', true];
        yield 'zéros inutiles' => ['7.500', true];
        yield 'trois décimales' => ['7.505', false];
        yield 'cinquante' => ['50', true];
        yield 'au-delà de cinquante' => ['50.01', false];
    }

    /** @param numeric-string $value */
    #[DataProvider('percentages')]
    public function testPercentageLimits(string $value, bool $accepted): void
    {
        if (!$accepted) {
            $this->expectException(InvalidPercentage::class);
        }

        self::assertSame($value, (string) Percentage::of(new Number($value))->value);
    }

    /** @return iterable<array{string, int, int}> */
    public static function roundings(): iterable
    {
        yield ['10', 1995, 200];
        yield ['10', 1994, 199];
        yield ['10', 5, 1];
        yield ['10', 4, 0];
        yield ['7.5', 1995, 150];
    }

    /** @param numeric-string $percent */
    #[DataProvider('roundings')]
    public function testDiscountIsRoundedOnce(string $percent, int $cents, int $expected): void
    {
        self::assertSame($expected, Percentage::of(new Number($percent))->discountOn(Money::ofCents($cents))->cents);
    }
}
