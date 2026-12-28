<?php

namespace App\Tests\Persistence;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\DriverException;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\ApplicationTester;

/**
 * « composer test » compare déjà la base aux entités. Ici, ce que Doctrine ne contrôle pas.
 */
final class SchemaTest extends KernelTestCase
{
    private const TABLES = [
        'cart.cart', 'cart.cart_line', 'cart.promo_code', 'cart.three_for_two',
        'catalog.product',
        'ordering.purchase', 'ordering.purchase_line',
        // La file n'appartient à aucun contexte.
        'public.messenger_messages',
        'stock.reservation', 'stock.stock_item',
    ];

    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = self::getContainer()->get(Connection::class);
    }

    public function testNoForeignKeyCrossesASchema(): void
    {
        $keys = $this->connection->fetchAllAssociative(<<<'SQL'
            SELECT constraint_name AS name, constraint_schema AS source, unique_constraint_schema AS target
            FROM information_schema.referential_constraints
            SQL);

        // Les lignes d'un panier et celles d'une commande : sans elles, la question n'aurait pas été posée.
        self::assertCount(2, $keys);
        self::assertSame([], array_filter($keys, static fn (array $key): bool => $key['source'] !== $key['target']));
    }

    public function testTheMigrationCanGoDownAndUpAgain(): void
    {
        self::assertSame(self::TABLES, $this->tables());

        $this->migrateTo('first');
        self::assertSame([], $this->tables());
        self::assertSame([], $this->connection->fetchFirstColumn("SELECT schema_name FROM information_schema.schemata WHERE schema_name IN ('cart', 'catalog', 'ordering', 'stock')"));

        $this->migrateTo('latest');
        self::assertSame(self::TABLES, $this->tables());
    }

    /** @return iterable<string, array{string, string}> */
    public static function forbiddenRows(): iterable
    {
        yield 'prix nul' => ['product_cents', "INSERT INTO catalog.product VALUES ('TASSE', 'Tasse', 0)"];
        yield 'prix trop haut' => ['product_cents', "INSERT INTO catalog.product VALUES ('TASSE', 'Tasse', 1000001)"];
        yield 'version nulle' => ['cart_version', 'INSERT INTO cart.cart (id, version) VALUES (gen_random_uuid(), 0)'];
        yield 'onze exemplaires' => ['cart_line_quantity', "WITH new AS (SELECT gen_random_uuid() AS id) INSERT INTO cart.cart_line (cart_id, ref, quantity, position) SELECT id, 'TASSE', 11, 0 FROM new"];
        yield 'plus de la moitié' => ['promo_code_percentage', "INSERT INTO cart.promo_code (code, percentage, minimum_cents, last_day) VALUES ('ABC', 50.01, 0, now())"];
        yield 'minimum négatif' => ['promo_code_minimum', "INSERT INTO cart.promo_code (code, percentage, minimum_cents, last_day) VALUES ('ABC', 10, -1, now())"];
        yield 'seconde offre' => ['three_for_two_only_one', "INSERT INTO cart.three_for_two VALUES (2, '[]')"];
        yield 'total négatif' => ['purchase_total', self::purchase('NULL, NULL, -1')];
        yield 'remise nulle' => ['purchase_discount', self::purchase("'Offre', 0, 1")];
        yield 'remise sans montant' => ['purchase_discount', self::purchase("'Offre', NULL, 1")];
        yield 'remise sans libellé' => ['purchase_discount', self::purchase('NULL, 5, 1')];
        yield 'ligne gratuite' => ['purchase_line_cents', "INSERT INTO ordering.purchase_line (order_id, ref, name, cents, quantity, position) VALUES (gen_random_uuid(), 'TASSE', 'Tasse', 0, 1, 0)"];
        yield 'ligne vide' => ['purchase_line_quantity', "INSERT INTO ordering.purchase_line (order_id, ref, name, cents, quantity, position) VALUES (gen_random_uuid(), 'TASSE', 'Tasse', 1, 0, 0)"];
        yield 'stock négatif' => ['stock_item_available', "INSERT INTO stock.stock_item VALUES ('TASSE', -1)"];
    }

    #[DataProvider('forbiddenRows')]
    public function testAWrongAmountOrQuantityIsRefusedByTheDatabase(string $constraint, string $sql): void
    {
        $this->expectException(DriverException::class);
        $this->expectExceptionMessage("violates check constraint \"$constraint\"");
        $this->connection->executeStatement($sql);
    }

    private static function purchase(string $discountAndTotal): string
    {
        return "INSERT INTO ordering.purchase (id, reference, cart_id, placed_at, status, shortages, discount_label, discount_cents, total_cents) VALUES (gen_random_uuid(), 'C-1', gen_random_uuid(), now(), 'pending', '[]', $discountAndTotal)";
    }

    /** @return list<mixed> */
    private function tables(): array
    {
        return $this->connection->fetchFirstColumn(<<<'SQL'
            SELECT table_schema || '.' || table_name FROM information_schema.tables
            WHERE table_schema IN ('cart', 'catalog', 'ordering', 'public', 'stock') AND table_name <> 'doctrine_migration_versions' ORDER BY table_schema, table_name
            SQL);
    }

    private function migrateTo(string $version): void
    {
        // Un noyau neuf : après une première commande, Doctrine fige ses migrations.
        self::ensureKernelShutdown();
        $application = new Application(self::bootKernel());
        $application->setAutoExit(false);
        $tester = new ApplicationTester($application);

        self::assertSame(0, $tester->run(['command' => 'doctrine:migrations:migrate', 'version' => $version], ['interactive' => false]), $tester->getDisplay());
    }
}
