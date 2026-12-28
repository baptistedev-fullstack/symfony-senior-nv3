# AGENTS.md

Règles pour un assistant de code qui travaille sur ce dépôt. Le projet est une petite boutique avec Symfony 8.2, en DDD. C'est un dépôt de formation : le code et la documentation doivent se lire facilement.

## Les commandes

Tout passe par l'image de développement. N'utilisez ni le PHP de la machine, ni l'outil `symfony` : la version et les extensions seraient différentes.

```bash
docker compose build app
docker compose run --rm app composer install
docker compose run --rm app composer test:domaine
docker compose run --rm app composer test
docker compose run --rm app composer qualite
docker compose run --rm app composer mutation
docker compose run --rm app php bin/console debug:messenger
```

- Pendant le travail : `docker compose run --rm app vendor/bin/phpunit --filter NomDuTest`.
- Avant un commit : `composer test` et `composer qualite`, sans erreur ni dépréciation.
- Après un changement du serveur web ou de l'image : `docker build -t senior-nv3-prod .`, puis `bash tests/verifier-image.sh senior-nv3-prod`.
- Après un changement du worker, de la file ou des verrous : aussi `bash tests/verifier-pannes.sh senior-nv3-prod` et `bash tests/verifier-charge.sh senior-nv3-prod`.
- `docker compose down` arrête la base de développement.

## Les contextes

Quatre contextes : `Catalog`, `Cart`, `Ordering`, `Stock`. Chacun a les mêmes dossiers dans `src/` :

| Dossier | Contient | Peut utiliser |
|---|---|---|
| `Domain/` | Les règles, les événements de domaine, les refus | `Shared`, `BcMath\Number` |
| `Application/` | Les cas d'usage et leurs ports | Son domaine, `Shared`, `Psr\Clock\ClockInterface` |
| `Contract/` | Ce que le contexte publie | PHP seulement |
| `Infrastructure/` | Web, console, Doctrine, file | Son contexte, `Shared`, `Platform`, les bibliothèques, et les contrats permis par la carte |

- [deptrac.yaml](deptrac.yaml) vérifie ces règles. N'y ajoutez pas d'exception : un besoin nouveau passe par un `Contract`.
- Un contexte ne nomme ni la table, ni le gabarit d'un autre, même dans une chaîne : [ContextBoundariesTest](tests/Architecture/ContextBoundariesTest.php) le vérifie. Un lien ou un formulaire vers la page d'un autre contexte est permis.
- Une flèche de plus entre deux contextes est une décision d'architecture. Demandez avant de l'ajouter.
- Un contrat ne contient que des chaînes, des entiers, des tableaux et ses propres classes. `Money` n'y entre pas.
- `src/Shared/` contient `Money` et trois outils, et aucune règle d'un contexte.

## Le domaine

- Un agrégat a un constructeur privé et une ou plusieurs fabriques nommées comme le métier. Il se relit par `restore()`, ou par sa fabrique s'il n'a pas d'autre état (`ThreeForTwo::on()`). La relecture revérifie les invariants.
- Aucun `set…`. Une méthode porte le nom d'un geste du métier.
- Une transaction modifie un seul agrégat. L'exception assumée est la réservation du stock ([fiche 4](docs/formations/04-les-agregats.md#la-règle-et-son-exception)).
- Un mot nouveau du métier s'ajoute à [docs/glossaire.md](docs/glossaire.md).
- Un refus est une classe sans message. Son texte est dans le fichier `*RefusalMessages.php` de son contexte.

## La file

- Un événement de domaine ne part jamais tel quel : `QueuedOrderEvents` et `QueuedStockEvents` le traduisent en classe de `Contract/`.
- Un message peut arriver deux fois. Chaque handler doit donner le même résultat la seconde fois.
- Les articles du stock se verrouillent dans l'ordre des références ([fiche 7](docs/formations/07-de-la-commande-au-stock.md#lordre-des-verrous)).
- Les transports restent en `doctrine://default` : le message part dans la transaction de la commande.
- Aucun handler ne lance `UnrecoverableMessageHandlingException` : un message rejoué depuis `failed` serait supprimé.
- Une course se teste avec `RaceTestCase`, qui prouve l'attente. Jamais avec une pause.

## Le style

- Interface, documentation, commentaires et messages de commit en français, avec les accents. Noms du code en anglais.
- Un commentaire explique un pourquoi, en une ou deux phrases. Il ne raconte pas le code.
- Le schéma change seulement par une migration.
- Une correction commence par un test qui échoue.
- Un changement ne contient que ce que la tâche demande.
- Commits : [docs/git.md](docs/git.md).

## La documentation

`tests/Docs/` compare la documentation au projet. Un fichier ajouté doit figurer dans [docs/arborescence.md](docs/arborescence.md), une classe du domaine dans [docs/glossaire.md](docs/glossaire.md). Un extrait de code doit être la copie exacte de sa source.

## La sécurité

- La référence d'une commande et l'identifiant d'un panier ne vont jamais dans un journal.
- N'élargissez pas `trusted_hosts`, et n'ajoutez pas `x-forwarded-host` : [docs/docker.md](docs/docker.md#lhôte-est-contrôlé) dit pourquoi.
- Ni session, ni JavaScript, ni style en ligne, ni ressource d'un autre site. La `Content-Security-Policy` de [docker/Caddyfile](docker/Caddyfile) bloque les trois derniers.
- Jamais de `.env.local` ni de clé privée dans un commit.

## En cas de doute

Lisez la version installée : `vendor/symfony/<paquet>/CHANGELOG.md`, `config/reference.php`, et les commandes `debug:` et `lint:` de la console.
