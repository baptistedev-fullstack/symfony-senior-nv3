<?php

namespace App\Platform\Console;

use App\Platform\ShopInstaller;
use App\Shared\Transaction;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

#[AsCommand(name: 'app:shop:install', description: 'Installe les produits, le stock de départ, l\'offre et un code')]
final readonly class InstallShopCommand
{
    /**
     * @param iterable<ShopInstaller> $installers
     */
    public function __construct(
        #[AutowireIterator(ShopInstaller::class)]
        private iterable $installers,
        private Transaction $transaction,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        // Tout ou rien, d'un contexte à l'autre.
        $this->transaction->run(function (): void {
            foreach ($this->installers as $installer) {
                $installer->install();
            }
        });
        $io->writeln('Boutique installée. Ce qui existait déjà n\'a pas été modifié.');

        return Command::SUCCESS;
    }
}
