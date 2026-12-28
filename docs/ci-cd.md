# CI/CD

La **CI** (intégration continue) lance les vérifications à chaque changement. La **CD** (livraison continue) publie le résultat. Les deux sont dans [ci.yml](../.github/workflows/ci.yml), exécuté par GitHub Actions.

```mermaid
flowchart LR
    Q[quality<br/>le code] --> P
    D[docker<br/>l'image] --> P
    P[publish<br/>main seulement] --> G[(GHCR)]
```

- Sur une **pull request**, `quality` et `docker` tournent. Rien n'est publié.
- Sur **`main`**, `publish` suit si les deux ont réussi.

**L'idée centrale : l'image publiée est celle qui a été testée.** Elle est construite une seule fois. `publish` ne la reconstruit pas : il reçoit le fichier et compare son identifiant. Une seconde construction pourrait donner une image différente, que personne n'aurait essayée.

## `quality`

Le code, dans l'image de développement et avec le PostgreSQL de [compose.yaml](../compose.yaml).

| Étape | Ce qu'elle attrape |
|---|---|
| Construire l'image de développement | Un `Dockerfile` cassé |
| Valider composer.json | Un `composer.lock` qui n'a pas suivi |
| Installer les dépendances | Un paquet introuvable |
| Vérifier le style, la configuration, les types et les dépendances entre couches | `composer qualite`, dont Deptrac |
| Tester le domaine sans framework | `composer test:domaine` : une règle qui aurait besoin de Symfony |
| Vérifier le schéma et lancer les tests | Une migration oubliée, une course perdue, un document qui ne correspond plus au code |
| Vérifier la couverture | Moins de 90 % des lignes exécutées par les tests |
| Vérifier que les tests détectent une règle modifiée | `composer mutation` ([fiche 8](formations/08-tester-un-domaine.md#la-mutation)) |
| Chercher les failles connues des dépendances | Une faille publiée dans un paquet PHP |

La couverture est lue par [verifier-couverture.php](../tests/verifier-couverture.php) : PHPUnit la mesure, mais ne fixe pas de minimum.

## `docker`

L'image de production, construite puis essayée comme une boîte fermée.

| Étape | Ce qu'elle attrape |
|---|---|
| Construire l'image de production | Une construction qui dépend d'un fichier absent du dépôt |
| Préparer l'image de développement | Rien : l'étape suivante a besoin de Deptrac |
| Vérifier que Deptrac détecte une faute | Des règles qui ne regardent plus rien |
| Vérifier l'image de production, les pannes et la charge | Trois scripts lancés ensemble : voir [le détail](#les-trois-scripts-de-limage) |
| Chercher les failles de l'image | Une faille haute ou critique qui a un correctif |
| Vérifier l'envoi d'une image | Un envoi qui n'essaierait pas de nouveau après une panne |
| Exporter l'image testée | Une image remplacée pendant les essais. Sur `main` seulement |
| Confier l'image testée au job publish | Un fichier manquant. Sur `main` seulement |

## `publish`

Le seul job qui a le droit d'écrire un paquet. Il ne tourne que dans le dépôt d'origine : dans une copie sur GitHub (*fork*), il est ignoré.

| Étape | Ce qu'elle fait |
|---|---|
| Récupérer l'image testée | Reçoit le fichier du job `docker` |
| Charger l'image et vérifier que c'est celle qui a été testée | Compare les identifiants, et s'arrête s'ils diffèrent |
| Se connecter à GHCR | Avec le jeton que GitHub crée pour cette exécution |
| Envoyer l'image du commit | L'étiquette `sha-…`, en trois essais au plus |
| Envoyer latest si le commit est la tête de main | L'étiquette `latest`, si aucun commit plus récent n'est arrivé |
| Se déconnecter de GHCR | Toujours, même après un échec |

## `latest` et `sha-…`

- `sha-…` porte le début du commit : cette étiquette désigne une version précise.
- `latest` désigne la dernière version de `main`.

**Un commit de `main` peut rester sans image `sha-…`.** Une exécution à la fois tourne sur `main`, et GitHub n'en garde qu'une seule en attente. Si trois commits arrivent de près, celle du deuxième peut être annulée par l'arrivée du troisième. Un commit dont la CI échoue n'a pas d'image non plus.

## Les trois scripts de l'image

Ils tournent en même temps, car chacun a ses conteneurs et son port. Le plus long attend la vraie reprise d'un message : il dure de une à deux minutes selon la machine. Chaque journal est affiché en entier, et un seul échec suffit à arrêter le job.

### `verifier-image.sh`

[verifier-image.sh](../tests/verifier-image.sh) lance l'image avec [compose.prod.yaml](../compose.prod.yaml) et s'en sert comme un visiteur.

| Partie | Ce qui est prouvé |
|---|---|
| Contenu de l’image | Pas de `root`, pas d'outil de développement, pas de clé locale, pas de valeur factice |
| Refus de démarrer | Un secret absent ou public, un site en `https` sans proxy déclaré |
| Démarrage | Migrations, mode worker de FrankenPHP, en-têtes de sécurité |
| Durcissement des conteneurs | Écriture en mémoire seulement, aucun droit spécial, pour le site et le worker |
| Commande, confirmée par le worker | Remplir un panier, commander, voir le stock baisser. Le formulaire d'un autre site est refusé |
| Hôte étranger | Il ne peut ni lire, ni écrire ([docker.md](docker.md#lhôte-est-contrôlé)) |
| Mémoire et arrêt du worker | Il s'arrête avant la limite de PHP, et de lui-même quand on le demande |
| Conteneurs recréés, derrière un proxy en https | Les commandes ont survécu. `X-Forwarded-Host` ne trompe personne |
| Erreurs et journaux | Des pages d'erreur sans détail technique. Ni référence ni panier dans les journaux |

### `verifier-pannes.sh`

[verifier-pannes.sh](../tests/verifier-pannes.sh) arrête le worker, l'arrête pendant une réservation, puis le tue ([fiche 7](formations/07-de-la-commande-au-stock.md#le-worker-tué)). Il échoue si une commande est perdue, si le stock est retiré deux fois, ou si la reprise sort de la durée prévue.

### `verifier-charge.sh`

[verifier-charge.sh](../tests/verifier-charge.sh) envoie 50 commandes dans la même seconde pour 10 boîtes, avec deux workers. Il échoue s'il n'y a pas exactement 10 commandes confirmées et 40 refusées, ou au premier interblocage.

## Ce que le scan ne voit pas

[scanner-image.sh](../tests/scanner-image.sh) utilise **Trivy**, qui compare les paquets de l'image à une liste de failles publiées. Il reconnaît les paquets du système, ceux de Composer et les modules de Caddy.

**Il ne voit pas PHP.** L'image de base compile PHP depuis ses sources : il n'est pas dans la liste des paquets. Une faille de PHP ne ferait donc pas échouer la CI. Il faut suivre les annonces de PHP et monter l'image de base.

**Il peut échouer sans changement du code.** La liste des failles grandit chaque jour : une image acceptée hier peut être refusée demain. C'est le but. Une faille peut être acceptée pour un temps dans [.trivyignore.yaml](../.trivyignore.yaml), avec une raison et une date de fin. La liste est vide.

Le script échoue aussi quand Trivy ne reconnaît aucun paquet du système. Sinon, un scan vide passerait pour une bonne nouvelle.

## Épingler les actions et les images

Une action ou une image désignée par une étiquette peut changer sans prévenir. Elles sont donc désignées par une empreinte ([versions.md](versions.md#images-épinglées-par-empreinte)). [CiWorkflowTest](../tests/Docker/CiWorkflowTest.php) refuse celles qui ne le sont pas. Il vérifie aussi que chaque script de contrôle est lancé, et que son échec fait échouer son étape.

## Rejouer la CI chez soi

Dans un terminal **sans** la ligne `export` du README, depuis le dossier du projet. Rien d'autre à préparer :

```bash
# quality
docker compose build app
docker compose run --rm app composer validate --strict
docker compose run --rm app composer install
docker compose run --rm app composer qualite
docker compose run --rm app composer test:domaine
docker compose run --rm app composer test -- --coverage-clover var/couverture.xml
docker compose run --rm app php tests/verifier-couverture.php var/couverture.xml 90
docker compose run --rm app composer mutation
docker compose run --rm app composer audit

# docker
docker build -t senior-nv3-prod .
bash tests/verifier-architecture.sh
bash tests/verifier-image.sh senior-nv3-prod
bash tests/verifier-pannes.sh senior-nv3-prod
bash tests/verifier-charge.sh senior-nv3-prod
bash tests/scanner-image.sh senior-nv3-prod
bash tests/verifier-envoi.sh
```

Chaque script supprime les conteneurs qu'il a créés. Le dernier prend environ deux minutes sur un Mac.

### Ce qu'un essai local ne prouve pas

Avant le premier envoi sur GitHub, ces étapes ont été rejouées dans un Linux neuf, avec un Docker neuf, sur un Mac. Voici exactement ce qui l'a été :

| Partie | Rejouée ? |
|---|---|
| Les commandes de `quality` et de `docker` | Oui, en `arm64` |
| Les commandes de `publish` | Oui, avec un registre local, en `arm64` seulement |
| Les actions `checkout`, `upload-artifact` et `download-artifact` | Non |
| La connexion et l'envoi à GHCR | Non |
| Les conditions `if` et `needs` | Non : seul GitHub les évalue |
| Un processeur `amd64`, celui de l'image publiée | Non |

La seule preuve pour le reste est une exécution sur GitHub, visible dans l'onglet « Actions » du dépôt.
