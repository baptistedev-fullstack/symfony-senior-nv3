<?php

namespace App\Tests\Docker;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Process\Process;

/**
 * Un conteneur mal configuré refuse de démarrer et dit pourquoi, sans répéter de secret.
 */
final class VerifyEnvironmentTest extends TestCase
{
    private const ROOT = __DIR__.'/../..';

    public function testAGoodEnvironmentIsAcceptedWithoutAWord(): void
    {
        self::assertSame([0, ''], $this->verify([]));
    }

    #[DataProvider('accepted')]
    public function testAcceptedValues(string $name, string|false $value): void
    {
        self::assertSame([0, ''], $this->verify([$name => $value]));
    }

    /** @return iterable<string, array{string, string|false}> */
    public static function accepted(): iterable
    {
        yield 'secret de 32 octets' => ['APP_SECRET', str_repeat('k', 32)];
        yield 'mot de passe encodé' => ['DATABASE_URL', 'postgresql://app:p%40ss%3Bw%25rd@database:5432/app?serverVersion=16'];
        yield 'schéma postgres' => ['DATABASE_URL', 'postgres://app:x@database/app'];
        yield 'plusieurs proxys' => ['SYMFONY_TRUSTED_PROXIES', '10.0.0.5, 172.16.0.0/12,fd00::/8'];
    }

    #[DataProvider('refused')]
    public function testRefusedValues(string $name, string|false $value, string $reason): void
    {
        [$code, $error] = $this->verify([$name => $value]);

        self::assertSame(1, $code);
        self::assertStringContainsString("- $name : ", $error);
        self::assertStringContainsString($reason, $error);
        self::assertSame(1, substr_count($error, '  - '), 'Une seule raison.');
        if (\is_string($value) && '' !== trim($value)) {
            self::assertStringNotContainsString($value, $error);
        }
    }

    /** @return iterable<string, array{string, string|false, string}> */
    public static function refused(): iterable
    {
        foreach (['APP_SECRET', 'DATABASE_URL', 'DEFAULT_URI'] as $name) {
            yield "$name absente" => [$name, false, 'absente ou vide'];
            yield "$name vide" => [$name, '', 'absente ou vide'];
        }
        yield 'secret de 31 octets' => ['APP_SECRET', str_repeat('k', 31), '32 octets'];
        yield 'secret en espaces' => ['APP_SECRET', str_repeat(' ', 40), '32 octets'];
        yield 'autre base' => ['DATABASE_URL', 'mysql://app:x@database:3306/app', 'postgresql://'];
        yield 'pas une adresse' => ['DATABASE_URL', 'serveur-de-base', 'postgresql://'];
        yield 'arobase non encodé' => ['DATABASE_URL', 'postgresql://app:p@ss@database:5432/app', '%40 pour @'];
        yield 'barre oblique non encodée' => ['DATABASE_URL', 'postgresql://app:mot/passe@database:5432/app', '%40 pour @'];
        yield 'pourcentage non encodé' => ['DATABASE_URL', 'postgresql://app:p%zzd@database:5432/app', '%40 pour @'];
        yield 'port trop grand' => ['DATABASE_URL', 'postgresql://app:x@database:99999/app', 'port'];
        yield 'adresse publique sans schéma' => ['DEFAULT_URI', 'boutique.example', 'https://'];
        yield 'adresse publique sans hôte' => ['DEFAULT_URI', 'http:///panier', 'nom d’hôte'];
        yield 'adresse publique avec un port trop grand' => ['DEFAULT_URI', 'http://boutique.example:99999', 'port impossible'];
        yield 'adresse publique avec le port zéro' => ['DEFAULT_URI', 'http://boutique.example:0/', 'port impossible'];
        yield 'adresse publique avec un accent' => ['DEFAULT_URI', 'http://théière.example', 'nom d’hôte'];
        yield 'adresse publique avec un saut de ligne' => ['DEFAULT_URI', "http://boutique.example\n", 'https://'];
    }

    #[DataProvider('committedSecrets')]
    public function testASecretCommittedInTheRepositoryIsRefused(string $secret): void
    {
        [$code, $error] = $this->verify(['APP_SECRET' => $secret]);

        self::assertSame(1, $code);
        self::assertStringContainsString('dépôt', $error);
        self::assertStringNotContainsString($secret, $error);
    }

    /** @return iterable<string, array{string}> */
    public static function committedSecrets(): iterable
    {
        foreach (['.env.dev', '.env.test'] as $file) {
            yield $file => [(new Dotenv())->parse((string) file_get_contents(self::ROOT.'/'.$file))['APP_SECRET']];
        }
    }

    /**
     * Sans proxy déclaré, Symfony croirait le site en http et refuserait tous les formulaires envoyés en https.
     */
    #[DataProvider('httpsSites')]
    public function testAnHttpsSiteNeedsADeclaredProxy(string $uri, string|false $proxies, int $expected): void
    {
        [$code, $error] = $this->verify(['DEFAULT_URI' => $uri, 'SYMFONY_TRUSTED_PROXIES' => $proxies]);

        self::assertSame($expected, $code, $error);
        self::assertSame(1 === $expected, str_contains($error, '- SYMFONY_TRUSTED_PROXIES : est vide'));
    }

    /** @return iterable<string, array{string, string|false, int}> */
    public static function httpsSites(): iterable
    {
        yield 'sans proxy' => ['https://boutique.example', false, 1];
        yield 'en majuscules' => ['HTTPS://boutique.example', false, 1];
        yield 'seulement des virgules' => ['https://boutique.example', ' , ', 1];
        yield 'avec un proxy' => ['https://boutique.example', '172.18.0.0/16', 0];
    }

    #[DataProvider('everyAddress')]
    public function testAProxyListThatTrustsEveryAddressIsRefused(string $proxies): void
    {
        [$code, $error] = $this->verify(['SYMFONY_TRUSTED_PROXIES' => $proxies]);

        self::assertSame(1, $code);
        self::assertStringContainsString('« /0 »', $error);
    }

    /** @return iterable<string, array{string}> */
    public static function everyAddress(): iterable
    {
        yield 'IPv4' => ['0.0.0.0/0'];
        yield 'IPv6, dans une liste' => ['10.0.0.5 , ::/0 '];
        yield 'zéros multiples' => ['0.0.0.0/00'];
    }

    /**
     * @param array<string, string|false> $environment
     *
     * @return array{int|null, string}
     */
    private function verify(array $environment): array
    {
        $process = new Process([\PHP_BINARY, 'docker/verifier-environnement.php'], self::ROOT, $environment + [
            'APP_SECRET' => 'un-secret-de-production-tire-au-hasard-0123456789',
            'DATABASE_URL' => 'postgresql://app:mot-de-passe@database:5432/app?serverVersion=16&charset=utf8',
            'DEFAULT_URI' => 'http://boutique.example',
            'SYMFONY_TRUSTED_PROXIES' => false,
        ]);
        $process->run();

        return [$process->getExitCode(), $process->getErrorOutput()];
    }
}
