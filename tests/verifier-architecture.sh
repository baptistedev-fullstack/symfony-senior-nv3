#!/usr/bin/env bash
# Prouve que Deptrac détecte une faute : chacune est ajoutée à une copie jetable du code, jamais au dépôt.
set -euo pipefail

cd "$(dirname "$0")/.."

docker compose run --rm --no-deps -T app bash -s <<'SCRIPT'
set -euo pipefail

copie=$(mktemp -d)
trap 'rm -rf "$copie"' EXIT

preparer() {
    rm -rf "$copie/src"
    cp -r src deptrac.yaml "$copie/"
}

analyser() {
    vendor/bin/deptrac analyse --config-file="$copie/deptrac.yaml" --no-cache --no-progress --no-ansi \
        --fail-on-uncovered --report-uncovered 2>&1
}

classe() { # chemin sous src sans .php, classe interdite (vide : une cible sans dépendance)
    local chemin="$1" interdite="${2-}" espace membre=''
    espace="App\\$(dirname "$chemin" | tr / '\\')"
    mkdir -p "$copie/src/$(dirname "$chemin")"
    [ -z "$interdite" ] || membre="public function __construct(public \\$interdite \$x) {}"
    printf '<?php\nnamespace %s;\nfinal class %s { %s }\n' "$espace" "$(basename "$chemin")" "$membre" \
        > "$copie/src/$chemin.php"
}

refuser() { # libellé, classe interdite
    if sortie=$(analyser); then
        echo "ÉCHEC : faute non détectée, $1" >&2
        echo "$sortie" >&2
        exit 1
    fi
    # Un échec pour une autre raison (configuration cassée) ne prouverait rien : la faute et sa cible sont citées.
    if ! grep -qF 'Faute' <<<"$sortie" || ! grep -qF "${2##*\\}" <<<"$sortie"; then
        echo "ÉCHEC : Deptrac échoue sans citer Faute et ${2}, $1" >&2
        echo "$sortie" >&2
        exit 1
    fi
    echo "Détecté : $1"
}

preparer
classe Cart/Domain/Faute 'Symfony\Component\Uid\Uuid'
refuser 'un domaine utilise Symfony' 'Symfony\Component\Uid\Uuid'

preparer
classe Cart/Application/CasUsage
classe Cart/Domain/Faute 'App\Cart\Application\CasUsage'
refuser 'un domaine utilise son Application' 'App\Cart\Application\CasUsage'

preparer
classe Catalog/Infrastructure/Cible
classe Cart/Infrastructure/Faute 'App\Catalog\Infrastructure\Cible'
refuser 'le Panier utilise l’intérieur du Catalogue' 'App\Catalog\Infrastructure\Cible'

preparer
classe Cart/Contract/Cible
classe Catalog/Infrastructure/Faute 'App\Cart\Contract\Cible'
refuser 'le Catalogue utilise un Contract du Panier' 'App\Cart\Contract\Cible'

preparer
classe Catalog/Contract/Faute 'App\Shared\Money'
refuser 'un Contract utilise Shared' 'App\Shared\Money'

preparer
if ! sortie=$(analyser); then
    echo 'ÉCHEC : Deptrac refuse le code sans faute.' >&2
    echo "$sortie" >&2
    exit 1
fi
# « Allowed 0 » voudrait dire que rien n'a été analysé.
if ! grep -qE 'Allowed +[1-9]' <<<"$sortie"; then
    echo 'ÉCHEC : Deptrac n’a rien analysé.' >&2
    echo "$sortie" >&2
    exit 1
fi
echo 'Aucune faute : Deptrac réussit.'
echo "$sortie"
SCRIPT
