<?php

namespace App\Cart\Infrastructure\Persistence;

use App\Cart\Application\Carts;
use App\Cart\Domain\Cart;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;

final readonly class DoctrineCarts implements Carts
{
    public function __construct(
        private EntityManagerInterface $manager,
        private CartTranslator $translator,
    ) {
    }

    public function find(string $id): ?Cart
    {
        $record = $this->read($id);

        return null === $record ? null : $this->translator->toDomain($record);
    }

    public function getForChange(string $id): Cart
    {
        // Deux premiers ajouts simultanés : le second attend ici que le panier du premier soit enregistré.
        $this->manager->getConnection()->executeStatement('INSERT INTO cart.cart (id, version) VALUES (?, 1) ON CONFLICT DO NOTHING', [$id]);
        $this->manager->find(CartRecord::class, $id, LockMode::PESSIMISTIC_WRITE);
        // Une fois le verrou obtenu, et pas avec lui : lues ensemble, les lignes pourraient dater d'avant l'attente.
        $record = $this->read($id) ?? throw new \LogicException("Le panier $id vient d'être créé.");

        return $this->translator->toDomain($record);
    }

    public function save(Cart $cart): void
    {
        $record = $this->manager->find(CartRecord::class, $cart->id)
            ?? throw new \LogicException("Le panier {$cart->id} n'existe pas.");
        $this->translator->copy($cart, $record);
        $this->manager->flush();
    }

    /**
     * Une seule requête, donc un seul instant pour PostgreSQL : en deux, un changement validé entre elles donnerait
     * l'ancienne version avec les nouvelles lignes.
     */
    private function read(string $id): ?CartRecord
    {
        // Doctrine oublie d'abord ce panier. HINT_REFRESH ne suffit pas : il garde les anciennes lignes d'un panier vidé.
        $known = $this->manager->getUnitOfWork()->tryGetById(['id' => $id], CartRecord::class);
        if (false !== $known) {
            $this->manager->detach($known);
        }

        return $this->manager
            ->createQuery('SELECT cart, line FROM '.CartRecord::class.' cart LEFT JOIN cart.lines line WHERE cart.id = :id ORDER BY line.position')
            ->setParameter('id', $id)
            ->getOneOrNullResult();
    }
}
