<?php

namespace App\Tests\Contract;

use App\Catalog\Application\Products;
use App\Catalog\Domain\Product;
use App\Shared\Money;
use App\Shared\Transaction;

/**
 * Ce que tout adaptateur de Products doit faire. Il part vide.
 *
 * Tout ce qui écrit ou verrouille passe par une transaction. Un appel de products() rend un dépôt sur les mêmes données.
 */
trait ProductsContract
{
    abstract private function products(): Products;

    abstract private function transaction(): Transaction;

    /** @return class-string<\Throwable> ce que lève l'adaptateur pour un identifiant en double */
    abstract private function duplicateError(): string;

    public function testAProductComesBackIdentical(): void
    {
        $products = $this->products();
        $product = self::product('THEIERE', 'Théière « à l’ancienne »', 3000);
        $this->transaction()->run(static fn () => $products->add($product));

        self::assertEquals($product, $products->find('THEIERE'));
        self::assertEquals($product, $this->transaction()->run(static fn () => $products->getForChange('THEIERE')));
    }

    public function testAnUnknownProductGivesNothing(): void
    {
        $products = $this->products();

        self::assertNull($products->find('ABSENT'));
        self::assertNull($this->transaction()->run(static fn () => $products->getForChange('ABSENT')));
        self::assertSame([], $products->all());
    }

    /** Dans l'ordre du français : « É » se range avec « E », pas après « Z ». */
    public function testProductsAreListedByName(): void
    {
        $products = $this->products();
        $added = [self::product('A1', 'Verre'), self::product('B1', 'Étagère'), self::product('C1', 'assiette'), self::product('D1', 'Bol')];
        $this->transaction()->run(static fn () => array_map($products->add(...), $added));

        self::assertEquals([$added[2], $added[3], $added[1], $added[0]], $products->all());
    }

    public function testAChangeIsKeptOnlyWhenSaved(): void
    {
        $products = $this->products();
        $added = self::product('TASSE', 'Tasse', 800);
        $this->transaction()->run(static fn () => $products->add($added));
        // Ni l'objet ajouté ni l'objet relu ne sont reliés à ce qui est enregistré.
        $added->changePrice(Money::ofCents(900));

        $this->transaction()->run(function () use ($products): void {
            $read = $products->getForChange('TASSE');
            self::assertSame(800, $read?->price->cents);
            $read->changePrice(Money::ofCents(950));
        });
        self::assertSame(800, $products->find('TASSE')?->price->cents);

        $this->transaction()->run(static function () use ($products): void {
            $read = $products->getForChange('TASSE') ?? throw new \LogicException();
            $read->changePrice(Money::ofCents(950));
            $products->save($read);
        });
        self::assertSame(950, $products->find('TASSE')?->price->cents);
    }

    public function testAReferenceIsNeverAddedTwice(): void
    {
        $products = $this->products();
        $this->transaction()->run(static fn () => $products->add(self::product('TASSE', 'Tasse')));

        $this->expectException($this->duplicateError());
        $this->transaction()->run(static fn () => $products->add(self::product('TASSE', 'Autre tasse')));
    }

    private static function product(string $ref, string $name, int $cents = 800): Product
    {
        return Product::list($ref, $name, Money::ofCents($cents));
    }
}
