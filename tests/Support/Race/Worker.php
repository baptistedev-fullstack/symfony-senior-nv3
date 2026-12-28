<?php

namespace App\Tests\Support\Race;

use Symfony\Component\Process\Process;

/**
 * Un vrai worker, dans son propre processus. Il traite le nombre de messages demandé, puis s'arrête.
 */
final readonly class Worker
{
    private Process $process;

    /**
     * @param string $name celui de sa connexion, tel que PostgreSQL le montre
     */
    public function __construct(public string $name, int $messages)
    {
        $this->process = new Process(
            [\PHP_BINARY, \dirname(__DIR__, 3).'/bin/console', 'messenger:consume', 'async', "--limit=$messages", '--time-limit=20', '-vv'],
            env: ['APP_ENV' => 'test', 'PGAPPNAME' => $name],
            timeout: 30,
        );
        $this->process->start();
    }

    /**
     * @return string tout ce qu'il a dit, échecs de messages compris : eux ne l'arrêtent pas
     */
    public function finish(): string
    {
        if (0 !== $this->process->wait()) {
            throw new \RuntimeException($this->errors());
        }

        return $this->errors();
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
