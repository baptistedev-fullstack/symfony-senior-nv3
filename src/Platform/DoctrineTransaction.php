<?php

namespace App\Platform;

use App\Shared\Transaction;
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
        try {
            return $this->manager->getConnection()->transactional(function () use ($work): mixed {
                $result = $work();
                $this->manager->flush();

                return $result;
            });
        } finally {
            // Les verrous sont rendus : ce qui reste en mémoire peut être annulé ou périmé.
            $this->manager->clear();
        }
    }
}
