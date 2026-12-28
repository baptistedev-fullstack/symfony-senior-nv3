<?php

namespace App\Tests\Docker;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;
use Symfony\Component\Yaml\Yaml;

/**
 * Les règles de sécurité de la CI, et aucun contrôle oublié ni toléré. Le reste du workflow peut changer sans toucher à ce test.
 */
final class CiWorkflowTest extends TestCase
{
    private const ROOT = __DIR__.'/../..';
    private const DIGEST = '@sha256:[0-9a-f]{64}';

    public function testPublishNeverBuildsAndChecksTheTestedImageId(): void
    {
        $publish = $this->jobs()['publish'];

        self::assertSame("github.repository == 'baptistedev-fullstack/symfony-senior-nv3' && github.event_name == 'push' && github.ref == 'refs/heads/main'", $publish['if']);
        self::assertEqualsCanonicalizing(['quality', 'docker'], $publish['needs']);
        self::assertSame('${{ steps.image.outputs.id }}', $this->jobs()['docker']['outputs']['image-id']);

        $check = null;
        foreach ($publish['steps'] as $index => $step) {
            $run = $step['run'] ?? '';
            self::assertDoesNotMatchRegularExpression('/\b(build|buildx|bake|compose|commit|import)\b/', $run);
            // Une liste fermée : ni « docker push », réservé à envoyer-image.sh, ni « docker pull » ou « docker run » d'une autre image.
            self::assertDoesNotMatchRegularExpression('/\bdocker\s+(?!(?:load|tag|login|logout|image inspect)\s)/', $run);
            self::assertStringNotContainsString('build-push-action', $step['uses'] ?? '');
            if (str_contains($run, 'docker load')) {
                $check = $index;
            } elseif (str_contains($run, 'envoyer-image.sh')) {
                self::assertNotNull($check, 'L’image est vérifiée avant d’être envoyée.');
            }
        }
        self::assertNotNull($check);
        self::assertArrayNotHasKey('if', $publish['steps'][$check]);
        self::assertArrayNotHasKey('continue-on-error', $publish['steps'][$check]);
        self::assertSame('${{ needs.docker.outputs.image-id }}', $publish['steps'][$check]['env']['TESTED_ID']);

        $tested = 'sha256:'.str_repeat('a', 64);
        self::assertSame(0, $this->runCheck($publish['steps'][$check]['run'], $tested, $tested));
        self::assertNotSame(0, $this->runCheck($publish['steps'][$check]['run'], $tested, 'sha256:'.str_repeat('b', 64)), 'Une autre image.');
        self::assertNotSame(0, $this->runCheck($publish['steps'][$check]['run'], '', ''), 'Aucun identifiant.');
    }

    public function testOnlyPublishCanWritePackages(): void
    {
        // Un autre fichier aurait ses propres droits.
        self::assertSame(['ci.yml'], array_values(array_diff(scandir(self::ROOT.'/.github/workflows') ?: [], ['.', '..'])));
        self::assertSame(['contents' => 'read'], $this->workflow()['permissions']);

        $permissions = array_map(static fn (array $job): mixed => $job['permissions'] ?? null, $this->jobs());
        self::assertSame(['contents' => 'read', 'packages' => 'write'], $permissions['publish']);
        unset($permissions['publish']);
        self::assertSame([], array_filter($permissions, static fn (mixed $own): bool => null !== $own), 'Les autres jobs gardent les droits du workflow.');
    }

    /** Sinon, checkout laisse le jeton de GitHub dans .git, à la portée de toutes les étapes suivantes. */
    public function testNoCheckoutKeepsTheToken(): void
    {
        foreach ($this->jobs() as $name => $job) {
            $checkouts = array_filter($job['steps'], static fn (array $step): bool => str_starts_with($step['uses'] ?? '', 'actions/checkout@'));
            self::assertNotEmpty($checkouts, $name);
            foreach ($checkouts as $checkout) {
                self::assertFalse($checkout['with']['persist-credentials'] ?? null, $name);
            }
        }
    }

