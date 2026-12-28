<?php

namespace App\Stock\Application;

use App\Stock\Domain\StockItem;

interface StockItems
{
    /**
     * Verrouille les articles un par un dans l'ordre des références, pour éviter les interblocages.
     *
     * @param list<string> $refs
     *
     * @return array<string, StockItem> par référence, triées ; un article inconnu est absent
     */
    public function getForChange(array $refs): array;

    public function add(StockItem $item): void;

    public function save(StockItem $item): void;
}
