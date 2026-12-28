<?php

namespace App\Tests\Catalog\Domain;

use App\Catalog\Domain\Product;
use App\Catalog\Domain\Refusal\InvalidName;
use App\Catalog\Domain\Refusal\InvalidPrice;
use App\Catalog\Domain\Refusal\InvalidRef;
use App\Shared\Money;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ProductTest extends TestCase
{
    /** @return iterable<string, array{int, bool}> */
    public static function prices(): iterable
    {
        yield 'gratuit' => [0, false];
        yield 'un centime' => [1, true];
        yield 'dix mille euros' => [1_000_000, true];
        yield 'un centime de trop' => [1_000_001, false];
    }

    #[DataProvider('prices')]
    public function testPriceLimits(int $cents, bool $accepted): void
    {
        $price = Money::ofCents($cents);
        $attempts = [
            'list' => static fn (): Product => Product::list('THEIERE', 'Théière', $price),
            'restore' => static fn (): Product => Product::restore('THEIERE', 'Théière', $price),
            'changePrice' => static function () use ($price): Product {
                $product = Product::list('THEIERE', 'Théière', Money::ofCents(500));
                $product->changePrice($price);

                return $product;
            },
        ];

        foreach ($attempts as $label => $attempt) {
            try {
                self::assertSame($cents, $attempt()->price->cents, $label);
                self::assertTrue($accepted, "$label aurait dû refuser");
            } catch (InvalidPrice) {
                self::assertFalse($accepted, "$label aurait dû accepter");
            }
        }
    }

    public function testARefusedPriceLeavesTheProductUntouched(): void
    {
        $product = Product::list('THEIERE', 'Théière', Money::ofCents(3000));

        try {
            $product->changePrice(Money::ofCents(0));
            self::fail('InvalidPrice attendu');
        } catch (InvalidPrice) {
            self::assertSame(3000, $product->price->cents);
        }
    }

    #[TestWith(['A'])]
    #[TestWith([''])]
    #[TestWith(['ABCDEFGHIJKLMNOPQRSTU'])]
    #[TestWith(['theiere'])]
    #[TestWith(['THE IERE'])]
    #[TestWith(["THEIERE\n"])]
    // PHP ferait de « 12 » une clé entière dans un tableau : une référence commence par une lettre.
    #[TestWith(['12'])]
    #[TestWith(['1A'])]
    public function testAMalformedRefIsRefused(string $ref): void
    {
        foreach ([Product::list(...), Product::restore(...)] as $forge) {
            try {
                $forge($ref, 'Théière', Money::ofCents(3000));
                self::fail('InvalidRef attendu');
            } catch (InvalidRef) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[TestWith(['AB'])]
    #[TestWith(['A1'])]
    #[TestWith(['ABCDEFGHIJ1234567890'])]
    public function testRefLimits(string $ref): void
    {
        self::assertSame($ref, Product::list($ref, 'Théière', Money::ofCents(3000))->ref);
    }

    #[TestWith([''])]
    #[TestWith(['   '])]
    #[TestWith(["Deux\nlignes"])]
    #[TestWith(["Deux\u{2028}lignes"])]
    #[TestWith(["\xff"])]
    #[TestWith([" Tasse\xff "])]
    public function testAMalformedNameIsRefused(string $name): void
    {
        foreach ([Product::list(...), Product::restore(...)] as $forge) {
            try {
                $forge('THEIERE', $name, Money::ofCents(3000));
                self::fail('InvalidName attendu');
            } catch (InvalidName) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testNameLimitsCountCharactersNotBytes(): void
    {
        $longest = str_repeat('é', 80);

        self::assertSame($longest, Product::list('AB', $longest, Money::ofCents(1))->name);
        self::assertSame('Tasse', Product::list('AB', '  Tasse ', Money::ofCents(1))->name);

        $this->expectException(InvalidName::class);
        Product::list('AB', $longest.'é', Money::ofCents(1));
    }
}
