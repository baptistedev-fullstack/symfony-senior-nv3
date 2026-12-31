# Symfony Senior Nv3 : une petite boutique en DDD

Dix-huitième niveau du parcours de formation Symfony, et troisième du palier Senior. Le projet est une boutique : on remplit un panier, les promotions s'appliquent, on commande, et le stock répond.

L'application est volontairement petite. Le sujet est le **DDD** (*Domain-Driven Design*, la conception guidée par le métier) : le code parle comme les personnes du métier, et chaque règle a une seule place. La boutique est découpée en quatre parties, les **contextes**. Chacune a ses mots, ses règles et ses tables.

## La carte des contextes

Une flèche suit l'information. Pleine, c'est une lecture directe. Pointillée, c'est un événement qui passe par une file d'attente.

```mermaid
flowchart LR
    Catalog["Catalogue<br/>produits et prix"]
    Cart["Panier<br/>quantités et promotions"]
    Ordering["Commande<br/>ce qui est acheté"]
    Stock["Stock<br/>ce qui est disponible"]

    Catalog -->|prix et noms| Cart
    Cart -->|panier chiffré| Ordering
    Ordering -.->|OrderPlaced, OrderCancelled| Stock
    Stock -.->|StockReserved, StockRefused| Ordering
```

Quatre affirmations, et leur preuve :

| Affirmation | Preuve |
|---|---|
| Un contexte n'utilise d'un autre que son contrat publié | [verifier-architecture.sh](tests/verifier-architecture.sh) écrit cinq fautes, et Deptrac les refuse. [ContextBoundariesTest](tests/Architecture/ContextBoundariesTest.php) refuse la table ou le gabarit d'un autre contexte |
| Les règles se testent sans Symfony ni Doctrine | [NoFrameworkLoadedTest](tests/Isolation/NoFrameworkLoadedTest.php) vérifie qu'aucune de leurs classes n'est chargée |
| Un article disponible n'est pas vendu deux fois | [verifier-charge.sh](tests/verifier-charge.sh) : 50 commandes en même temps pour 10 boîtes, donc 10 confirmées et 40 refusées |
| Un worker tué ne perd aucune commande | [verifier-pannes.sh](tests/verifier-pannes.sh) tue un vrai worker, puis attend la reprise |

**Et le DDD était-il nécessaire ?** Non. Pour une boutique de cette taille, une application Symfony ordinaire suffirait, avec bien moins de fichiers. La [fiche 9](docs/formations/09-defendre-ce-choix.md) dit ce que ce choix coûte, et quand il vaut son prix.

Commencez par [le guide de formation](docs/formations/index.md). Si vous n'avez qu'une heure, lisez [la fiche 2](docs/formations/02-les-contextes.md), [la fiche 4](docs/formations/04-les-agregats.md), puis [la fiche 9](docs/formations/09-defendre-ce-choix.md).

## Prérequis

