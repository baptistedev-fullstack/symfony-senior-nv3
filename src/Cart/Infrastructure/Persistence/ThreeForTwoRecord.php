<?php

namespace App\Cart\Infrastructure\Persistence;

use Doctrine\ORM\Mapping as ORM;

/**
 * L'offre « 3 pour 2 », sur une seule ligne : la remplacer ne peut pas mélanger deux listes de produits.
 */
#[ORM\Entity]
#[ORM\Table(name: 'three_for_two', schema: 'cart')]
class ThreeForTwoRecord
{
    public const ONLY_ID = 1;

    #[ORM\Id]
    #[ORM\Column]
    public int $id = self::ONLY_ID;

    /** @var list<string> */
    #[ORM\Column]
    public array $refs;
}
