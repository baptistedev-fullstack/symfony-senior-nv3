<?php

namespace App\Tests\Web;

use App\Shared\Money;
use App\Tests\Support\ShopState;
use App\Tests\Support\ShopWebTestCase;
use Doctrine\DBAL\Connection;
use Monolog\Handler\TestHandler;
use PHPUnit\Framework\Attributes\DataProvider;

final class OrderPageTest extends ShopWebTestCase
{
    public function testFromTheProductToTheConfirmedOrder(): void
    {
        $this->addToCart('THEIERE', '3');
        $this->client->followRedirect();
        $this->sendOrder();
        $address = (string) $this->client->getResponse()->headers->get('Location');
        self::assertMatchesRegularExpression('#^/commande/C-[2-9A-Z]{16}$#', $address);
        self::assertResponseStatusCodeSame(303);
        self::assertNull($this->cartCookie(), 'Le panier commandé est oublié.');

        $this->client->followRedirect();
        self::assertStringContainsString('en attente de confirmation. Rechargez la page.', $this->page());
        self::assertStringContainsString('Théière', $this->page());
        self::assertStringContainsString('Total 60,00 €', $this->page());
        self::assertSelectorNotExists('button');

        self::drain();
        $this->client->request('GET', $address);
        self::assertStringContainsString('✓ confirmée', $this->page());
        self::assertSame(17, $this->state()->stock['THEIERE']);

        $this->client->submitForm('Annuler');
        self::assertResponseRedirects($address, 303);
        $this->client->followRedirect();
        self::assertStringContainsString('annulée', $this->page());

        self::drain();
        self::assertSame(20, $this->state()->stock['THEIERE']);
    }

    public function testARefusedOrderNamesWhatIsMissing(): void
    {
        $this->addToCart('INFUSEUR', '2');
        $this->client->followRedirect();
        $this->sendOrder();
        self::drain();

        $this->client->followRedirect();

        self::assertStringContainsString('✗ refusée : il reste 1 « Infuseur », vous en demandiez 2', $this->page());
        self::assertSelectorNotExists('button');
    }

    public function testOrderingAfterAPriceChangeShowsTheNewTotal(): void
    {
        $this->addToCart('TASSE', '2');
        $this->client->followRedirect();
        $cart = $this->cartCookie();
        (self::ports()->changePrice)('TASSE', Money::ofCents(900));

        $this->sendOrder();

        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('2 × 9,00 € 18,00 €', $this->page());
        self::assertStringContainsString('Total 18,00 €', $this->page());
        self::assertTrue($this->client->getResponse()->headers->hasCacheControlDirective('no-store'));
        self::assertSame($cart, $this->cartCookie(), "Rien n'est commandé : le panier reste.");
        self::assertSame([], $this->state()->orders);

        $this->sendOrder();
        self::assertResponseStatusCodeSame(303);
        $this->client->followRedirect();
        self::assertStringContainsString('Total 18,00 €', $this->page());
    }

    public function testSendingTheOrderTwiceLeadsToTheSamePage(): void
    {
        $this->addToCart('TASSE', '2');
        $crawler = $this->client->followRedirect();
        $form = $crawler->selectButton('Commander')->form();

        $this->client->submit($form);
        $first = [$this->client->getResponse()->getStatusCode(), $this->client->getResponse()->headers->get('Location')];
        // Le retour arrière, puis un nouveau clic, même après un changement de prix.
        (self::ports()->changePrice)('TASSE', Money::ofCents(900));
        $this->client->submit($form);

        self::assertSame(303, $first[0]);
        self::assertSame($first, [$this->client->getResponse()->getStatusCode(), $this->client->getResponse()->headers->get('Location')]);
        self::assertCount(1, $this->state()->orders);
    }

    public function testResendingAnOldOrderKeepsTheNewCart(): void
    {
        $this->addToCart('TASSE');
        $crawler = $this->client->followRedirect();
        $form = $crawler->selectButton('Commander')->form();
        $this->client->submit($form);

        $this->addToCart('BOITE');
        $newCart = $this->cartCookie();
        $this->client->submit($form);

        self::assertResponseStatusCodeSame(303);
        self::assertSame($newCart, $this->cartCookie());
    }

