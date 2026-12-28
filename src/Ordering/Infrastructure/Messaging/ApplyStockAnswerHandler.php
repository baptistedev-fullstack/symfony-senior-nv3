<?php

namespace App\Ordering\Infrastructure\Messaging;

use App\Ordering\Application\ApplyStockAnswer;
use App\Ordering\Domain\ContradictoryAnswer;
use App\Ordering\Domain\Shortage;
use App\Stock\Contract\StockRefused;
use App\Stock\Contract\StockReserved;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

/**
 * Traduit la réponse du Stock dans les mots de la Commande.
 */
final readonly class ApplyStockAnswerHandler
{
    public function __construct(private ApplyStockAnswer $applyStockAnswer)
    {
    }

    #[AsMessageHandler]
    public function onReserved(StockReserved $message): void
    {
        $this->apply(fn () => $this->applyStockAnswer->confirm($message->orderId));
    }

    #[AsMessageHandler]
    public function onRefused(StockRefused $message): void
    {
        $shortages = array_map(static fn (array $shortage): Shortage => new Shortage($shortage['ref'], $shortage['wanted'], $shortage['available']), $message->shortages);

        $this->apply(fn () => $this->applyStockAnswer->refuse($message->orderId, $shortages));
    }

    /**
     * @param \Closure(): void $answer
     */
    private function apply(\Closure $answer): void
    {
        try {
            $answer();
        } catch (ContradictoryAnswer $anomaly) {
            // Recommencer n'y changerait rien : le message va tout de suite dans « failed ».
            throw new UnrecoverableMessageHandlingException('La réponse du stock contredit la précédente.', previous: $anomaly);
        }
    }
}
