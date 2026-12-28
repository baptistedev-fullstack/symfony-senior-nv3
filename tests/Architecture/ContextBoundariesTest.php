<?php

namespace App\Tests\Architecture;

use App\Tests\Support\SourceClasses;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Deptrac suit les classes, pas ce qui est écrit dans une chaîne : le nom d'une table ou d'un gabarit lui échappe.
 */
final class ContextBoundariesTest extends TestCase
{
    /** Chaque contexte a un dossier dans src/, un schéma dans la base et un dossier de gabarits, au même nom. */
    private const CONTEXTS = ['Catalog', 'Cart', 'Ordering', 'Stock'];

    private const TEMPLATES = __DIR__.'/../../templates';

    public function testEveryContextIsRead(): void
    {
        $folders = array_map(static fn (string|false $path): string => basename(\dirname((string) $path)), (array) glob(__DIR__.'/../../src/*/Domain', \GLOB_ONLYDIR));

        self::assertEqualsCanonicalizing(self::CONTEXTS, $folders);
    }

    public function testTheCodeNamesNoTableTemplateOrClassOfAnotherContext(): void
    {
        $faults = [];
        // Shared et Platform servent tous les contextes : aucun schéma ni gabarit n'est à eux.
        foreach ([...self::CONTEXTS, 'Shared', 'Platform'] as $folder) {
            foreach (SourceClasses::under($folder) as $class => $file) {
                foreach (self::foreignNames($folder, (string) file_get_contents($file)) as $name) {
                    $faults[] = "$class : $name";
                }
            }
        }

        self::assertSame([], $faults);
    }

    public function testEveryMappedTableIsInTheSchemaOfItsContext(): void
    {
        $faults = [];
        $mapped = [];
        foreach (self::CONTEXTS as $context) {
            foreach (SourceClasses::under($context) as $class => $file) {
                $reflection = new \ReflectionClass($class);
                foreach ([$reflection, ...$reflection->getProperties()] as $target) {
                    foreach ($target->getAttributes() as $attribute) {
                        // Table, JoinTable, SequenceGenerator : tout attribut de Doctrine qui peut nommer un schéma.
                        if (!str_starts_with($attribute->getName(), 'Doctrine\\ORM\\Mapping\\') || !property_exists($attribute->getName(), 'schema')) {
                            continue;
                        }
                        $schema = get_object_vars($attribute->newInstance())['schema'];
                        $mapped[$context] = true;
                        if (strtolower($context) !== $schema) {
                            $faults[] = "$class : ".($schema ?? 'aucun schéma');
                        }
                    }
                }
            }
        }

        self::assertSame([], $faults);
        self::assertSame(self::CONTEXTS, array_keys($mapped));
    }

    public function testATemplateUsesNoTemplateOfAnotherContext(): void
    {
        $faults = [];
        $read = [];
        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::TEMPLATES, \FilesystemIterator::SKIP_DOTS)) as $file) {
            $folder = explode('/', substr($file->getPathname(), \strlen(self::TEMPLATES) + 1))[0];
            // La page de base et les pages d'erreur servent tous les contextes.
            if ('twig' !== $file->getExtension() || \in_array($folder, ['base.html.twig', 'bundles'], true)) {
                continue;
            }
            $read[$folder] = true;
            foreach (self::namesInTemplate(ucfirst($folder), (string) file_get_contents($file->getPathname())) as $name) {
                $faults[] = $file->getBasename()." : $name";
            }
        }

        self::assertSame([], $faults);
        // Un dossier renommé ou ajouté doit être relié à son contexte ici. Le Stock n'a pas de page.
        self::assertEqualsCanonicalizing(['cart', 'catalog', 'ordering'], array_keys($read));
    }

    /** @return iterable<string, array{string, bool}> du code de la Commande, et s'il sort de son contexte */
    public static function orderingCode(): iterable
    {
        yield 'lire une table étrangère' => ['$c->fetchOne(\'SELECT quantity FROM cart.cart_line\');', true];
        yield 'écrire une table étrangère' => ['$c->executeStatement("UPDATE stock.stock_item SET available = 0");', true];
        yield 'nom entre guillemets' => ['$c->executeStatement("DELETE FROM \"stock\".\"stock_item\"");', true];
        yield 'en majuscules' => ['$c->fetchOne(\'SELECT 1 FROM CART.CART\');', true];
        yield 'texte sur plusieurs lignes' => ["\$sql = <<<SQL\n    SELECT 1\n    FROM catalog.product\n    SQL;", true];
        yield 'requête avec une variable' => ['$sql = "SELECT $field FROM catalog.product";', true];
        yield 'gabarit étranger' => ['$this->render(\'cart/cart.html.twig\');', true];
        yield 'classe étrangère dans une chaîne' => ['$dql = \'SELECT c FROM App\\Cart\\Infrastructure\\Persistence\\CartRecord c\';', true];
        yield 'sa propre table' => ['$c->fetchOne(\'SELECT 1 FROM ordering.purchase\');', false];
        yield 'son propre gabarit, au nom d’un autre contexte' => ['$this->render(\'ordering/cart.html.twig\');', false];
        yield 'son propre gabarit' => ['$this->render(\'ordering/order.html.twig\');', false];
        yield 'un champ de formulaire' => ['$request->getPayload()->get(\'cart\');', false];
        yield 'une colonne au nom proche' => ['$c->fetchOne(\'SELECT cart_id FROM ordering.purchase\');', false];
        yield 'un commentaire' => ['// La table cart.cart_line appartient au Panier.', false];
    }

    #[DataProvider('orderingCode')]
    public function testAForeignNameIsRecognised(string $code, bool $isForeign): void
    {
        self::assertSame($isForeign, [] !== self::foreignNames('Ordering', '<?php '.$code));
    }

    public function testAForeignNameInATemplateIsRecognised(): void
    {
        self::assertSame(['cart/cart.html.twig'], self::namesInTemplate('Ordering', '{{ include("cart/cart.html.twig") }}'));
        // Une page peut afficher un lien ou un formulaire vers un autre contexte : c'est une adresse, pas son code.
        self::assertSame([], self::namesInTemplate('Ordering', '{# cart/cart.html.twig #}{% extends "base.html.twig" %}{{ include("ordering/_content.html.twig") }}{{ path("app_cart") }}'));
    }

    /** @return list<string> ce que les chaînes de ce code nomment chez les autres ; un commentaire n'est pas une chaîne */
    private static function foreignNames(string $context, string $code): array
    {
        $names = [];
        foreach (\PhpToken::tokenize($code) as $token) {
            if ($token->is([\T_CONSTANT_ENCAPSED_STRING, \T_ENCAPSED_AND_WHITESPACE])) {
                preg_match_all('~(?<![\w/])(?:'.self::others($context).')"?\."?[a-z_]\w*~i', stripslashes($token->text), $tables);
                array_push($names, ...$tables[0], ...self::templatesAndClasses($context, $token->text));
            }
        }

        return $names;
    }

    /** @return list<string> */
    private static function namesInTemplate(string $context, string $template): array
    {
        return self::templatesAndClasses($context, (string) preg_replace('/\{#.*?#\}/s', '', $template));
    }

    /** @return list<string> */
    private static function templatesAndClasses(string $context, string $text): array
    {
        $others = self::others($context);
        preg_match_all('~\b(?:'.$others.')/[\w/.-]*\.twig|\bApp\\\\+(?:'.$others.')\\\\+\w+~i', $text, $names);

        return $names[0];
    }

    private static function others(string $context): string
    {
        return implode('|', array_diff(self::CONTEXTS, [$context]));
    }
}
