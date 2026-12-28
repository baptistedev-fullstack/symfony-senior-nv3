<?php

namespace App\Tests\Support\Memory;

use App\Catalog\Application\Products;
use App\Catalog\Domain\Product;

final class InMemoryProducts implements Products
{
    /** @var array<string, Product> */
    private array $products = [];

    public function __construct(private readonly InMemoryTransaction $transaction)
    {
    }

    public function all(): array
    {
        $products = array_map(self::copy(...), array_values($this->products));
        $collator = new \Collator('fr');
        usort($products, static fn (Product $a, Product $b): int => (int) $collator->compare($a->name, $b->name));

        return $products;
    }

    public function find(string $ref): ?Product
    {
        return isset($this->products[$ref]) ? self::copy($this->products[$ref]) : null;
    }

    public function getForChange(string $ref): ?Product
    {
        $this->transaction->requireOpen('lock product');

        return $this->find($ref);
    }

    public function add(Product $product): void
    {
        $this->transaction->requireOpen('add product');
        if (isset($this->products[$product->ref])) {
            throw new \LogicException("Le produit {$product->ref} existe déjà.");
        }
        $this->products[$product->ref] = self::copy($product);
    }

    public function save(Product $product): void
    {
        $this->transaction->requireOpen('save product');
        if (!isset($this->products[$product->ref])) {
            throw new \LogicException("Le produit {$product->ref} n'existe pas.");
        }
        $this->products[$product->ref] = self::copy($product);
    }

    /** Comme une base : ce qui est gardé ou rendu n'est jamais l'objet de l'appelant. */
    private static function copy(Product $product): Product
    {
        return Product::restore($product->ref, $product->name, $product->price);
    }
}
