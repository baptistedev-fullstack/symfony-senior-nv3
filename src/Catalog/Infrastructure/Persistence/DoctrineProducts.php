<?php

namespace App\Catalog\Infrastructure\Persistence;

use App\Catalog\Application\Products;
use App\Catalog\Domain\Product;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineProducts implements Products
{
    public function __construct(
        private EntityManagerInterface $manager,
        private ProductTranslator $translator,
    ) {
    }

    public function all(): array
    {
        $products = array_map($this->translator->toDomain(...), $this->manager->getRepository(ProductRecord::class)->findAll());
        // Trié ici : l'ordre des accents en base dépend de la façon dont elle a été créée.
        $collator = new \Collator('fr');
        usort($products, static fn (Product $a, Product $b): int => (int) $collator->compare($a->name, $b->name));

        return $products;
    }

    public function find(string $ref): ?Product
    {
        $record = $this->manager->find(ProductRecord::class, $ref);

        return null === $record ? null : $this->translator->toDomain($record);
    }

    public function getForChange(string $ref): ?Product
    {
        // Avec un verrou, find() relit la ligne même si Doctrine la connaît déjà.
        $record = $this->manager->find(ProductRecord::class, $ref, LockMode::PESSIMISTIC_WRITE);

        return null === $record ? null : $this->translator->toDomain($record);
    }

    public function add(Product $product): void
    {
        $record = new ProductRecord();
        $this->translator->copy($product, $record);
        $this->manager->persist($record);
        $this->manager->flush();
    }

    public function save(Product $product): void
    {
        $record = $this->manager->find(ProductRecord::class, $product->ref)
            ?? throw new \LogicException("Le produit {$product->ref} n'existe pas.");
        $this->translator->copy($product, $record);
        $this->manager->flush();
    }
}
