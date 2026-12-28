<?php

namespace App\Tests\Messaging;

use App\Ordering\Application\OrderEvents;
use App\Ordering\Contract\OrderCancelled;
use App\Ordering\Contract\OrderPlaced;
use App\Ordering\Domain\Event\OrderWasCancelled;
use App\Ordering\Domain\Event\OrderWasPlaced;
use App\Ordering\Domain\OrderLine;
use App\Shared\Money;
use App\Stock\Application\StockEvents;
use App\Stock\Contract\StockRefused;
use App\Stock\Contract\StockReserved;
use App\Stock\Domain\Event\StockWasRefused;
use App\Stock\Domain\Event\StockWasReserved;
use App\Stock\Domain\Shortage;
use App\Tests\Support\DrainsQueue;
use App\Tests\Support\SourceClasses;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * D'un événement de domaine au message qui attend dans la file.
 */
final class PublishedEventsTest extends KernelTestCase
{
    use DrainsQueue;

    private const ORDER = '0192f000-0000-7000-8000-000000000001';

    /**
     * Un événement ajouté au métier sans sa traduction fait échouer ce test.
     */
    public function testEveryDomainEventIsPublished(): void
    {
        $published = $this->publishOneOfEach();

        self::assertEqualsCanonicalizing(array_keys(SourceClasses::under('*/Domain/Event')), $published);
        self::assertEquals([
            new OrderPlaced(self::ORDER, ['TASSE' => 2, 'ASSIETTE' => 1]),
            new OrderCancelled(self::ORDER),
            new StockReserved(self::ORDER),
            new StockRefused(self::ORDER, [['ref' => 'TASSE', 'wanted' => 2, 'available' => 1]]),
        ], self::queued());
    }

    /**
     * Un message peut attendre pendant une mise en production : renommer une classe du métier ne doit pas le perdre.
     */
    public function testMessagesHoldOnlyPlainValues(): void
    {
        $this->publishOneOfEach();

        $stored = self::getContainer()->get(Connection::class)->fetchFirstColumn('SELECT body || headers FROM messenger_messages ORDER BY id');

        self::assertCount(4, $stored);
        preg_match_all('/App\\\\[\w\\\\]+/', stripslashes(implode("\n", $stored)), $classes);
        self::assertSame([OrderPlaced::class, OrderCancelled::class, StockReserved::class, StockRefused::class], array_values(array_unique($classes[0])));
    }

    /**
     * @param class-string<OrderEvents|StockEvents> $port
     */
    #[TestWith([OrderEvents::class])]
    #[TestWith([StockEvents::class])]
    public function testAnUnknownEventIsNeverLostInSilence(string $port): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('stdClass');

        $events = self::getContainer()->get($port);
        \assert($events instanceof OrderEvents || $events instanceof StockEvents);
        $events->publish(new \stdClass());
    }

    /**
     * @return list<class-string> les événements de domaine publiés
     */
    private function publishOneOfEach(): array
    {
        $price = Money::ofCents(800);
        $ordering = [
            new OrderWasPlaced(self::ORDER, [new OrderLine('TASSE', 'Tasse', $price, 2), new OrderLine('ASSIETTE', 'Assiette', $price, 1)]),
            new OrderWasCancelled(self::ORDER),
        ];
        $stock = [new StockWasReserved(self::ORDER), new StockWasRefused(self::ORDER, [new Shortage('TASSE', 2, 1)])];
        self::getContainer()->get(OrderEvents::class)->publish(...$ordering);
        self::getContainer()->get(StockEvents::class)->publish(...$stock);

        return array_map(static fn (object $event): string => $event::class, [...$ordering, ...$stock]);
    }
}
