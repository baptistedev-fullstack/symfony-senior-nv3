<?php

namespace App\Catalog\Infrastructure\Persistence;

use Doctrine\ORM\Mapping as ORM;

/**
 * Une ligne de la table, sans aucune règle. Seul ProductTranslator la lit ou l'écrit.
 */
#[ORM\Entity]
#[ORM\Table(name: 'product', schema: 'catalog')]
class ProductRecord
{
    #[ORM\Id]
    #[ORM\Column(length: 20)]
    public string $ref;

    #[ORM\Column(length: 80)]
    public string $name;

    #[ORM\Column]
    public int $cents;
}
