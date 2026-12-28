<?php

namespace App\Stock\Infrastructure\Console;

use App\Platform\Formats;
use App\Platform\RefusalMessages;
use App\Shared\Refusal;
use App\Stock\Application\ReceiveStock;
use App\Stock\Application\Refusal\UnknownItem;
use App\Stock\Domain\Refusal\InvalidDelivery;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:stock:receive', description: 'Enregistre une livraison')]
final readonly class ReceiveStockCommand
{
    public function __construct(
        private ReceiveStock $receiveStock,
        private RefusalMessages $messages,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Référence du produit, par exemple THEIERE')] string $ref,
        #[Argument('Nombre d\'exemplaires reçus')] string $count,
    ): int {
        try {
            if (1 !== preg_match(Formats::REF, $ref)) {
                throw new UnknownItem();
            }
            if (1 !== preg_match('/^\d{1,9}$/D', $count)) {
                throw new InvalidDelivery();
            }
            ($this->receiveStock)($ref, (int) $count);
        } catch (Refusal $refusal) {
            $io->getErrorStyle()->error($this->messages->for($refusal));

            return Command::FAILURE;
        }
        $io->writeln('Livraison enregistrée.');

        return Command::SUCCESS;
    }
}
