<?php

namespace App\Stock\Infrastructure;

use App\Platform\RefusalMessageProvider;
use App\Stock\Application\Refusal\UnknownItem;
use App\Stock\Domain\Refusal\InvalidDelivery;

final class StockRefusalMessages implements RefusalMessageProvider
{
    public function messages(): array
    {
        return [
            InvalidDelivery::class => "Une livraison compte de 1 à 10\u{202F}000 exemplaires, et ne porte pas le stock au-delà d'un million.",
            UnknownItem::class => 'Aucun article en stock sous cette référence.',
        ];
    }
}
