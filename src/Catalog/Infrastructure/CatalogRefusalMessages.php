<?php

namespace App\Catalog\Infrastructure;

use App\Catalog\Application\Refusal\UnknownProduct;
use App\Catalog\Domain\Refusal\InvalidName;
use App\Catalog\Domain\Refusal\InvalidPrice;
use App\Catalog\Domain\Refusal\InvalidRef;
use App\Platform\RefusalMessageProvider;

final class CatalogRefusalMessages implements RefusalMessageProvider
{
    public function messages(): array
    {
        return [
            InvalidName::class => 'Le nom d\'un produit compte de 1 à 80 caractères, sur une ligne.',
            InvalidPrice::class => "Le prix va de 0,01\u{00A0}€ à 10\u{202F}000\u{00A0}€, avec deux décimales au plus.",
            InvalidRef::class => 'Une référence compte de 2 à 20 majuscules ou chiffres, et commence par une lettre.',
            UnknownProduct::class => 'Aucun produit du catalogue ne porte cette référence.',
        ];
    }
}
