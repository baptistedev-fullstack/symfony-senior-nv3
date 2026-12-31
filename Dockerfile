# Sans --target, la dernière cible est construite : production.
#
# Base épinglée par empreinte, car une étiquette peut être repoussée.
# Étiquette correspondante : dunglas/frankenphp:1.14.3-php8.5-trixie (PHP 8.5.14).
FROM dunglas/frankenphp@sha256:844173728f930a0d5ce86a2b75255b32966b57842f2a302c63fa2c13db687ffb AS base

# bcmath : les pourcentages. pcntl : le worker finit son message avant de s'arrêter.
RUN install-php-extensions bcmath intl pdo_pgsql opcache pcntl

WORKDIR /app

# Développement et CI. Le code n'est pas copié : Compose le monte en volume.
FROM base AS dev

RUN install-php-extensions @composer zip pcov

# Construction de la production. Composer reste ici : seul /app passe à la cible finale.
FROM base AS build

RUN install-php-extensions @composer zip

# Les dépendances d'abord : cette couche ne change que si composer.lock change.
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader

# Seulement ce que le site exécute : ni tests, ni outils, ni fichiers .env du dépôt.
COPY bin bin
COPY config config
COPY docker/entrypoint.sh docker/verifier-environnement.php docker/
COPY public public
COPY src src
COPY templates templates
COPY translations translations

ENV APP_ENV=prod APP_DEBUG=0

# Symfony veut un fichier .env : il est vide, et chaque valeur vient de l'environnement du conteneur.
# Le cache est préparé avec des valeurs reconnaissables : tests/verifier-image.sh prouve qu'aucune n'y reste.
RUN touch .env \
    && composer dump-autoload --no-dev --classmap-authoritative --no-interaction \
    && APP_SECRET=construction-nv3 \
       DATABASE_URL='postgresql://construction-nv3@construction-nv3.invalid/construction-nv3?serverVersion=16&charset=utf8' \
       DEFAULT_URI=http://construction-nv3.invalid \
       php bin/console cache:warmup \
    && chmod -R go-w /app

FROM base AS production

# En-têtes du noyau, venus de l'image de base : Debian en a corrigé les failles après sa construction. À retirer quand une
# base plus récente les contient.
RUN apt-get update \
    && apt-get install --yes --no-install-recommends --only-upgrade linux-libc-dev \
    && rm -rf /var/lib/apt/lists/*

# Le droit d'écouter sous le port 1024 est inutile ici, et un binaire qui le porte refuse de démarrer sans capacité.
RUN setcap -r /usr/local/bin/frankenphp \
    && useradd --uid 10001 --no-create-home --home-dir /nonexistent --shell /usr/sbin/nologin app \
    && chown -R 10001:10001 /data /config \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

ENV APP_ENV=prod \
    APP_DEBUG=0 \
    FRANKENPHP_CONFIG="worker ./public/index.php"

COPY docker/php-prod.ini $PHP_INI_DIR/conf.d/zz-php-prod.ini
COPY docker/Caddyfile /etc/frankenphp/Caddyfile
COPY --from=build /app /app

USER 10001

EXPOSE 8080

# PHP répond, sans toucher la base : une panne de la base ne doit pas faire redémarrer un site sain.
# Le worker n'ouvre pas ce port : compose.prod.yaml lui donne son propre contrôle.
HEALTHCHECK --interval=10s --timeout=5s --start-period=20s --start-interval=1s --retries=3 \
    CMD ["curl", "--fail", "--silent", "--max-time", "4", "--output", "/dev/null", "http://127.0.0.1:8080/sante/vivant"]

ENTRYPOINT ["/app/docker/entrypoint.sh"]
# Repris de l'image FrankenPHP : ENTRYPOINT l'efface.
CMD ["--config", "/etc/frankenphp/Caddyfile", "--adapter", "caddyfile"]
