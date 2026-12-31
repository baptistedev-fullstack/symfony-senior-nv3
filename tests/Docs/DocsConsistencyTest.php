<?php

namespace App\Tests\Docs;

use App\Cart\Domain\Cart;
use App\Cart\Domain\CodeStatus;
use App\Cart\Domain\Quantity;
use App\Catalog\Infrastructure\CatalogInstaller;
use App\Ordering\Domain\Order;
use App\Ordering\Domain\OrderStatus;
use App\Platform\Formats;
use App\Stock\Infrastructure\StockInstaller;
use App\Tests\Support\SourceClasses;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * La documentation reste fidèle au projet : liens, extraits de code, carte des contextes, événements, états, versions, variables
 * et étapes de la CI sont comparés à la source. Seul le test des routes démarre l'application. GlossaryTest contrôle les mots.
 */
final class DocsConsistencyTest extends KernelTestCase
{
    private const ROOT = __DIR__.'/../..';

    private const CONCEPT_FILES = [
        '01-parler-comme-le-metier.md',
        '02-les-contextes.md',
        '03-les-objets-valeur.md',
        '04-les-agregats.md',
        '05-les-promotions.md',
        '06-les-evenements.md',
        '07-de-la-commande-au-stock.md',
        '08-tester-un-domaine.md',
        '09-defendre-ce-choix.md',
    ];

    private const DIRECTORIES = ['.github', 'bin', 'config', 'docker', 'docs', 'infection', 'public', 'src', 'templates', 'tests', 'translations'];

    /** Cités sans être dans le dépôt : absents exprès, nom d'un paquet, ou propres à une machine. */
    private const NOT_IN_THE_REPOSITORY = ['src/Entity', 'infection/infection', '.env.local'];

    public function testRequiredDocsExist(): void
    {
        foreach (['README', 'docs/arborescence', 'docs/versions', 'docs/base-de-donnees', 'docs/docker', 'docs/ci-cd', 'docs/git', 'docs/glossaire', 'docs/formations/index'] as $name) {
            self::assertFileExists(self::ROOT."/$name.md");
        }
        self::assertSame(self::CONCEPT_FILES, array_map(basename(...), glob(self::ROOT.'/docs/formations/0?-*.md') ?: []));
    }

    // --- Liens, fichiers cités et extraits de code.

    public function testLinksAndAnchorsResolve(): void
    {
        $checked = 0;
        $broken = [];
        foreach ($this->markdownFiles() as $file) {
            foreach ($this->links($file) as $link) {
                ++$checked;
                [$path, $anchor] = explode('#', $link, 2) + [1 => ''];
                $target = '' === $path ? $file : \dirname($file).'/'.$path;
                if (!file_exists($target) || ('' !== $anchor && !\in_array($anchor, $this->anchors($target), true))) {
                    $broken[] = $this->fromRoot($file).' -> '.$link;
                }
            }
        }

        self::assertGreaterThan(0, $checked);
        self::assertSame([], $broken);
    }

    /** Un chemin écrit en `code`, sans lien, existe aussi. */
    public function testFilesCitedAsCodeExist(): void
    {
        $checked = 0;
        $missing = [];
        foreach ($this->markdownFiles() as $file) {
            preg_match_all('/`([^`\n]+)`/', $this->withoutFences($file), $matches);
            foreach (array_unique($matches[1]) as $code) {
                $isPath = 1 === preg_match('~^(?:'.implode('|', array_map(preg_quote(...), self::DIRECTORIES)).')/[\w./-]*$~', $code);
                $isRootFile = 1 === preg_match('~^(?:[\w.-]+\.(?:yaml|php|json|lock|md|neon|xml)|\.env[\w.]*|Dockerfile|LICENSE)$~', $code);
                if (!$isPath && !$isRootFile || \in_array($code, self::NOT_IN_THE_REPOSITORY, true)) {
                    continue;
                }
                ++$checked;
                if (!file_exists(self::ROOT.'/'.$code)) {
                    $missing[] = $this->fromRoot($file).' : '.$code;
                }
            }
        }

        self::assertGreaterThan(0, $checked);
        self::assertSame([], $missing);
    }

