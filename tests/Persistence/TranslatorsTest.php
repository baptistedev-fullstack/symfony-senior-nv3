<?php

namespace App\Tests\Persistence;

use App\Cart\Infrastructure\Persistence\CartLineRecord;
use App\Cart\Infrastructure\Persistence\CartRecord;
use App\Cart\Infrastructure\Persistence\CartTranslator;
use App\Cart\Infrastructure\Persistence\PromoCodeRecord;
use App\Cart\Infrastructure\Persistence\PromoCodeTranslator;
use App\Cart\Infrastructure\Persistence\ThreeForTwoRecord;
use App\Cart\Infrastructure\Persistence\ThreeForTwoTranslator;
use App\Catalog\Infrastructure\Persistence\ProductRecord;
use App\Catalog\Infrastructure\Persistence\ProductTranslator;
use App\Ordering\Domain\OrderStatus;
use App\Ordering\Infrastructure\Persistence\OrderLineRecord;
use App\Ordering\Infrastructure\Persistence\OrderRecord;
use App\Ordering\Infrastructure\Persistence\OrderTranslator;
use App\Stock\Domain\ReservationStatus;
use App\Stock\Infrastructure\Persistence\ReservationRecord;
use App\Stock\Infrastructure\Persistence\ReservationTranslator;
use App\Stock\Infrastructure\Persistence\StockItemRecord;
use App\Stock\Infrastructure\Persistence\StockItemTranslator;
use App\Tests\Support\SourceClasses;
use BcMath\Number;
use Doctrine\Common\Collections\Collection;
use PHPUnit\Framework\TestCase;

final class TranslatorsTest extends TestCase
{
    /**
     * Une propriété ajoutée à une entité, mais oubliée ici ou dans son traducteur, fait échouer ce test.
     */
    public function testEveryRecordPropertyIsTranslated(): void
    {
        $translators = $records = [];
        foreach (self::pairs() as [$translator, $source, $target]) {
            $translators[] = $translator::class;
            $expected = self::values($source, $records);
            foreach (self::values($target, $records) as $property => $value) {
                self::assertNotEquals($expected[$property], $value, "$property : deux valeurs différentes sont nécessaires.");
            }

            $domain = (new \ReflectionMethod($translator, 'toDomain'))->invoke($translator, $source);
            (new \ReflectionMethod($translator, 'copy'))->invoke($translator, $domain, $target);

            self::assertEquals($expected, self::values($target, $records));
        }

        // Aucun traducteur ni aucune entité du projet n'est oublié par ce test.
        $classes = array_keys(SourceClasses::under('*/Infrastructure/Persistence'));
        self::assertEqualsCanonicalizing(array_values((array) preg_grep('/Translator$/', $classes)), $translators);
        self::assertEqualsCanonicalizing(array_values((array) preg_grep('/Record$/', $classes)), array_keys($records));
    }