    public function testTheOrderPageIsNeitherCachedNorIndexed(): void
    {
        $address = $this->orderedAddress();

        $this->client->request('GET', $address);

        $headers = $this->client->getResponse()->headers;
        self::assertTrue($headers->hasCacheControlDirective('no-store'));
        self::assertSame('noindex', $headers->get('X-Robots-Tag'));
        // Et non « no-referrer » : l'en-tête Origin serait nul, et « Annuler » refusé.
        self::assertSame('same-origin', $headers->get('Referrer-Policy'));
        self::assertSelectorExists('meta[name="robots"][content="noindex"]');
    }

    public function testTheReferenceIsNeverLogged(): void
    {
        $address = $this->orderedAddress();
        self::drain();
        $reference = basename($address);
        $this->client->disableReboot();
        $log = self::getContainer()->get(TestHandler::class);
        $log->clear();

        $this->client->request('GET', $address);
        $this->client->submitForm('Annuler');
        $this->client->request('GET', '/commande/C-2222222222222222');

        self::assertNotEmpty($log->getRecords(), 'Sans rien au journal, le test ne prouverait rien.');
        $written = implode("\n", array_map(static fn ($record): string => $record->message.' '.json_encode($record->context, \JSON_PARTIAL_OUTPUT_ON_ERROR), $log->getRecords()));
        self::assertStringContainsString('app_order', $written);
        self::assertStringNotContainsString($reference, $written);
        self::assertStringNotContainsString('C-2222222222222222', $written);
    }

    /**
     * Symfony décode l'adresse avant de chercher la route : ces écritures ouvrent toutes la commande.
     *
     * @return iterable<string, array{\Closure(string): string}>
     */
    public static function encodedAddresses(): iterable
    {
        $encode = static fn (string $text): string => '%'.implode('%', str_split(bin2hex($text), 2));
        yield 'le tiret' => [static fn (string $reference): string => '/commande/C%2D'.substr($reference, 2)];
        yield 'toute la référence' => [static fn (string $reference): string => '/commande/'.$encode($reference)];
        yield 'le mot « commande » aussi' => [static fn (string $reference): string => '/%63ommande/'.$encode($reference)];
    }

    /**
     * @param \Closure(string): string $write
     */
    #[DataProvider('encodedAddresses')]
    public function testAnEncodedReferenceIsNeverLoggedEither(\Closure $write): void
    {
        $reference = basename($this->orderedAddress());
        $this->client->disableReboot();
        $log = self::getContainer()->get(TestHandler::class);
        $log->clear();

        $address = $write($reference);
        $this->client->request('GET', $address);
        self::assertResponseIsSuccessful();

        $written = implode("\n", array_map(static fn ($record): string => $record->message.' '.json_encode($record->context, \JSON_PARTIAL_OUTPUT_ON_ERROR | \JSON_UNESCAPED_SLASHES), $log->getRecords()));
        self::assertStringContainsString('app_order', $written);
        self::assertStringNotContainsString(substr($reference, 2), rawurldecode($written));
        self::assertStringNotContainsString(basename($address), $written);
    }

