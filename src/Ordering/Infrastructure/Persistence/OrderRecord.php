<?php

namespace App\Ordering\Infrastructure\Persistence;

use App\Ordering\Domain\OrderStatus;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une ligne de la table, sans aucune règle. Seul OrderTranslator la lit ou l'écrit.
 * « purchase », car « order » est un mot réservé de SQL.
 */
#[ORM\Entity]
#[ORM\Table(name: 'purchase', schema: 'ordering')]
class OrderRecord
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    public string $id;

    #[ORM\Column(length: 18, unique: true)]
    public string $reference;

    // Unique : un panier ne donne qu'une commande. Aucune clé étrangère : le panier est dans un autre contexte.
    #[ORM\Column(type: Types::GUID, unique: true)]
    public string $cartId;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    public \DateTimeImmutable $placedAt;

    #[ORM\Column(length: 80, nullable: true)]
    public ?string $discountLabel;

    #[ORM\Column(nullable: true)]
    public ?int $discountCents;

    // Se déduit des lignes : gardé pour découvrir, à la lecture, une commande abîmée.
    #[ORM\Column]
    public int $totalCents;

    #[ORM\Column(length: 10)]
    public OrderStatus $status;

    /** @var list<array{ref: string, wanted: int, available: int}> */
    #[ORM\Column]
    public array $shortages;

    /** @var Collection<string, OrderLineRecord> */
    #[ORM\OneToMany(targetEntity: OrderLineRecord::class, mappedBy: 'order', cascade: ['persist'], indexBy: 'ref')]
    public Collection $lines;

    public function __construct()
    {
        $this->lines = new ArrayCollection();
    }
}
