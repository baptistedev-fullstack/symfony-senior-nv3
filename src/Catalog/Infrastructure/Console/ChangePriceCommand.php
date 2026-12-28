<?php

namespace App\Catalog\Infrastructure\Console;

use App\Catalog\Application\ChangePrice;
use App\Catalog\Application\Refusal\UnknownProduct;
use App\Catalog\Domain\Refusal\InvalidPrice;
use App\Platform\Formats;
use App\Platform\RefusalMessages;
use App\Shared\Money;
use App\Shared\Refusal;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:catalog:price', description: 'Change le prix d\'un produit')]
final readonly class ChangePriceCommand
{
    public function __construct(
        private ChangePrice $changePrice,
        private RefusalMessages $messages,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Référence du produit, par exemple THEIERE')] string $ref,
        #[Argument('Nouveau prix en euros, par exemple 32.50')] string $price,
    ): int {
        try {
            if (1 !== preg_match(Formats::REF, $ref)) {
                throw new UnknownProduct();
            }
            ($this->changePrice)($ref, Money::ofCents(Formats::parseCents($price) ?? throw new InvalidPrice()));
        } catch (Refusal $refusal) {
            $io->getErrorStyle()->error($this->messages->for($refusal));

            return Command::FAILURE;
        }
        $io->writeln('Prix changé.');

        return Command::SUCCESS;
    }
}
