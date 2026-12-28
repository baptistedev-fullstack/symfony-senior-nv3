<?php

namespace App\Tests\Cart\Domain;

use App\Cart\Domain\Cart;
use App\Cart\Domain\Quantity;
use App\Cart\Domain\Refusal\InvalidCode;
use App\Cart\Domain\Refusal\InvalidQuantity;
use App\Cart\Domain\Refusal\TooManyProducts;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CartTest extends TestCase
{
    #[TestWith([0])]
    #[TestWith([11])]
    #[TestWith([-1])]
    public function testAQuantityGoesFromOneToTen(int $value): void
    {
        $this->expectException(InvalidQuantity::class);
        Quantity::of($value);
    }

    public function testQuantityLimits(): void
    {
        self::assertSame(1, Quantity::of(1)->value);
        self::assertSame(10, Quantity::of(10)->value);
    }

    public function testANewCartIsEmpty(): void
    {
        $cart = Cart::start('id');

        self::assertSame('id', $cart->id);
        self::assertTrue($cart->isEmpty());
        self::assertSame([], $cart->quantities());
        self::assertNull($cart->code());
        self::assertSame(1, $cart->version());
    }

    public function testACartWithoutIdentifierIsRefused(): void
    {
        foreach ([static fn (): Cart => Cart::start(''), static fn (): Cart => Cart::restore('', [], null, 1)] as $label => $forge) {
            try {
                $forge();
                self::fail("Panier $label accepté");
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function testAddingWithoutAReferenceChangesNothing(): void
    {
        $cart = Cart::start('id');

        try {
            $cart->add('', Quantity::of(1));
            self::fail('InvalidArgumentException attendue');
        } catch (\InvalidArgumentException) {
            self::assertSame([], $cart->quantities());
            self::assertSame(1, $cart->version());
        }
    }

    /** Une référence PHP gardée sur une case du tableau permettrait de changer le panier sans passer par lui. */
    public function testTheCallerKeepsNoHoldOnARestoredCart(): void
    {
        $quantity = 2;
        $quantities = ['TASSE' => &$quantity];
        $cart = Cart::restore('id', $quantities, null, 1);

        $quantity = 999;

        self::assertSame(['TASSE' => 2], $cart->quantities());
    }

    public function testAddingTheSameProductAddsUp(): void
    {
        $cart = Cart::start('id');
        $cart->add('TASSE', Quantity::of(4));
        $cart->add('TASSE', Quantity::of(6));

        self::assertSame(['TASSE' => 10], $cart->quantities());
        self::assertFalse($cart->isEmpty());
        self::assertSame(3, $cart->version());
    }

    public function testAddingBeyondTenIsRefusedAndChangesNothing(): void
    {
        $cart = Cart::start('id');
        $cart->add('TASSE', Quantity::of(8));

        try {
            $cart->add('TASSE', Quantity::of(3));
            self::fail('InvalidQuantity attendu');
        } catch (InvalidQuantity) {
            self::assertSame(['TASSE' => 8], $cart->quantities());
            self::assertSame(2, $cart->version());
        }
    }

    public function testATwentyFirstProductIsRefused(): void
    {
        $cart = Cart::start('id');
        for ($i = 1; $i <= 20; ++$i) {
            $cart->add("P$i", Quantity::of(1));
        }

        try {
            $cart->add('P21', Quantity::of(1));
            self::fail('TooManyProducts attendu');
        } catch (TooManyProducts) {
            self::assertCount(20, $cart->quantities());
            self::assertSame(21, $cart->version());
        }

        // Un produit déjà présent reste modifiable dans un panier plein.
        $cart->add('P20', Quantity::of(1));
        self::assertSame(2, $cart->quantities()['P20']);
    }

    public function testChangingRemovingAndCodesEachMoveTheVersion(): void
    {
        $cart = Cart::start('id');
        $cart->add('TASSE', Quantity::of(4));
        $cart->change('TASSE', Quantity::of(2));
        self::assertSame(['TASSE' => 2], $cart->quantities());
        self::assertSame(3, $cart->version());

        $cart->useCode(' bienvenue ');
        self::assertSame('BIENVENUE', $cart->code());
        self::assertSame(4, $cart->version());

        $cart->dropCode();
        self::assertNull($cart->code());
        self::assertSame(5, $cart->version());

        $cart->remove('TASSE');
        self::assertTrue($cart->isEmpty());
        self::assertSame(6, $cart->version());
    }

    public function testAnActionWithoutEffectKeepsTheVersion(): void
    {
        $cart = Cart::start('id');
        $cart->add('TASSE', Quantity::of(4));
        $cart->useCode('BIENVENUE');

        $cart->change('TASSE', Quantity::of(4));
        $cart->change('ABSENT', Quantity::of(1));
        $cart->remove('ABSENT');
        $cart->useCode('bienvenue');

        self::assertSame(3, $cart->version());
        self::assertSame(['TASSE' => 4], $cart->quantities());

        $cart->dropCode();
        $cart->dropCode();
        self::assertSame(4, $cart->version());
    }

    public function testARefusedCodeChangesNothing(): void
    {
        $cart = Cart::start('id');

        try {
            $cart->useCode('no!');
            self::fail('InvalidCode attendu');
        } catch (InvalidCode) {
            self::assertNull($cart->code());
            self::assertSame(1, $cart->version());
        }
    }

    public function testARestoredCartKeepsItsState(): void
    {
        $cart = Cart::restore('id', ['TASSE' => 10, 'THEIERE' => 1], 'BIENVENUE', 7);

        self::assertSame(['TASSE' => 10, 'THEIERE' => 1], $cart->quantities());
        self::assertSame('BIENVENUE', $cart->code());
        self::assertSame(7, $cart->version());

        $full = Cart::restore('id', array_fill_keys(array_map(static fn (int $i): string => "P$i", range(1, 20)), 1), null, 1);
        self::assertCount(20, $full->quantities());
    }

    /** @return iterable<string, array{array<string, int>, ?string, int, class-string<\Throwable>}> */
    public static function badCarts(): iterable
    {
        $twentyOne = array_fill_keys(array_map(static fn (int $i): string => "P$i", range(1, 21)), 1);

        yield 'référence vide' => [['TASSE' => 1, '' => 1], null, 1, \InvalidArgumentException::class];
        yield 'quantité nulle' => [['TASSE' => 0], null, 1, InvalidQuantity::class];
        yield 'onze exemplaires' => [['TASSE' => 11], null, 1, InvalidQuantity::class];
        yield 'vingt et un produits' => [$twentyOne, null, 1, TooManyProducts::class];
        yield 'version zéro' => [[], null, 0, \InvalidArgumentException::class];
        yield 'code en minuscules' => [[], 'bienvenue', 1, InvalidCode::class];
        yield 'code mal formé' => [[], 'A B', 1, InvalidCode::class];
    }

    /**
     * @param array<string, int>       $quantities
     * @param class-string<\Throwable> $refusal
     */
    #[DataProvider('badCarts')]
    public function testRestoreRefusesAnImpossibleCart(array $quantities, ?string $code, int $version, string $refusal): void
    {
        $this->expectException($refusal);
        Cart::restore('id', $quantities, $code, $version);
    }
}
