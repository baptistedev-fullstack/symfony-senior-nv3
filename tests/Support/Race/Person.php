<?php

namespace App\Tests\Support\Race;

use Symfony\Component\Process\Process;

/**
 * Une personne, dans son propre processus et avec sa propre connexion. Elle fait une seule action de act.php.
 */
final readonly class Person
{
    private Process $process;

    /**
     * @param string $name celui de sa connexion, tel que PostgreSQL le montre
     */
    public function __construct(public string $name, string ...$action)
    {
        $this->process = new Process([\PHP_BINARY, __DIR__.'/act.php', ...$action], env: ['APP_ENV' => 'test', 'PGAPPNAME' => $name], timeout: 30);
        $this->process->start();
    }

    /**
     * @return mixed ce que l'action a rendu, ou la classe de son refus
     */
    public function answer(): mixed
    {
        if (0 !== $this->process->wait()) {
            throw new \RuntimeException($this->errors());
        }

        return json_decode($this->process->getOutput(), true, flags: \JSON_THROW_ON_ERROR);
    }

    public function isRunning(): bool
    {
        return $this->process->isRunning();
    }

    public function errors(): string
    {
        return $this->process->getOutput().$this->process->getErrorOutput();
    }

    public function stop(): void
    {
        $this->process->stop(0);
    }
}
