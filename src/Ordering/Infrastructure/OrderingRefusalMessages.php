<?php

namespace App\Ordering\Infrastructure;

use App\Ordering\Application\Refusal\CartChanged;
use App\Ordering\Application\Refusal\OrderNotFound;
use App\Ordering\Domain\Refusal\CancellationTooLate;
use App\Ordering\Domain\Refusal\NotCancellable;
use App\Ordering\Domain\Refusal\NothingToOrder;
use App\Platform\RefusalMessageProvider;

final class OrderingRefusalMessages implements RefusalMessageProvider
{
    public function messages(): array
    {
        return [
            CancellationTooLate::class => 'Une commande s\'annule pendant 24 heures : ce délai est passé.',
            CartChanged::class => 'Votre panier ou un prix a changé depuis l\'affichage. Rien n\'est commandé : vérifiez le nouveau total.',
            NotCancellable::class => 'Seule une commande confirmée s\'annule.',
            NothingToOrder::class => 'Une commande a au moins un article.',
            OrderNotFound::class => 'Cette commande n\'existe pas.',
        ];
    }
}
