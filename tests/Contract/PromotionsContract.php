<?php

namespace App\Tests\Contract;

use App\Cart\Application\Promotions;
use App\Cart\Domain\Percentage;
use App\Cart\Domain\PromoCode;
use App\Cart\Domain\ThreeForTwo;
use App\Shared\Money;
use App\Shared\Transaction;
use BcMath\Number;

/**
 * Ce que tout adaptateur de Promotions doit faire. Il part vide.
 */
trait PromotionsContract
{
    abstract private function promotions(): Promotions;

    abstract private function transaction(): Transaction;

    /** @return class-string<\Throwable> ce que lève l'adaptateur pour un identifiant en double */
    abstract private function duplicateError(): string;

    public function testACodeComesBackIdentical(): void
    {
        $promotions = $this->promotions();
        // Périmé depuis longtemps : il se relit, il est seulement sans effet.
        $code = self::code('ANCIEN', '7.5', '2020-02-29');
        $this->transaction()->run(static fn () => $promotions->addCode($code));

        $read = $promotions->code('ANCIEN');

        self::assertNotNull($read);
        self::assertSame('ANCIEN', $read->code);
        // « == » : la base peut rendre 7.50 pour 7.5.
        self::assertTrue($read->percentage->value == new Number('7.5'));
        self::assertSame(5000, $read->minimum->cents);
        self::assertEquals($code->lastDay, $read->lastDay);
        self::assertNull($promotions->code('ABSENT'));
    }

    public function testACodeIsNeverAddedTwice(): void
    {
        $promotions = $this->promotions();
        $this->transaction()->run(static fn () => $promotions->addCode(self::code('BIENVENUE')));

        $this->expectException($this->duplicateError());
        $this->transaction()->run(static fn () => $promotions->addCode(self::code('BIENVENUE', '20')));
    }

    public function testThereIsNoOfferAtFirst(): void
    {
        self::assertNull($this->promotions()->threeForTwo());
    }

    public function testThereIsOnlyOneThreeForTwoOffer(): void
    {
        $promotions = $this->promotions();

        $this->transaction()->run(static fn () => $promotions->replaceThreeForTwo(ThreeForTwo::on(['TASSE', 'THEIERE'])));
        self::assertEqualsCanonicalizing(['TASSE', 'THEIERE'], $promotions->threeForTwo()?->refs);

        $this->transaction()->run(static fn () => $promotions->replaceThreeForTwo(ThreeForTwo::on(['TASSE', 'BOL'])));
        self::assertEqualsCanonicalizing(['TASSE', 'BOL'], $promotions->threeForTwo()?->refs);
    }

    /**
     * @param numeric-string $percentage
     */
    private static function code(string $code, string $percentage = '10', string $lastDay = '2027-06-30'): PromoCode
    {
        return PromoCode::restore($code, Percentage::of(new Number($percentage)), Money::ofCents(5000), new \DateTimeImmutable($lastDay, new \DateTimeZone('UTC')));
    }
}
