# Base épinglée par empreinte, car une étiquette peut être repoussée.
# Étiquette correspondante : dunglas/frankenphp:1.14.3-php8.5-trixie (PHP 8.5.14).
FROM dunglas/frankenphp@sha256:844173728f930a0d5ce86a2b75255b32966b57842f2a302c63fa2c13db687ffb AS base

# bcmath : les pourcentages. pcntl : le worker finit son message avant de s'arrêter.
RUN install-php-extensions bcmath intl pdo_pgsql opcache pcntl

WORKDIR /app

# Développement et CI. Le code n'est pas copié : Compose le monte en volume.
FROM base AS dev

RUN install-php-extensions @composer zip pcov
