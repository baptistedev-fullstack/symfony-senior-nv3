<?php

namespace App\Tests\Ordering\Application;

use App\Cart\Domain\ThreeForTwo;
use App\Ordering\Application\Refusal\CartChanged;
use App\Ordering\Domain\Event\OrderWasPlaced;
use App\Ordering\Domain\OrderStatus;
use App\Ordering\Domain\Refusal\NothingToOrder;
use App\Shared\Money;
use App\Tests\Support\Shop;
use PHPUnit\Framework\TestCase;

final class PlaceOrderTest extends TestCase
{
    public function testAnOrderIsSavedAndAnnouncedInOneTransaction(): void
    {
        $shop = new Shop();
        $shop->transaction->run(static fn () => $shop->promotions->replaceThreeForTwo(ThreeForTwo::on(['THEIERE'])));
        $shop->fillCart->add(Shop::CART, 'THEIERE', 3);
        $shop->transaction->journal = [];

        $order = $shop->order();

        // Le verrou d'abord : un second clic attend ici, puis trouve la commande.
        self::assertSame(['lock order of cart', 'read cart', 'add order', 'publish'], $shop->transaction->journal);
        self::assertSame(OrderStatus::Pending, $order->status());
        self::assertSame(Shop::CART, $order->cartId);
        self::assertSame(6000, $order->total()->cents);
        self::assertSame(3000, $order->discount?->amount->cents);
        self::assertEquals($shop->clock->now(), $order->placedAt);
        self::assertEquals([new OrderWasPlaced($order->id, $order->lines)], $shop->events->published);
        self::assertSame($order->reference, $shop->orders->byReference($order->reference)?->reference);
    }

    public function testOrderingAgainReturnsTheSameOrderEvenAfterAPriceChange(): void
    {
        $shop = new Shop();
        $shop->fillCart->add(Shop::CART, 'THEIERE', 1);
        $seen = ($shop->viewCart)(Shop::CART);
        $first = ($shop->placeOrder)(Shop::CART, $seen->cartVersion, $seen->total->cents);
        ($shop->changePrice)('THEIERE', Money::ofCents(4000));

        // Retour arrière : la page envoie encore ce qu'elle affichait.
        $again = ($shop->placeOrder)(Shop::CART, $seen->cartVersion, $seen->total->cents);

        self::assertSame($first->id, $again->id);
        self::assertSame($first->reference, $again->reference);
        self::assertSame(3000, $again->total()->cents);
        self::assertCount(1, $shop->events->published);
    }

    public function testAPriceChangeSinceTheDisplayIsRefused(): void
    {
        $shop = new Shop();
        $shop->fillCart->add(Shop::CART, 'THEIERE', 1);
        $seen = ($shop->viewCart)(Shop::CART);
        ($shop->changePrice)('THEIERE', Money::ofCents(3250));

        try {
            ($shop->placeOrder)(Shop::CART, $seen->cartVersion, $seen->total->cents);
            self::fail('CartChanged attendu');
        } catch (CartChanged $changed) {
            self::assertSame(3250, $changed->total->cents);
            $this->assertNothingWasOrdered($shop);
        }
    }

    public function testAnotherCompositionWithTheSameTotalIsRefused(): void
    {
        $shop = new Shop();
        $shop->fillCart->add(Shop::CART, 'THEIERE', 1);
        $seen = ($shop->viewCart)(Shop::CART);
        $shop->fillCart->remove(Shop::CART, 'THEIERE');
        $shop->fillCart->add(Shop::CART, 'ASSIETTE', 2);
        self::assertSame($seen->total->cents, ($shop->viewCart)(Shop::CART)->total->cents);

        try {
            ($shop->placeOrder)(Shop::CART, $seen->cartVersion, $seen->total->cents);
            self::fail('CartChanged attendu');
        } catch (CartChanged) {
            $this->assertNothingWasOrdered($shop);
        }
    }

    public function testAnEmptyCartCannotBeOrdered(): void
    {
        $shop = new Shop();
        $this->assertNothingToOrder($shop);

        $shop->fillCart->add(Shop::CART, 'TASSE', 1);
        $shop->fillCart->remove(Shop::CART, 'TASSE');
        $this->assertNothingToOrder($shop);
    }

    public function testLaterPriceChangesDoNotTouchAnOrder(): void
    {
        $shop = new Shop();
        $shop->fillCart->add(Shop::CART, 'TASSE', 2);
        $reference = $shop->order()->reference;

        ($shop->changePrice)('TASSE', Money::ofCents(2000));

        $order = $shop->orders->byReference($reference);
        self::assertSame(1600, $order?->total()->cents);
        self::assertSame(800, $order->lines[0]->unitPrice->cents);
    }

    private function assertNothingToOrder(Shop $shop): void
    {
        try {
            // Même avec un total et une version faux : un panier vide se dit vide.
            ($shop->placeOrder)(Shop::CART, 99, 99);
            self::fail('NothingToOrder attendu');
        } catch (NothingToOrder) {
            $this->assertNothingWasOrdered($shop);
        }
    }

    private function assertNothingWasOrdered(Shop $shop): void
    {
        self::assertNull($shop->transaction->run(static fn () => $shop->orders->ofCart(Shop::CART)));
        self::assertSame([], $shop->events->published);
    }
}
