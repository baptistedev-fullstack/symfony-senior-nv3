<?php

namespace App\Ordering\Infrastructure\Persistence;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'purchase_line', schema: 'ordering')]
class OrderLineRecord
{
    #[ORM\Id]
    #[ORM\ManyToOne(inversedBy: 'lines')]
    public OrderRecord $order;

    #[ORM\Id]
    #[ORM\Column(length: 20)]
    public string $ref;

    #[ORM\Column(length: 80)]
    public string $name;

    #[ORM\Column]
    public int $cents;

    #[ORM\Column]
    public int $quantity;

    // L'ordre du panier commandé.
    #[ORM\Column]
    public int $position;
}