    public function testEveryConceptFileLinksToProjectCode(): void
    {
        foreach (self::CONCEPT_FILES as $name) {
            $links = $this->links(self::ROOT.'/docs/formations/'.$name);
            self::assertNotEmpty(preg_grep('~^\.\./\.\./(?!docs/|README)~', $links), "$name ne renvoie vers aucun fichier du projet.");
        }
    }

    /**
     * Un extrait PHP, YAML ou SQL est copié d'un fichier que la même page met en lien. Une ligne « … » marque une coupe. Ce qui
     * n'est pas dans le projet commence par « Exemple ».
     */
    public function testCodeExcerptsAreCopiedFromTheSource(): void
    {
        $checked = 0;
        foreach ($this->markdownFiles() as $file) {
            $sources = [];
            foreach ($this->links($file) as $link) {
                $path = \dirname($file).'/'.strtok($link, '#');
                if (is_file($path) && !str_ends_with($path, '.md')) {
                    $sources[] = self::squash((string) file_get_contents($path));
                }
            }

            preg_match_all('/^```(?:php|yaml|sql)\n(.*?)^```/ms', self::contents($file), $excerpts);
            foreach ($excerpts[1] as $excerpt) {
                if (1 === preg_match('~^(?://|#|--) Exemple~', $excerpt)) {
                    continue;
                }
                $parts = array_map(self::squash(...), preg_split('~^\s*(?://|#|--) …$~m', $excerpt) ?: []);
                $found = array_filter($sources, static fn (string $source): bool => array_all($parts, static fn (string $part): bool => str_contains($source, $part)));
                self::assertNotEmpty($found, $this->fromRoot($file)." : extrait absent des fichiers en lien.\n".$excerpt);
                ++$checked;
            }
        }

        self::assertGreaterThan(10, $checked);
    }