    /** @return iterable<array{object, object, object}> un traducteur et deux entités dont aucune valeur n'est commune */
    private static function pairs(): iterable
    {
        yield [
            new ProductTranslator(),
            self::fill(new ProductRecord(), ['ref' => 'TASSE', 'name' => 'Tasse', 'cents' => 800]),
            self::fill(new ProductRecord(), ['ref' => 'BOL', 'name' => 'Bol', 'cents' => 500]),
        ];
        yield [
            new CartTranslator(),
            self::cart(['id' => 'a', 'code' => 'BIENVENUE', 'version' => 4], ['ref' => 'TASSE', 'quantity' => 2, 'position' => 0]),
            self::cart(['id' => 'b', 'code' => null, 'version' => 1], ['ref' => 'BOL', 'quantity' => 1, 'position' => 5]),
        ];
        yield [
            new PromoCodeTranslator(),
            self::fill(new PromoCodeRecord(), ['code' => 'BIENVENUE', 'percentage' => new Number('7.5'), 'minimumCents' => 5000, 'lastDay' => self::day('2027-06-30')]),
            self::fill(new PromoCodeRecord(), ['code' => 'ANCIEN', 'percentage' => new Number('10'), 'minimumCents' => 0, 'lastDay' => self::day('2020-02-29')]),
        ];
        yield [
            new ThreeForTwoTranslator(),
            self::fill(new ThreeForTwoRecord(), ['refs' => ['TASSE', 'BOL']]),
            self::fill(new ThreeForTwoRecord(), ['refs' => ['THEIERE']]),
        ];
        yield [
            new OrderTranslator(),
            self::order(
                ['id' => 'a', 'reference' => 'C-A', 'cartId' => 'c', 'placedAt' => self::day('2026-12-28'), 'discountLabel' => 'Offre', 'discountCents' => 100, 'totalCents' => 1500, 'status' => OrderStatus::Refused, 'shortages' => [['ref' => 'TASSE', 'wanted' => 2, 'available' => 1]]],
                ['ref' => 'TASSE', 'name' => 'Tasse', 'cents' => 800, 'quantity' => 2, 'position' => 0],
            ),
            self::order(['id' => 'b', 'reference' => 'C-B', 'cartId' => 'd', 'placedAt' => self::day('2026-12-29'), 'discountLabel' => null, 'discountCents' => null, 'totalCents' => 1, 'status' => OrderStatus::Pending, 'shortages' => []]),
        ];
        yield [
            new StockItemTranslator(),
            self::fill(new StockItemRecord(), ['ref' => 'TASSE', 'available' => 5]),
            self::fill(new StockItemRecord(), ['ref' => 'BOL', 'available' => 0]),
        ];
        yield [
            new ReservationTranslator(),
            self::fill(new ReservationRecord(), ['orderId' => 'a', 'quantities' => ['TASSE' => 2], 'status' => ReservationStatus::Refused, 'shortages' => [['ref' => 'TASSE', 'wanted' => 2, 'available' => 1]]]),
            self::fill(new ReservationRecord(), ['orderId' => 'b', 'quantities' => ['BOL' => 1], 'status' => ReservationStatus::Accepted, 'shortages' => []]),
        ];
    }

    /**
     * Les valeurs d'une entité, lignes comprises. Le lien d'une ligne vers son parent est contrôlé, pas suivi.
     *
     * @param array<class-string, true> $seen les classes rencontrées
     *
     * @return array<string, mixed>
     */
    private static function values(object $record, array &$seen, ?object $parent = null): array
    {
        $seen[$record::class] = true;
        $values = [];
        foreach ((new \ReflectionClass($record))->getProperties() as $property) {
            // Toujours 1 : la table n'a qu'une ligne.
            if ($record instanceof ThreeForTwoRecord && 'id' === $property->getName()) {
                continue;
            }
            $value = $property->getValue($record);
            if ($value instanceof Collection) {
                $lines = [];
                foreach ($value as $ref => $line) {
                    $lines[$ref] = self::values($line, $seen, $record);
                }
                $value = $lines;
            } elseif (null !== $parent && \is_object($value)) {
                self::assertSame($parent, $value);
                continue;
            }
            $values[$record::class.'::'.$property->getName()] = $value;
        }

        return $values;
    }

    /**
     * @template T of object
     *
     * @param T                    $record
     * @param array<string, mixed> $values
     *
     * @return T
     */
    private static function fill(object $record, array $values): object
    {
        foreach ($values as $property => $value) {
            (new \ReflectionProperty($record, $property))->setValue($record, $value);
        }

        return $record;
    }

    /**
     * @param array<string, mixed>                   $values
     * @param array{ref: string, ...<string, mixed>} $line
     */
    private static function cart(array $values, array $line): CartRecord
    {
        $cart = self::fill(new CartRecord(), $values);
        $cart->lines->set($line['ref'], self::fill(new CartLineRecord(), ['cart' => $cart, ...$line]));

        return $cart;
    }

    /**
     * @param array<string, mixed>                    $values
     * @param ?array{ref: string, ...<string, mixed>} $line
     */
    private static function order(array $values, ?array $line = null): OrderRecord
    {
        $order = self::fill(new OrderRecord(), $values);
        if (null !== $line) {
            $order->lines->set($line['ref'], self::fill(new OrderLineRecord(), ['order' => $order, ...$line]));
        }

        return $order;
    }

    private static function day(string $day): \DateTimeImmutable
    {
        return new \DateTimeImmutable($day, new \DateTimeZone('UTC'));
    }
}
