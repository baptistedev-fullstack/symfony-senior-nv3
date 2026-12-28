<?php

namespace App\Tests\Messaging;

use App\Ordering\Domain\Order;
use App\Ordering\Domain\OrderStatus;
use App\Tests\Support\BuysInShop;
use App\Tests\Support\DrainsQueue;
use App\Tests\Support\Race\RaceTestCase;
use App\Tests\Support\ShopState;
use DAMA\DoctrineTestBundle\PHPUnit\SkipDatabaseRollback;

/**
 * De vrais workers, chacun dans son processus.
 */
#[SkipDatabaseRollback]
final class LastItemRaceTest extends RaceTestCase
{
    use BuysInShop;
    use DrainsQueue;

    public function testTwoWorkersOnTheLastItem(): void
    {
        self::openShop(['TASSE' => 1]);
        $orders = [self::order(['TASSE' => 1]), self::order(['TASSE' => 1])];

        $this->connection->beginTransaction();
        $this->lockItem('TASSE');
        $workers = [$this->startAWorker(), $this->startAWorker()];
        $this->waitUntilBlocked(...$workers);
        $this->connection->commit();
        foreach ($workers as $worker) {
            $worker->finish();
        }
        self::drain();

        $statuses = array_map(static fn (Order $order): OrderStatus => self::reload($order)->status(), $orders);
        self::assertEqualsCanonicalizing([OrderStatus::Confirmed, OrderStatus::Refused], $statuses);
        self::assertSame(['TASSE' => 0], $this->state()->stock);
        self::assertSame(0, $this->state()->messages);
    }

    /**
     * Le premier worker attend l'assiette en tête de file. Sans tri, le second prendrait la tasse et attendrait
     * l'assiette derrière lui : le premier, une fois servi, voudrait la tasse, et chacun tiendrait ce que l'autre attend.
     */
    public function testOppositeOrdersDoNotDeadlock(): void
    {
        self::openShop(['ASSIETTE' => 5, 'TASSE' => 5]);
        $second = self::fillACart(['TASSE' => 1, 'ASSIETTE' => 1]);
        self::order(['ASSIETTE' => 1, 'TASSE' => 1]);

        $this->connection->beginTransaction();
        $this->lockItem('ASSIETTE');
        $workers = [$this->startAWorker()];
        $this->waitUntilBlocked($workers[0]);
        // Commandé seulement maintenant, depuis un autre processus : le premier worker ne peut pas prendre ce message.
        $this->startAPerson('order', ...array_map(strval(...), $second))->answer();
        $workers[] = $this->startAWorker();
        $this->waitUntilBlocked(...$workers);
        $this->connection->commit();
        $said = $workers[0]->finish().$workers[1]->finish();

        self::assertStringNotContainsString('deadlock detected', $said);
        // Dès le premier essai : une nouvelle tentative cacherait l'interblocage.
        self::assertEquals(new ShopState(['pending', 'pending'], ['accepted', 'accepted'], ['ASSIETTE' => 3, 'TASSE' => 3], messages: 2), $this->state());
        self::drain();
        self::assertSame(['confirmed', 'confirmed'], $this->state()->orders);
    }

    /**
     * Le second attend l'article, puis voit la réservation du premier : ni erreur, ni nouvelle tentative.
     */
    public function testTwoWorkersOnTheSameOrder(): void
    {
        self::openShop(['TASSE' => 5]);
        self::order(['TASSE' => 2]);
        $this->sendTheQueueTwice();

        $this->connection->beginTransaction();
        $this->lockItem('TASSE');
        $workers = [$this->startAWorker(), $this->startAWorker()];
        $this->waitUntilBlocked(...$workers);
        $this->connection->commit();

        foreach ($workers as $worker) {
            self::assertStringContainsString('was handled successfully', $worker->finish());
        }
        // Un seul message reste : la réponse, envoyée une fois.
        self::assertEquals(new ShopState(['pending'], ['accepted'], ['TASSE' => 3], messages: 1), $this->state());
        self::drain();
        self::assertEquals(new ShopState(['confirmed'], ['accepted'], ['TASSE' => 3], messages: 0), $this->state());
    }

    /**
     * Le même message, reçu deux fois en même temps, sans aucun article à verrouiller : la clé unique refuse le second.
     * Doctrine ferme alors son EntityManager, et le worker concerné doit encore savoir enregistrer.
     */
    public function testAWorkerStillWorksAfterASqlError(): void
    {
        self::openShop(['TASSE' => 5, 'BOL' => null]);
        self::order(['BOL' => 1]);
        $carts = [self::fillACart(['TASSE' => 1]), self::fillACart(['TASSE' => 1])];
        $this->sendTheQueueTwice();

        $this->connection->beginTransaction();
        // Laisse chercher la réservation, mais pas l'ajouter.
        $this->connection->executeStatement('LOCK TABLE stock.reservation IN SHARE MODE');
        $workers = [$this->startAWorker(messages: 2), $this->startAWorker(messages: 2)];
        $this->waitUntilBlocked(...$workers);
        // Le second message de chaque worker.
        foreach ($carts as $cart) {
            $this->startAPerson('order', ...array_map(strval(...), $cart))->answer();
        }
        $this->connection->commit();
        $said = [$workers[0]->finish(), $workers[1]->finish()];

        // Un seul a échoué, et c'est lui qui a ensuite réussi : l'autre a réussi deux fois.
        $outcomes = array_map(static fn (string $output): string => \sprintf(
            '%d échec, %d réussite',
            substr_count($output, 'Error thrown while handling message'),
            substr_count($output, 'was handled successfully'),
        ), $said);
        self::assertEqualsCanonicalizing(['1 échec, 1 réussite', '0 échec, 2 réussite'], $outcomes, implode("\n", $said));
        self::assertStringContainsString('Unique violation', implode("\n", $said));
        self::assertSame(['TASSE' => 3], $this->state()->stock);

        self::drainRetries();
        self::assertEquals(new ShopState(['refused', 'confirmed', 'confirmed'], ['refused', 'accepted', 'accepted'], ['TASSE' => 3], messages: 0), $this->state());
    }

    private function sendTheQueueTwice(): void
    {
        $this->connection->executeStatement('INSERT INTO messenger_messages (body, headers, queue_name, created_at, available_at) SELECT body, headers, queue_name, created_at, available_at FROM messenger_messages');
    }

    private function lockItem(string $ref): void
    {
        $this->connection->executeStatement('SELECT ref FROM stock.stock_item WHERE ref = ? FOR UPDATE', [$ref]);
    }

    private function state(): ShopState
    {
        return ShopState::read($this->connection);
    }
}
