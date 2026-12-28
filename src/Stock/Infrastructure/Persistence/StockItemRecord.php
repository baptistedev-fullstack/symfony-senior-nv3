<?php

namespace App\Stock\Infrastructure\Persistence;

use Doctrine\ORM\Mapping as ORM;

/**
 * Une ligne de la table, sans aucune règle. Seul StockItemTranslator la lit ou l'écrit.
 */
#[ORM\Entity]
#[ORM\Table(name: 'stock_item', schema: 'stock')]
class StockItemRecord
{
    #[ORM\Id]
    #[ORM\Column(length: 20)]
    public string $ref;

    #[ORM\Column]
    public int $available;
}
