<?php

namespace App\Tests\Docker;

use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Ce qui se lit dans les fichiers, sans Docker. tests/verifier-image.sh essaie la vraie image.
 */
final class DockerSetupTest extends TestCase
{
    private const ROOT = __DIR__.'/../..';

    public function testProductionIsTheDefaultTarget(): void
    {
        preg_match_all('/^FROM \S+ AS (\w+)$/m', $this->read('Dockerfile'), $matches);

        self::assertSame(['base', 'dev', 'build', 'production'], $matches[1]);
    }

    public function testEveryExternalImageIsPinnedByDigest(): void
    {
        self::assertMatchesRegularExpression('/^FROM dunglas\/frankenphp@sha256:[0-9a-f]{64} AS base$/m', $this->read('Dockerfile'));
        self::assertMatchesRegularExpression('/grafana\/k6@sha256:[0-9a-f]{64}\b/', $this->read('tests/verifier-charge.sh'));

        $database = $this->services('compose.prod.yaml')['database']['image'];
        self::assertMatchesRegularExpression('/^postgres@sha256:[0-9a-f]{64}$/', $database);
        self::assertSame($this->services('compose.yaml')['database']['image'], $database, 'La même base en développement et en production.');
    }

    public function testTheSiteAndTheWorkerStartAfterTheMigrations(): void
    {
        $services = $this->services('compose.prod.yaml');

        self::assertSame(['database' => ['condition' => 'service_healthy']], $services['migrate']['depends_on']);
        foreach (['app', 'worker'] as $name) {
            self::assertSame(['migrate' => ['condition' => 'service_completed_successfully']], $services[$name]['depends_on'], $name);
        }
    }

    public function testEveryContainerOfTheImageIsHardened(): void
    {
        $services = $this->services('compose.prod.yaml');

        foreach (['migrate', 'app', 'worker'] as $name) {
            self::assertTrue($services[$name]['read_only'], $name);
            self::assertSame(['ALL'], $services[$name]['cap_drop'], $name);
            self::assertSame(['no-new-privileges:true'], $services[$name]['security_opt'], $name);
            self::assertSame($services['app']['image'], $services[$name]['image'], $name);
        }
        self::assertSame(['127.0.0.1:${APP_PORT:-8080}:8080'], $services['app']['ports']);
        self::assertArrayNotHasKey('ports', $services['database']);
        self::assertArrayNotHasKey('ports', $services['worker']);
    }

    public function testTheProductionWorkerIsReplacedRegularlyAndHasItsOwnHealthCheck(): void
    {
        $worker = $this->services('compose.prod.yaml')['worker'];

        self::assertSame(['php', 'bin/console', 'messenger:consume', 'async', '--time-limit=3600', '--memory-limit=96M'], $worker['command']);
        self::assertSame('unless-stopped', $worker['restart']);
        self::assertSame('30s', $worker['stop_grace_period']);
        // « --no-reset » n'y est pas : après une erreur SQL, le worker garderait une connexion inutilisable.
        // Celui de l'image interroge le port 8080, que le worker n'ouvre pas.
        self::assertSame(['CMD', 'php', 'bin/console', 'messenger:stats', 'async'], $worker['healthcheck']['test']);
    }

    /**
     * Au-delà de sa propre limite, PHP s'arrête sur une erreur, au milieu d'une réservation : le worker doit finir avant.
     */
    public function testTheWorkerStopsBeforePhpRunsOutOfMemory(): void
    {
        $command = implode(' ', $this->services('compose.prod.yaml')['worker']['command']);
        if (1 !== preg_match('/--memory-limit=(\d+M)/', $command, $worker)) {
            self::fail('Le worker n’a pas de limite de mémoire.');
        }
        // Les deux fichiers que le Dockerfile installe dans l'image, dans l'ordre où PHP les lit.
        $php = parse_ini_file(getenv('PHP_INI_DIR').'/php.ini-production', scanner_mode: \INI_SCANNER_RAW) ?: [];
        $php = (parse_ini_file(self::ROOT.'/docker/php-prod.ini', scanner_mode: \INI_SCANNER_RAW) ?: []) + $php;

        self::assertArrayHasKey('memory_limit', $php);
        self::assertLessThan(ini_parse_quantity($php['memory_limit']), ini_parse_quantity($worker[1]));
    }