    public function testEveryActionAndImageIsPinned(): void
    {
        preg_match_all('/^\s*(?:- )?uses:\s*(.+)$/m', $this->read('.github/workflows/ci.yml'), $actions);
        self::assertNotEmpty($actions[1]);
        foreach ($actions[1] as $action) {
            self::assertMatchesRegularExpression('/^[\w.\/-]+@[0-9a-f]{40} # v\d+\.\d+\.\d+$/', $action);
        }

        $images = [];
        foreach ($this->jobs() as $job) {
            $images[] = $job['container']['image'] ?? $job['container'] ?? null;
            array_push($images, ...array_column($job['services'] ?? [], 'image'));
        }
        foreach (['compose.yaml', 'compose.prod.yaml'] as $file) {
            array_push($images, ...array_column(Yaml::parseFile(self::ROOT.'/'.$file)['services'], 'image'));
        }
        $dockerfile = $this->read('Dockerfile');
        preg_match_all('/^#\s*syntax\s*=\s*(\S+)/mi', $dockerfile, $frontends);
        preg_match_all('/^FROM (?:--\S+ )*(\S+)/m', $dockerfile, $bases);
        preg_match_all('/ AS (\S+)$/m', $dockerfile, $stages);
        array_push($images, ...$frontends[1], ...array_diff($bases[1], $stages[1]));
        foreach (glob(self::ROOT.'/tests/*.sh') ?: [] as $script) {
            array_push($images, ...$this->imagesOf((string) file_get_contents($script)));
        }
        foreach ($this->jobs() as $job) {
            foreach ($job['steps'] as $step) {
                array_push($images, ...$this->imagesOf($step['run'] ?? ''));
            }
        }

        // Les images construites ici n'ont pas d'empreinte connue d'avance.
        $external = array_filter($images, static fn (?string $image): bool => null !== $image && 'senior-nv3-dev' !== $image && !str_starts_with($image, '${IMAGE:-'));
        self::assertGreaterThanOrEqual(6, \count($external), 'Base, PostgreSQL deux fois, k6, Trivy et registre.');
        foreach ($external as $image) {
            self::assertMatchesRegularExpression('/'.self::DIGEST.'$/', $image);
        }
    }

    public function testEveryScanExceptionHasAReasonAndAnEndDate(): void
    {
        $sections = Yaml::parseFile(self::ROOT.'/.trivyignore.yaml', Yaml::PARSE_DATETIME);
        self::assertIsArray($sections);
        self::assertArrayHasKey('vulnerabilities', $sections);

        $latest = new \DateTimeImmutable('today +30 days', new \DateTimeZone('UTC'));
        foreach ($sections as $section => $exceptions) {
            foreach ($exceptions as $exception) {
                $name = $section.' : '.($exception['id'] ?? '?');
                self::assertNotSame('', trim($exception['statement'] ?? ''), "$name : la raison manque.");
                self::assertInstanceOf(\DateTimeInterface::class, $exception['expired_at'] ?? null, "$name : la date de fin manque.");
                self::assertLessThanOrEqual($latest, $exception['expired_at'], "$name : 30 jours au plus.");
            }
        }
    }

    public function testNoJobNorStepCanBeSkippedOrForgiven(): void
    {
        // « bash » écrit en toutes lettres : GitHub ajoute alors « -eo pipefail ».
        self::assertSame(['run' => ['shell' => 'bash']], $this->workflow()['defaults']);

        foreach ($this->jobs() as $name => $job) {
            // « needs » laisserait publier après un job en échec mais toléré.
            self::assertArrayNotHasKey('continue-on-error', $job, $name);
            self::assertArrayNotHasKey('defaults', $job, $name);
            foreach ($job['steps'] as $step) {
                self::assertArrayNotHasKey('continue-on-error', $step, $name);
                self::assertArrayNotHasKey('shell', $step, $name);
            }
            // La condition de publish est contrôlée plus haut, à la lettre.
            if ('publish' === $name) {
                continue;
            }
            self::assertArrayNotHasKey('if', $job, $name);
            foreach ($job['steps'] as $step) {
                // Seule la remise de l'image à publish dépend de la branche.
                if (isset($step['if'])) {
                    self::assertSame("github.event_name == 'push' && github.ref == 'refs/heads/main'", $step['if']);
                    self::assertStringNotContainsString('tests/', $step['run'] ?? '');
                    self::assertStringNotContainsString('compose', $step['run'] ?? '');
                }
            }
        }
    }

