<?php

namespace App\Cart\Infrastructure\Console;

use App\Cart\Application\AddPromoCode;
use App\Cart\Domain\Percentage;
use App\Cart\Domain\Refusal\InvalidPercentage;
use App\Platform\Formats;
use App\Platform\RefusalMessages;
use App\Shared\LocalTime;
use App\Shared\Money;
use App\Shared\Refusal;
use BcMath\Number;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Validator\Constraints\Range;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[AsCommand(name: 'app:promotion:add', description: 'Ajoute un code de réduction')]
final readonly class AddPromotionCommand
{
    public function __construct(
        private AddPromoCode $addPromoCode,
        private ValidatorInterface $validator,
        private RefusalMessages $messages,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Le code à saisir dans le panier')] string $code,
        #[Argument('Réduction en %, de 1 à 50')] string $percentage,
        #[Option('Total avant remise à atteindre, en euros')] ?string $minimum = null,
        #[Option('Dernier jour de validité, AAAA-MM-JJ (dans un an par défaut)')] ?string $until = null,
    ): int {
        $cents = null === $minimum ? 0 : Formats::parseCents($minimum);
        if (null === $cents) {
            return self::fail($io, 'Minimum illisible : écrivez par exemple 50 ou 49,90.');
        }
        $lastDay = null === $until ? LocalTime::today($this->clock->now())->modify('+1 year') : Formats::parseDate($until);
        if (null === $lastDay) {
            return self::fail($io, 'Date illisible : écrivez-la au format AAAA-MM-JJ.');
        }

        try {
            ($this->addPromoCode)($code, $this->percentage($percentage), Money::ofCents($cents), $lastDay);
        } catch (Refusal $refusal) {
            return self::fail($io, $this->messages->for($refusal));
        }
        $io->writeln('Code ajouté.');

        return Command::SUCCESS;
    }

    private function percentage(string $typed): Percentage
    {
        // La forme d'abord : « new Number('') » vaut 0, et « 1e2 » lèverait une ValueError.
        if (1 !== preg_match('/^\d{1,2}([.,]\d{1,2})?$/D', $typed)) {
            throw new InvalidPercentage();
        }
        $decimal = str_replace(',', '.', $typed);
        \assert(is_numeric($decimal));
        $value = new Number($decimal);
        // Nouveauté 8.2 : Range compare un BcMath\Number sans passer par un flottant. Le domaine revérifie.
        if (\count($this->validator->validate($value, new Range(min: 1, max: 50))) > 0) {
            throw new InvalidPercentage();
        }

        return Percentage::of($value);
    }

    private static function fail(SymfonyStyle $io, string $message): int
    {
        $io->getErrorStyle()->error($message);

        return Command::FAILURE;
    }
}
