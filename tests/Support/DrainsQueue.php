<?php

namespace App\Tests\Support;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;

/**
 * Pour un KernelTestCase : traite les messages en attente avec la vraie commande du worker, dans le processus du test.
 */
trait DrainsQueue
{
    private static function drain(): void
    {
        $worker = new CommandTester(new Application(self::$kernel ?? self::bootKernel())->find('messenger:consume'));

        self::assertSame(0, $worker->execute(['receivers' => ['async'], '--stop-when-empty' => true]), $worker->getDisplay());
    }

    /** Avance l'heure des nouvelles tentatives, au lieu de l'attendre. */
    private static function drainRetries(): void
    {
        self::getContainer()->get(Connection::class)->executeStatement("UPDATE messenger_messages SET available_at = '2000-01-01' WHERE queue_name = 'default'");
        self::drain();
    }

    /**
     * Lu en SQL : Messenger ne liste pas les messages qui attendent leur nouvelle tentative.
     *
     * @param 'default'|'failed' $queue
     *
     * @return list<object>
     */
    private static function queued(string $queue = 'default'): array
    {
        $bodies = self::getContainer()->get(Connection::class)->fetchFirstColumn('SELECT body FROM messenger_messages WHERE queue_name = ? ORDER BY id', [$queue]);

        return array_map(static fn (string $body): object => (new PhpSerializer())->decode(['body' => $body])->getMessage(), $bodies);
    }
}