- Connaître Symfony, Doctrine, les tests et Docker Compose. La file de messages et le worker viennent du [niveau précédent](https://github.com/baptistedev-fullstack/symfony-senior-nv2). Leur rôle est rappelé ici.
- Docker avec Docker Compose 2.24 ou plus, `git` et `openssl`. PHP et Composer ne sont pas nécessaires : ils sont dans l'image de développement.

Les commandes sont écrites pour un terminal `bash` ou `zsh`. Sous Windows, utilisez WSL (non essayé).

## Démarrage avec l'image publiée

Une **image** est un paquet qui contient le site, son serveur web et PHP. Celle de ce projet est publiée sur GHCR, le registre d'images de GitHub : vous n'avez rien à construire.

**1. Récupérer le dépôt.**

```bash
git clone https://github.com/baptistedev-fullstack/symfony-senior-nv3.git
cd symfony-senior-nv3
```

**2. Tirer deux secrets au hasard**, dans un fichier à côté du dépôt, lisible par vous seul. Hors du dépôt, un `git add` ne peut pas l'emporter.

```bash
( umask 077; printf 'APP_SECRET=%s\nPOSTGRES_PASSWORD=%s\n' "$(openssl rand -hex 32)" "$(openssl rand -hex 24)" > ../boutique.env )
```

**3. Dire à Docker Compose quels fichiers lire**, pour ce terminal. Refaites cette ligne dans chaque nouveau terminal : sans elle, Compose lirait `compose.yaml`, le projet de développement.

```bash
export COMPOSE_ENV_FILES=../boutique.env COMPOSE_FILE=compose.prod.yaml
```

**4. Démarrer.**

```bash
docker pull --platform linux/amd64 ghcr.io/baptistedev-fullstack/symfony-senior-nv3:latest
docker compose up -d --wait
```

L'image n'existe que pour les processeurs `amd64` (Intel et AMD). Sur un Mac récent (Apple Silicon), l'option `--platform linux/amd64` est nécessaire : Docker exécute alors l'image en l'**émulant**, c'est-à-dire en traduisant ses instructions. Pour une image adaptée à votre machine, voir [Construire l'image soi-même](#construire-limage-soi-même).

Compose lance dans l'ordre la base, la création des tables, puis le site et le **worker**, le programme qui lit la file à côté du site.

**5. Remplir les rayons.** La boutique est vide au départ. Cette commande peut être relancée : ce qui existe déjà n'est pas modifié.

```bash
docker compose exec app php bin/console app:shop:install
```

**6. Commander.** Ouvrez <http://127.0.0.1:8080>. Ajoutez 3 théières et 2 tasses, puis saisissez le code `BIENVENUE` dans le panier. L'offre « 3 pour 2 » retire 30 €, et la page explique pourquoi le code n'est pas utilisé : il ne ferait gagner que 10,60 €. Le total est de 76 €.

Cliquez sur « Commander ». La commande est d'abord en attente. Rechargez la page : le worker a répondu, elle est **confirmée**.

**7. Se faire refuser.** Il n'y a qu'un infuseur en stock. Commandez-en deux, puis rechargez la page : « refusée : il reste 1 « Infuseur », vous en demandiez 2 ».

**8. Voir l'attente.** Arrêtez le worker :

```bash
docker compose stop worker
```

Commandez une tasse. La commande reste en attente, même si vous rechargez la page. Relancez le worker : quelques secondes plus tard, elle est confirmée.

```bash
docker compose start worker
```

Si le port 8080 est pris, ajoutez `APP_PORT=8090` dans `../boutique.env`, puis relancez `docker compose up -d --wait`. Les autres variables sont dans [docker.md](docs/docker.md#les-variables).

### Gérer la boutique

Il n'y a pas d'écran d'administration. Trois commandes changent un prix, ajoutent un code et enregistrent une livraison :

```bash
docker compose exec app php bin/console app:catalog:price THEIERE 32.50
docker compose exec app php bin/console app:promotion:add ETE 15 --minimum=50
docker compose exec app php bin/console app:stock:receive INFUSEUR 20
```

Le code `ETE` retire 15 % à partir de 50 € d'achat. Il est valable un an, ou jusqu'au jour donné par `--until=AAAA-MM-JJ`.

### Arrêter

```bash
docker compose down
```

Les commandes restent dans un volume : `docker compose up -d --wait` les retrouve. `docker compose down --volumes` efface tout, sans retour possible.

### Construire l'image soi-même

```bash
docker build -t senior-nv3-prod .
echo 'IMAGE=senior-nv3-prod' >> ../boutique.env
docker compose up -d --wait
```

## Démarrage pour développer

Prenez un **nouveau terminal**, sans la ligne `export` précédente. PHP tourne dans l'image de développement, et votre dossier y est monté : un fichier modifié est lu aussitôt, sauf par le worker.

```bash
docker compose build app
docker compose run --rm app composer install
docker compose run --rm app composer test:domaine
docker compose run --rm app composer test
docker compose run --rm app composer qualite
```

| Commande | Ce qu'elle fait |
|---|---|
| `composer test:domaine` | Les règles et les cas d'usage, sans framework ni base |
| `composer test` | Crée la base de test, joue les migrations, compare le schéma, puis lance la suite complète |
| `composer architecture` | Deptrac : qui a le droit d'utiliser quoi |
| `composer qualite` | Style, configuration, PHPStan, puis Deptrac |
| `composer mutation` | Infection : modifie le métier et vérifie qu'un test échoue |

Pour voir le site avec votre code, sur <http://127.0.0.1:8000> :

```bash
docker compose run --rm app php bin/console doctrine:migrations:migrate --no-interaction
docker compose run --rm app php bin/console app:shop:install
docker compose up -d worker
docker compose run --rm -p 127.0.0.1:8000:80 -e SERVER_NAME=:80 app
```

La dernière commande garde le terminal : `Ctrl+C` l'arrête. Le worker garde le code qu'il a chargé : `docker compose restart worker` après un changement.

## Les pages

| Adresse | Méthodes | Rôle |
|---|---|---|
| `/` | `GET` | Les produits |
| `/panier` | `GET` | Le panier, ses promotions et son total |
| `/panier/ajouter` | `POST` | Ajouter un produit |
| `/panier/changer` | `POST` | Changer une quantité |
| `/panier/retirer` | `POST` | Retirer un produit |
| `/panier/code` | `POST` | Utiliser un code de réduction |
| `/panier/code/retirer` | `POST` | Retirer ce code |
| `/commander` | `POST` | Transformer le panier en commande |
| `/commande/{reference}` | `GET` | Suivre une commande |
| `/commande/{reference}/annuler` | `POST` | L'annuler |
| `/sante/vivant` | `GET`, `HEAD` | PHP répond |
| `/sante/pret` | `GET`, `HEAD` | La base répond aussi |

## La boutique installée

| Produit | Référence | Prix | Stock de départ |
|---|---|---|---|
| Théière | `THEIERE` | 30,00 € | 20 |
| Tasse | `TASSE` | 8,00 € | 50 |
| Boîte à thé | `BOITE` | 12,50 € | 10 |
| Infuseur | `INFUSEUR` | 6,90 € | 1 |

L'offre « 3 pour 2 » porte sur les théières et les tasses. Le code `BIENVENUE` retire 10 % à partir de 50 € d'achat, pendant un an.

## Les règles de la boutique

- Un panier contient de 1 à 10 exemplaires de chaque produit, et 20 produits différents au plus.
- Le panier ne garde pas de prix : il suit celui du catalogue. La commande, elle, garde les noms et les prix du moment où elle est passée.
- « 3 pour 2 » : trois exemplaires du même produit en coûtent deux.
- Les promotions ne se cumulent pas. La plus avantageuse s'applique, et l'offre l'emporte à égalité.
- Si le panier ou un prix a changé depuis l'affichage, rien n'est commandé : la page montre le nouveau total et demande de confirmer.
- Le stock accepte toute la commande, ou rien.
- Une commande confirmée s'annule pendant 24 heures. Ses articles reviennent alors en stock.

## Limites connues

**Le choix d'architecture**

- **Pour une boutique de cette taille, une application Symfony ordinaire suffirait.** Le DDD est ici le sujet, pas une nécessité. Voir [la fiche 9](docs/formations/09-defendre-ce-choix.md#quand-sen-passer).

**La sécurité**

- **Il n'y a ni compte ni paiement.** « Commander » n'engage donc à rien, et une seule personne peut réserver tout le stock. Ce site ne doit pas être ouvert tel quel sur internet.
- **La référence d'une commande suffit pour la voir et l'annuler.** Elle est tirée au hasard et longue, donc difficile à deviner. Mais toute personne qui reçoit l'adresse de la page a les mêmes droits que vous. Aucune donnée personnelle n'est demandée.
- **Derrière un proxy, deux réglages sont à votre charge** : transmettre l'en-tête `Host` tel quel, et remplacer les en-têtes `X-Forwarded-*` du visiteur. Le conteneur ne peut pas les vérifier. Voir [docker.md](docs/docker.md#derrière-un-proxy-https).

**Le panier et la commande**

- **Le panier n'annonce pas une rupture de stock.** On l'apprend après avoir commandé.
- **Après un refus, le panier est à remplir de nouveau.** Il est devenu une commande.
- **Une commande en attente ne s'annule pas et n'expire pas.** Si le worker est arrêté, elle attend.
- **Une page ne se met pas à jour seule.** Il n'y a pas de JavaScript : rechargez-la.
- **Si la réponse à « Commander » se perd, un ajout fait ensuite peut être ignoré.** C'est rare : la connexion coupe au mauvais moment, et le navigateur garde un panier déjà commandé. Ajouter un article puis commander montre alors la première commande, sans l'article. Commandez-le de nouveau : un nouveau panier est créé. Voir [la fiche 7](docs/formations/07-de-la-commande-au-stock.md#une-limite-assumée--la-réponse-perdue).
- **Les vieux paniers restent en base.** Le navigateur oublie le sien trente jours après le dernier ajout, mais rien ne supprime la ligne.

**Le stock et le worker**

- **Le plafond d'un million d'exemplaires peut être dépassé.** Il limite les livraisons, pas les retours : une annulation ne doit pas échouer parce qu'une livraison a rempli le stock entre-temps.
- **Après la mort d'un worker, son message attend un peu plus d'une minute** avant d'être repris. Voir [la fiche 7](docs/formations/07-de-la-commande-au-stock.md#le-worker-tué).
- **Son contrôle de santé prouve l'accès à la base, pas l'avancement du travail.** Il n'y a pas d'alerte sur la file `failed`.
- **`messenger:failed:show` peut afficher la référence d'une commande et l'identifiant d'un panier**, recopiés d'une erreur de PostgreSQL. Ne collez pas sa sortie dans un ticket. Voir [docker.md](docs/docker.md#les-journaux).

**L'image et la CI**

- **Après un redémarrage de la base, des pages peuvent donner une erreur 500**, puis le site se répare seul. Voir [docker.md](docs/docker.md#si-la-base-redémarre).
- **`amd64` seulement.** Sur un Mac récent, il faut `--platform linux/amd64`.
- **Le scan de failles ne voit pas PHP**, compilé dans l'image de base. Voir [ci-cd.md](docs/ci-cd.md#ce-que-le-scan-ne-voit-pas).
- **Un commit de `main` peut rester sans image `sha-…`**, si plusieurs arrivent de près. Voir [ci-cd.md](docs/ci-cd.md#latest-et-sha-).

**Hors sujet à ce niveau** : paiement, livraison, factures, TVA, comptes, e-mails, écrans d'administration, retrait d'un produit, API, event sourcing.

## Documentation

| Document | Contenu |
|---|---|
| [Le guide](docs/formations/index.md) | L'ordre de lecture et le trajet d'une commande |
| [1. Parler comme le métier](docs/formations/01-parler-comme-le-metier.md) | Des mots communs, et des refus qui en portent le nom |
| [2. Les contextes](docs/formations/02-les-contextes.md) | Quatre parties, leur carte et leurs contrats |
| [3. Les objets valeur](docs/formations/03-les-objets-valeur.md) | Montants, pourcentages et arrondis |
| [4. Les agrégats](docs/formations/04-les-agregats.md) | Qui garde une règle, et jusqu'où |
| [5. Les promotions](docs/formations/05-les-promotions.md) | Une règle qui n'appartient à aucun objet |
| [6. Les événements](docs/formations/06-les-evenements.md) | Du domaine à la file |
| [7. De la commande au stock](docs/formations/07-de-la-commande-au-stock.md) | Doublons, verrous, pannes |
| [8. Tester un domaine](docs/formations/08-tester-un-domaine.md) | Vite, au hasard, et contre la vraie base |
| [9. Défendre ce choix](docs/formations/09-defendre-ce-choix.md) | Le coût, et les questions d'un entretien |
| [glossaire.md](docs/glossaire.md) | Chaque mot du métier et sa classe |
| [arborescence.md](docs/arborescence.md) | Chaque dossier et fichier |
| [base-de-donnees.md](docs/base-de-donnees.md) | Un schéma par contexte |
| [docker.md](docs/docker.md) | L'image, les services, les variables, l'hôte contrôlé |
| [ci-cd.md](docs/ci-cd.md) | Les vérifications et la publication |
| [git.md](docs/git.md) | Les branches, les commits, ce qui n'est jamais commité |
| [versions.md](docs/versions.md) | Paquets, images, nouveautés |

## Navigation dans le parcours

- Niveau précédent : [symfony-senior-nv2](https://github.com/baptistedev-fullstack/symfony-senior-nv2), un suivi de dépenses en CQRS.
- Niveau suivant : [symfony-senior-nv4](https://github.com/baptistedev-fullstack/symfony-senior-nv4), une boutique en microservices.

## Licence

MIT, voir [LICENSE](LICENSE).
