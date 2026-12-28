<?php

namespace App\Tests\Web;

use App\Tests\Support\ShopWebTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Derrière un proxy déclaré, c'est toujours l'en-tête Host qui compte. Une page piégée peut poser X-Forwarded-Host, et
 * joindre le port publié sans passer par le proxy : Docker lui donne alors la même adresse que lui.
 */
final class DeclaredProxyTest extends ShopWebTestCase
{
    private const HTTPS = ['HTTP_X_FORWARDED_PROTO' => 'https'];
    private const FIELDS = ['ref' => 'TASSE', 'quantity' => '1', '_token' => 'csrf-token'];

    protected function setUp(): void
    {
        $_SERVER['SYMFONY_TRUSTED_PROXIES'] = '127.0.0.1';

        parent::setUp();
    }

    protected function tearDown(): void
    {
        unset($_SERVER['SYMFONY_TRUSTED_PROXIES']);
        parent::tearDown();
        // Symfony garde ce réglage d'un noyau à l'autre.
        Request::setTrustedProxies([], 0);
    }

    public function testAForeignHostCannotHideBehindXForwardedHost(): void
    {
        $server = self::HTTPS + ['HTTP_HOST' => 'pirate.example', 'HTTP_X_FORWARDED_HOST' => 'localhost'];

        $this->client->request('POST', '/panier/ajouter', self::FIELDS, server: $server + ['HTTP_ORIGIN' => 'https://pirate.example']);
        self::assertResponseStatusCodeSame(400);
        self::assertSame([], $this->client->getResponse()->headers->getCookies());

        $this->client->request('GET', '/', server: $server);
        self::assertResponseStatusCodeSame(400);
    }

    public function testAForeignXForwardedHostIsIgnored(): void
    {
        // La barre finale en trop : Symfony redirige vers une adresse complète, avec l'hôte qu'il croit être le sien.
        $this->client->request('GET', '/panier/', server: self::HTTPS + ['HTTP_HOST' => 'localhost', 'HTTP_X_FORWARDED_HOST' => 'pirate.example']);

        self::assertResponseRedirects('https://localhost/panier');
    }

    public function testAFormSentInHttpsIsAcceptedWithASecureCookie(): void
    {
        $this->client->request('POST', '/panier/ajouter', self::FIELDS, server: self::HTTPS + ['HTTP_HOST' => 'localhost', 'HTTP_ORIGIN' => 'https://localhost']);

        self::assertResponseStatusCodeSame(303);
        self::assertTrue($this->client->getResponse()->headers->getCookies()[0]->isSecure());
    }
}
