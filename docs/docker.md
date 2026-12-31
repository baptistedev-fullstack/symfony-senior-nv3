# Docker

Deux fichiers Compose, pour deux usages :

| Fichier | Usage | Code |
|---|---|---|
| [compose.yaml](../compose.yaml) | Développer, et lancer la CI | Votre dossier, monté dans le conteneur |
| [compose.prod.yaml](../compose.prod.yaml) | Lancer l'image publiée | Celui de l'image |

Leurs projets Compose ont deux noms, `senior-nv3` et `senior-nv3-prod` : ils ne partagent ni conteneur ni volume.

Les commandes de cette page se lancent dans le terminal **de production**, celui de la ligne `export` du [README](../README.md#démarrage-avec-limage-publiée). La partie [Le développement](#le-développement) en demande un autre ([deux terminaux](formations/index.md#deux-terminaux)).

## L'image

Le [Dockerfile](../Dockerfile) a quatre étapes (*stages*). Chacune part d'une autre et n'emporte que ce qu'il lui faut.

| Étape | Rôle |
|---|---|
| `base` | FrankenPHP et les extensions PHP `bcmath`, `intl`, `pdo_pgsql`, `opcache` et `pcntl` |
| `dev` | Avec Composer et `pcov`, qui mesure la couverture. Sans le code |
| `build` | Installe les dépendances de production et prépare le cache |
| `production` | Reçoit seulement `/app` de l'étape `build` |

Sans option, `docker build` construit la dernière : `production`. Elle pèse environ 760 Mo, dont 56 pour l'application. Le reste vient de PHP et du système.

**Ce que l'image ne contient pas** : Composer, les tests, Deptrac, la documentation, Git et les fichiers `.env` du dépôt. [.dockerignore](../.dockerignore) écarte d'avance les fichiers locaux.

**Aucun secret n'est copié dans l'image.** Ils arrivent au démarrage, par les variables. Le cache est préparé avec des valeurs factices et reconnaissables. [verifier-image.sh](../tests/verifier-image.sh) prouve qu'il n'en reste aucune.

**Un paquet du système n'a pas de version figée.** L'image de base contient `linux-libc-dev`, des fichiers du noyau Linux pour la compilation. Des failles y ont été corrigées après sa construction. L'étape `production` installe donc la dernière version de ce paquet, celle du jour de la construction. La ligne sera à retirer quand une image de base plus récente contiendra la correction.

## La production

Quatre services, dans l'ordre où ils démarrent :

| Service | Rôle | Attend |
|---|---|---|
| `database` | PostgreSQL : un schéma par contexte, et la file. Aucun port ouvert vers la machine | |
| `migrate` | Joue les migrations, puis s'arrête | Que la base réponde |
| `app` | Le site, sur le port 8080 de votre machine seulement | Que `migrate` ait réussi |
| `worker` | Réserve le stock et répond aux commandes | Que `migrate` ait réussi |

`app` et `worker` partent en même temps, de **la même image** : seule la commande change. Si une migration échoue, aucun des deux ne démarre. Ils ne la jouent pas eux-mêmes, car deux conteneurs lancés ensemble migreraient en même temps.

### Deux sens du mot « worker »

- **Le worker de Messenger**, le service `worker`, lit la file : il réserve le stock et répond aux commandes. C'est de lui que parlent les fiches.
- **Le mode worker de FrankenPHP**, dans le service `app`, garde l'application chargée en mémoire entre deux visites. Le démarrage de Symfony n'est payé qu'une fois. Le [niveau Junior++ Nv5](https://github.com/baptistedev-fullstack/symfony-junior-plus-plus-nv5) le compare au mode classique.

Dans les deux cas, un processus vit longtemps et ne doit rien retenir d'un travail à l'autre.

## Le worker

```yaml
command: ["php", "bin/console", "messenger:consume", "async", "--time-limit=3600", "--memory-limit=96M"]
restart: unless-stopped
# Le temps de finir la réservation en cours. Sans valeur, le délai dépend de la machine.
stop_grace_period: 30s
```

| Réglage | Pourquoi |
|---|---|
| `--time-limit=3600` | Il s'arrête chaque heure, et Docker le relance : rien ne s'accumule sans fin |
| `--memory-limit=96M` | Il s'arrête au-dessus de 96 Mo, une fois son message fini. PHP, lui, s'arrêterait à 128 Mo sur une erreur, au milieu d'une réservation |
| `restart: unless-stopped` | Docker relance le worker qui s'arrête, sauf si vous l'avez arrêté vous-même |
| `stop_grace_period: 30s` | Avant de le tuer, Docker lui laisse le temps de finir ([fiche 7](formations/07-de-la-commande-au-stock.md#le-worker-tué)) |

Plusieurs workers peuvent tourner ensemble :

```bash
docker compose up -d --wait --scale worker=2
```

## Les protections des conteneurs

Si une faille permettait d'exécuter du code dans un conteneur, ces réglages en limiteraient les effets. Ils valent pour `app`, `worker` et `migrate` :

| Réglage | Effet |
|---|---|
| Utilisateur 10001 | Rien ne tourne en `root`, le compte qui peut tout |
| `read_only: true` | Le disque du conteneur ne s'écrit pas |
| `tmpfs` | Quatre dossiers en mémoire, où l'application peut écrire |
| `cap_drop: [ALL]` | Aucun droit spécial du système |
| `no-new-privileges` | Un programme ne peut pas en gagner en se lançant |

## Les variables

Ce que lit `compose.prod.yaml`, depuis le fichier `../boutique.env` du [README](../README.md#démarrage-avec-limage-publiée) ou depuis le terminal :

| Variable | Valeur par défaut | Rôle |
|---|---|---|
| `APP_SECRET` | **obligatoire** | Le secret de Symfony, 32 octets au moins : `openssl rand -hex 32` |
| `POSTGRES_PASSWORD` | **obligatoire** | Le mot de passe de la base, en lettres et chiffres : `openssl rand -hex 24` |
| `IMAGE` | `ghcr.io/baptistedev-fullstack/symfony-senior-nv3:latest` | L'image à lancer |
| `APP_PORT` | `8080` | Le port sur votre machine |
| `SITE_URL` | `http://127.0.0.1:${APP_PORT:-8080}` | L'adresse publique du site. Tout autre hôte est refusé, sauf les deux adresses locales |
| `SYMFONY_TRUSTED_PROXIES` | aucune | L'adresse du proxy, obligatoire si `SITE_URL` est en `https` |
| `PROD_DATABASE_URL` | `postgresql://app:${POSTGRES_PASSWORD}@database:5432/app?serverVersion=16&charset=utf8` | L'adresse complète de la base |
| `FRANKENPHP_CONFIG` | `worker ./public/index.php` | Le mode worker de FrankenPHP. Vide : le mode classique |

**Pourquoi `PROD_DATABASE_URL` et non `DATABASE_URL` ?** Sans `COMPOSE_ENV_FILES`, Compose lit le fichier `.env` du dépôt, qui contient l'adresse de la base de développement. Un autre nom évite la confusion. Même raison pour `SITE_URL`, qui devient `DEFAULT_URI` dans le conteneur.

**L'adresse de la file n'est pas une variable.** Elle est écrite dans [messenger.yaml](../config/packages/messenger.yaml), exprès : ailleurs que dans la base des commandes, un message pourrait partir sans sa commande ([fiche 6](formations/06-les-evenements.md#la-commande-et-son-message-ensemble)).

**Le mot de passe de la base est retenu à la première création du volume.** Le changer ensuite dans le fichier empêche le site de se connecter.

## Le refus de démarrer

Avant le serveur, le worker ou la migration, [entrypoint.sh](../docker/entrypoint.sh) lance [verifier-environnement.php](../docker/verifier-environnement.php). S'il manque une valeur, ou si elle est dangereuse, le conteneur s'arrête avec le code 1 et une phrase par problème :

```bash
docker run --rm --platform linux/amd64 ghcr.io/baptistedev-fullstack/symfony-senior-nv3:latest
```

```text
Démarrage refusé, l’environnement du conteneur n’est pas bon.
  - APP_SECRET : est absente ou vide.
  - DATABASE_URL : est absente ou vide.
  - DEFAULT_URI : est absente ou vide.
```

Mieux vaut un site qui ne démarre pas qu'un site mal réglé. Le script refuse aussi un secret écrit dans le dépôt, car il est public. Il ne répète jamais une valeur : elle finirait dans les journaux.

## L'hôte est contrôlé

Le site n'écoute que sur votre machine (`127.0.0.1`). On pourrait croire que cela suffit. Non : **votre navigateur est aussi sur votre machine**, et il ouvre des pages venues d'ailleurs.

L'attaque s'appelle le ***DNS rebinding***, ou « changement d'adresse ». Le DNS est l'annuaire qui donne l'adresse d'un nom.

1. Vous ouvrez une page piégée, sur `pirate.example:8080`, le même port que votre site.
2. Son auteur change l'annuaire : `pirate.example` désigne maintenant `127.0.0.1`.
3. Pour le navigateur, rien n'a changé : même nom, donc même site. La page a le droit de lire les réponses.
4. Ces réponses viennent maintenant de votre boutique : la page peut remplir un panier et commander, jusqu'à vider le stock.

Votre propre panier lui échappe : son cookie est rangé sous `127.0.0.1`, et le navigateur ne l'envoie pas à `pirate.example`.

La protection contre les formulaires d'un autre site n'y voit rien : l'origine annoncée et l'hôte demandé portent le même nom, `pirate.example`.

La défense est simple. Le navigateur écrit dans l'en-tête `Host` le nom qu'il croit visiter. [framework.yaml](../config/packages/framework.yaml) n'accepte que celui de `SITE_URL` et les deux adresses locales :

```yaml
trusted_hosts: ['%env(host_pattern:DEFAULT_URI)%', '^127\.0\.0\.1$', '^localhost$']
```

Tout autre nom reçoit une erreur 400. Pour voir la différence :

```bash
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8080/sante/pret
curl -s -o /dev/null -w '%{http_code}\n' -H 'Host: pirate.example' http://127.0.0.1:8080/sante/pret
```

La première réponse est `200`, la seconde `400`.

- **Un site servi sous deux noms** doit déclarer le second dans `config/packages/framework.yaml` : `SITE_URL` n'en porte qu'un.
- **`style.css` répond à tous les hôtes.** Caddy sert ce fichier sans passer par Symfony. Il est public, il n'y a rien à y lire.

## Derrière un proxy HTTPS

Le conteneur ne parle que HTTP. Sur internet, un **proxy** se place devant lui : il reçoit les visiteurs en HTTPS et transmet leurs demandes.

**Ce projet n'a pas de compte.** Le proxy doit donc aussi demander un mot de passe : sans cela, n'importe qui pourrait réserver tout le stock.

- `SITE_URL` donne l'adresse publique, en `https://`.
- `SYMFONY_TRUSTED_PROXIES` donne l'adresse ou le sous-réseau exact du proxy. Symfony croit alors ses en-têtes `X-Forwarded-Proto`, `X-Forwarded-Port` et `X-Forwarded-For`.

Sans la seconde, **le conteneur refuse de démarrer** si l'adresse est en `https` : Symfony se croirait en `http`, et refuserait tous les formulaires. Il refuse aussi un sous-réseau `/0`, qui ferait confiance à tout le monde.

Le proxy doit faire deux choses, que le conteneur ne peut pas vérifier :

1. **transmettre l'en-tête `Host` tel quel** : c'est lui qui est contrôlé ;
2. **remplacer** les en-têtes `X-Forwarded-*` reçus du visiteur, et non les compléter.

**Pourquoi `X-Forwarded-Host` est-il ignoré ?** Certains proxys y écrivent l'hôte d'origine. Si Symfony le croyait, il le contrôlerait à la place de `Host`. Or une page piégée peut écrire cet en-tête elle-même, avec le bon nom, si le proxy le laisse passer. L'ignorer ferme cette porte.

## Les journaux

```bash
docker compose logs app worker database
```

La référence d'une commande suffit pour la voir et l'annuler. L'identifiant d'un panier déjà commandé mène à sa commande. Aucun des deux ne doit être écrit dans un journal, même après une erreur. Trois protections, car trois programmes écrivent :

| Qui écrit | Protection |
|---|---|
| Caddy, le serveur web | Le [Caddyfile](../docker/Caddyfile) retire l'adresse IP et les en-têtes, et coupe l'adresse demandée : `/commande/C-…` devient `/commande/` |
| Symfony | [RedactReferences](../src/Platform/Logging/RedactReferences.php) masque les références et les identifiants de panier dans les messages et les erreurs |
| PostgreSQL | `log_min_error_statement=panic` et `log_error_verbosity=terse` : le message de l'erreur, sans la requête ni la ligne |

`verifier-image.sh` provoque de vraies erreurs, puis cherche la référence et le panier dans tous les journaux.

**La file `failed` n'est pas un journal.** Un message mis de côté garde l'erreur d'origine. Celle de PostgreSQL recopie la ligne refusée, donc parfois la référence d'une commande et un panier. Ils restent dans la base, qui les contient déjà. Mais `messenger:failed:show` les affiche : ne copiez pas sa sortie n'importe où.

## La santé

| Contrôle | Question | Qui la pose |
|---|---|---|
| `/sante/vivant` | PHP répond-il ? | Docker, toutes les dix secondes, pour `app` |
| `/sante/pret` | La base répond-elle aussi ? | Vous, ou un outil de surveillance |
| `messenger:stats async` | L'application démarre-t-elle, et la file se lit-elle ? | Docker, toutes les trente secondes, pour `worker` |

Si la base tombe, le site n'est pas malade : le relancer ne réparerait rien. Docker ne pose donc que la première question à `app`.

**Le contrôle du worker prouve l'accès à la base, pas l'avancement du travail.** Un worker bloqué sur une réservation peut rester « healthy ».

### Si la base redémarre

Chaque processus garde sa connexion à la base. Après un redémarrage, ces connexions sont mortes, et un processus ne l'apprend qu'en s'en servant.

- **Le site** : chaque processus peut donner une erreur 500, puis se répare. Dans un essai sur un Mac, 1 page sur 200 a échoué, demandées l'une après l'autre.
- **Le worker** : il s'arrête, et Docker le relance.

`/sante/pret` peut répondre « ok » avant la fin de ces erreurs, car cette page essaie une seconde fois. Après un redémarrage prévu, relancez aussi le site : `docker compose restart app`.

## Le développement

Dans [compose.yaml](../compose.yaml), PHP vient de l'étape `dev`. Toute commande passe par lui, dans un terminal **sans** la ligne `export`, après le [démarrage pour développer](../README.md#démarrage-pour-développer) :

```bash
docker compose run --rm app php bin/console debug:messenger
```

`--rm` supprime le conteneur à la fin. La base, elle, continue de tourner : `docker compose down` l'arrête. Docker lui choisit un port libre sur votre machine, que donne `docker compose port database 5432`.

Le worker de développement se lance une fois les migrations jouées. **Il garde le code qu'il a chargé** : relancez-le après une modification.

```bash
docker compose up -d worker
docker compose restart worker
```
