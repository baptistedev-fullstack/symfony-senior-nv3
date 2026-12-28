<?php

namespace App\Tests\Support;

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * La boutique installée par sa commande, visitée comme le ferait une personne.
 */
abstract class ShopWebTestCase extends WebTestCase
{
    // Privées dans leurs traits : les classes de test en héritent.
    use BuysInShop {
        ports as protected;
    }
    use ClockSensitiveTrait;
    use DrainsQueue {
        drain as protected;
    }

    /** Ce qu'un navigateur envoie depuis le site lui-même, avec le jeton CSRF sans état. */
    protected const SAME_SITE = ['HTTP_ORIGIN' => 'http://localhost'];

    /** Ce qu'il envoie depuis un autre site. Le « Referer » est écrit, sinon le navigateur de test garde le nôtre. */
    protected const FOREIGN = ['HTTP_ORIGIN' => 'http://pirate.example', 'HTTP_REFERER' => 'http://pirate.example/'];

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        // Loin après la date réelle : le navigateur de test la compare à celle du cookie, et le jetterait comme périmé.
        self::mockTime('2099-05-10 12:32:07 UTC');
        $this->client = self::createClient();

        $install = (new Application(self::$kernel ?? self::bootKernel()))->find('app:shop:install');
        self::assertSame(0, (new CommandTester($install))->execute([]));
    }

    /** Depuis la page des produits. */
    protected function addToCart(string $ref, string $quantity = '1'): void
    {
        $crawler = $this->client->request('GET', '/');
        $this->client->submit($crawler->filter('#add-'.$ref)->form(['quantity' => $quantity]));
    }

    /** Le bouton « Commander » de la page affichée. */
    protected function sendOrder(): void
    {
        $this->client->submitForm('Commander');
    }

    /**
     * Le texte de la page, les espaces insécables remplacés.
     */
    protected function page(): string
    {
        return str_replace(["\u{00A0}", "\u{202F}"], ' ', $this->client->getCrawler()->filter('main')->text());
    }

    protected function cartCookie(): ?string
    {
        return $this->client->getCookieJar()->get('cart')?->getValue();
    }

    /**
     * Un envoi écrit à la main, tel qu'un navigateur le ferait depuis le site.
     *
     * @param array<string, mixed> $fields
     */
    protected function post(string $path, array $fields = []): void
    {
        $this->client->request('POST', $path, $fields + ['_token' => 'csrf-token'], server: self::SAME_SITE);
    }
}
