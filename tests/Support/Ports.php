<?php

namespace App\Tests\Support;

use App\Cart\Application\AddPromoCode;
use App\Cart\Application\Carts;
use App\Cart\Application\FillCart;
use App\Cart\Application\Offers;
use App\Cart\Application\Promotions;
use App\Cart\Application\ViewCart;
use App\Cart\Contract\QuotedCarts;
use App\Catalog\Application\ChangePrice;
use App\Catalog\Application\ListProducts;
use App\Catalog\Application\Products;
use App\Ordering\Application\ApplyStockAnswer;
use App\Ordering\Application\CancelOrder;
use App\Ordering\Application\CartsToOrder;
use App\Ordering\Application\OrderReferences;
use App\Ordering\Application\Orders;
use App\Ordering\Application\PlaceOrder;
use App\Ordering\Application\ViewOrder;
use App\Shared\Transaction;
use App\Stock\Application\ReceiveStock;
use App\Stock\Application\ReleaseStock;
use App\Stock\Application\Reservations;
use App\Stock\Application\ReserveStock;
use App\Stock\Application\StockItems;
use Psr\Clock\ClockInterface;

/**
 * Les ports et les cas d'usage, tels que l'application les branche.
 */
final readonly class Ports
{
    public function __construct(
        public Transaction $transaction,
        public ClockInterface $clock,
        public Products $products,
        public Carts $carts,
        public Offers $offers,
        public Promotions $promotions,
        public QuotedCarts $quotedCarts,
        public Orders $orders,
        public CartsToOrder $cartsToOrder,
        public OrderReferences $references,
        public StockItems $stockItems,
        public Reservations $reservations,
        public ListProducts $listProducts,
        public ChangePrice $changePrice,
        public FillCart $fillCart,
        public ViewCart $viewCart,
        public AddPromoCode $addPromoCode,
        public PlaceOrder $placeOrder,
        public CancelOrder $cancelOrder,
        public ViewOrder $viewOrder,
        public ApplyStockAnswer $applyStockAnswer,
        public ReceiveStock $receiveStock,
        public ReserveStock $reserveStock,
        public ReleaseStock $releaseStock,
    ) {
    }
}