    /** docs/arborescence.md a un lien vers chaque fichier du dépôt ; les fiches ont leur liste dans le guide. */
    public function testEveryFileIsInTheTree(): void
    {
        $linked = array_map(fn (string $link): string => $this->fromRoot(self::ROOT.'/docs/'.strtok($link, '#')), $this->links(self::ROOT.'/docs/arborescence.md'));

        $files = array_filter(glob(self::ROOT.'/{,.}*', \GLOB_BRACE) ?: [], is_file(...));
        foreach (self::DIRECTORIES as $directory) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::ROOT.'/'.$directory, \FilesystemIterator::SKIP_DOTS)) as $file) {
                $files[] = $file->getPathname();
            }
        }
        // Ce que Git ignore, dont les copies « nom 2.php » d'iCloud, et les .gitignore qui gardent un dossier vide.
        $elsewhere = '~^public/bundles/|^docs/(?:formations/|arborescence\.md$)|^\.env\..*local|^\.php-cs-fixer\.(?:php|cache)$|^phpunit\.xml$|^\.deptrac\.cache$|^infection/[\w.-]+\.log$|(?:^|/)\.DS_Store$|/\.gitignore$| \d+(?:\.\w+)*$~';
        $files = array_filter(array_map($this->fromRoot(...), $files), static fn (string $path): bool => 1 !== preg_match($elsewhere, $path));

        self::assertContains('.github/workflows/ci.yml', $files);
        self::assertSame([], array_values(array_diff($files, $linked)), 'Fichiers absents de docs/arborescence.md.');
    }

    // --- Ce qu'un lecteur ne doit pas trouver.

    /** Blocs de code compris : un exemple de terminal peut montrer un chemin ou une adresse. */
    public function testDocsHideWhatOnlyMattersToTheAuthor(): void
    {
        $patterns = [
            '~/Users/|/private/tmp~' => 'un chemin de la machine',
            '/bapti(?!stedev-)/i' => 'le nom de la personne',
            '/\b(?:Tasks? ?\d+|Rulings?|task-\d+)\b/i' => 'un mot du chantier',
            '/\.(?:php|js|twig|yaml|yml|sh|md):\d+|#L\d+|\blignes? \d+\b/iu' => 'un numéro de ligne',
            '/\b\d+ (?:tests?|assertions?)\b/iu' => 'un nombre de tests, vite périmé',
            '/\x{2014}/u' => 'un tiret long',
            '/[\w.+-]+@[\w-]+\.\w+/' => 'une adresse e-mail',
            // Une commande à copier ne doit pas échouer une fois ce jour passé.
            '/--until=\d+/' => 'une date qui passera',
            // Senior-Nv5 n'existe pas encore : son nom, sans lien.
            '~github\.com/[\w-]+/symfony-senior-nv5~' => 'un lien mort',
        ];

        $found = [];
        foreach ($this->markdownFiles() as $file) {
            foreach ($patterns as $pattern => $label) {
                if (1 === preg_match($pattern, self::contents($file), $match)) {
                    $found[] = \sprintf('%s : %s (« %s »)', $this->fromRoot($file), $label, $match[0]);
                }
            }
        }

        self::assertSame([], $found);
    }

    // --- Les contextes.

    /**
     * Une flèche suit l'information : du contexte qui publie un Contract à celui qui a le droit de le lire. Pointillée, elle
     * nomme les événements qui passent par la file ; pleine, c'est une lecture directe.
     */
    public function testTheContextMapsMatchDeptracAndMessenger(): void
    {
        $published = $this->publishedEvents();
        $expected = [];
        foreach ($this->yaml('deptrac.yaml')['deptrac']['ruleset'] as $layer => $allowed) {
            foreach (preg_grep('/Contract$/', $allowed) ?: [] as $contract) {
                $from = substr($contract, 0, -\strlen('Contract'));
                $to = (string) preg_replace('/(?:Domain|Application|Contract|Infrastructure)$/', '', $layer);
                if ($from !== $to) {
                    $names = array_keys(array_filter($published, static fn (string $class): bool => str_starts_with($class, "App\\$from\\")));
                    $expected["$from vers $to"] = [] === $names ? 'lecture directe' : implode(', ', $names);
                }
            }
        }
        self::assertNotEmpty($expected);

        foreach (['README.md', 'docs/formations/02-les-contextes.md'] as $file) {
            preg_match_all('/^ +(\w+) (-->|-\.->)\|([^|]+)\| (\w+)$/m', $this->section($file, 'La carte des contextes'), $arrows, \PREG_SET_ORDER);
            $drawn = [];
            foreach ($arrows as [, $from, $line, $label, $to]) {
                $drawn["$from vers $to"] = '-->' === $line ? 'lecture directe' : $label;
            }
            self::assertSameTable($expected, $drawn);
        }
    }

    /** Fiche 6 : chaque événement publié, ce qu'il contient, qui le publie et qui le reçoit. */
    public function testPublishedEventsTableMatchesTheClasses(): void
    {
        $contexts = ['Ordering' => 'Commande', 'Stock' => 'Stock'];
        $expected = [];
        foreach ($this->publishedEvents() as $name => $class) {
            $fields = array_map(static fn (\ReflectionProperty $field): string => '`'.$field->getName().'`', (new \ReflectionClass($class))->getProperties());
            $handlers = [];
            foreach (glob(self::ROOT.'/src/*/Infrastructure/Messaging/*.php') ?: [] as $file) {
                if (str_contains(self::contents($file), "($name \$message)")) {
                    $handlers[] = basename($file, '.php');
                }
            }
            $expected[$name] = implode(', ', $fields).' | '.$contexts[explode('\\', $class)[1]].' | '.implode(', ', $handlers);
        }

        preg_match_all('/^\| \[(\w+)\]\([^)]+\) \| ([^|]+ \| [^|]+) \| \[(\w+)\]\([^)]+\) \|$/m', $this->section('docs/formations/06-les-evenements.md', 'La liste des événements publiés'), $rows, \PREG_SET_ORDER);
        $actual = [];
        foreach ($rows as [, $name, $columns, $handler]) {
            $actual[$name] = "$columns | $handler";
        }
        self::assertSameTable($expected, $actual);
    }

    public function testStatesTablesMatchTheEnums(): void
    {
        self::assertSame(array_column(OrderStatus::cases(), 'value'), array_keys($this->table('docs/formations/04-les-agregats.md', 'Les états d\'une commande')));
        self::assertSame(array_column(CodeStatus::cases(), 'name'), array_keys($this->table('docs/formations/05-les-promotions.md', 'Les cinq états du code')));
    }

    /** L'arborescence : ce que chaque couche peut utiliser. */
    public function testLayersTableMatchesDeptrac(): void
    {
        $expected = array_map(
            static fn (array $allowed): string => [] === $allowed ? 'rien' : '`'.implode('`, `', $allowed).'`',
            $this->yaml('deptrac.yaml')['deptrac']['ruleset'],
        );

        self::assertSameTable($expected, $this->table('docs/arborescence.md', 'Les couches'));
    }

    // --- Ce que fait l'application.

    public function testRoutesTableMatchesTheRouter(): void
    {
        $expected = [];
        foreach (self::getContainer()->get('router')->getRouteCollection() as $name => $route) {
            if (!str_starts_with((string) $name, '_')) {
                $expected[] = \sprintf('| `%s` | `%s` |', $route->getPath(), implode('`, `', $route->getMethods()));
            }
        }
        preg_match_all('/^\| `\/[^`]*` \| [^|]+ \|/m', $this->read('README.md'), $rows);

        self::assertNotEmpty($expected);
        self::assertEqualsCanonicalizing($expected, $rows[0]);
    }

    /** Les produits, leurs prix et le stock que « app:shop:install » crée. */
    public function testInstalledShopTableMatchesTheInstallers(): void
    {
        $products = (new \ReflectionClassConstant(CatalogInstaller::class, 'PRODUCTS'))->getValue();
        $stock = (new \ReflectionClassConstant(StockInstaller::class, 'STOCK'))->getValue();
        $expected = [];
        foreach ($products as $ref => [$name, $cents]) {
            $expected[] = \sprintf('| %s | `%s` | %s | %d |', $name, $ref, str_replace("\u{00A0}", ' ', Formats::euros($cents)), $stock[$ref]);
        }
        preg_match_all('/^\| [^|]+ \| `[A-Z]+` \| .+ \|$/m', $this->section('README.md', 'La boutique installée'), $rows);

        self::assertNotEmpty($expected);
        self::assertSame($expected, $rows[0]);
    }

    public function testFiguresMatchTheSettings(): void
    {
        $rules = $this->section('README.md', 'Les règles de la boutique');
        self::assertStringContainsString('de 1 à '.Quantity::MAX.' exemplaires', $rules);
        self::assertStringContainsString((new \ReflectionClassConstant(Cart::class, 'MAX_PRODUCTS'))->getValue().' produits différents', $rules);
        self::assertStringContainsString(new \DateInterval((new \ReflectionClassConstant(Order::class, 'CANCELLATION_DELAY'))->getValue())->h.' heures', $rules);

        // Le coût annoncé : une borne, pour ne pas le corriger à chaque fichier.
        $files = (int) self::firstMatch('/plus de (\d+) fichiers PHP/', $this->read('docs/formations/09-defendre-ce-choix.md'));
        self::assertEqualsWithDelta($files + 10, \count(SourceClasses::under()), 10);

        $failures = $this->read('docs/formations/07-de-la-commande-au-stock.md');
        $async = $this->yaml('config/packages/messenger.yaml')['messenger']['transports']['async'];
        self::assertStringContainsString('`redeliver_timeout` | '.self::firstMatch('/redeliver_timeout=(\d+)/', $async['dsn']).' s |', $failures);
        self::assertStringContainsString('`get_notify_timeout` | '.((int) self::firstMatch('/get_notify_timeout=(\d+)/', $async['dsn']) / 1000).' s |', $failures);
        $delays = [];
        for ($retry = 0; $retry < $async['retry_strategy']['max_retries']; ++$retry) {
            $delays[] = $async['retry_strategy']['delay'] * $async['retry_strategy']['multiplier'] ** $retry / 1000;
        }
        self::assertStringContainsString(implode(', ', \array_slice($delays, 0, -1)).' et '.array_last($delays).' secondes', $failures);

        foreach (['domaine', 'infection'] as $config) {
            self::assertStringContainsString(self::firstMatch('/minMsi: (\d+)/', $this->read("infection/$config.json5")).' %', $this->read('docs/formations/08-tester-un-domaine.md'));
        }
        self::assertStringContainsString(self::firstMatch('/couverture\.xml (\d+)$/m', $this->read('.github/workflows/ci.yml')).' %', $this->read('docs/ci-cd.md'));
        self::assertStringContainsString(self::firstMatch('/--memory-limit=(\d+)M/', $this->read('compose.prod.yaml')).' Mo', $this->read('docs/docker.md'));
    }

    // --- Versions et images.

    public function testVersionsMatchTheLockFile(): void
    {
        $versions = $this->read('docs/versions.md');
        $composer = json_decode($this->read('composer.json'), true, flags: \JSON_THROW_ON_ERROR);
        $lock = json_decode($this->read('composer.lock'), true, flags: \JSON_THROW_ON_ERROR);
        $locked = array_column([...$lock['packages'], ...$lock['packages-dev']], 'version', 'name');

        $expected = [];
        foreach (array_keys([...$composer['require'], ...$composer['require-dev']]) as $package) {
            if (str_contains($package, '/')) {
                $expected[$package] = $locked[$package];
            }
        }
        preg_match_all('/^\| `([\w.-]+\/[\w.-]+)` \| ([^|]+) \|/m', $versions, $rows);
        self::assertSameTable($expected, array_combine($rows[1], $rows[2]));

        $dockerfile = $this->read('Dockerfile');
        self::assertStringContainsString('| FrankenPHP | '.self::firstMatch('/dunglas\/frankenphp:([\d.]+)-php/', $dockerfile).' |', $versions);
        self::assertStringContainsString('| PHP | '.self::firstMatch('/\(PHP ([\d.]+)\)/', $dockerfile).' |', $versions);
        self::assertStringContainsString('| Symfony | '.$composer['extra']['symfony']['require'].' |', $versions);
    }

    public function testPinnedImagesAndActionsAreListed(): void
    {
        $versions = $this->read('docs/versions.md');
        $digests = [];
        foreach (['Dockerfile', 'compose.yaml', 'compose.prod.yaml', ...array_map($this->fromRoot(...), glob(self::ROOT.'/tests/*.sh') ?: [])] as $file) {
            $content = $this->read($file);
            preg_match_all('/([\w\/-]+)@sha256:([0-9a-f]{12})/', $content, $images, \PREG_SET_ORDER);
            foreach ($images as [, $name, $digest]) {
                // L'étiquette est en commentaire, sur la ligne qui précède l'empreinte.
                $tag = self::firstMatch('~# (?:Étiquette correspondante : )?'.preg_quote($name, '~').':([\w.-]+).*\n.*@sha256:'.$digest.'~', $content);
                // La même image sert à deux fichiers Compose : chacun doit porter la même étiquette.
                self::assertSame($digests[$digest] ?? "$name:$tag", "$name:$tag", $file);
                $digests[$digest] = "$name:$tag";
            }
        }
        preg_match_all('/^\| `([^`]+)` \| `([0-9a-f]{12})` \|/m', $versions, $rows);
        self::assertSameTable($digests, array_combine($rows[2], $rows[1]));

        preg_match_all('/uses: ([\w\/-]+)@[0-9a-f]{40} # (v[\d.]+)/', $this->read('.github/workflows/ci.yml'), $actions, \PREG_SET_ORDER);
        self::assertNotEmpty($actions);
        foreach ($actions as [, $action, $version]) {
            self::assertStringContainsString("`$action` $version", $versions);
        }
    }

    /** « Nouveau » ou « plus ancien » : la version où le journal du paquet annonce l'élément pour la première fois. */
    public function testVersionsOfTheNoveltiesMatchTheChangelogs(): void
    {
        $versions = $this->read('docs/versions.md');
        foreach ([
            ['`Range`', 'Validator', 'validator', 'Add support for `BcMath\Number` values in the `Range`'],
            ['`CollectionDenormalizer`', 'DoctrineBridge', 'doctrine-bridge', 'Add `CollectionDenormalizer`'],
            ['L\'option `messages`', 'Messenger', 'messenger', 'Add the `messages` option of buses'],
            ['`messenger:`', 'Messenger', 'messenger', 'Add `MessengerBundle`'],
            ['`cache:`', 'Cache', 'cache', 'Add `CacheBundle`'],
            ['`router:`', 'Routing', 'routing', 'Add `RouterBundle`'],
            ['jetons CSRF', 'FrameworkBundle', 'framework-bundle', 'Add `framework.csrf_protection.stateless_token_ids`'],
        ] as [$element, $component, $package, $announcement]) {
            $since = null;
            foreach (explode("\n", $this->read("vendor/symfony/$package/CHANGELOG.md")) as $line) {
                if (1 === preg_match('/^\d+\.\d+$/', $line)) {
                    $since = $line;
                }
                if (str_starts_with($line, " * $announcement")) {
                    break;
                }
            }
            self::assertStringStartsWith(" * $announcement", $line, "$package : annonce introuvable.");
            self::assertMatchesRegularExpression('/^\|.*'.preg_quote($element, '/').".*\\| $component $since \\|/m", $versions, $element);
        }
    }

    // --- Docker, commandes et CI.

    /** Les variables que lit compose.prod.yaml, avec leur valeur par défaut. */
    public function testComposeVariablesMatchTheFile(): void
    {
        $file = (string) preg_replace('/^\s*#.*$/m', '', $this->read('compose.prod.yaml'));
        $expected = ['SYMFONY_TRUSTED_PROXIES' => 'aucune'];
        preg_match_all('/\$\{([A-Z_]+)(:?[-?])((?:[^{}]|\$\{[^{}]*\})*)\}/', $file, $variables, \PREG_SET_ORDER);
        foreach ($variables as [, $name, $operator, $value]) {
            $expected[$name] = ':?' === $operator ? '**obligatoire**' : "`$value`";
        }
        self::assertArrayHasKey('APP_SECRET', $expected);

        self::assertSameTable($expected, $this->table('docs/docker.md', 'Les variables'));
    }

    public function testServicesTableMatchesTheFile(): void
    {
        self::assertSame(array_keys($this->yaml('compose.prod.yaml')['services']), array_keys($this->table('docs/docker.md', 'La production')));
    }

    /** Une commande citée existe : scripts de Composer, commandes du projet, scripts de vérification. */
    public function testCitedCommandsExist(): void
    {
        $all = implode("\n", array_map(self::contents(...), $this->markdownFiles()));

        preg_match_all('/composer ((?:test|mutation|qualite|architecture)[\w:]*)/', $all, $scripts);
        self::assertNotEmpty($scripts[1]);
        self::assertSame([], array_diff($scripts[1], array_keys(json_decode($this->read('composer.json'), true)['scripts'])));

        preg_match_all('/\bapp:[a-z]+:[a-z]+/', $all, $commands);
        preg_match_all('/name: \'(app:[a-z:]+)\'/', implode("\n", array_map(self::contents(...), glob(self::ROOT.'/src/{Platform,*/Infrastructure}/Console/*Command.php', \GLOB_BRACE) ?: [])), $existing);
        self::assertEqualsCanonicalizing($existing[1], array_unique($commands[0]));

        preg_match_all('~bash (tests/[\w/-]+\.sh)~', $all, $checks);
        self::assertNotEmpty($checks[1]);
        foreach ($checks[1] as $script) {
            self::assertFileExists(self::ROOT.'/'.$script);
        }
    }

    public function testStepsOfTheCiAreListed(): void
    {
        foreach ($this->yaml('.github/workflows/ci.yml')['jobs'] as $job => $settings) {
            preg_match_all('/^\| (?!Étape \||-)([^|]+) \| [^|]+ \|$/m', $this->section('docs/ci-cd.md', "`$job`"), $rows);
            self::assertSame(array_column($settings['steps'], 'name'), $rows[1], $job);
        }

        preg_match_all('/^echo \'== (.+)\'$/m', $this->read('tests/verifier-image.sh'), $titles);
        self::assertNotEmpty($titles[1]);
        foreach ($titles[1] as $title) {
            self::assertStringContainsString("| $title |", $this->read('docs/ci-cd.md'));
        }
    }

    /** Une mauvaise adresse enverrait vers l'image d'un autre niveau. */
    public function testReadmeStartsWithThePublishedImage(): void
    {
        $image = self::firstMatch('/\$\{IMAGE:-([^}]+)\}/', $this->read('compose.prod.yaml'));
        $start = $this->section('README.md', 'Démarrage avec l\'image publiée');
        $previous = -1;
        foreach (['git clone', 'openssl rand', 'export COMPOSE_ENV_FILES', "docker pull --platform linux/amd64 $image", 'docker compose up -d --wait', 'app:shop:install', 'http://127.0.0.1:8080', 'docker compose stop worker', 'docker compose start worker'] as $step) {
            $position = strpos($start, $step);
            self::assertIsInt($position, "Le démarrage doit contenir « $step ».");
            self::assertGreaterThan($previous, $position, "« $step » vient trop tôt.");
            $previous = $position;
        }
    }

    // --- Outils.

    /**
     * Les lignes du premier tableau de la section : première colonne, sans lien ni accents graves, puis la deuxième.
     *
     * @return array<string, string>
     */
    private function table(string $file, string $title): array
    {
        preg_match_all('/^\| (?:\[`?|`)([\w.-]+)`?(?:\]\([^)]+\))? \| (.+?) \|/m', $this->section($file, $title), $rows);

        return array_combine($rows[1], $rows[2]);
    }

    /**
     * Les classes que la file transporte, par nom court.
     *
     * @return array<string, class-string>
     */
    private function publishedEvents(): array
    {
        $events = [];
        foreach ($this->yaml('config/packages/messenger.yaml')['messenger']['buses']['event.bus']['messages'] as $class) {
            self::assertTrue(class_exists($class), $class);
            $events[basename(strtr($class, '\\', '/'))] = $class;
        }
        self::assertNotEmpty($events);

        return $events;
    }

    /**
     * @param array<string, string> $expected
     * @param array<string, string> $actual
     */
    private static function assertSameTable(array $expected, array $actual): void
    {
        ksort($expected);
        ksort($actual);
        self::assertSame($expected, $actual);
    }

    /** Le texte d'un titre jusqu'au titre suivant de même niveau ou plus haut. */
    private function section(string $file, string $title): string
    {
        // Les commentaires « # » des blocs de code ne sont pas des titres.
        $level = 0;
        $fence = false;
        $text = '';
        foreach (explode("\n", $this->read($file)) as $line) {
            $fence = str_starts_with($line, '```') ? !$fence : $fence;
            if (!$fence && 1 === preg_match('/^(#+) (.+)$/', $line, $heading)) {
                if (0 === $level && $heading[2] === $title) {
                    $level = \strlen($heading[1]);
                    continue;
                }
                if ($level > 0 && \strlen($heading[1]) <= $level) {
                    break;
                }
            }
            $text .= 0 === $level ? '' : $line."\n";
        }
        self::assertGreaterThan(0, $level, "$file : « $title » introuvable.");

        return $text;
    }

    private static function firstMatch(string $pattern, string $subject): string
    {
        self::assertSame(1, preg_match($pattern, $subject, $match), "Introuvable : $pattern");

        return $match[1];
    }

    /** @return list<string> */
    private function markdownFiles(): array
    {
        $files = [self::ROOT.'/README.md', self::ROOT.'/AGENTS.md', ...glob(self::ROOT.'/docs/*.md') ?: [], ...glob(self::ROOT.'/docs/formations/*.md') ?: []];

        return array_values(array_filter($files, static fn (string $file): bool => 1 !== preg_match('/ \d+\.md$/', $file)));
    }

    /**
     * Les cibles des liens vers le dépôt, sans les adresses https.
     *
     * @return list<string>
     */
    private function links(string $file): array
    {
        preg_match_all('/\]\(([^)\s]+)\)/', $this->withoutFences($file), $matches);

        return array_values(array_filter($matches[1], static fn (string $target): bool => !str_contains($target, '://')));
    }

    /**
     * Les ancres que GitHub donne aux titres : minuscules, ponctuation retirée, espaces en tirets.
     *
     * @return list<string>
     */
    private function anchors(string $file): array
    {
        preg_match_all('/^#{1,6} +(.+)$/m', $this->withoutFences($file), $matches);

        return array_map(static fn (string $heading): string => str_replace(' ', '-', (string) preg_replace('/[^\p{L}\p{M}\p{N}_ -]/u', '', mb_strtolower(trim($heading)))), $matches[1]);
    }

    private function withoutFences(string $file): string
    {
        return (string) preg_replace('/^ *```.*?^ *```/ms', '', self::contents($file));
    }

    /** Sans les espaces, qui changent avec le retrait. */
    private static function squash(string $code): string
    {
        return (string) preg_replace('/\s+/', '', $code);
    }

    private function fromRoot(string $file): string
    {
        return substr(realpath($file) ?: $file, \strlen((string) realpath(self::ROOT)) + 1);
    }

    /** @return array<string, mixed> */
    private function yaml(string $file): array
    {
        return Yaml::parse($this->read($file));
    }

    private function read(string $file): string
    {
        return self::contents(self::ROOT.'/'.$file);
    }

    private static function contents(string $path): string
    {
        self::assertFileExists($path);

        return (string) file_get_contents($path);
    }
}
