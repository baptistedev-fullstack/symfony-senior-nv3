<?php

namespace App\Ordering\Infrastructure\Messaging;

use App\Ordering\Application\ApplyStockAnswer;
use App\Ordering\Domain\Shortage;
use App\Stock\Contract\StockRefused;
use App\Stock\Contract\StockReserved;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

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
        $this->applyStockAnswer->confirm($message->orderId);
    }

    #[AsMessageHandler]
    public function onRefused(StockRefused $message): void
    {
        $this->applyStockAnswer->refuse(
            $message->orderId,
            array_map(static fn (array $shortage): Shortage => new Shortage($shortage['ref'], $shortage['wanted'], $shortage['available']), $message->shortages),
        );
    }
}
