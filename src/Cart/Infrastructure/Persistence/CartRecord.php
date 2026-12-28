<?php

namespace App\Cart\Infrastructure\Persistence;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une ligne de la table, sans aucune règle. Seul CartTranslator la lit ou l'écrit.
 */
#[ORM\Entity]
#[ORM\Table(name: 'cart', schema: 'cart')]
class CartRecord
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    public string $id;

    #[ORM\Column(length: 20, nullable: true)]
    public ?string $code;

    // Sans #[ORM\Version] : c'est le métier qui compte les versions.
    #[ORM\Column]
    public int $version;

    /** @var Collection<string, CartLineRecord> */
    #[ORM\OneToMany(targetEntity: CartLineRecord::class, mappedBy: 'cart', cascade: ['persist', 'detach'], orphanRemoval: true, indexBy: 'ref')]
    public Collection $lines;

    public function __construct()
    {
        $this->lines = new ArrayCollection();
    }
}
