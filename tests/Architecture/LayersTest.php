<?php

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Deptrac ne dit rien d'une classe hors de toute couche tant qu'aucune autre ne l'utilise. Ici, elle est refusée.
 */
final class LayersTest extends TestCase
{
    private const SOURCE = __DIR__.'/../../src';

    public function testEveryClassBelongsToOneLayer(): void
    {
        $layers = $this->layers();
        $classified = [];
        $faults = [];

        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::SOURCE, \FilesystemIterator::SKIP_DOTS)) as $file) {
            // Les copies « nom 2.php » d'iCloud ne sont pas dans le dépôt.
            if ('php' !== $file->getExtension() || 1 === preg_match('/ \d+\.php$/', $file->getFilename())) {
                continue;
            }
            $path = substr($file->getPathname(), \strlen(self::SOURCE) + 1);
            $class = 'App\\'.strtr(substr($path, 0, -4), '/', '\\');

            // Le nom complet vient du dossier : un autre espace de noms placerait la classe dans une autre couche.
            preg_match_all('/^\s*namespace\s+([\w\\\\]+)/m', (string) file_get_contents($file->getPathname()), $namespaces);
            if ([substr($class, 0, (int) strrpos($class, '\\'))] !== $namespaces[1]) {
                $faults[] = "$path : espace de noms différent du dossier";
            }

            $found = array_keys(array_filter($layers, static fn (string $pattern): bool => 1 === preg_match("~$pattern~", $class)));
            if (1 !== \count($found)) {
                $faults[] = "$path : ".([] === $found ? 'hors de toute couche' : 'dans plusieurs couches');
            } else {
                $classified[$class] = $found[0];
            }
        }

        self::assertSame([], $faults);
        // Le noyau de Symfony est seul à la racine de src/ : deptrac.yaml le nomme.
        self::assertSame('Platform', $classified['App\\Kernel'] ?? null);
        // Une couche sans dossier n'est pas encore commencée. Le noyau suffit à peupler Platform.
        $started = array_filter(array_keys($layers), $this->isStarted(...));
        self::assertEqualsCanonicalizing(array_values($started), array_values(array_unique($classified)), 'Une couche est vide.');
    }

    /** « CartDomain » est le dossier Cart/Domain ; « Shared », le dossier Shared. */
    private function isStarted(string $layer): bool
    {
        $folder = preg_replace('/(?<=.)(Domain|Application|Contract|Infrastructure)$/', '/$1', $layer);

        return 'Platform' === $layer || is_dir(self::SOURCE.'/'.$folder);
    }

    /**
     * Les couches du projet, lues dans deptrac.yaml. Les autres décrivent PHP et les bibliothèques.
     *
     * @return array<string, string> l'expression qui reconnaît les classes de chaque couche
     */
    private function layers(): array
    {
        $layers = [];
        foreach (Yaml::parseFile(__DIR__.'/../../deptrac.yaml')['deptrac']['layers'] as $layer) {
            if (str_starts_with($layer['collectors'][0]['value'], '^App')) {
                $layers[$layer['name']] = $layer['collectors'][0]['value'];
            }
        }

        return $layers;
    }
}
