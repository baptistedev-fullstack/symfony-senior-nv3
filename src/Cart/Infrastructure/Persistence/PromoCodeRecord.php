<?php

namespace App\Cart\Infrastructure\Persistence;

use BcMath\Number;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Une ligne de la table, sans aucune règle. Seul PromoCodeTranslator la lit ou l'écrit.
 */
#[ORM\Entity]
#[ORM\Table(name: 'promo_code', schema: 'cart')]
class PromoCodeRecord
{
    #[ORM\Id]
    #[ORM\Column(length: 20)]
    public string $code;

    #[ORM\Column(type: Types::NUMBER, precision: 4, scale: 2)]
    public Number $percentage;

    #[ORM\Column]
    public int $minimumCents;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    public \DateTimeImmutable $lastDay;
}
