<?php

namespace App\Tests\Contract;

use App\Cart\Application\Carts;
use App\Cart\Domain\Cart;
use App\Cart\Domain\Quantity;
use App\Shared\Transaction;

/**
 * Ce que tout adaptateur de Carts doit faire. Il part vide.
 */
trait CartsContract
{
    private const FIRST = '7f1c3c1e-6a53-4a8e-9a55-1f0d0f3b0001';
    private const SECOND = '7f1c3c1e-6a53-4a8e-9a55-1f0d0f3b0002';

    abstract private function carts(): Carts;

    abstract private function transaction(): Transaction;

    public function testAMissingCartIsCreatedOnlyWhenItIsToBeChanged(): void
    {
        $carts = $this->carts();
        self::assertNull($carts->find(self::FIRST));

        $created = $this->transaction()->run(static fn () => $carts->getForChange(self::FIRST));

        self::assertEquals(Cart::start(self::FIRST), $created);
        self::assertEquals(Cart::start(self::FIRST), $carts->find(self::FIRST));
    }

    public function testACartComesBackIdentical(): void
    {
        $carts = $this->carts();
        $saved = $this->change($carts, self::FIRST, static function (Cart $cart): void {
            $cart->add('TASSE', Quantity::of(10));
            $cart->add('THEIERE', Quantity::of(1));
            $cart->useCode('BIENVENUE');
        });

        self::assertEquals($saved, $carts->find(self::FIRST));
        // Un panier déjà là est rendu, pas recommencé.
        self::assertEquals($saved, $this->transaction()->run(static fn () => $carts->getForChange(self::FIRST)));
    }

    public function testRemovedLinesAndCodesDisappear(): void
    {
        $carts = $this->carts();
        $this->change($carts, self::FIRST, static function (Cart $cart): void {
            $cart->add('TASSE', Quantity::of(2));
            $cart->add('THEIERE', Quantity::of(1));
            $cart->useCode('BIENVENUE');
        });
        $saved = $this->change($carts, self::FIRST, static function (Cart $cart): void {
            $cart->remove('TASSE');
            $cart->change('THEIERE', Quantity::of(4));
            $cart->dropCode();
        });

        self::assertEquals($saved, $carts->find(self::FIRST));
        self::assertSame(['THEIERE' => 4], $carts->find(self::FIRST)?->quantities());
    }

    /** Les lignes ne changent pas de place à l'écran : l'ordre d'ajout, et un produit retiré puis remis passe en dernier. */
    public function testLinesKeepTheOrderInWhichTheyWereAdded(): void
    {
        $carts = $this->carts();
        $this->change($carts, self::FIRST, static function (Cart $cart): void {
            $cart->add('THEIERE', Quantity::of(1));
            $cart->add('BOL', Quantity::of(1));
            $cart->add('TASSE', Quantity::of(1));
        });
        $this->change($carts, self::FIRST, static fn (Cart $cart) => $cart->change('THEIERE', Quantity::of(5)));
        self::assertSame(['THEIERE' => 5, 'BOL' => 1, 'TASSE' => 1], $carts->find(self::FIRST)?->quantities());

        $this->change($carts, self::FIRST, static function (Cart $cart): void {
            $cart->remove('THEIERE');
            $cart->add('THEIERE', Quantity::of(2));
        });
        self::assertSame(['BOL' => 1, 'TASSE' => 1, 'THEIERE' => 2], $carts->find(self::FIRST)->quantities());
        self::assertSame(['BOL' => 1, 'TASSE' => 1, 'THEIERE' => 2], $this->transaction()->run(static fn () => $carts->getForChange(self::FIRST))->quantities());
    }

    public function testAChangeIsKeptOnlyWhenSaved(): void
    {
        $carts = $this->carts();
        $saved = $this->change($carts, self::FIRST, static fn (Cart $cart) => $cart->add('TASSE', Quantity::of(1)));
        $saved->add('TASSE', Quantity::of(1));

        $this->transaction()->run(static fn () => $carts->getForChange(self::FIRST)->add('THEIERE', Quantity::of(1)));
        $carts->find(self::FIRST)?->add('THEIERE', Quantity::of(1));

        self::assertSame(['TASSE' => 1], $carts->find(self::FIRST)?->quantities());
        self::assertSame(2, $carts->find(self::FIRST)->version());
    }

    public function testCartsDoNotShareTheirContent(): void
    {
        $carts = $this->carts();
        $this->change($carts, self::FIRST, static fn (Cart $cart) => $cart->add('TASSE', Quantity::of(1)));
        $this->change($carts, self::SECOND, static fn (Cart $cart) => $cart->add('THEIERE', Quantity::of(2)));

        self::assertSame(['TASSE' => 1], $carts->find(self::FIRST)?->quantities());
        self::assertSame(['THEIERE' => 2], $carts->find(self::SECOND)?->quantities());
    }

    /**
     * @param \Closure(Cart): mixed $change
     */
    private function change(Carts $carts, string $id, \Closure $change): Cart
    {
        return $this->transaction()->run(static function () use ($carts, $id, $change): Cart {
            $cart = $carts->getForChange($id);
            $change($cart);
            $carts->save($cart);

            return $cart;
        });
    }
}
