<?php

namespace App\Tests\Messaging;

use App\Ordering\Contract\OrderPlaced;
use App\Ordering\Domain\Order;
use App\Ordering\Domain\OrderStatus;
use App\Platform\DoctrineTransaction;
use App\Shared\Transaction;
use App\Stock\Contract\StockRefused;
use App\Stock\Contract\StockReserved;
use App\Tests\Support\BuysInShop;
use App\Tests\Support\DrainsQueue;
use App\Tests\Support\InterruptedTransaction;
use App\Tests\Support\ShopState;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\RedeliveryStamp;

/**
 * À chaque étape, ce qui est écrit et le message qui part : tout, ou rien. La reprise finit ensuite le travail.
 */
final class FailureTest extends KernelTestCase
{
    use BuysInShop;
    use DrainsQueue;

    private InterruptedTransaction $transaction;

    protected function setUp(): void
    {
        $this->transaction = new InterruptedTransaction(new DoctrineTransaction(self::getContainer()->get(EntityManagerInterface::class)), $this->state(...));
        self::getContainer()->set(Transaction::class, $this->transaction);
        self::openShop(['TASSE' => 5]);
    }

    public function testAFailureAfterPlacingLeavesNeitherOrderNorMessage(): void
    {
        $cart = self::fillACart(['TASSE' => 2]);

        $this->assertFailureLeavesNothing(
            static fn (): Order => (self::ports()->placeOrder)(...$cart),
            new ShopState(['pending'], [], ['TASSE' => 5], messages: 1),
        );

        (self::ports()->placeOrder)(...$cart);
        self::drain();
        self::assertEquals(new ShopState(['confirmed'], ['accepted'], ['TASSE' => 3], messages: 0), $this->state());
    }

    public function testAFailureAfterCancellingLeavesNeitherCancellationNorMessage(): void
    {
        $order = self::order(['TASSE' => 2]);
        self::drain();

        $this->assertFailureLeavesNothing(
            static fn () => (self::ports()->cancelOrder)($order->reference),
            new ShopState(['cancelled'], ['accepted'], ['TASSE' => 3], messages: 1),
        );

        (self::ports()->cancelOrder)($order->reference);
        self::drain();
        self::assertEquals(new ShopState(['cancelled'], ['released'], ['TASSE' => 5], messages: 0), $this->state());
    }

    #[TestWith([false], 'dans la transaction du cas d’usage')]
    #[TestWith([true], 'dans le handler, le cas d’usage fini')]
    public function testAFailureAfterTheAnswerLeavesNeitherReservationNorAnswer(bool $afterItsEnd): void
    {
        self::order(['TASSE' => 2]);

        // Deux messages au moment de la panne : la commande, encore en main, et la réponse.
        $this->assertFailedMessageLeavesNothing($afterItsEnd, new ShopState(['pending'], ['accepted'], ['TASSE' => 3], messages: 2));

        self::drainRetries();
        self::assertEquals(new ShopState(['confirmed'], ['accepted'], ['TASSE' => 3], messages: 0), $this->state());
    }

    #[TestWith([false], 'dans la transaction du cas d’usage')]
    #[TestWith([true], 'dans le handler, le cas d’usage fini')]
    public function testAFailureWhileApplyingTheAnswerLeavesTheOrderPending(bool $afterItsEnd): void
    {
        $order = self::order(['TASSE' => 2]);
        self::getContainer()->get(Connection::class)->executeStatement('DELETE FROM messenger_messages');
        self::getContainer()->get(MessageBusInterface::class)->dispatch(new StockReserved($order->id));

        $this->assertFailedMessageLeavesNothing($afterItsEnd, new ShopState(['confirmed'], [], ['TASSE' => 5], messages: 1));

        self::drainRetries();
        self::assertSame(OrderStatus::Confirmed, self::reload($order)->status());
        self::assertSame([], self::queued());
    }

    #[TestWith([false], 'dans la transaction du cas d’usage')]
    #[TestWith([true], 'dans le handler, le cas d’usage fini')]
    public function testAFailureWhileGivingBackLeavesTheStockReserved(bool $afterItsEnd): void
    {
        $order = self::order(['TASSE' => 2]);
        self::drain();
        (self::ports()->cancelOrder)($order->reference);

        $this->assertFailedMessageLeavesNothing($afterItsEnd, new ShopState(['cancelled'], ['released'], ['TASSE' => 5], messages: 1));

        self::drainRetries();
        self::assertEquals(new ShopState(['cancelled'], ['released'], ['TASSE' => 5], messages: 0), $this->state());
    }