    /**
     * Les étapes sont lancées avec de faux outils, qui notent leurs appels : une commande écrite sans être lancée ne compte pas.
     * Puis chaque appel échoue à son tour, script de tests/ ou script Composer : son étape doit échouer, avec tous les journaux.
     */
    public function testEveryControlRunsAndItsFailureFailsItsStep(): void
    {
        $called = [];
        foreach (['quality', 'docker'] as $job) {
            foreach ($this->jobs()[$job]['steps'] as $step) {
                if (!isset($step['run'])) {
                    continue;
                }
                [$code, $output, $calls] = $this->runStep($step['run']);
                self::assertSame(0, $code, $output);
                self::assertNotEmpty($calls, $step['name'].' : rien n’est lancé.');
                foreach ($calls as $call) {
                    $called[] = $call;
                    [$code, $output] = $this->runStep($step['run'], $call);
                    self::assertNotSame(0, $code, "« $call » échoue, et son étape réussit.");
                    if (str_starts_with($call, 'tests/')) {
                        foreach ($calls as $journal) {
                            self::assertStringContainsString("journal de $journal", $output, "« $call » échoue : un journal manque.");
                        }
                    }
                }
            }
        }

        $scripts = array_map(static fn (string $script): string => 'tests/'.basename($script), glob(self::ROOT.'/tests/verifier-*.sh') ?: []);
        self::assertGreaterThanOrEqual(5, \count($scripts));
        $expected = [
            ...$scripts, 'tests/scanner-image.sh', 'php tests/verifier-couverture.php',
            'composer validate --strict', 'composer qualite', 'composer test:domaine', 'composer test -- --coverage-clover', 'composer mutation', 'composer audit',
        ];
        $missing = array_filter($expected, static fn (string $control): bool => [] === preg_grep('#(^|\s)'.preg_quote($control, '#').'(\s|$)#', $called));
        self::assertSame([], array_values($missing), 'Contrôles que la CI ne lance pas.');

        if (1 !== preg_match('#\bphp tests/verifier-couverture\.php \S+ (\d+)$#m', implode("\n", $called), $threshold)) {
            self::fail('La couverture n’a pas de seuil.');
        }
        self::assertGreaterThanOrEqual(90, (int) $threshold[1]);
    }

    /**
     * Un script bloqué doit être arrêté, puis tué, avant la limite de son étape : elle effacerait tous les journaux.
     */
    public function testABlockedScriptIsStoppedBeforeItsStep(): void
    {
        $job = $this->jobs()['docker'];
        $steps = array_values(array_filter($job['steps'], static fn (array $step): bool => str_contains($step['run'] ?? '', 'verifier-pannes.sh')));
        self::assertCount(1, $steps);
        self::assertArrayHasKey('timeout-minutes', $steps[0]);
        self::assertLessThan($job['timeout-minutes'], $steps[0]['timeout-minutes']);

        [, , $calls, $limits] = $this->runStep($steps[0]['run']);
        self::assertSame(['tests/verifier-charge.sh', 'tests/verifier-image.sh', 'tests/verifier-pannes.sh'], $this->sorted(array_map(static fn (string $call): string => explode(' ', $call)[0], $calls)));
        self::assertCount(\count($calls), $limits, 'Chaque script a sa limite.');
        foreach ($limits as $limit) {
            if (1 !== preg_match('/^--kill-after=(\d+) (\d+)$/', $limit, $seconds)) {
                self::fail("Limite illisible : $limit");
            }
            // « stop_grace_period » du worker : le nettoyage a au moins ce temps.
            self::assertGreaterThan(30, (int) $seconds[1]);
            // Une minute de reste, pour afficher les journaux.
            self::assertLessThanOrEqual(60 * $steps[0]['timeout-minutes'] - 60, (int) $seconds[1] + (int) $seconds[2]);
        }
    }

