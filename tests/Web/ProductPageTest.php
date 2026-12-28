<?php

namespace App\Tests\Web;

use App\Catalog\Domain\Product;
use App\Shared\Money;
use App\Tests\Support\ShopWebTestCase;

final class ProductPageTest extends ShopWebTestCase
{
    public function testTheProductsAreListedByNameWithTheirPrices(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSame(
            ['Boîte à thé', 'Infuseur', 'Tasse', 'Théière'],
            $this->client->getCrawler()->filter('main h2')->each(static fn ($title): string => $title->text()),
        );
        self::assertStringContainsString('30,00 €', $this->page());
        self::assertStringContainsString('6,90 €', $this->page());
        self::assertSelectorExists('label[for="quantity-THEIERE"]');
        self::assertNull($this->cartCookie(), 'Regarder ne crée pas de panier.');
    }

    public function testNamesFromTheCatalogAreEscaped(): void
    {
        $name = '<script>alert("x")</script>';
        self::ports()->transaction->run(static fn () => self::ports()->products->add(Product::list('PIEGE', $name, Money::ofCents(100))));

        $this->client->request('GET', '/');
        self::assertSelectorNotExists('script');
        self::assertStringContainsString($name, $this->page());

        $this->addToCart('PIEGE');
        $this->client->followRedirect();
        self::assertSelectorNotExists('script');
        self::assertStringContainsString($name, $this->page());

        $this->sendOrder();
        $this->client->followRedirect();
        self::assertSelectorNotExists('script');
        self::assertStringContainsString($name, $this->page());
    }
}
