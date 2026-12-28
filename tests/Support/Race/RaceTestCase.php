<?php

namespace App\Tests\Support\Race;

use App\Tests\Support\Ports;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Les autres processus ne voient que ce qui est vraiment enregistré : pas de transaction de test ici,
 * donc un nettoyage à la main. Chaque classe porte l'attribut SkipDatabaseRollback.
 *
 * Le test tient lui-même un verrou jusqu'à ce que les autres processus attendent : la course est réelle à chaque fois.
 */
abstract class RaceTestCase extends KernelTestCase
{
    protected Connection $connection;
    protected Ports $ports;

    /** @var list<Person|Worker> */
    private array $processes = [];

    protected function setUp(): void
    {
        $this->connection = self::getContainer()->get(Connection::class);
        $this->ports = self::getContainer()->get(Ports::class);
        // Un essai tué en pleine course a pu laisser des lignes.
        $this->removeEverything();
    }

    protected function tearDown(): void
    {
        foreach ($this->processes as $process) {
            $process->stop();
        }
        if ($this->connection->isTransactionActive()) {
            $this->connection->rollBack();
        }
        $this->removeEverything();
        $this->connection->close();

        parent::tearDown();
    }

    protected function startAPerson(string ...$action): Person
    {
        return $this->processes[] = new Person($this->nextName(), ...$action);
    }

    protected function startAWorker(int $messages = 1): Worker
    {
        return $this->processes[] = new Worker($this->nextName(), $messages);
    }

    /**
     * PostgreSQL dit lui-même quand la connexion de ce processus attend un verrou.
     */
    protected function waitUntilBlocked(Person|Worker ...$processes): void
    {
        foreach ($processes as $process) {
            $deadline = microtime(true) + 10;
            while (!$this->isBlocked($process)) {
                if (!$process->isRunning() || microtime(true) > $deadline) {
                    self::fail('Le processus n’a pas attendu : la course n’a pas eu lieu. '.$process->errors());
                }
                usleep(5_000);
            }
        }
    }

    private function isBlocked(Person|Worker $process): bool
    {
        // Dans une transaction, PostgreSQL garde sinon la première liste de connexions qu'il a lue.
        $this->connection->executeQuery('SELECT pg_stat_clear_snapshot()');

        return false !== $this->connection->fetchOne(<<<'SQL'
            SELECT 1 FROM pg_stat_activity
            WHERE application_name = ? AND wait_event_type = 'Lock' AND cardinality(pg_blocking_pids(pid)) > 0
            SQL, [$process->name]);
    }

    private function nextName(): string
    {
        return 'course-'.getmypid().'-'.\count($this->processes);
    }

    /**
     * Hors des transactions de test, la base de test est vide : tout ce qui s'y trouve vient d'ici.
     */
    private function removeEverything(): void
    {
        $this->connection->executeStatement('TRUNCATE cart.cart, cart.cart_line, cart.promo_code, cart.three_for_two, catalog.product, ordering.purchase, ordering.purchase_line, stock.reservation, stock.stock_item, messenger_messages');
    }
}
