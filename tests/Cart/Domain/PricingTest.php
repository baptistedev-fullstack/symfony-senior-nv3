<?php

namespace App\Tests\Cart\Domain;

use App\Cart\Domain\Cart;
use App\Cart\Domain\CodeStatus;
use App\Cart\Domain\Discount;
use App\Cart\Domain\DiscountKind;
use App\Cart\Domain\Offer;
use App\Cart\Domain\Percentage;
use App\Cart\Domain\Pricing;
use App\Cart\Domain\PromoCode;
use App\Cart\Domain\Quantity;
use App\Cart\Domain\Quote;
use App\Cart\Domain\QuoteLine;
use App\Cart\Domain\ThreeForTwo;
use App\Shared\Money;
use BcMath\Number;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class PricingTest extends TestCase
{
    /** @return iterable<string, array{array<string, int>, ?string, ?DiscountKind, int, int, CodeStatus, ?int}> */
    public static function promotions(): iterable
    {
        yield 'offre plus forte que le code' => [['THEIERE' => 3, 'TASSE' => 2], '10', DiscountKind::ThreeForTwo, 3000, 7600, CodeStatus::Beaten, 1060];
        yield 'code seul' => [['THEIERE' => 2], '10', DiscountKind::Code, 600, 5400, CodeStatus::Applied, 600];
        yield 'sous le minimum' => [['THEIERE' => 1, 'TASSE' => 2], '10', null, 0, 4600, CodeStatus::BelowMinimum, null];
        yield 'deux groupes de trois' => [['THEIERE' => 7], null, DiscountKind::ThreeForTwo, 6000, 15000, CodeStatus::None, null];
        yield 'égalité : l’offre' => [['THEIERE' => 3], '33.33', DiscountKind::ThreeForTwo, 3000, 6000, CodeStatus::Beaten, 3000];
        yield 'panier vide' => [[], '10', null, 0, 0, CodeStatus::BelowMinimum, null];
        yield 'code plus fort que l’offre' => [['THEIERE' => 3], '50', DiscountKind::Code, 4500, 4500, CodeStatus::Applied, 4500];
        yield 'tasses hors de l’offre' => [['TASSE' => 3], null, null, 0, 2400, CodeStatus::None, null];
    }

    /**
     * @param array<string, int> $quantities
     * @param ?numeric-string    $percent
     */
    #[DataProvider('promotions')]
    public function testTheBestDiscountWins(array $quantities, ?string $percent, ?DiscountKind $kind, int $amount, int $total, CodeStatus $status, ?int $codeDiscount): void
    {
        $quote = $this->quote($quantities, null === $percent ? null : $this->code($percent));

        self::assertSame($kind, $quote->discount?->kind);
        self::assertSame(0 === $amount ? null : $amount, $quote->discount?->amount->cents);
        self::assertSame($total, $quote->total->cents);
        self::assertSame(null === $percent ? null : 'BIENVENUE', $quote->code);
        self::assertSame($status, $quote->codeStatus);
        self::assertSame($codeDiscount, $quote->codeDiscount?->cents);
    }

    public function testEachProductEarnsItsOwnFreeItems(): void
    {
        $quote = $this->quote(['THEIERE' => 3, 'TASSE' => 6], null, ThreeForTwo::on(['THEIERE', 'TASSE']));

        self::assertSame(3000 + 2 * 800, $quote->discount?->amount->cents);
    }

    public function testWithoutAnOfferNothingIsFree(): void
    {
        $cart = Cart::restore('id', ['THEIERE' => 3], null, 1);
        $offers = ['THEIERE' => new Offer('THEIERE', 'Théière', Money::ofCents(3000))];

        self::assertNull((new Pricing())->quote($cart, $offers, null, null, new \DateTimeImmutable('2026-12-28'))->discount);
    }

    public function testTheMinimumIsReachedExactly(): void
    {
        self::assertSame(CodeStatus::Applied, $this->quote(['THEIERE' => 2], $this->code('10', 6000))->codeStatus);
        self::assertSame(CodeStatus::BelowMinimum, $this->quote(['THEIERE' => 2], $this->code('10', 6001))->codeStatus);
    }

    #[TestWith(['2026-12-28', CodeStatus::Applied, 5400])]
    #[TestWith(['2026-12-29', CodeStatus::Expired, 6000])]
    public function testTheLastDayStillCounts(string $today, CodeStatus $status, int $total): void
    {
        $quote = $this->quote(['THEIERE' => 2], $this->code('10', 5000, '2026-12-28'), today: $today);

        self::assertSame($status, $quote->codeStatus);
        self::assertSame($total, $quote->total->cents);
    }

    public function testADiscountRoundedToNothingIsNoDiscount(): void
    {
        $cart = Cart::restore('id', ['BILLE' => 1], 'BIENVENUE', 1);
        $offers = ['BILLE' => new Offer('BILLE', 'Bille', Money::ofCents(4))];

        $quote = (new Pricing())->quote($cart, $offers, $this->code('10', 0), null, new \DateTimeImmutable('2026-12-28'));

        self::assertNull($quote->discount);
        self::assertEquals(Money::ofCents(0), $quote->codeDiscount);
        self::assertSame(CodeStatus::Applied, $quote->codeStatus);
        self::assertSame(4, $quote->total->cents);
    }

    public function testTheQuoteDetailsItsLines(): void
    {
        $cart = Cart::start('id');
        $cart->add('SACHET', Quantity::of(3));
        $offers = $this->byRef(new Offer('SACHET', 'Sachet', Money::ofCents(250)));

        $quote = (new Pricing())->quote($cart, $offers, null, ThreeForTwo::on(['SACHET']), new \DateTimeImmutable('2026-12-28'));

        self::assertSame(2, $quote->cartVersion);
        self::assertCount(1, $quote->lines);
        $line = $quote->lines[0];
        self::assertSame(['SACHET', 'Sachet', 250, 3, 750], [$line->ref, $line->name, $line->unitPrice->cents, $line->quantity, $line->total->cents]);
        self::assertSame(750, $quote->subtotal->cents);
        self::assertSame(500, $quote->total->cents);
    }

    public function testAMissingOfferIsAProgrammingError(): void
    {
        $cart = Cart::start('id');
        $cart->add('TASSE', Quantity::of(1));

        $this->expectException(\LogicException::class);
        (new Pricing())->quote($cart, [], null, null, new \DateTimeImmutable('2026-12-28'));
    }

    /** @param list<string> $refs */
    #[TestWith([[]])]
    #[TestWith([['A1', 'A1']])]
    #[TestWith([['A1', '']])]
    public function testAThreeForTwoNeedsDistinctProducts(array $refs): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ThreeForTwo::on($refs);
    }

    public function testTheCallerKeepsNoHoldOnAnOfferOrAQuote(): void
    {
        $ref = 'A1';
        $refs = [&$ref];
        $threeForTwo = ThreeForTwo::on($refs);
        $line = $kept = new QuoteLine('TASSE', 'Tasse', Money::ofCents(800), 1);
        $lines = [&$line];
        $quote = new Quote(1, $lines, null, null, CodeStatus::None, null);

        $ref = '';
        $line = new QuoteLine('THEIERE', 'Théière', Money::ofCents(3000), 1);

        self::assertSame(['A1'], $threeForTwo->refs);
        self::assertSame([$kept], $quote->lines);
    }

    #[TestWith(['', 'Tasse', 800])]
    #[TestWith(['TASSE', '', 800])]
    #[TestWith(['TASSE', 'Tasse', 0])]
    public function testAnOfferHasARefANameAndAPrice(string $ref, string $name, int $cents): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Offer($ref, $name, Money::ofCents($cents));
    }

    #[TestWith(['TASSE', 'Tasse', 800, 0])]
    #[TestWith(['TASSE', 'Tasse', 800, 11])]
    #[TestWith(['', 'Tasse', 800, 1])]
    #[TestWith(['TASSE', '', 800, 1])]
    #[TestWith(['TASSE', 'Tasse', 0, 1])]
    public function testAnInvalidQuoteLineCannotBeBuilt(string $ref, string $name, int $cents, int $quantity): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new QuoteLine($ref, $name, Money::ofCents($cents), $quantity);
    }

    public function testADiscountIsNeverZero(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Discount(DiscountKind::Code, Money::ofCents(0));
    }

    public function testOneCentIsAPriceAndADiscount(): void
    {
        self::assertSame(1, (new Offer('BILLE', 'Bille', Money::ofCents(1)))->price->cents);
        self::assertSame(1, (new QuoteLine('BILLE', 'Bille', Money::ofCents(1), 1))->total->cents);
        self::assertSame(1, (new Discount(DiscountKind::Code, Money::ofCents(1)))->amount->cents);
    }

    public function testAQuoteSaysTheMinimumOfItsCode(): void
    {
        self::assertEquals(Money::ofCents(5000), $this->quote(['TASSE' => 1], $this->code('10'))->codeMinimum);
        self::assertNull($this->quote(['TASSE' => 1], null)->codeMinimum);
    }

    /**
     * 1 % de 0,32 € ou de 0,16 € s'arrondit à 0 : le code a tout de même un gain, et il se dit.
     */
    #[TestWith([3, CodeStatus::Beaten])]
    #[TestWith([2, CodeStatus::Applied])]
    public function testACodeWorthNothingStillHasAnAmount(int $quantity, CodeStatus $status): void
    {
        $cart = Cart::restore('id', ['BILLE' => $quantity], 'BIENVENUE', 1);

        $quote = (new Pricing())->quote($cart, $this->byRef(new Offer('BILLE', 'Bille', Money::ofCents(16))), $this->code('1', 0), ThreeForTwo::on(['BILLE']), new \DateTimeImmutable('2026-12-28'));

        self::assertSame($status, $quote->codeStatus);
        self::assertEquals(Money::ofCents(0), $quote->codeDiscount);
    }

    /**
     * Ce que la page lit pour chaque état du code ne peut pas manquer.
     */
    #[TestWith([CodeStatus::Applied, null, 500])]
    #[TestWith([CodeStatus::Beaten, null, 500])]
    #[TestWith([CodeStatus::Expired, 1, 500])]
    #[TestWith([CodeStatus::None, 1, null])]
    #[TestWith([CodeStatus::BelowMinimum, null, null])]
    #[TestWith([CodeStatus::Beaten, 1, 500])]
    public function testAQuoteHoldsWhatItsCodeStatusPromises(CodeStatus $status, ?int $gain, ?int $minimum): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('état du code');
        new Quote(1, [], null, 'BIENVENUE', $status, null === $gain ? null : Money::ofCents($gain), null === $minimum ? null : Money::ofCents($minimum));
    }

    /** @return iterable<string, array{?string, CodeStatus, ?int, ?Discount}> le code, son état, son gain et la remise */
    public static function incoherentQuotes(): iterable
    {
        $offer = new Discount(DiscountKind::ThreeForTwo, Money::ofCents(100));
        $code = new Discount(DiscountKind::Code, Money::ofCents(100));

        yield 'un état sans code' => [null, CodeStatus::Expired, null, null];
        yield 'remise du code, sans code' => [null, CodeStatus::None, null, $code];
        yield 'remise d’un code expiré' => ['ETE', CodeStatus::Expired, null, $code];
        yield 'remise d’un code sous le minimum' => ['ETE', CodeStatus::BelowMinimum, null, $code];
        yield 'code appliqué, remise de l’offre' => ['ETE', CodeStatus::Applied, 100, $offer];
        yield 'code appliqué, autre montant' => ['ETE', CodeStatus::Applied, 99, $code];
        yield 'code appliqué, aucune remise' => ['ETE', CodeStatus::Applied, 100, null];
        yield 'code battu, remise du code' => ['ETE', CodeStatus::Beaten, 50, $code];
        yield 'code battu, mais plus fort' => ['ETE', CodeStatus::Beaten, 101, $offer];
    }

    /** La remise annoncée est celle que l'état du code explique. */
    #[DataProvider('incoherentQuotes')]
    public function testTheDiscountIsTheOneTheCodeStatusExplains(?string $code, CodeStatus $status, ?int $gain, ?Discount $discount): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('état du code');
        new Quote(1, [new QuoteLine('TASSE', 'Tasse', Money::ofCents(800), 1)], $discount, $code, $status, null === $gain ? null : Money::ofCents($gain), Money::ofCents(0));
    }

    public function testAQuoteHasAVersionAndOneLinePerProduct(): void
    {
        $line = new QuoteLine('TASSE', 'Tasse', Money::ofCents(800), 1);
        foreach ([[0, [$line]], [1, [$line, $line]]] as [$version, $lines]) {
            try {
                new Quote($version, $lines, null, null, CodeStatus::None, null);
                self::fail('InvalidArgumentException attendue');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testADiscountNeverExceedsTheSubtotal(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('négatif');
        new Quote(1, [], new Discount(DiscountKind::Code, Money::ofCents(1)), 'BIENVENUE', CodeStatus::Applied, Money::ofCents(1), Money::ofCents(0));
    }

    /** @return array<string, Offer> */
    private function byRef(Offer ...$offers): array
    {
        $byRef = [];
        foreach ($offers as $offer) {
            $byRef[$offer->ref] = $offer;
        }

        return $byRef;
    }

    /** @param array<string, int> $quantities */
    private function quote(array $quantities, ?PromoCode $code, ?ThreeForTwo $threeForTwo = null, string $today = '2026-12-28'): Quote
    {
        $cart = Cart::restore('id', $quantities, $code?->code, 1);
        $offers = [
            'THEIERE' => new Offer('THEIERE', 'Théière', Money::ofCents(3000)),
            'TASSE' => new Offer('TASSE', 'Tasse', Money::ofCents(800)),
        ];

        return (new Pricing())->quote($cart, $offers, $code, $threeForTwo ?? ThreeForTwo::on(['THEIERE']), new \DateTimeImmutable($today));
    }

    /** @param numeric-string $percent */
    private function code(string $percent, int $minimum = 5000, string $lastDay = '2027-06-30'): PromoCode
    {
        return PromoCode::restore('BIENVENUE', Percentage::of(new Number($percent)), Money::ofCents($minimum), new \DateTimeImmutable($lastDay));
    }
}
