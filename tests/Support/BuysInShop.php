<?php

namespace App\Tests\Support;

use App\Catalog\Domain\Product;
use App\Ordering\Domain\Order;
use App\Shared\Money;
use App\Stock\Domain\StockItem;
use Symfony\Component\Uid\Uuid;

/**
 * Pour un KernelTestCase : une boutique dans la vraie base, et des commandes passées par les vrais cas d'usage.
 */
trait BuysInShop
{
    private static function ports(): Ports
    {
        return self::getContainer()->get(Ports::class);
    }

    /**
     * @param array<string, ?int> $available par référence ; null : en vente, mais inconnu du stock
     */
    private static function openShop(array $available): void
    {
        self::ports()->transaction->run(static function () use ($available): void {
            foreach ($available as $ref => $count) {
                self::ports()->products->add(Product::list($ref, ucfirst(strtolower($ref)), Money::ofCents(800)));
                if (null !== $count) {
                    self::ports()->stockItems->add(StockItem::open($ref, $count));
                }
            }
        });
    }

    /**
     * @param array<string, int> $quantities dans l'ordre d'ajout au panier
     *
     * @return array{string, int, int} le panier, puis la version et le total affichés
     */
    private static function fillACart(array $quantities): array
    {
        $cartId = Uuid::v4()->toRfc4122();
        foreach ($quantities as $ref => $quantity) {
            self::ports()->fillCart->add($cartId, $ref, $quantity);
        }
        $quote = (self::ports()->viewCart)($cartId);

        return [$cartId, $quote->cartVersion, $quote->total->cents];
    }

    /**
     * @param array<string, int> $quantities
     */
    private static function order(array $quantities): Order
    {
        return (self::ports()->placeOrder)(...self::fillACart($quantities));
    }

    private static function reload(Order $order): Order
    {
        return (self::ports()->viewOrder)($order->reference);
    }
}
