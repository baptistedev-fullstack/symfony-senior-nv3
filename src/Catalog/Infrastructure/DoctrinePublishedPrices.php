<?php

namespace App\Catalog\Infrastructure;

use App\Catalog\Contract\PublishedPrices;
use App\Catalog\Contract\PublishedProduct;
use App\Catalog\Infrastructure\Persistence\ProductRecord;
use App\Catalog\Infrastructure\Persistence\ProductTranslator;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;

/**
 * Tous les prix en une seule requête, toujours relus en base : c'est à eux que la commande compare le total affiché.
 */
final readonly class DoctrinePublishedPrices implements PublishedPrices
{
    public function __construct(
        private EntityManagerInterface $manager,
        private ProductTranslator $translator,
    ) {
    }

    public function of(array $refs): array
    {
        if ([] === $refs) {
            return [];
        }

        /** @var list<ProductRecord> $records */
        $records = $this->manager
            ->createQuery('SELECT product FROM '.ProductRecord::class.' product WHERE product.ref IN (:refs)')
            ->setParameter('refs', $refs)
            ->setHint(Query::HINT_REFRESH, true)
            ->getResult();

        $published = [];
        foreach ($records as $record) {
            $product = $this->translator->toDomain($record);
            $published[$product->ref] = new PublishedProduct($product->ref, $product->name, $product->price->cents);
        }

        return $published;
    }
}
