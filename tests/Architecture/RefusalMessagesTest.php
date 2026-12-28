<?php

namespace App\Tests\Architecture;

use App\Platform\RefusalMessages;
use App\Shared\Refusal;
use App\Tests\Support\SourceClasses;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class RefusalMessagesTest extends KernelTestCase
{
    /**
     * Un refus ajouté au métier ou aux cas d'usage sans message fait échouer ce test.
     */
    public function testEveryRefusalHasItsOwnMessage(): void
    {
        $messages = self::getContainer()->get(RefusalMessages::class);
        $said = [];
        foreach (array_keys(SourceClasses::under()) as $class) {
            if (is_subclass_of($class, Refusal::class)) {
                $said[$class] = $messages->for((new \ReflectionClass($class))->newInstanceWithoutConstructor());
            }
        }

        self::assertGreaterThanOrEqual(18, \count($said));
        self::assertNotContains('', $said);
        self::assertSame($said, array_unique($said));
    }

    public function testARefusalWithoutAMessageIsNotHidden(): void
    {
        $unknown = new class extends Refusal {};

        $this->expectExceptionObject($unknown);

        self::getContainer()->get(RefusalMessages::class)->for($unknown);
    }
}
