<?php

namespace App\Cart\Infrastructure\Persistence;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'cart_line', schema: 'cart')]
class CartLineRecord
{
    #[ORM\Id]
    #[ORM\ManyToOne(inversedBy: 'lines')]
    #[ORM\JoinColumn(onDelete: 'CASCADE')]
    public CartRecord $cart;

    #[ORM\Id]
    #[ORM\Column(length: 20)]
    public string $ref;

    #[ORM\Column]
    public int $quantity;

    // L'ordre d'ajout au panier : sans lui, PostgreSQL rend les lignes dans l'ordre qu'il veut.
    #[ORM\Column]
    public int $position;
}
