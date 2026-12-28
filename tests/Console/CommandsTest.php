<?php

namespace App\Tests\Console;

use App\Cart\Domain\PromoCode;
use App\Catalog\Infrastructure\CatalogInstaller;
use App\Platform\Console\InstallShopCommand;
use App\Platform\ShopInstaller;
use App\Shared\Money;
use App\Tests\Support\BuysInShop;
use App\Tests\Support\Ports;
use App\Tests\Support\ShopState;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Tester\CommandTester;

final class CommandsTest extends KernelTestCase
{
    use BuysInShop;
    use ClockSensitiveTrait;

    protected function setUp(): void
    {
        self::mockTime('2027-05-10 12:32:07 UTC');
        self::bootKernel();
    }

    public function testInstallingFillsTheShop(): void
    {
        $this->assertSucceeds('app:shop:install');

        $products = [];
        foreach ((self::ports()->listProducts)() as $product) {
            $products[$product->ref] = [$product->name, $product->price->cents];
        }
        self::assertSame(['BOITE' => ['Boîte à thé', 1250], 'INFUSEUR' => ['Infuseur', 690], 'TASSE' => ['Tasse', 800], 'THEIERE' => ['Théière', 3000]], $products);
        self::assertSame(['BOITE' => 10, 'INFUSEUR' => 1, 'TASSE' => 50, 'THEIERE' => 20], $this->stock());
        self::assertSame(['THEIERE', 'TASSE'], self::ports()->promotions->threeForTwo()?->refs);
        $code = $this->code('BIENVENUE');
        self::assertSame(['10', 5000, '2028-05-10'], [(string) $code->percentage->value->round(0), $code->minimum->cents, $code->lastDay->format('Y-m-d')]);
    }

    public function testInstallingTwiceResetsNothing(): void
    {
        $this->assertSucceeds('app:shop:install');
        $this->assertSucceeds('app:catalog:price', ['ref' => 'THEIERE', 'price' => '32,50']);
        self::ports()->transaction->run(static function (): void {
            $item = self::ports()->stockItems->getForChange(['TASSE'])['TASSE'];
            $item->take(5);
            self::ports()->stockItems->save($item);
        });

        $this->assertSucceeds('app:shop:install');

        self::assertSame(3250, self::ports()->products->find('THEIERE')?->price->cents);
        self::assertSame(45, $this->stock()['TASSE']);
    }

    public function testAFailingInstallerUndoesThoseBefore(): void
    {
        $failing = new class(self::ports()) implements ShopInstaller {
            public ?string $seen = null;

            public function __construct(private readonly Ports $ports)
            {
            }

            public function install(): void
            {
                // La part du Catalogue est bien écrite à cet instant.
                $this->seen = $this->ports->products->find('THEIERE')?->name;

                throw new \RuntimeException('Panne.');
            }
        };
        $command = new InstallShopCommand([self::getContainer()->get(CatalogInstaller::class), $failing], self::ports()->transaction);

        try {
            $command(new SymfonyStyle(new ArrayInput([]), new NullOutput()));
            self::fail('La panne doit remonter.');
        } catch (\RuntimeException $failure) {
            self::assertSame('Panne.', $failure->getMessage());
        }

        self::assertSame('Théière', $failing->seen);
        self::assertSame([], (self::ports()->listProducts)());
    }

    #[TestWith(['32.50', 3250])]
    #[TestWith(['32,5', 3250])]
    #[TestWith(['10000', 1_000_000])]
    #[TestWith(['0.01', 1])]
    public function testThePriceIsChanged(string $typed, int $cents): void
    {
        $this->assertSucceeds('app:shop:install');

        $this->assertSucceeds('app:catalog:price', ['ref' => 'THEIERE', 'price' => $typed]);

        self::assertSame($cents, self::ports()->products->find('THEIERE')?->price->cents);
    }

    #[TestWith(['THEIERE', '0', 'Le prix va de 0,01'])]
    #[TestWith(['THEIERE', '10000,01', 'Le prix va de 0,01'])]
    #[TestWith(['THEIERE', 'abc', 'Le prix va de 0,01'])]
    #[TestWith(['THEIERE', '1.555', 'Le prix va de 0,01'])]
    #[TestWith(['THEIERE', '-1', 'Le prix va de 0,01'])]
    #[TestWith(['LICORNE', '1', 'Aucun produit du catalogue'])]
    #[TestWith(["\xff", '1', 'Aucun produit du catalogue'])]
    public function testARefusedPriceIsExplained(string $ref, string $price, string $message): void
    {
        $this->assertSucceeds('app:shop:install');

        $this->assertFails($message, 'app:catalog:price', ['ref' => $ref, 'price' => $price]);

        self::assertSame(3000, self::ports()->products->find('THEIERE')?->price->cents);
    }

    /**
     * @return iterable<array{string, bool}>
     */
    public static function percentages(): iterable
    {
        yield '10' => ['10', true];
        yield '7,5' => ['7,5', true];
        yield '50' => ['50', true];
        yield '1' => ['1', true];
        foreach (['', 'abc', '1e2', '10 ', '0', '50.01', '100', '7.505', "10\n"] as $typed) {
            yield 'refusé « '.$typed.' »' => [$typed, false];
        }
    }

