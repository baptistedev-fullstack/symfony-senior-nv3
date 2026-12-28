<?php

namespace App\Tests\Persistence;

use App\Cart\Domain\Cart;
use App\Cart\Domain\Percentage;
use App\Cart\Domain\PromoCode;
use App\Cart\Domain\Quantity;
use App\Cart\Domain\Refusal\InvalidCode;
use App\Cart\Domain\Refusal\InvalidPercentage;
use App\Cart\Domain\Refusal\InvalidQuantity;
use App\Cart\Domain\ThreeForTwo;
use App\Catalog\Domain\Product;
use App\Catalog\Domain\Refusal\InvalidPrice;
use App\Ordering\Domain\CorruptedOrder;
use App\Ordering\Domain\Order;
use App\Ordering\Domain\OrderLine;
use App\Shared\Money;
use App\Stock\Domain\Reservation;
use App\Stock\Domain\StockItem;
use App\Tests\Support\Ports;
use BcMath\Number;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * La base n'est pas crue sur parole : relire repasse par les invariants du métier.
 */
final class CorruptedRowsTest extends KernelTestCase
{
    private const CART = '7f1c3c1e-6a53-4a8e-9a55-1f0d0f3b0001';
    private const ORDER = '0192f000-0000-7000-8000-000000000001';

    private Ports $ports;

    protected function setUp(): void
    {
        $this->ports = self::getContainer()->get(Ports::class);
        $this->ports->transaction->run($this->fillEveryTable(...));
        // Tout se relit : la suite n'échoue donc qu'à cause de la ligne abîmée.
        $this->readEverything();
    }

    /** @return iterable<string, array{string, class-string<\Throwable>}> */
    public static function corruptedRows(): iterable
    {
        yield 'total faux' => ['UPDATE ordering.purchase SET total_cents = 1', CorruptedOrder::class];
        yield 'commande sans ligne' => ['DELETE FROM ordering.purchase_line', CorruptedOrder::class];
        yield 'commande refusée sans manque' => ["UPDATE ordering.purchase SET status = 'refused'", CorruptedOrder::class];
        yield 'commande sans référence' => ["UPDATE ordering.purchase SET reference = ''", CorruptedOrder::class];
        yield 'commande refusée pour un autre article' => [self::refused('ordering.purchase', '{"ref": "LAMPE", "wanted": 9, "available": 1}'), CorruptedOrder::class];
        yield 'commande refusée pour une autre quantité' => [self::refused('ordering.purchase', '{"ref": "TASSE", "wanted": 9, "available": 1}'), CorruptedOrder::class];
        yield 'commande refusée deux fois pour le même article' => [self::refused('ordering.purchase', '{"ref": "TASSE", "wanted": 2, "available": 1}, {"ref": "TASSE", "wanted": 2, "available": 1}'), CorruptedOrder::class];
        yield 'ligne sans référence' => ["UPDATE ordering.purchase_line SET ref = ''", \InvalidArgumentException::class];
        yield 'ligne gratuite' => ['ALTER TABLE ordering.purchase_line DROP CONSTRAINT purchase_line_cents; UPDATE ordering.purchase_line SET cents = 0', \InvalidArgumentException::class];
        yield 'prix nul' => ['ALTER TABLE catalog.product DROP CONSTRAINT product_cents; UPDATE catalog.product SET cents = 0', InvalidPrice::class];
        yield 'onze exemplaires' => ['ALTER TABLE cart.cart_line DROP CONSTRAINT cart_line_quantity; UPDATE cart.cart_line SET quantity = 11', InvalidQuantity::class];
        yield 'produit du panier sans référence' => ["UPDATE cart.cart_line SET ref = ''", \InvalidArgumentException::class];
        yield 'code en minuscules' => ["UPDATE cart.cart SET code = 'abc'", InvalidCode::class];
        yield 'version nulle' => ['ALTER TABLE cart.cart DROP CONSTRAINT cart_version; UPDATE cart.cart SET version = 0', \InvalidArgumentException::class];
        yield 'pourcentage trop haut' => ['ALTER TABLE cart.promo_code DROP CONSTRAINT promo_code_percentage; UPDATE cart.promo_code SET percentage = 60', InvalidPercentage::class];
        yield 'offre sans produit' => ["UPDATE cart.three_for_two SET refs = '[]'", \InvalidArgumentException::class];
        yield 'offre sur une référence vide' => ["UPDATE cart.three_for_two SET refs = '[\"TASSE\", \"\"]'", \InvalidArgumentException::class];
        yield 'stock négatif' => ['ALTER TABLE stock.stock_item DROP CONSTRAINT stock_item_available; UPDATE stock.stock_item SET available = -1', \InvalidArgumentException::class];
        yield 'réservation de zéro exemplaire' => ["UPDATE stock.reservation SET quantities = '{\"TASSE\": 0}'", \InvalidArgumentException::class];
        yield 'réservation de onze exemplaires' => ["UPDATE stock.reservation SET quantities = '{\"TASSE\": 11}'", \InvalidArgumentException::class];
        yield 'réservation de deux exemplaires et demi' => ["UPDATE stock.reservation SET quantities = '{\"TASSE\": 2.5}'", \InvalidArgumentException::class];
        yield 'réservation sans référence' => ["UPDATE stock.reservation SET quantities = '{\"\": 2}'", \InvalidArgumentException::class];
        yield 'réservation refusée pour un autre article' => [self::refused('stock.reservation', '{"ref": "LAMPE", "wanted": 9, "available": 1}'), \InvalidArgumentException::class];
        yield 'réservation refusée pour une autre quantité' => [self::refused('stock.reservation', '{"ref": "TASSE", "wanted": 9, "available": 1}'), \InvalidArgumentException::class];
        yield 'réservation refusée deux fois pour le même article' => [self::refused('stock.reservation', '{"ref": "TASSE", "wanted": 2, "available": 1}, {"ref": "TASSE", "wanted": 2, "available": 1}'), \InvalidArgumentException::class];
        yield 'réservation refusée sans manque' => ["UPDATE stock.reservation SET status = 'refused'", \InvalidArgumentException::class];
    }

