# Git

Les bases (commit, branche, index, pull request) sont dans [la fiche du premier niveau](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/08-git.md). Voici ce qui est propre à ce projet.

## Les branches

| Branche | Rôle |
|---|---|
| `main` | Doit rester en état de marche. Une arrivée publie une image si la CI réussit ([ci-cd.md](ci-cd.md)) |
| `feat/panier-commande` | La construction de ce niveau |

Une branche sert à un seul sujet, et rejoint `main` par une pull request, une fois la CI verte.

## Les messages de commit

Ils suivent la convention [Conventional Commits](https://www.conventionalcommits.org/fr/v1.0.0/) : un type, deux points, puis ce que fait le changement.

| Type | Usage | Exemple tiré de l'historique |
|---|---|---|
| `feat` | Une fonction de plus | `feat: relie la commande et le stock par la file de messages` |
| `fix` | Une correction | `fix: garde une réponse contradictoire dans la file failed après un rejeu` |
| `refactor` | Le code change, pas ce qu'il fait | `refactor: resserre les références et les tests du panier` |
| `test` | Les tests seuls | `test: garde Shared dans l'isolation et refuse un article sans référence` |
| `docs` | La documentation | `docs: ajoute la documentation de formation` |

Un bon message dit l'effet, pas le geste. « Publie un panier lu une seule fois » se comprend sans ouvrir le code. « Modifie PublishedCarts » n'apprend rien.

## Lire l'histoire du projet

```bash
git log --oneline --reverse
```

L'ordre des commits va du métier vers l'extérieur :

1. le catalogue, le panier et ses promotions, sans framework ;
2. la commande et le stock, avec leurs événements ;
3. les cas d'usage et les contrats entre contextes ;
4. la base, un schéma par contexte ;
5. la file entre la commande et le stock ;
6. les pages, l'image, les pannes et la CI.

Les commits `fix` valent la lecture. Chacun corrige un défaut trouvé en relisant ou en essayant, par exemple un panier dont la version et les lignes pouvaient dater de deux instants :

```bash
git log --oneline --grep='^fix'
```

`git show` suivi d'un identifiant affiche la correction, avec son test.

## Ce qui n'est jamais commité

| Fichier | Pourquoi |
|---|---|
| `.env.local` et ses variantes | Vos valeurs personnelles |
| `config/secrets/**/*.decrypt.private.php` | Une clé qui ouvre les secrets chiffrés de Symfony. Le projet n'en a pas, mais la règle est là |
| `vendor/`, `var/` | Ils se refont avec une commande |
| `boutique.env` | Les secrets de production. Le [README](../README.md#démarrage-avec-limage-publiée) le crée hors du dépôt |

Les règles des trois premières lignes sont dans [.gitignore](../.gitignore). `boutique.env` n'y est pas : seul son emplacement, hors du dépôt, le protège. Ne le copiez pas dedans. Les fichiers [.env](../.env), [.env.dev](../.env.dev) et [.env.test](../.env.test) sont commités : ils ne contiennent que des valeurs de développement, donc publiques. L'image de production refuse leurs valeurs de `APP_SECRET` ([docker.md](docker.md#le-refus-de-démarrer)).

Un secret commité par erreur reste dans l'historique, même supprimé ensuite. Il faut le remplacer, pas seulement l'effacer.
