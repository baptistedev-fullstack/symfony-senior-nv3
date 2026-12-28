#!/usr/bin/env bash
# Usage : bash tests/scanner-image.sh <image>
# Échoue si l'image a une faille haute ou critique qui a un correctif, ou si rien n'a pu être examiné.
cd "$(dirname "$0")/.."
source tests/commun.sh

# aquasec/trivy:0.77.0
trivy='aquasec/trivy@sha256:6c905f47039ccead7e05e9c452b9a880e02d5a410d7eb6b70fa71fd9f7f54a36'
image="${1:-}"
[ -n "$image" ] || { echo "Usage : bash $0 <image>" >&2; exit 2; }
docker image inspect "$image" > /dev/null 2>&1 || echec "l'image « $image » n'existe pas"

dossier="$(mktemp -d)"
trap 'rm -rf "$dossier"' EXIT
trap 'exit 130' INT TERM HUP

# Trivy lit une archive : lui donner docker.sock lui donnerait toute la machine.
# Sous l'utilisateur courant, sinon ses fichiers appartiendraient à root et resteraient sur le disque.
trivy() {
    docker run --rm --user "$(id -u):$(id -g)" --volume "$dossier:/scan" "$trivy" --cache-dir /scan/cache "$@"
}

docker save --output "$dossier/image.tar" "$image" || echec "l'image « $image » n'a pas pu être exportée"
[ -s "$dossier/image.tar" ] || echec "l'archive de « $image » est vide"
cp .trivyignore.yaml "$dossier/"

for essai in 1 2 3; do
    ! trivy image --download-db-only --no-progress || break
    [ "$essai" -lt 3 ] || echec 'la base de failles n’a pas pu être téléchargée en trois essais'
    sleep 15
done

code=0
trivy image --input /scan/image.tar --skip-db-update --no-progress --scanners vuln --severity HIGH,CRITICAL --ignore-unfixed \
    --ignorefile /scan/.trivyignore.yaml --list-all-pkgs --format json --output /scan/rapport.json --exit-code 1 || code=$?
[ -s "$dossier/rapport.json" ] || echec 'le scan n’a pas abouti'

# Trivy réussit aussi quand il ne reconnaît rien dans l'image.
examine="$(trivy convert --quiet --format template \
    --template '{{range .}}{{.Class}} : {{len .Packages}} paquets, {{len .Vulnerabilities}} failles, {{.Target}}{{"\n"}}{{end}}' /scan/rapport.json)"
grep -qE '^os-pkgs : [1-9]' <<< "$examine" || echec 'aucun paquet du système trouvé : rien n’a été examiné' "$examine"
echo "$examine"

if [ "$code" -ne 0 ]; then
    trivy convert --quiet --format table --table-mode detailed /scan/rapport.json
    echec "« $image » a des failles hautes ou critiques qui ont un correctif"
fi
echo "OK : aucune faille haute ou critique corrigeable dans « $image »"