    /**
     * Lance une étape où « bash », « docker » et « timeout » ne font que noter leurs arguments. L'appel $failing échoue.
     *
     * @return array{int, string, list<string>, list<string>} code, sortie, appels, limites de temps
     */
    private function runStep(string $script, string $failing = ''): array
    {
        $folder = sys_get_temp_dir().'/ci-'.bin2hex(random_bytes(6));
        mkdir($folder);
        $fakes = <<<'BASH'
            noter() {
                printf '%s\n' "$(tr '\n' ' ' <<< "$*" | sed 's/ $//')" >> "$RUNNER_TEMP/appels"
                # « docker image inspect » rend l'identifiant de l'image ; les autres écrivent leur journal.
                if [[ "$*" == image\ inspect* ]]; then echo "$TESTED_ID"; else echo "journal de $*"; fi
                [[ "$*" != "$FAILING" ]]
            }
            bash() { noter "$@"; }
            docker() { noter "$@"; }
            # L'image porte sa date : un appel doit s'écrire pareil d'un passage à l'autre.
            date() { echo 2027-01-31T12:00:00Z; }
            # Le vrai « timeout » lancerait le vrai bash.
            timeout() {
                local limite=()
                while [[ "$1" == -* ]]; do limite+=("$1"); shift; done
                printf '%s\n' "${limite[*]} $1" >> "$RUNNER_TEMP/limites"
                shift
                "$@"
            }

            BASH;
        $process = new Process(['bash', '-eo', 'pipefail', '-c', $fakes.$script], env: [
            'RUNNER_TEMP' => $folder,
            'FAILING' => $failing,
            'TESTED_ID' => 'sha256:'.str_repeat('a', 64),
            'GITHUB_OUTPUT' => $folder.'/sorties',
            'GITHUB_SHA' => str_repeat('c', 40),
            'GITHUB_SERVER_URL' => 'https://github.example',
            'GITHUB_REPOSITORY' => 'essai/depot',
            'GITHUB_REPOSITORY_OWNER' => 'essai',
        ]);
        $lines = static fn (string $file): array => is_file("$folder/$file") ? array_values(array_filter(explode("\n", (string) file_get_contents("$folder/$file")))) : [];
        try {
            $code = $process->run();

            return [$code, $process->getOutput().$process->getErrorOutput(), $lines('appels'), $lines('limites')];
        } finally {
            array_map(unlink(...), glob($folder.'/*') ?: []);
            rmdir($folder);
        }
    }

    /**
     * @param list<string> $names
     *
     * @return list<string>
     */
    private function sorted(array $names): array
    {
        sort($names);

        return $names;
    }

    /**
     * Les images qu'un script nomme lui-même : après « docker run », « create » ou « pull », après « lancer » (tests/commun.sh), et
     * après FROM dans un Dockerfile écrit par le script. Une variable est remplacée par ses valeurs écrites dans le même script.
     *
     * @return list<string>
     */
    private function imagesOf(string $script): array
    {
        $script = (string) preg_replace(['/(?:^|\s)#\s.*$/m', '/\\\\\n/'], ['', ' '], $script);
        $word = '(?:"(?:\\\\.|[^"\\\\])*"|\'[^\']*\'|[^\s"\'])+';
        // Une option inconnue avec une valeur ferait prendre cette valeur pour l'image : le test échoue, et on complète la liste.
        $option = '(?:-e|-p|--name|--network|--user|--volume|--entrypoint)[ \t]+'.$word.'|-'.$word.'|"\$@"|"\$\{\w+\[@\]\}"';
        preg_match_all('/\b(?:docker\s+(?:run|create|pull)|lancer)[ \t]+(?:(?:'.$option.')[ \t]+)*+('.$word.')/', $script, $commands);
        preg_match_all('/(?:^|["\'])FROM\s+([^\s\\\\"\']+)/m', $script, $bases);

        $images = [];
        foreach ([...$commands[1], ...array_diff($bases[1], ['%s'])] as $image) {
            $image = trim($image, '"\'');
            if (1 === preg_match('/^\$\{?(\w+)\}?$/', $image, $variable)) {
                preg_match_all('/\b'.$variable[1].'=["\']?([^\s"\']+)/', $script, $values);
                array_push($images, ...$values[1]);
            } else {
                $images[] = $image;
            }
        }

        // Une valeur qui contient une variable vient d'un argument, ou désigne une image construite par le script.
        return array_values(array_filter($images, static fn (string $image): bool => !str_contains($image, '$')));
    }

    /** Lance l'étape avec un faux Docker, dont l'image chargée a l'identifiant $loaded. */
    private function runCheck(string $script, string $tested, string $loaded): int
    {
        $docker = 'docker() { [ "$1" != image ] || printf "%s\n" "$LOADED_ID"; }'."\n";
        $process = new Process(['bash', '-eo', 'pipefail', '-c', $docker.$script], env: [
            'TESTED_ID' => $tested,
            'LOADED_ID' => $loaded,
            'IMAGE' => 'registre.example/image',
            'GITHUB_SHA' => str_repeat('c', 40),
            'RUNNER_TEMP' => '/inexistant',
        ]);

        return $process->run();
    }

    /** @return array<string, mixed> */
    private function workflow(): array
    {
        return Yaml::parse($this->read('.github/workflows/ci.yml'));
    }

    /** @return array<string, array<string, mixed>> */
    private function jobs(): array
    {
        return $this->workflow()['jobs'];
    }

    private function read(string $path): string
    {
        return (string) file_get_contents(self::ROOT.'/'.$path);
    }
}
