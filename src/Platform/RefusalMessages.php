<?php

namespace App\Platform;

use App\Shared\Refusal;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Le métier dit quel refus ; les pages et la console disent comment l'expliquer.
 */
final readonly class RefusalMessages
{
    /**
     * @param iterable<RefusalMessageProvider> $providers
     */
    public function __construct(
        #[AutowireIterator(RefusalMessageProvider::class)]
        private iterable $providers,
    ) {
    }

    public function for(Refusal $refusal): string
    {
        foreach ($this->providers as $provider) {
            $message = $provider->messages()[$refusal::class] ?? null;
            if (null !== $message) {
                return $message;
            }
        }

        // Un refus sans message est un oubli du code : il ne devient pas une phrase rassurante.
        throw $refusal;
    }
}
