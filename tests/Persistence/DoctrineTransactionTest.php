<?php

namespace App\Tests\Persistence;

use App\Platform\DoctrineTransaction;
use App\Stock\Application\Refusal\UnknownItem;
use App\Stock\Domain\StockItem;
use App\Stock\Infrastructure\Persistence\StockItemRecord;
use App\Tests\Support\Ports;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception as DBALException;
use Doctrine\DBAL\Exception\DriverException;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class DoctrineTransactionTest extends KernelTestCase
{
    private Ports $ports;
    private EntityManagerInterface $manager;

    protected function setUp(): void
    {
        $this->ports = self::getContainer()->get(Ports::class);
        $this->manager = self::getContainer()->get(EntityManagerInterface::class);
        $this->ports->transaction->run(fn () => $this->ports->stockItems->add(StockItem::open('TASSE', 5)));
    }

    /**
     * En production, un même processus sert plusieurs pages, et une page affiche encore le panier après un refus.
     */
    public function testTheSameProcessStillSavesAfterARefusal(): void
    {
        $this->refuse(fn () => ($this->ports->receiveStock)('ABSENT', 1));

        self::assertTrue($this->manager->isOpen());
        ($this->ports->receiveStock)('TASSE', 2);
        self::assertSame(7, $this->available());
    }

    /** Ni ce qui était écrit, ni ce que Doctrine allait écrire. */
    public function testARefusalLeavesNothingBehind(): void
    {
        $this->refuse(fn () => $this->ports->transaction->run(function (): void {
            $this->ports->stockItems->add(StockItem::open('BOL', 1));
            $this->record()->available = 99;

            throw new UnknownItem();
        }));

        $this->ports->transaction->run(static fn () => null);

        self::assertSame(['TASSE' => 5], $this->stock());
    }

    public function testWhatDoctrineStillHoldsIsWrittenBeforeTheCommit(): void
    {
        $this->ports->transaction->run(function (): void {
            $this->record()->available = 3;
        });

        self::assertSame(['TASSE' => 3], $this->stock());
    }

    /** Comme dans un handler : le bus ouvre déjà une transaction. */
    public function testARefusalInsideAnotherTransactionUndoesOnlyItsOwnPart(): void
    {
        $result = $this->ports->transaction->run(function (): string {
            ($this->ports->receiveStock)('TASSE', 1);
            $this->refuse(fn () => $this->ports->transaction->run(function (): void {
                ($this->ports->receiveStock)('TASSE', 10);

                throw new UnknownItem();
            }));
            ($this->ports->receiveStock)('TASSE', 1);

            return 'fini';
        });

        self::assertSame('fini', $result);
        self::assertSame(['TASSE' => 7], $this->stock());
    }

    /** Modifié ou ajouté, mais pas encore écrit quand l'imbriquée commence. */
    public function testARefusalInsideKeepsWhatTheOuterTransactionHadNotYetWritten(): void
    {
        $this->ports->transaction->run(function (): void {
            $this->record()->available = 6;
            $bowl = new StockItemRecord();
            $bowl->ref = 'BOL';
            $bowl->available = 1;
            $this->manager->persist($bowl);

            $this->refuse(fn () => $this->ports->transaction->run(function (): void {
                $this->record()->available = 99;

                throw new UnknownItem();
            }));
            // Rechargée, comme le contrat le demande : le changement refusé n'est plus en mémoire.
            self::assertSame(6, $this->record()->available);
        });

        self::assertSame(['BOL' => 1, 'TASSE' => 6], $this->stock());
    }

    public function testTheOuterTransactionKeepsItsEntitiesAfterAnInnerSuccess(): void
    {
        $this->ports->transaction->run(function (): void {
            $record = $this->record();
            ($this->ports->receiveStock)('TASSE', 1);
            self::assertSame(6, $record->available);
            $record->available = 3;
        });

        self::assertSame(['TASSE' => 3], $this->stock());
    }

    /** PostgreSQL répond alors ROLLBACK au COMMIT, et PDO n'en dit rien. */
    public function testAnSqlErrorHiddenByTheWorkIsNotASuccess(): void
    {
        $connection = $this->realConnection();
        $transaction = $this->transactionOn($connection);

        try {
            $transaction->run(function () use ($connection): void {
                $connection->executeStatement('INSERT INTO trial VALUES (1)');
                $this->hideAnSqlError($connection);
            });
            self::fail('Succès annoncé, lignes gardées : '.$connection->fetchOne('SELECT count(*) FROM trial'));
        } catch (DriverException $error) {
            self::assertSame('25P02', $error->getSQLState());
        }

        $transaction->run(static fn () => $connection->executeStatement('INSERT INTO trial VALUES (2)'));
        self::assertSame([2], $connection->fetchFirstColumn('SELECT id FROM trial'));
    }

    public function testAnSqlErrorHiddenInsideUndoesOnlyItsOwnPart(): void
    {
        $connection = $this->realConnection();
        $transaction = $this->transactionOn($connection);

        $transaction->run(function () use ($connection, $transaction): void {
            $connection->executeStatement('INSERT INTO trial VALUES (1)');
            try {
                $transaction->run(function () use ($connection): void {
                    $connection->executeStatement('INSERT INTO trial VALUES (2)');
                    $this->hideAnSqlError($connection);
                });
                self::fail('L’imbriquée devait échouer.');
            } catch (DriverException $error) {
                self::assertSame('25P02', $error->getSQLState());
            }
            self::assertSame(1, $connection->getTransactionNestingLevel());
            $connection->executeStatement('INSERT INTO trial VALUES (3)');
        });

        self::assertSame([1, 3], $connection->fetchFirstColumn('SELECT id FROM trial ORDER BY id'));
    }

    /** Le point de reprise échoue aussi. Un même processus sert plusieurs pages : la suivante ne doit pas en hériter. */
    public function testTheSameProcessStillSavesAfterAHiddenSqlErrorThenAnInnerTransaction(): void
    {
        $connection = $this->realConnection();
        $transaction = $this->transactionOn($connection);

        try {
            $transaction->run(function () use ($connection, $transaction): void {
                $this->hideAnSqlError($connection);
                $transaction->run(static fn () => null);
            });
            self::fail('L’imbriquée devait échouer.');
        } catch (DriverException $error) {
        }

        self::assertFalse($connection->isTransactionActive());
        self::assertSame(1, $transaction->run(static fn () => $connection->fetchOne('SELECT 1')));
        // L'erreur du point de reprise, et non celle de son annulation.
        self::assertSame('25P02', $error->getSQLState());
    }

    /** Si l'imbriquée fermait la connexion, Doctrine en rouvrirait une, et cet ajout serait gardé seul. */
    public function testNothingIsSavedAfterAHiddenSqlErrorThenAFailedInnerTransaction(): void
    {
        $connection = $this->realConnection();
        $transaction = $this->transactionOn($connection);

        try {
            $transaction->run(function () use ($connection, $transaction): void {
                $this->hideAnSqlError($connection);
                try {
                    $transaction->run(static fn () => null);
                    self::fail('L’imbriquée devait échouer.');
                } catch (DriverException) {
                }
                // Une vraie table : la temporaire n'existe pas dans une autre connexion.
                $connection->executeStatement("INSERT INTO stock.stock_item (ref, available) VALUES ('BOL', 1)");
            });
            self::fail('L’extérieure devait échouer.');
        } catch (DriverException|\LogicException $error) {
            self::assertSame(['TASSE' => 5], $this->stock());
            self::assertInstanceOf(DriverException::class, $error);
            self::assertSame('25P02', $error->getSQLState());
        } finally {
            // Hors de la transaction de test, un ajout gardé par erreur resterait dans la base.
            $connection->executeStatement("DELETE FROM stock.stock_item WHERE ref = 'BOL'");
        }
    }

    /** Le COMMIT ne finirait que la dernière ouverte. */
    public function testATransactionLeftOpenByTheWorkIsNotASuccess(): void
    {
        $connection = $this->realConnection();
        $transaction = $this->transactionOn($connection);

        try {
            $transaction->run(static function () use ($connection): void {
                $connection->executeStatement('INSERT INTO trial VALUES (1)');
                $connection->beginTransaction();
            });
            self::fail('Succès annoncé, transactions encore ouvertes : '.$connection->getTransactionNestingLevel());
        } catch (\LogicException $error) {
            self::assertStringContainsString('transactions', $error->getMessage());
        }

        self::assertFalse($connection->isTransactionActive());
        self::assertSame([], $connection->fetchFirstColumn('SELECT id FROM trial'));
    }

    private function record(): StockItemRecord
    {
        return $this->manager->find(StockItemRecord::class, 'TASSE') ?? throw new \LogicException();
    }

    /**
     * Hors de la transaction de test : là, le COMMIT serait remplacé par la fin d'un point de reprise, qui n'a pas le même effet.
     * La table disparaît avec la connexion.
     */
    private function realConnection(): Connection
    {
        $connection = DriverManager::getConnection($this->manager->getConnection()->getParams());
        $connection->executeStatement('CREATE TEMPORARY TABLE trial (id INT PRIMARY KEY)');

        return $connection;
    }

    private function transactionOn(Connection $connection): DoctrineTransaction
    {
        return new DoctrineTransaction(new EntityManager($connection, $this->manager->getConfiguration()));
    }

    private function hideAnSqlError(Connection $connection): void
    {
        try {
            $connection->executeStatement('INSERT INTO trial VALUES (1), (1)');
            self::fail('Le doublon devait être refusé.');
        } catch (DBALException) {
        }
    }

    /**
     * @param \Closure(): mixed $action
     */
    private function refuse(\Closure $action): void
    {
        try {
            $action();
        } catch (UnknownItem) {
            return;
        }
        self::fail('UnknownItem attendu');
    }

    private function available(): int
    {
        return $this->ports->transaction->run(fn (): int => $this->ports->stockItems->getForChange(['TASSE'])['TASSE']->available());
    }

    /** @return array<mixed> */
    private function stock(): array
    {
        return $this->manager->getConnection()->fetchAllKeyValue('SELECT ref, available FROM stock.stock_item ORDER BY ref');
    }
}
