<?php

namespace App\Platform;

use App\Shared\Refusal;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Chaque contexte explique ses propres refus : Platform n'a pas le droit de les connaître.
 */
#[AutoconfigureTag]
interface RefusalMessageProvider
{
    /**
     * @return array<class-string<Refusal>, string>
     */
    public function messages(): array;
}
