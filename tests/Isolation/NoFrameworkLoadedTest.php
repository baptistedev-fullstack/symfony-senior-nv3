<?php

namespace App\Tests\Isolation;

use PHPUnit\Framework\TestCase;

/**
 * Ne vaut qu'avec phpunit.domain.xml : la suite complète charge le framework.
 */
final class NoFrameworkLoadedTest extends TestCase
{
    public function testTheCoreLoadsNeitherSymfonyNorDoctrine(): void
    {
        // Charge tout le métier, pour que le résultat ne dépende pas des tests déjà passés.
        $source = \dirname(__DIR__, 2).'/src';
        $folders = [$source.'/Shared', ...(array) glob($source.'/*/Domain'), ...(array) glob($source.'/*/Application')];
        foreach ($folders as $folder) {
            $this->loadAll($source, (string) $folder);
        }

        $framework = preg_grep('/^(Symfony|Doctrine)\\\\/', [...get_declared_classes(), ...get_declared_interfaces(), ...get_declared_traits()]);

        self::assertSame([], array_values((array) $framework));
    }

    private function loadAll(string $source, string $folder): void
    {
        $files = new \RegexIterator(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($folder)), '/\.php$/');
        $loaded = 0;

        foreach ($files as $file) {
            self::assertInstanceOf(\SplFileInfo::class, $file);
            // Les copies « nom 2.php » d'iCloud ne sont pas dans le dépôt.
            if (1 === preg_match('/ \d+\.php$/', $file->getFilename())) {
                continue;
            }
            $class = 'App'.str_replace('/', '\\', substr($file->getPathname(), \strlen($source), -4));
            self::assertTrue(class_exists($class) || interface_exists($class) || enum_exists($class), $class);
            ++$loaded;
        }

        self::assertGreaterThan(0, $loaded, $folder);
    }
}
