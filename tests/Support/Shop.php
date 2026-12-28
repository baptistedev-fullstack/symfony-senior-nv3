<?php

namespace App\Tests\Support;

use App\Cart\Application\FillCart;
use App\Cart\Application\ViewCart;
use App\Catalog\Application\ChangePrice;
use App\Catalog\Domain\Product;
use App\Ordering\Application\PlaceOrder;
use App\Ordering\Domain\Order;
use App\Shared\Money;
use App\Tests\Support\Memory\CartsToOrderFromViewCart;
use App\Tests\Support\Memory\FrozenClock;
use App\Tests\Support\Memory\InMemoryCarts;
use App\Tests\Support\Memory\InMemoryOrderEvents;
use App\Tests\Support\Memory\InMemoryOrders;
use App\Tests\Support\Memory\InMemoryProducts;
use App\Tests\Support\Memory\InMemoryPromotions;
use App\Tests\Support\Memory\InMemoryTransaction;
use App\Tests\Support\Memory\OffersFromProducts;
use App\Tests\Support\Memory\SequentialOrderReferences;

/**
 * La boutique en mémoire, du catalogue à la commande, avec trois produits.
 */
final readonly class Shop
{
    public const CART = '7f1c3c1e-6a53-4a8e-9a55-1f0d0f3b0001';

    public InMemoryTransaction $transaction;
    public FrozenClock $clock;
    public InMemoryProducts $products;
    public InMemoryCarts $carts;
    public InMemoryPromotions $promotions;
    public InMemoryOrders $orders;
    public InMemoryOrderEvents $events;
    public FillCart $fillCart;
    public ViewCart $viewCart;
    public ChangePrice $changePrice;
    public PlaceOrder $placeOrder;

    public function __construct()
    {
        $this->transaction = new InMemoryTransaction();
        $this->clock = new FrozenClock();
        $this->products = new InMemoryProducts($this->transaction);
        $this->carts = new InMemoryCarts($this->transaction);
        $this->promotions = new InMemoryPromotions($this->transaction);
        $this->orders = new InMemoryOrders($this->transaction);
        $this->events = new InMemoryOrderEvents($this->transaction);
        $offers = new OffersFromProducts($this->products);
        $this->fillCart = new FillCart($this->carts, $offers, $this->promotions, $this->transaction);
        $this->viewCart = new ViewCart($this->carts, $offers, $this->promotions, $this->clock);
        $this->changePrice = new ChangePrice($this->products, $this->transaction);
        $this->placeOrder = new PlaceOrder(
            $this->orders,
            new CartsToOrderFromViewCart($this->carts, $this->viewCart, $this->transaction),
            new SequentialOrderReferences(),
            $this->events,
            $this->transaction,
            $this->clock,
        );

        $this->transaction->run(function (): void {
            $this->products->add(Product::list('THEIERE', 'Théière', Money::ofCents(3000)));
            $this->products->add(Product::list('TASSE', 'Tasse', Money::ofCents(800)));
            $this->products->add(Product::list('ASSIETTE', 'Assiette', Money::ofCents(1500)));
        });
        $this->transaction->journal = [];
    }

    /** Commande le panier tel qu'il est affiché à cet instant. */
    public function order(string $cartId = self::CART): Order
    {
        $quote = ($this->viewCart)($cartId);

        return ($this->placeOrder)($cartId, $quote->cartVersion, $quote->total->cents);
    }
}
