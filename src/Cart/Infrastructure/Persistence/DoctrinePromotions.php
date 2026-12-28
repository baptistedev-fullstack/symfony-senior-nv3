<?php

namespace App\Cart\Infrastructure\Persistence;

use App\Cart\Application\Promotions;
use App\Cart\Domain\PromoCode;
use App\Cart\Domain\ThreeForTwo;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrinePromotions implements Promotions
{
    public function __construct(
        private EntityManagerInterface $manager,
        private PromoCodeTranslator $codes,
        private ThreeForTwoTranslator $offers,
    ) {
    }

    public function code(string $code): ?PromoCode
    {
        $record = $this->manager->find(PromoCodeRecord::class, $code);

        return null === $record ? null : $this->codes->toDomain($record);
    }

    public function threeForTwo(): ?ThreeForTwo
    {
        $record = $this->manager->find(ThreeForTwoRecord::class, ThreeForTwoRecord::ONLY_ID);

        return null === $record ? null : $this->offers->toDomain($record);
    }

    public function addCode(PromoCode $code): void
    {
        $record = new PromoCodeRecord();
        $this->codes->copy($code, $record);
        $this->manager->persist($record);
        $this->manager->flush();
    }

    public function replaceThreeForTwo(ThreeForTwo $offer): void
    {
        $record = $this->manager->find(ThreeForTwoRecord::class, ThreeForTwoRecord::ONLY_ID) ?? new ThreeForTwoRecord();
        $this->offers->copy($offer, $record);
        $this->manager->persist($record);
        $this->manager->flush();
    }
}
