<?php

namespace App\Tests\Architecture;

use App\Tests\Support\SourceClasses;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pages, commandes et handlers lisent l'entrée et appellent les cas d'usage : ni dépôt, ni connexion, ni entité.
 */
final class EntryPointsTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function entryPoints(): iterable
    {
        foreach (SourceClasses::under() as $class => $file) {
            if (preg_match('/\\\\(Web|Console)\\\\/', $class) || str_contains((string) file_get_contents($file), '#[AsMessageHandler]')) {
                yield substr($class, \strlen('App\\')) => [$file];
            }
        }
    }

    #[DataProvider('entryPoints')]
    public function testAnEntryPointOnlyGoesThroughTheUseCases(string $file): void
    {
        $code = (string) file_get_contents($file);

        self::assertDoesNotMatchRegularExpression(
            '/Application\\\\(Products|Carts|Promotions|Orders|StockItems|Reservations)\b|Infrastructure\\\\Persistence|\wRecord\b|Doctrine\\\\(ORM|Persistence)/',
            $code,
        );
        // Une seule exception lit la base elle-même : le contrôle « prêt » demande si elle répond.
        if (!str_ends_with($file, 'Web/HealthController.php')) {
            self::assertDoesNotMatchRegularExpression('/Doctrine\\\\DBAL/', $code);
        }
    }

    public function testEveryKindOfEntryPointIsRead(): void
    {
        $names = array_keys(iterator_to_array(self::entryPoints()));

        self::assertSame([], array_diff([
            'Catalog\\Infrastructure\\Web\\ProductController',
            'Cart\\Infrastructure\\Web\\CartController',
            'Ordering\\Infrastructure\\Web\\OrderController',
            'Platform\\Console\\InstallShopCommand',
            'Stock\\Infrastructure\\Console\\ReceiveStockCommand',
            'Stock\\Infrastructure\\Messaging\\ReserveOnOrderPlaced',
            'Ordering\\Infrastructure\\Messaging\\ApplyStockAnswerHandler',
        ], $names));
    }
}
