<?php

namespace App\Tests\Web;

use App\Cart\Domain\Percentage;
use App\Cart\Domain\ThreeForTwo;
use App\Catalog\Domain\Product;
use App\Platform\Web\CartCookie;
use App\Shared\Money;
use App\Tests\Support\ShopWebTestCase;
use BcMath\Number;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Clock\ClockInterface;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpFoundation\Request;

final class CartPageTest extends ShopWebTestCase
{
    public function testTheCartShowsItsLinesOfferAndTotal(): void
    {
        $this->addToCart('THEIERE', '3');
        self::assertResponseRedirects('/panier', 303);
        $this->addToCart('TASSE', '2');
        $this->client->followRedirect();

        self::assertStringContainsString('3 × 30,00 € 90,00 €', $this->page());
        self::assertStringContainsString('2 × 8,00 € 16,00 €', $this->page());
        self::assertStringContainsString('Offre « 3 pour 2 » -30,00 €', $this->page());
        self::assertStringContainsString('Total 76,00 €', $this->page());
        self::assertSelectorExists('label[for="quantity-THEIERE"]');
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('no-store'));
    }

    public function testTheCartCookieIsKeptThirtyDaysAndHidden(): void
    {
        $this->addToCart('TASSE');

        $cookie = $this->client->getResponse()->headers->getCookies()[0];
        self::assertSame(['cart', true, 'lax', false, '/'], [$cookie->getName(), $cookie->isHttpOnly(), $cookie->getSameSite(), $cookie->isSecure(), $cookie->getPath()]);
        self::assertSame(self::getContainer()->get(ClockInterface::class)->now()->getTimestamp() + 30 * 86400, $cookie->getExpiresTime());
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', (string) $cookie->getValue());
    }

    public function testInHttpsTheCookieIsSecure(): void
    {
        $this->client->request('POST', '/panier/ajouter', ['ref' => 'TASSE', 'quantity' => '1', '_token' => 'csrf-token'], server: ['HTTPS' => 'on', 'HTTP_ORIGIN' => 'https://localhost']);

        self::assertTrue($this->client->getResponse()->headers->getCookies()[0]->isSecure());
    }

    public function testQuantitiesAreChangedAndLinesRemoved(): void
    {
        $this->addToCart('TASSE', '2');
        $this->addToCart('BOITE');
        $crawler = $this->client->followRedirect();

        $this->client->submit($crawler->filter('#change-TASSE')->form(['quantity' => '4']));
        self::assertResponseRedirects('/panier', 303);
        $crawler = $this->client->followRedirect();
        self::assertStringContainsString('4 × 8,00 € 32,00 €', $this->page());

        $this->client->submit($crawler->filter('#remove-TASSE')->form());
        self::assertResponseRedirects('/panier', 303);
        $this->client->followRedirect();
        self::assertStringNotContainsString('Tasse', $this->page());
        self::assertStringContainsString('Total 12,50 €', $this->page());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function quantities(): iterable
    {
        foreach (['0', '11', 'abc', '', '-1', '1.5'] as $typed) {
            yield '« '.$typed.' »' => [$typed];
        }
    }

    #[DataProvider('quantities')]
    public function testABadQuantityIsRefusedAndTheCartKept(string $typed): void
    {
        $this->addToCart('TASSE', '2');

        foreach (['/panier/ajouter', '/panier/changer'] as $path) {
            $this->post($path, ['ref' => 'TASSE', 'quantity' => $typed]);

            self::assertResponseStatusCodeSame(422);
            self::assertStringContainsString('de 1 à 10 exemplaires', $this->page());
            self::assertSame('/panier/ajouter' === $path, str_contains($this->page(), "Rien n'a été ajouté pour « Tasse »."));
            self::assertStringContainsString('2 × 8,00 €', $this->page());
        }
        // Le message est relié au champ à corriger.
        self::assertSelectorExists('#quantity-TASSE[aria-invalid="true"][aria-describedby="error"]');
        self::assertSame($typed, $this->client->getCrawler()->filter('#quantity-TASSE')->attr('value'));
        self::assertSelectorExists('#error');
    }

    public function testAddingBeyondTenIsExplained(): void
    {
        $this->addToCart('TASSE', '8');

        $this->addToCart('TASSE', '3');

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString("Rien n'a été ajouté pour « Tasse ». La quantité d'un produit va de 1 à 10 exemplaires dans un panier.", $this->page());
        self::assertStringContainsString('8 × 8,00 €', $this->page());
        // La quantité refusée est celle d'un ajout : le champ de la ligne, qui la remplacerait, n'est pas en cause.
        self::assertSelectorNotExists('[aria-invalid]');
        self::assertSame('8', $this->client->getCrawler()->filter('#quantity-TASSE')->attr('value'));
    }

    public function testAnUnknownProductIsRefused(): void
    {
        $this->post('/panier/ajouter', ['ref' => 'LICORNE', 'quantity' => '1']);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString("Rien n'a été ajouté. Ce produit n'est pas au catalogue.", $this->page());
        self::assertNull($this->cartCookie());
    }

    public function testTheBeatenCodeIsExplained(): void
    {
        $this->addToCart('THEIERE', '3');
        $this->addToCart('TASSE', '2');
        $this->client->followRedirect();

        $this->client->submitForm('Utiliser ce code', ['code' => ' bienvenue ']);
        self::assertResponseRedirects('/panier', 303);
        $this->client->followRedirect();

        self::assertStringContainsString("Le code BIENVENUE ferait gagner 10,60 € : l'offre « 3 pour 2 » est plus avantageuse.", $this->page());
        self::assertStringContainsString('Total 76,00 €', $this->page());
    }

    public function testACodeBelowItsMinimumSaysTheMinimum(): void
    {
        $this->addToCart('TASSE', '2');
        $this->post('/panier/code', ['code' => 'BIENVENUE']);
        $this->client->followRedirect();

        self::assertStringContainsString('Le code BIENVENUE demande au moins 50,00 € avant remise.', $this->page());
        self::assertStringContainsString('Total 16,00 €', $this->page());

        $this->client->submitForm('Retirer le code');
        self::assertResponseRedirects('/panier', 303);
        $this->client->followRedirect();
        self::assertStringNotContainsString('BIENVENUE', $this->page());
    }

    public function testAnAppliedCodeIsSubtracted(): void
    {
        $this->addToCart('BOITE', '4');
        $this->post('/panier/code', ['code' => 'BIENVENUE']);
        $this->client->followRedirect();

        self::assertStringContainsString('Code de réduction BIENVENUE -5,00 €', $this->page());
        self::assertStringContainsString('Total 45,00 €', $this->page());
    }

    /**
     * Trois petites choses à 0,16 € avec un code de 1 % : le code gagnerait 0 centime, et l'offre l'emporte.
     */
    public function testABeatenCodeWorthNothingStillShowsTheCart(): void
    {
        $this->sellACheapThing();
        $this->addToCart('BILLE', '3');
        $this->post('/panier/code', ['code' => 'PEU']);
        $this->client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString("Le code PEU ferait gagner 0,00 € : l'offre « 3 pour 2 » est plus avantageuse.", $this->page());
        self::assertStringContainsString('Total 0,32 €', $this->page());
    }

    public function testAnAppliedCodeWorthNothingSaysSo(): void
    {
        $this->sellACheapThing();
        $this->addToCart('BILLE', '2');
        $this->post('/panier/code', ['code' => 'PEU']);
        $this->client->request('GET', '/panier');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString("Le code PEU s'applique, mais sur ce total la réduction s'arrondit à 0,00 €.", $this->page());
        self::assertStringContainsString('Total 0,32 €', $this->page());
    }

    public function testAnExpiredCodeIsKeptAndSaysSo(): void
    {
        $this->addToCart('BOITE', '4');
        $this->post('/panier/code', ['code' => 'BIENVENUE']);

        self::mockTime('2100-05-11 12:00:00 UTC');
        $this->client->getCookieJar()->set(new Cookie('cart', (string) $this->cartCookie()));
        $this->client->request('GET', '/panier');

        self::assertStringContainsString('Le code BIENVENUE a expiré', $this->page());
        self::assertStringContainsString('Total 50,00 €', $this->page());
    }

    public function testAnUnknownOrUnreadableCodeIsExplainedAtItsField(): void
    {
        $this->addToCart('TASSE');
        $this->client->followRedirect();

        foreach (['NOEL' => "Ce code de réduction n'existe pas.", 'a b' => "Un code s'écrit avec 3 à 20 lettres ou chiffres."] as $typed => $message) {
            $this->client->submitForm('Utiliser ce code', ['code' => $typed]);

            self::assertResponseStatusCodeSame(422);
            self::assertStringContainsString($message, $this->page());
            self::assertSelectorExists('#code[aria-invalid="true"][aria-describedby="error"]');
            self::assertSame($typed, $this->client->getCrawler()->filter('#code')->attr('value'));
        }
    }

    /**
     * @return iterable<string, array{string, string}> ce qui est tapé, puis ce que le champ doit montrer
     */
    public static function refusedQuantities(): iterable
    {
        yield '11' => ['11', '11'];
        yield 'des lettres' => ['abc', 'abc'];
        yield 'rien' => ['', ''];
        yield 'des espaces' => [' 3 ', ' 3 '];
        yield 'du HTML' => ['"><script>alert(1)</script>', '"><script>alert(1)</script>'];
        yield 'très long' => [str_repeat('9', 5000), str_repeat('9', 5000)];
        yield 'UTF-8 invalide' => ["1\xff", '1?'];
    }

    #[DataProvider('refusedQuantities')]
    public function testARefusedQuantityIsShownAsTyped(string $typed, string $shown): void
    {
        $this->addToCart('TASSE', '2');

        $this->post('/panier/changer', ['ref' => 'TASSE', 'quantity' => $typed]);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorNotExists('script');
        self::assertSame($shown, $this->client->getCrawler()->filter('#quantity-TASSE')->attr('value'));
        // Un champ « number » effacerait ce qui n'est pas un nombre.
        self::assertSelectorExists('#quantity-TASSE[type="text"][inputmode="numeric"]');
    }

    /**
     * @return iterable<string, array{?string}>
     */
    public static function badCookies(): iterable
    {
        yield 'absent' => [null];
        yield 'abc' => ['abc'];
        yield 'UUID inconnu' => ['7f1c3c1e-6a53-4a8e-9a55-1f0d0f3bffff'];
        yield '5 000 caractères' => [str_repeat('a', 5000)];
        yield 'injection' => ["' OR 1=1 --"];
        yield 'UTF-8 invalide' => ["\xff\xfe"];
    }

    #[DataProvider('badCookies')]
    public function testABadCartCookieGivesAnEmptyCart(?string $cookie): void
    {
        if (null !== $cookie) {
            $this->client->getCookieJar()->set(new Cookie('cart', $cookie));
        }

        $this->client->request('GET', '/panier');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Votre panier est vide.', $this->page());

        // Rien à changer : on revient au panier, sans en créer un.
        foreach (['/panier/changer', '/panier/retirer', '/panier/code', '/panier/code/retirer'] as $path) {
            $this->post($path, ['ref' => 'TASSE', 'quantity' => '1', 'code' => 'BIENVENUE']);
            self::assertResponseRedirects('/panier', 303);
        }

        // Le premier ajout donne un panier neuf, sous un identifiant choisi par le serveur.
        $this->post('/panier/ajouter', ['ref' => 'TASSE', 'quantity' => '1']);
        self::assertResponseRedirects('/panier', 303);
        self::assertNotSame($cookie, $this->client->getResponse()->headers->getCookies()[0]->getValue());
    }

    public function testOnlyALowercaseUuidIsReadFromTheCookie(): void
    {
        $cookie = self::getContainer()->get(CartCookie::class);
        $read = static fn (mixed $value): ?string => $cookie->read(new Request(cookies: ['cart' => $value]));

        self::assertSame('7f1c3c1e-6a53-4a8e-9a55-1f0d0f3b0001', $read('7f1c3c1e-6a53-4a8e-9a55-1f0d0f3b0001'));
        self::assertNull($read('7F1C3C1E-6A53-4A8E-9A55-1F0D0F3B0001'));
        self::assertNull($read("7f1c3c1e-6a53-4a8e-9a55-1f0d0f3b0001\n"));
        self::assertNull($read(['7f1c3c1e-6a53-4a8e-9a55-1f0d0f3b0001']));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function strangeFields(): iterable
    {
        yield 'aucun champ' => [[]];
        yield 'des tableaux' => [['ref' => ['TASSE'], 'quantity' => ['1'], 'code' => ['BIENVENUE']]];
        yield 'très longs' => [['ref' => str_repeat('A', 100_000), 'quantity' => str_repeat('1', 100_000), 'code' => str_repeat('A', 100_000)]];
        yield 'caractère nul' => [['ref' => "TASSE\0", 'quantity' => "1\0", 'code' => "BIEN\0VENUE"]];
        yield 'UTF-8 invalide' => [['ref' => "\xff\xfe", 'quantity' => "\xff", 'code' => "\xff\xfe"]];
        yield 'jeton en tableau' => [['_token' => ['csrf-token']]];
        // Une quantité juste : c'est alors la référence qui est cherchée en base.
        yield 'référence en UTF-8 invalide' => [['ref' => "\xff\xfe", 'quantity' => '1']];
        yield 'référence avec caractère nul' => [['ref' => "TASSE\0", 'quantity' => '1']];
    }

    /**
     * @param array<string, mixed> $fields
     */
    #[DataProvider('strangeFields')]
    public function testAStrangeInputNeverBreaksThePage(array $fields): void
    {
        $this->addToCart('TASSE', '2');

        foreach (['/panier/ajouter', '/panier/changer', '/panier/retirer', '/panier/code', '/panier/code/retirer'] as $path) {
            $this->post($path, $fields);
            self::assertLessThan(500, $this->client->getResponse()->getStatusCode(), $path);
        }

        $this->client->request('GET', '/panier');
        self::assertStringContainsString('2 × 8,00 €', $this->page());
    }

    public function testAPostFromAnotherSiteIsRefused(): void
    {
        $this->addToCart('TASSE', '2');
        $before = (self::ports()->viewCart)((string) $this->cartCookie());

        foreach (['/panier/ajouter', '/panier/changer', '/panier/retirer', '/panier/code', '/panier/code/retirer'] as $path) {
            $this->client->request('POST', $path, ['ref' => 'TASSE', 'quantity' => '5', 'code' => 'BIENVENUE', '_token' => 'csrf-token'], server: self::FOREIGN);
            self::assertResponseStatusCodeSame(422);
            // Le formulaire d'ajout est sur la page des produits, les autres sur celle du panier.
            $link = '/panier/ajouter' === $path ? 'Produits' : 'Panier';
            self::assertStringContainsString("Cet envoi n'a pas pu être vérifié, et rien n'a changé. Repartez du lien « $link », puis recommencez.", $this->page());
        }

        self::assertEquals($before, (self::ports()->viewCart)((string) $this->cartCookie()));
    }

    /** Une bille à 0,16 €, dans l'offre « 3 pour 2 », et un code de 1 % sans minimum. */
    private function sellACheapThing(): void
    {
        self::ports()->transaction->run(static function (): void {
            self::ports()->products->add(Product::list('BILLE', 'Bille', Money::ofCents(16)));
            self::ports()->promotions->replaceThreeForTwo(ThreeForTwo::on(['BILLE']));
        });
        (self::ports()->addPromoCode)('PEU', Percentage::of(new Number(1)), Money::ofCents(0), new \DateTimeImmutable('2100-01-01'));
    }
}