    #[DataProvider('percentages')]
    public function testPromotionPercentage(string $typed, bool $accepted): void
    {
        $arguments = ['code' => 'ete', 'percentage' => $typed];
        if ($accepted) {
            $this->assertSucceeds('app:promotion:add', $arguments);
            // La valeur gardée est celle tapée, à l'écriture de la virgule près.
            self::assertSame(str_replace(',', '.', $typed), rtrim(rtrim((string) $this->code('ETE')->percentage->value, '0'), '.') ?: '0');
        } else {
            $this->assertFails('La réduction va de 1 à 50 %', 'app:promotion:add', $arguments);
            self::assertNull(self::ports()->promotions->code('ETE'));
        }
    }

    public function testAPromotionTakesAMinimumAndALastDay(): void
    {
        $this->assertSucceeds('app:promotion:add', ['code' => 'ete', 'percentage' => '10', '--minimum' => '49,90', '--until' => '2027-06-30']);

        $code = $this->code('ETE');
        self::assertSame([4990, '2027-06-30'], [$code->minimum->cents, $code->lastDay->format('Y-m-d')]);
    }

    public function testWithoutOptionsAPromotionLastsOneYearWithoutMinimum(): void
    {
        $this->assertSucceeds('app:promotion:add', ['code' => 'ete', 'percentage' => '10']);

        $code = $this->code('ETE');
        self::assertEquals([Money::ofCents(0), '2028-05-10'], [$code->minimum, $code->lastDay->format('Y-m-d')]);
    }

    /**
     * @param array<string, string> $arguments
     */
    #[TestWith([['code' => 'a b', 'percentage' => '10'], "Un code s'écrit avec 3 à 20 lettres ou chiffres."])]
    #[TestWith([['code' => 'ETE', 'percentage' => '10', '--until' => '2027-05-09'], 'Le dernier jour de validité est déjà passé.'])]
    #[TestWith([['code' => 'ETE', 'percentage' => '10', '--until' => '2027-02-30'], 'Date illisible'])]
    #[TestWith([['code' => 'ETE', 'percentage' => '10', '--until' => ''], 'Date illisible'])]
    #[TestWith([['code' => 'ETE', 'percentage' => '10', '--minimum' => 'abc'], 'Minimum illisible'])]
    #[TestWith([['code' => 'BIENVENUE', 'percentage' => '20'], 'Ce code de réduction existe déjà.'])]
    public function testARefusedPromotionIsExplained(array $arguments, string $message): void
    {
        $this->assertSucceeds('app:shop:install');

        $this->assertFails($message, 'app:promotion:add', $arguments);

        self::assertNull(self::ports()->promotions->code('ETE'));
        self::assertSame('10', (string) $this->code('BIENVENUE')->percentage->value->round(0));
    }

    public function testADeliveryIsAddedToTheStock(): void
    {
        $this->assertSucceeds('app:shop:install');

        $this->assertSucceeds('app:stock:receive', ['ref' => 'THEIERE', 'count' => '20']);

        self::assertSame(40, $this->stock()['THEIERE']);
    }

    #[TestWith(['THEIERE', '0', 'Une livraison compte'])]
    #[TestWith(['THEIERE', '10001', 'Une livraison compte'])]
    #[TestWith(['THEIERE', 'abc', 'Une livraison compte'])]
    #[TestWith(['THEIERE', '1.5', 'Une livraison compte'])]
    #[TestWith(['LICORNE', '1', 'Aucun article en stock'])]
    #[TestWith(["\xff", '1', 'Aucun article en stock'])]
    public function testARefusedDeliveryIsExplained(string $ref, string $count, string $message): void
    {
        $this->assertSucceeds('app:shop:install');

        $this->assertFails($message, 'app:stock:receive', ['ref' => $ref, 'count' => $count]);

        self::assertSame(20, $this->stock()['THEIERE']);
    }

    /**
     * @param array<string, string> $arguments
     */
    private function assertSucceeds(string $command, array $arguments = []): void
    {
        $tester = $this->launch($command, $arguments);

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
    }

    /**
     * @param array<string, string> $arguments
     */
    private function assertFails(string $message, string $command, array $arguments): void
    {
        $tester = $this->launch($command, $arguments);

        self::assertSame(1, $tester->getStatusCode());
        // La console coupe les lignes longues.
        self::assertStringContainsString($message, (string) preg_replace('/[\s\x{00A0}\x{202F}]+/u', ' ', $tester->getDisplay()));
    }

    /**
     * @param array<string, string> $arguments
     */
    private function launch(string $command, array $arguments): CommandTester
    {
        $tester = new CommandTester((new Application(self::$kernel ?? self::bootKernel()))->find($command));
        $tester->execute($arguments);

        return $tester;
    }

    private function code(string $code): PromoCode
    {
        $found = self::ports()->promotions->code($code);
        self::assertNotNull($found);

        return $found;
    }

    /**
     * @return array<string, int>
     */
    private function stock(): array
    {
        return ShopState::read(self::getContainer()->get(Connection::class))->stock;
    }
}