    /**
     * Rejouer une réponse fausse ne la rend pas juste, mais ne doit pas la perdre : quelqu'un doit pouvoir l'examiner.
     */
    public function testAContradictoryAnswerEndsInFailed(): void
    {
        $confirmed = self::order(['TASSE' => 2]);
        $refused = self::order(['TASSE' => 9]);
        self::drain();
        $before = $this->state();
        $answers = [
            new StockRefused($confirmed->id, [['ref' => 'TASSE', 'wanted' => 2, 'available' => 0]]),
            new StockReserved($refused->id),
        ];
        foreach ($answers as $answer) {
            self::getContainer()->get(MessageBusInterface::class)->dispatch($answer);
        }

        self::exhaustRetries();
        $this->assertSetAside($answers, $before);
        $firstIds = $this->failedIds();

        self::retryFailed();
        $this->assertSetAside($answers, $before);
        // Chaque échec réécrit le message sous un nouvel identifiant : ils ont bien été rejoués.
        self::assertSame([], array_intersect($firstIds, $this->failedIds()));
        self::assertSame([], self::reload($confirmed)->shortages());
    }

    public function testRepeatedFailuresKeepTheMessageUntilSomeoneRetriesIt(): void
    {
        $order = self::order(['TASSE' => 2]);
        $message = new OrderPlaced($order->id, ['TASSE' => 2]);
        // Le premier essai et ses cinq nouvelles tentatives.
        $this->transaction->failuresLeft = 6;
        self::exhaustRetries();
        self::assertSame(0, $this->transaction->failuresLeft);

        self::assertSame([], self::queued());
        self::assertEquals([$message], self::queued('failed'));
        self::assertSame(OrderStatus::Pending, self::reload($order)->status());

        self::retryFailed();
        self::drain();
        self::assertEquals(new ShopState(['confirmed'], ['accepted'], ['TASSE' => 3], messages: 0), $this->state());
    }

    public function testRetriesWaitLongerAndLonger(): void
    {
        $strategy = self::getContainer()->get('messenger.retry.multiplier_retry_strategy.async');
        $afterRetries = static fn (int $count): Envelope => new Envelope(new StockReserved('commande'), [new RedeliveryStamp($count)]);

        foreach ([1000, 3000, 9000, 27000, 81000] as $retries => $delay) {
            self::assertTrue($strategy->isRetryable($afterRetries($retries)));
            // Symfony ajoute au plus 10 % de hasard, pour que des échecs simultanés ne reviennent pas ensemble.
            self::assertEqualsWithDelta($delay, $strategy->getWaitingTime($afterRetries($retries)), $delay / 10 + 1);
        }
        self::assertFalse($strategy->isRetryable($afterRetries(5)));
    }

    /**
     * @param \Closure(): mixed $useCase
     */
    private function assertFailureLeavesNothing(\Closure $useCase, ShopState $atFailure): void
    {
        $before = $this->state();
        $this->transaction->failuresLeft = 1;
        try {
            $useCase();
            self::fail('La panne devait remonter.');
        } catch (\RuntimeException $error) {
            self::assertSame('Panne après l’envoi.', $error->getMessage());
        }

        // Tout était écrit au moment de la panne : c'est bien la transaction qui a tout effacé.
        self::assertEquals($atFailure, $this->transaction->stateAtFailure);
        self::assertEquals($before, $this->state());
    }

    private function assertFailedMessageLeavesNothing(bool $afterItsEnd, ShopState $atFailure): void
    {
        $before = $this->state();
        $messages = self::queued();
        self::assertCount(1, $messages);
        $this->transaction->afterItsEnd = $afterItsEnd;
        $this->transaction->failuresLeft = 1;

        self::drain();

        self::assertEquals($atFailure, $this->transaction->stateAtFailure);
        self::assertEquals($before, $this->state());
        // Le même message, seul, attend sa nouvelle tentative.
        self::assertEquals($messages, self::queued());
    }

    /** Le premier essai, puis les cinq nouvelles tentatives. */
    private static function exhaustRetries(): void
    {
        for ($try = 0; $try <= 5; ++$try) {
            self::drainRetries();
        }
    }

    private static function retryFailed(): void
    {
        $retry = new CommandTester(new Application(self::$kernel ?? self::bootKernel())->find('messenger:failed:retry'));

        self::assertSame(0, $retry->execute(['--force' => true]), $retry->getDisplay());
    }

    /**
     * @param list<object> $messages
     */
    private function assertSetAside(array $messages, ShopState $before): void
    {
        self::assertSame([], self::queued());
        $failed = self::queued('failed');
        self::assertCount(\count($messages), $failed);
        foreach ($messages as $message) {
            self::assertContainsEquals($message, $failed);
        }
        self::assertEquals(new ShopState($before->orders, $before->reservations, $before->stock, messages: \count($messages)), $this->state());
    }

    /**
     * @return list<int>
     */
    private function failedIds(): array
    {
        return self::getContainer()->get(Connection::class)->fetchFirstColumn("SELECT id FROM messenger_messages WHERE queue_name = 'failed'");
    }

    private function state(): ShopState
    {
        return ShopState::read(self::getContainer()->get(Connection::class));
    }
}
