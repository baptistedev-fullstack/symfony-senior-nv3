<?php

namespace App\Tests\Persistence;

use App\Cart\Application\Carts;
use App\Cart\Application\ViewCart;
use App\Cart\Contract\QuotedCart;
use App\Cart\Contract\QuotedCarts;
use App\Cart\Contract\QuotedLine;
use App\Cart\Domain\Cart;
use App\Cart\Domain\Offer;
use App\Cart\Domain\Percentage;
use App\Cart\Domain\Quantity;
use App\Cart\Domain\ThreeForTwo;
use App\Cart\Infrastructure\PublishedCarts;
use App\Catalog\Contract\PublishedPrices;
use App\Catalog\Contract\PublishedProduct;
use App\Catalog\Domain\Product;
use App\Ordering\Application\CartToOrder;
use App\Ordering\Domain\AppliedDiscount;
use App\Ordering\Domain\OrderLine;
use App\Ordering\Infrastructure\QuotedCartsToOrder;
use App\Shared\Money;
use App\Tests\Support\Ports;
use BcMath\Number;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Ce qui passe d'un contexte à l'autre, du Catalogue à la Commande.
 */
final class BoundariesTest extends KernelTestCase
{
    private const CART = '7f1c3c1e-6a53-4a8e-9a55-1f0d0f3b0001';

    public function testAForeignCartIsTranslated(): void
    {
        $lines = [new QuotedLine('THEIERE', 'Théière', 3000, 3), new QuotedLine('TASSE', 'Tasse', 800, 2)];

        self::assertEquals(
            new CartToOrder(
                7,
                [new OrderLine('THEIERE', 'Théière', Money::ofCents(3000), 3), new OrderLine('TASSE', 'Tasse', Money::ofCents(800), 2)],
                new AppliedDiscount('Offre « 3 pour 2 »', Money::ofCents(3000)),
                Money::ofCents(7600),
            ),
            self::translate(new QuotedCart(self::CART, 7, $lines, 'Offre « 3 pour 2 »', 3000, 7600)),
        );
    }

    public function testACartWithoutDiscountOrWithoutLinesIsTranslated(): void
    {
        self::assertEquals(new CartToOrder(1, [], null, Money::ofCents(0)), self::translate(new QuotedCart(self::CART, 1, [], null, 0, 0)));
        self::assertNull(self::translate(null));
    }

    public function testTheCatalogPublishesOnlyWhatItKnows(): void
    {
        $this->listProducts();
        $prices = self::getContainer()->get(PublishedPrices::class);

        self::assertEquals(
            ['THEIERE' => new PublishedProduct('THEIERE', 'Théière', 3000), 'TASSE' => new PublishedProduct('TASSE', 'Tasse', 800)],
            $prices->of(['TASSE', 'ABSENT', 'THEIERE']),
        );
        self::assertSame([], $prices->of([]));
        self::assertEquals(['TASSE' => new Offer('TASSE', 'Tasse', Money::ofCents(800))], $this->ports()->offers->of(['TASSE', 'ABSENT']));

        // Un prix déjà lu par ce processus est relu : la commande le compare au total affiché.
        self::getContainer()->get(Connection::class)->executeStatement("UPDATE catalog.product SET cents = 900 WHERE ref = 'TASSE'");
        self::assertSame(900, $prices->of(['TASSE'])['TASSE']->cents);
    }

    public function testACartIsPublishedWithItsBestDiscount(): void
    {
        $this->listProducts();
        $ports = $this->ports();
        self::assertNull($ports->quotedCarts->find(self::CART));

        $ports->fillCart->add(self::CART, 'THEIERE', 3);
        $ports->fillCart->add(self::CART, 'TASSE', 2);
        $lines = [new QuotedLine('THEIERE', 'Théière', 3000, 3), new QuotedLine('TASSE', 'Tasse', 800, 2)];
        self::assertEquals(new QuotedCart(self::CART, 3, $lines, null, 0, 10600), $ports->quotedCarts->find(self::CART));

        ($ports->addPromoCode)('BIENVENUE', Percentage::of(new Number('10')), Money::ofCents(5000), $ports->clock->now());
        $ports->fillCart->useCode(self::CART, 'BIENVENUE');
        self::assertEquals(new QuotedCart(self::CART, 4, $lines, 'Code de réduction BIENVENUE', 1060, 9540), $ports->quotedCarts->find(self::CART));

        $ports->transaction->run(static fn () => $ports->promotions->replaceThreeForTwo(ThreeForTwo::on(['THEIERE'])));
        self::assertEquals(new QuotedCart(self::CART, 4, $lines, 'Offre « 3 pour 2 »', 3000, 7600), $ports->quotedCarts->find(self::CART));
        self::assertSame(7600, $ports->cartsToOrder->find(self::CART)?->total->cents);
    }

    /**
     * Lu deux fois, un panier pourrait changer entre les deux : la version d'avant irait avec les lignes d'après.
     */
    public function testAPublishedCartComesFromOneReading(): void
    {
        $this->listProducts();
        $carts = new class implements Carts {
            public int $readings = 0;

            public function find(string $id): Cart
            {
                $cart = Cart::start($id);
                $cart->add('TASSE', Quantity::of(++$this->readings));

                return $cart;
            }

            public function getForChange(string $id): Cart
            {
                throw new \LogicException('Publier un panier ne le change pas.');
            }

            public function save(Cart $cart): void
            {
                throw new \LogicException('Publier un panier ne le change pas.');
            }
        };
        $ports = $this->ports();

        $published = (new PublishedCarts(new ViewCart($carts, $ports->offers, $ports->promotions, $ports->clock)))->find(self::CART);

        self::assertSame(1, $carts->readings);
        self::assertEquals([new QuotedLine('TASSE', 'Tasse', 800, 1)], $published?->lines);
    }

    private function listProducts(): void
    {
        $ports = $this->ports();
        $ports->transaction->run(static function () use ($ports): void {
            $ports->products->add(Product::list('THEIERE', 'Théière', Money::ofCents(3000)));
            $ports->products->add(Product::list('TASSE', 'Tasse', Money::ofCents(800)));
        });
    }

    private function ports(): Ports
    {
        return self::getContainer()->get(Ports::class);
    }

    private static function translate(?QuotedCart $cart): ?CartToOrder
    {
        $carts = new readonly class($cart) implements QuotedCarts {
            public function __construct(private ?QuotedCart $cart)
            {
            }

            public function find(string $cartId): ?QuotedCart
            {
                return $this->cart;
            }
        };

        return (new QuotedCartsToOrder($carts))->find('peu importe');
    }
}
