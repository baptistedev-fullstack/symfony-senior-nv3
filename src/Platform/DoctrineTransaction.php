<?php

namespace App\Platform;

use App\Shared\Transaction;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DBALException;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Une transaction DBAL, et non wrapInTransaction() : celle-ci ferme l'EntityManager à la moindre exception, alors
 * qu'après un refus métier la même requête doit encore pouvoir lire et enregistrer.
 *
 * Dans une autre transaction, celle-ci devient un point de reprise (savepoint).
 * Après une erreur SQL, l'EntityManager reste fermé jusqu'à la remise à zéro des services, entre deux requêtes ou messages.
 */
final readonly class DoctrineTransaction implements Transaction
{
    public function __construct(private EntityManagerInterface $manager)
    {
    }

    public function run(callable $work): mixed
    {
        $connection = $this->manager->getConnection();
        $outerLevel = $connection->getTransactionNestingLevel();
        if ($outerLevel > 0) {
            // Ce qui attend appartient à la transaction en cours : un refus dans celle-ci ne doit pas l'emporter.
            $this->manager->flush();
        }

        $done = false;
        try {
            $connection->beginTransaction();
            $result = $work();
            $this->manager->flush();
            if ($outerLevel + 1 !== $connection->getTransactionNestingLevel()) {
                // Le COMMIT ne finirait que la dernière ouverte, et le travail serait perdu sans erreur.
                throw new \LogicException('Le travail n’a pas fini les transactions qu’il a ouvertes, ou a fini celle-ci, ou la connexion a été perdue.');
            }
            // Après une erreur SQL cachée par le travail, PostgreSQL annule tout au COMMIT, et PDO n'en dit rien. Cette requête échoue.
            $connection->executeStatement('SELECT 1');
            $connection->commit();
            $done = true;

            return $result;
        } finally {
            if (!$done) {
                $this->undo($connection, $outerLevel);
            }
            // Après un refus, ce qui reste en mémoire est annulé. À la fin, les verrous sont rendus, et il peut être périmé.
            // Après une imbriquée réussie, l'extérieure continue avec ses entités.
            if (!$done || 0 === $outerLevel) {
                $this->manager->clear();
            }
        }
    }

    /**
     * Revient au niveau d'avant. Pas Connection::transactional() : après un COMMIT refusé, elle annule un niveau de trop, et son
     * erreur cache la vraie.
     */
    private function undo(Connection $connection, int $outerLevel): void
    {
        try {
            while ($connection->getTransactionNestingLevel() > $outerLevel) {
                $connection->rollBack();
            }
        } catch (DBALException) {
            // L'erreur du travail remonte, pas celle-ci. Seule l'extérieure ferme la connexion, ce qui annule tout : avant sa
            // fin, Doctrine en rouvrirait une, et la suite du travail serait gardée sans elle.
            // Dans un handler, l'extérieure est celle de Messenger, qui ne ferme rien : le worker s'arrête alors sur une erreur, et
            // Docker le relance.
            if (0 === $outerLevel) {
                $connection->close();
            }
        }
    }
}
