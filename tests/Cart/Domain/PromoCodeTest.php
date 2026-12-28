<?php

namespace App\Tests\Cart\Domain;

use App\Cart\Domain\Percentage;
use App\Cart\Domain\PromoCode;
use App\Cart\Domain\Refusal\InvalidCode;
use App\Cart\Domain\Refusal\LastDayInPast;
use App\Shared\Money;
use BcMath\Number;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PromoCodeTest extends TestCase
{
    public function testACodeIsReadWithoutCaseOrSpaces(): void
    {
        self::assertSame('BIENVENUE', PromoCode::normalize(' bienvenue '));
        self::assertSame('BIENVENUE', $this->create(' bienvenue ', '2026-12-31')->code);
    }

    #[TestWith(["\u{00A0}bienvenue\u{00A0}"])]
    #[TestWith(["\u{202F}BIENVENUE\n"])]
    public function testNonBreakingSpacesAroundACodeAreIgnored(string $typed): void
    {
        self::assertSame('BIENVENUE', PromoCode::normalize($typed));
    }

    #[TestWith(['ABC'])]
    #[TestWith(['ABCDEFGHIJ1234567890'])]
    public function testCodeLimits(string $code): void
    {
        self::assertSame($code, PromoCode::normalize($code));
    }

    #[TestWith(['AB'])]
    #[TestWith(['ABCDEFGHIJ1234567890A'])]
    #[TestWith(['BIEN VENUE'])]
    #[TestWith(['ÉTÉ2027'])]
    #[TestWith([''])]
    #[TestWith([" BIENVENUE\xff "])]
    public function testAMalformedCodeIsRefused(string $typed): void
    {
        $this->expectException(InvalidCode::class);
        PromoCode::normalize($typed);
    }

    public function testAMalformedCodeCannotBeCreated(): void
    {
        $this->expectException(InvalidCode::class);
        $this->create('BIEN VENUE', '2026-12-31');
    }

    public function testTheLastDayStillCounts(): void
    {
        $code = $this->create('BIENVENUE', '2026-12-31');

        self::assertFalse($code->isExpired(new \DateTimeImmutable('2026-12-31 23:59')));
        self::assertTrue($code->isExpired(new \DateTimeImmutable('2027-01-01')));
    }

    public function testACodeCanBeCreatedOnItsLastDay(): void
    {
        self::assertSame('2026-12-28 00:00', $this->create('BIENVENUE', '2026-12-28 15:30')->lastDay->format('Y-m-d H:i'));
    }

    public function testACodeAlreadyExpiredCannotBeCreated(): void
    {
        $this->expectException(LastDayInPast::class);
        $this->create('BIENVENUE', '2026-12-27');
    }

    public function testAnExpiredCodeIsStillReadBack(): void
    {
        $code = PromoCode::restore('BIENVENUE', Percentage::of(new Number('10')), Money::ofCents(5000), new \DateTimeImmutable('2020-01-01 15:30'));

        self::assertSame('2020-01-01 00:00', $code->lastDay->format('Y-m-d H:i'));
        self::assertSame(5000, $code->minimum->cents);
    }

    public function testRestoreRefusesACodeThatWasNotNormalized(): void
    {
        $this->expectException(InvalidCode::class);
        PromoCode::restore('bienvenue', Percentage::of(new Number('10')), Money::ofCents(0), new \DateTimeImmutable('2027-01-01'));
    }

    private function create(string $code, string $lastDay): PromoCode
    {
        return PromoCode::create($code, Percentage::of(new Number('10')), Money::ofCents(5000), new \DateTimeImmutable($lastDay), new \DateTimeImmutable('2026-12-28'));
    }
}
