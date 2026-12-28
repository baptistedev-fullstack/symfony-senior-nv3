<?php

namespace App\Platform;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * La part d'un contexte dans « app:shop:install » : ajouter ce qui manque, sans rien remettre à zéro.
 */
#[AutoconfigureTag]
interface ShopInstaller
{
    public function install(): void;
}
