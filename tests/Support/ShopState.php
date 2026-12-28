<?php

namespace App\Tests\Support;

use Doctrine\DBAL\Connection;

/**
 * Ce que la base contient, d'un contexte à l'autre : de quoi dire « rien n'a changé ».
 */
final readonly class ShopState
{
    /**
     * @param list<string>       $orders       l'état de chaque commande
     * @param list<string>       $reservations l'état de chaque réservation
     * @param array<string, int> $stock        par référence
     */
    public function __construct(
        public array $orders,
        public array $reservations,
        public array $stock,
        public int $messages,
    ) {
    }

    public static function read(Connection $connection): self
    {
        return new self(
            $connection->fetchFirstColumn('SELECT status FROM ordering.purchase ORDER BY id'),
            $connection->fetchFirstColumn('SELECT status FROM stock.reservation ORDER BY order_id'),
            $connection->fetchAllKeyValue('SELECT ref, available FROM stock.stock_item ORDER BY ref'),
            (int) $connection->fetchOne('SELECT COUNT(*) FROM messenger_messages'),
        );
    }
}
