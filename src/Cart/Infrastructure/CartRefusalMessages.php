<?php

namespace App\Cart\Infrastructure;

use App\Cart\Application\Refusal\CodeAlreadyExists;
use App\Cart\Application\Refusal\UnknownCode;
use App\Cart\Application\Refusal\UnknownProduct;
use App\Cart\Domain\Refusal\InvalidCode;
use App\Cart\Domain\Refusal\InvalidPercentage;
use App\Cart\Domain\Refusal\InvalidQuantity;
use App\Cart\Domain\Refusal\LastDayInPast;
use App\Cart\Domain\Refusal\TooManyProducts;
use App\Platform\RefusalMessageProvider;

final class CartRefusalMessages implements RefusalMessageProvider
{
    public function messages(): array
    {
        return [
            CodeAlreadyExists::class => 'Ce code de réduction existe déjà.',
            InvalidCode::class => 'Un code s\'écrit avec 3 à 20 lettres ou chiffres.',
            InvalidPercentage::class => "La réduction va de 1 à 50\u{00A0}%, avec deux décimales au plus.",
            InvalidQuantity::class => 'La quantité d\'un produit va de 1 à 10 exemplaires dans un panier.',
            LastDayInPast::class => 'Le dernier jour de validité est déjà passé.',
            TooManyProducts::class => 'Un panier compte 20 produits différents au plus.',
            UnknownCode::class => 'Ce code de réduction n\'existe pas.',
            UnknownProduct::class => 'Ce produit n\'est pas au catalogue.',
        ];
    }
}