    /**
     * Par le socket, une base neuve répondrait pendant son initialisation, avant d'ouvrir son port.
     */
    #[TestWith(['compose.yaml'])]
    #[TestWith(['compose.prod.yaml'])]
    public function testTheDatabaseIsReadyOnlyWhenItsPortIsOpen(string $file): void
    {
        self::assertSame(
            ['CMD', 'pg_isready', '-h', '127.0.0.1', '-d', 'app', '-U', 'app'],
            $this->services($file)['database']['healthcheck']['test'],
        );
    }

    /**
     * « docker compose run app … », en CI comme en développement, ne démarre que la base.
     */
    public function testNothingWaitsForTheDevelopmentWorker(): void
    {
        $services = $this->services('compose.yaml');

        self::assertArrayHasKey('worker', $services);
        self::assertSame(['database'], array_keys($services['app']['depends_on']));
        self::assertArrayNotHasKey('depends_on', $services['database']);
    }

    /**
     * Sur une erreur, PostgreSQL écrirait la requête et la ligne refusée, donc la référence d'une commande.
     */
    #[TestWith(['compose.yaml'])]
    #[TestWith(['compose.prod.yaml'])]
    public function testTheDatabaseLogsNeitherStatementsNorRows(string $file): void
    {
        self::assertSame(
            ['postgres', '-c', 'log_min_error_statement=panic', '-c', 'log_error_verbosity=terse'],
            $this->services($file)['database']['command'],
        );
    }

    /**
     * Une adresse de commande donne accès à la commande, et « Commander » répond par cette adresse. tests/verifier-image.sh
     * le vérifie sur un vrai journal.
     */
    public function testCaddyLogsNoHeaderAndCutsTheAddress(): void
    {
        $caddyfile = $this->read('docker/Caddyfile');

        foreach (['request>headers', 'resp_headers', 'request>remote_ip', 'request>client_ip'] as $field) {
            self::assertStringContainsString("\t$field delete\n", $caddyfile);
        }
        if (1 !== preg_match('/request>uri regexp (\S+) \$1\n/', $caddyfile, $filter)) {
            self::fail('L’adresse demandée n’est pas coupée.');
        }
        foreach ([
            '/commande/C-23456789ABCDEFGH' => '/commande/',
            '/commande/C-23456789ABCDEFGH/annuler' => '/commande/',
            '/commande/%43%2D23456789ABCDEFGH' => '/commande/',
            '/%63ommande/C-23456789ABCDEFGH' => '/',
            '/commande%2FC-23456789ABCDEFGH' => '/commande',
            '//commande//C-23456789ABCDEFGH' => '//commande//',
            'http://site/commande/C-23456789ABCDEFGH' => '',
            '/panier/ajouter?nom=essai' => '/panier/ajouter',
            '/style.css' => '/style.css',
        ] as $address => $logged) {
            self::assertSame($logged, preg_replace("#$filter[1]#", '$1', $address), $address);
        }
    }

    public function testNoLocalFileCanEnterTheImage(): void
    {
        $ignored = explode("\n", $this->read('.dockerignore'));

        foreach (['.git', '.env.local*', '.env.*.local', 'config/secrets/**/*.decrypt.private.php', '**/* [0-9]*', 'var', 'vendor'] as $pattern) {
            self::assertContains($pattern, $ignored);
        }
    }

    private function read(string $path): string
    {
        return (string) file_get_contents(self::ROOT.'/'.$path);
    }

    /** @return array<string, array<string, mixed>> */
    private function services(string $path): array
    {
        return Yaml::parseFile(self::ROOT.'/'.$path)['services'];
    }
}