    /**
     * @param class-string<\Throwable> $exception
     */
    #[DataProvider('corruptedRows')]
    public function testACorruptedRowIsRefusedWhenRead(string $sql, string $exception): void
    {
        self::getContainer()->get(Connection::class)->executeStatement($sql);

        $this->expectException($exception);
        $this->readEverything();
    }

    /** Un refus cohérent se relit : les lignes refusées ci-dessus n'échouent donc que par leurs manques. */
    public function testACoherentRefusalIsRead(): void
    {
        foreach (['ordering.purchase', 'stock.reservation'] as $table) {
            self::getContainer()->get(Connection::class)->executeStatement(self::refused($table, '{"ref": "TASSE", "wanted": 2, "available": 1}'));
        }

        $this->readEverything();
    }

    private static function refused(string $table, string $shortages): string
    {
        return "UPDATE $table SET status = 'refused', shortages = '[$shortages]'";
    }

    private function fillEveryTable(): void
    {
        $price = Money::ofCents(800);
        $this->ports->products->add(Product::list('TASSE', 'Tasse', $price));
        $cart = $this->ports->carts->getForChange(self::CART);
        $this->fillCart($cart);
        $this->ports->carts->save($cart);
        $this->ports->promotions->addCode(PromoCode::restore('BIENVENUE', Percentage::of(new Number('10')), $price, new \DateTimeImmutable('2027-06-30')));
        $this->ports->promotions->replaceThreeForTwo(ThreeForTwo::on(['TASSE']));
        $this->ports->orders->add(Order::place(self::ORDER, 'C-0001', self::CART, [new OrderLine('TASSE', 'Tasse', $price, 2)], null, new \DateTimeImmutable('2026-12-28')));
        $this->ports->stockItems->add(StockItem::open('TASSE', 5));
        $this->ports->reservations->add(Reservation::accepted(self::ORDER, ['TASSE' => 2]));
    }

    private function fillCart(Cart $cart): void
    {
        $cart->add('TASSE', Quantity::of(2));
        $cart->useCode('BIENVENUE');
    }

    private function readEverything(): void
    {
        // Une transaction vide Doctrine en finissant : l'appel suivant relit vraiment la base.
        $this->ports->transaction->run(function (): void {
            self::assertNotNull($this->ports->products->find('TASSE'));
            self::assertNotNull($this->ports->carts->find(self::CART));
            self::assertNotNull($this->ports->promotions->code('BIENVENUE'));
            self::assertNotNull($this->ports->promotions->threeForTwo());
            self::assertNotNull($this->ports->orders->getForChange(self::ORDER));
            self::assertCount(1, $this->ports->stockItems->getForChange(['TASSE']));
            self::assertNotNull($this->ports->reservations->find(self::ORDER));
        });
    }
}
