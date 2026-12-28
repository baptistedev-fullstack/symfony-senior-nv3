<?php

namespace App\Tests\Docs;

use App\Platform\RefusalMessages;
use App\Shared\Refusal;
use App\Tests\Isolation\AggregateShapeTest;
use App\Tests\Support\SourceClasses;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Le langage du métier est celui du code : chaque classe du glossaire existe dans le contexte annoncé, et chaque classe d'un
 * domaine ou d'un contrat y a son mot.
 */
final class GlossaryTest extends KernelTestCase
{
    private const ROOT = __DIR__.'/../..';

    /** Le titre de chaque section, et le dossier de son contexte. */
    private const CONTEXTS = ['Catalogue' => 'Catalog', 'Panier' => 'Cart', 'Commande' => 'Ordering', 'Stock' => 'Stock'];

    public function testEveryCitedClassExistsInItsContext(): void
    {
        $wrong = [];
        foreach ($this->rows() as $context => $rows) {
            foreach ($rows as [$name, $path]) {
                if (!str_starts_with($path, "../src/$context/") || basename($path, '.php') !== $name || !is_file(self::ROOT.'/docs/'.$path)) {
                    $wrong[] = "$context : $name -> $path";
                }
            }
        }

        self::assertSame([], $wrong);
    }

    public function testEveryWordOfTheDomainIsThere(): void
    {
        foreach ($this->rows() as $context => $rows) {
            $expected = array_keys([
                ...SourceClasses::under("$context/Domain"),
                ...SourceClasses::under("$context/Contract"),
                ...SourceClasses::under("$context/Application/Refusal"),
            ]);

            self::assertNotEmpty($expected);
            self::assertEqualsCanonicalizing($expected, array_map($this->className(...), array_column($rows, 1)), $context);
        }
    }

    /** Agrégat, événement, refus, états, publié : ce que le code dit, et non ce que la page aimerait. */
    public function testTheNatureOfEachClassIsTrue(): void
    {
        $aggregates = (new \ReflectionClassConstant(AggregateShapeTest::class, 'AGGREGATES'))->getValue();
        $wrong = [];
        foreach ($this->rows() as $rows) {
            foreach ($rows as [, $path, $nature]) {
                $class = $this->className($path);
                $expected = match (true) {
                    \in_array($class, $aggregates, true) => ['agrégat'],
                    is_subclass_of($class, Refusal::class) => ['refus'],
                    is_subclass_of($class, \Throwable::class) => ['anomalie'],
                    str_contains($class, '\Domain\Event\\') => ['événement'],
                    str_contains($class, '\Contract\\') => ['publié'],
                    enum_exists($class) => ['états'],
                    default => ['objet valeur', 'service'],
                };
                if (!\in_array($nature, $expected, true)) {
                    $wrong[] = "$class : « $nature » au lieu de « ".implode(' » ou « ', $expected).' »';
                }
            }
        }

        self::assertSame([], $wrong);
    }

    public function testRefusalsAreExplainedWithTheirExactMessage(): void
    {
        $messages = self::getContainer()->get(RefusalMessages::class);
        $expected = $actual = [];
        foreach ($this->rows() as $rows) {
            foreach ($rows as [, $path, $nature, $meaning]) {
                if ('refus' === $nature) {
                    $class = $this->className($path);
                    $refusal = (new \ReflectionClass($class))->newInstanceWithoutConstructor();
                    self::assertInstanceOf(Refusal::class, $refusal);
                    $expected[$class] = strtr($messages->for($refusal), ["\u{00A0}" => ' ', "\u{202F}" => ' ']);
                    $actual[$class] = $meaning;
                }
            }
        }

        self::assertNotEmpty($expected);
        self::assertSame($expected, $actual);
    }

    /**
     * Les lignes « | mot | [Classe](chemin) | nature | sens | » de chaque section.
     *
     * @return array<string, non-empty-list<array{string, string, string, string}>> par dossier de contexte
     */
    private function rows(): array
    {
        $file = self::ROOT.'/docs/glossaire.md';
        self::assertFileExists($file);
        preg_match_all('/^## ([^\n]+)\n(.*?)(?=^## |\z)/ms', (string) file_get_contents($file), $sections, \PREG_SET_ORDER);

        $all = [];
        foreach ($sections as [, $title, $text]) {
            if (!isset(self::CONTEXTS[$title])) {
                continue;
            }
            preg_match_all('/^\| [^|]+ \| \[(\w+)\]\(([^)]+)\) \| ([^|]+) \| ([^|]+) \|$/m', $text, $rows, \PREG_SET_ORDER);
            // Une ligne mal écrite ne doit pas sortir du contrôle en silence : le titre et le trait, puis les mots.
            self::assertCount(preg_match_all('/^\|/m', $text) - 2, $rows, $title);
            self::assertNotEmpty($rows, $title);
            $all[self::CONTEXTS[$title]] = array_map(static fn (array $row): array => [$row[1], $row[2], $row[3], $row[4]], $rows);
        }
        self::assertSame(array_values(self::CONTEXTS), array_keys($all));

        return $all;
    }

    /** @return class-string */
    private function className(string $path): string
    {
        $class = 'App\\'.strtr(substr($path, \strlen('../src/'), -\strlen('.php')), '/', '\\');
        self::assertTrue(class_exists($class) || interface_exists($class), $class);

        return $class;
    }
}
