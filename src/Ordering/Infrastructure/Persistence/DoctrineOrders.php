<?php

namespace App\Ordering\Infrastructure\Persistence;

use App\Ordering\Application\Orders;
use App\Ordering\Domain\Order;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\TransactionRequiredException;

final readonly class DoctrineOrders implements Orders
{
    public function __construct(
        private EntityManagerInterface $manager,
        private OrderTranslator $translator,
    ) {
    }

    public function ofCart(string $cartId): ?Order
    {
        $connection = $this->manager->getConnection();
        // Hors transaction, PostgreSQL rendrait ce verrou aussitôt, sans rien dire.
        if (!$connection->isTransactionActive()) {
            throw TransactionRequiredException::transactionRequired();
        }
        // Un verrou sur l'identifiant : tant que la commande n'existe pas, il n'y a aucune ligne à verrouiller.
        // La lecture est une autre requête : dans la même, elle daterait d'avant l'attente.
        $connection->executeStatement('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$cartId]);

        return $this->read('cartId', $cartId);
    }

    public function byReference(string $reference): ?Order
    {
        return $this->read('reference', $reference);
    }

    public function getForChange(string $id): ?Order
    {
        $this->manager->find(OrderRecord::class, $id, LockMode::PESSIMISTIC_WRITE);

        return $this->read('id', $id);
    }

    public function add(Order $order): void
    {
        $record = new OrderRecord();
        $this->translator->copy($order, $record);
        $this->manager->persist($record);
        $this->manager->flush();
    }

    public function save(Order $order): void
    {
        $record = $this->manager->find(OrderRecord::class, $order->id)
            ?? throw new \LogicException("La commande {$order->reference} n'existe pas.");
        $this->translator->copy($order, $record);
        $this->manager->flush();
    }

    /**
     * La commande et ses lignes en une requête. HINT_REFRESH remplace ce que Doctrine a déjà en mémoire.
     *
     * @param 'id'|'reference'|'cartId' $field
     */
    private function read(string $field, string $value): ?Order
    {
        /** @var ?OrderRecord $record */
        $record = $this->manager
            ->createQuery('SELECT purchase, line FROM '.OrderRecord::class." purchase LEFT JOIN purchase.lines line WHERE purchase.$field = :value ORDER BY line.position")
            ->setParameter('value', $value)
            ->setHint(Query::HINT_REFRESH, true)
            ->getOneOrNullResult();

        return null === $record ? null : $this->translator->toDomain($record);
    }
}