    /**
     * Envoyer de nouveau l'identifiant d'un panier commandé mène à sa commande : il vaut donc la référence. PostgreSQL
     * recopie la ligne refusée, avec les deux.
     */
    public function testARefusedRowShowsNeitherCartNorReferenceInTheLogs(): void
    {
        self::getContainer()->get(Connection::class)->executeStatement('ALTER TABLE ordering.purchase ADD CONSTRAINT refus_essai CHECK (total_cents < 0) NOT VALID');
        $this->addToCart('TASSE');
        $this->client->followRedirect();
        $cart = (string) $this->cartCookie();
        $this->client->disableReboot();
        $log = self::getContainer()->get(TestHandler::class);
        $log->clear();

        $this->sendOrder();
        self::assertResponseStatusCodeSame(500);

        $written = implode("\n", array_map(static fn ($record): string => $record->message.' '.json_encode($record->context, \JSON_PARTIAL_OUTPUT_ON_ERROR), $log->getRecords()));
        self::assertStringContainsString('Failing row contains', $written);
        self::assertStringNotContainsString($cart, $written);
        self::assertDoesNotMatchRegularExpression('/C-[0-9A-Z]{16}/', $written);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unknownOrders(): iterable
    {
        yield 'inconnue' => ['C-2222222222222222'];
        yield 'trop courte' => ['C-222'];
        yield 'caractère nul' => ['C-%00'];
        yield 'UTF-8 invalide' => ['%ff%fe'];
        yield 'très longue' => ['C-'.str_repeat('A', 5000)];
    }

    #[DataProvider('unknownOrders')]
    public function testAnUnknownOrderIs404(string $reference): void
    {
        $this->client->request('GET', '/commande/'.$reference);
        self::assertResponseStatusCodeSame(404);

        $this->post('/commande/'.$reference.'/annuler');
        self::assertResponseStatusCodeSame(404);
    }

    public function testCancellingWhatCannotBeCancelledIs409(): void
    {
        $address = $this->orderedAddress();

        $this->post($address.'/annuler');
        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString("Seule une commande confirmée s'annule.", $this->page());
        self::assertStringContainsString('en attente', $this->page());

        self::drain();
        self::mockTime('2027-05-11 12:32:08 UTC');
        $this->client->request('GET', $address);
        self::assertSelectorNotExists('button');
        self::assertStringContainsString("L'annulation n'est plus possible", $this->page());
        $this->post($address.'/annuler');
        self::assertResponseStatusCodeSame(409);
        self::assertStringContainsString('pendant 24 heures', $this->page());
        self::assertSame(['confirmed'], $this->state()->orders);
    }

    public function testAPostFromAnotherSiteIsRefused(): void
    {
        $address = $this->orderedAddress();
        self::drain();
        $this->addToCart('TASSE');
        $cart = (string) $this->cartCookie();
        $quote = (self::ports()->viewCart)($cart);
        $foreign = self::FOREIGN;

        $this->client->request('POST', '/commander', ['cart' => $cart, 'version' => (string) $quote->cartVersion, 'total' => (string) $quote->total->cents, '_token' => 'csrf-token'], server: $foreign);
        self::assertResponseStatusCodeSame(422);

        self::assertStringContainsString("Cet envoi n'a pas pu être vérifié : rien n'est commandé. Retournez au panier, puis commandez depuis cette page.", $this->page());
        self::assertSelectorExists('main a[href="/panier"]');

        $this->client->request('POST', $address.'/annuler', ['_token' => 'csrf-token'], server: $foreign);
        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString("Cet envoi n'a pas pu être vérifié : la commande n'est pas annulée.", $this->page());
        self::assertSelectorExists('main a[href="'.$address.'"]');
        self::assertSame(['confirmed'], $this->state()->orders);
    }

    public function testAnOrderFromAnEmptyCartIsRefused(): void
    {
        $this->post('/commander', ['cart' => '7f1c3c1e-6a53-4a8e-9a55-1f0d0f3b0001', 'version' => '1', 'total' => '0']);

        self::assertResponseStatusCodeSame(422);
        self::assertStringContainsString('Une commande a au moins un article.', $this->page());
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function strangeFields(): iterable
    {
        $cart = '7f1c3c1e-6a53-4a8e-9a55-1f0d0f3b0001';
        yield 'aucun champ' => [[]];
        yield 'des tableaux' => [['cart' => [$cart], 'version' => ['1'], 'total' => ['1']]];
        yield 'panier illisible' => [['cart' => 'abc', 'version' => '1', 'total' => '1']];
        yield 'très longs' => [['cart' => str_repeat('a', 100_000), 'version' => str_repeat('9', 100), 'total' => str_repeat('9', 100)]];
        yield 'caractère nul' => [['cart' => $cart."\0", 'version' => "1\0", 'total' => "1\0"]];
        yield 'UTF-8 invalide' => [['cart' => "\xff", 'version' => "\xff", 'total' => "\xff"]];
        yield 'jeton en tableau' => [['cart' => $cart, 'version' => '1', 'total' => '1', '_token' => ['csrf-token']]];
    }

    /**
     * @param array<string, mixed> $fields
     */
    #[DataProvider('strangeFields')]
    public function testAStrangeOrderNeverBreaksThePage(array $fields): void
    {
        $this->post('/commander', $fields);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([], $this->state()->orders);
    }

    /** L'adresse d'une commande d'une tasse, passée par les pages, puis le panier oublié. */
    private function orderedAddress(): string
    {
        $this->addToCart('TASSE');
        $this->client->followRedirect();
        $this->sendOrder();

        return (string) $this->client->getResponse()->headers->get('Location');
    }

    private function state(): ShopState
    {
        return ShopState::read(self::getContainer()->get(Connection::class));
    }
}
