# Lu avec « source » par les scripts de contrôle de l'image et par verifier-envoi.sh. Compatible bash 3.2 (macOS) et bash 5.
set -euo pipefail
export LC_ALL=C

echec() { # message, détails
    echo "ÉCHEC : $1" >&2
    shift
    [ $# -eq 0 ] || printf '  %s\n' "$@" >&2
    exit 1
}

verifier() { # description, attendu, reçu
    [ "$2" = "$3" ] || echec "$1" "attendu : $2" "reçu    : $3"
    echo "OK : $1 : $2"
}

contient() { # description, texte cherché, où
    case "$3" in
        *"$2"*) echo "OK : $1 : « $2 »" ;;
        *) echec "$1" "attendu : $2" "reçu    : $3" ;;
    esac
}

# Un projet Compose au nom unique : deux lancements ne se gênent pas, et rien d'autre n'est touché.
ouvrir() { # nom du projet, fichier Compose
    projet="$1-$$-$RANDOM"
    fichier="$2"
    dossier="$(mktemp -d)"
    trap nettoyer EXIT
    trap 'exit 130' INT TERM HUP
}

# L'image de production, lancée par compose.prod.yaml.
preparer() { # nom du projet, image
    [ -n "$2" ] || { echo "Usage : bash $0 <image>" >&2; exit 2; }
    docker image inspect "$2" > /dev/null 2>&1 || echec "l'image « $2 » n'existe pas : docker build -t $2 ."
    ouvrir "$1" compose.prod.yaml

    APP_SECRET="$(openssl rand -hex 32)"
    POSTGRES_PASSWORD="$(openssl rand -hex 16)"
    # Port 0 : Docker en choisit un libre.
    export IMAGE="$2" APP_SECRET POSTGRES_PASSWORD APP_PORT=0 SITE_URL=http://127.0.0.1
    unset PROD_DATABASE_URL SYMFONY_TRUSTED_PROXIES FRANKENPHP_CONFIG
}

nettoyer() {
    local code=$? arret reste filtre="label=com.docker.compose.project=$projet"
    trap - EXIT
    trap '' INT TERM HUP
    set +e
    if [ "$code" -ne 0 ]; then
        echo '--- dernières lignes des journaux' >&2
        dc logs --no-color --tail 15 >&2
    fi
    docker rm -f "$projet-essai" > /dev/null 2>&1
    dc down -v --remove-orphans > "$dossier/arret" 2>&1
    arret=$?
    # Trois listes vides ne prouvent rien si Docker ne répond plus : chaque commande doit aussi réussir.
    reste="$(docker ps -aq --filter "$filtre" && docker volume ls -q --filter "$filtre" && docker network ls -q --filter "$filtre")" \
        || reste='liste impossible à lire'
    if [ "$arret" -ne 0 ] || [ -n "$reste" ]; then
        echo "ÉCHEC : le nettoyage du projet $projet n'est pas sûr : docker compose down, code $arret ; reste : ${reste:-rien}" >&2
        cat "$dossier/arret" >&2
        [ "$code" -ne 0 ] || code=1
    fi
    rm -rf "$dossier"
    exit "$code"
}

dc() {
    docker compose -p "$projet" -f "$fichier" "$@" < /dev/null
}

lancer() { # arguments de docker run : un conteneur seul, sans Compose
    docker run --rm --name "$projet-essai" "$@"
}

demarrer() { # options de docker compose up
    dc up -d --wait "$@" app worker > "$dossier/demarrage" 2>&1 \
        || echec 'le site ou le worker ne démarre pas' "$(tail -n 15 "$dossier/demarrage")"
    site="http://$(dc port app 8080)"
}

sql() {
    dc exec -T database psql -U app -d app -v ON_ERROR_STOP=1 -qtA -c "$1"
}

attendre() { # description, secondes, commande qui réussit quand c'est fait
    local description="$1" fin=$((SECONDS + $2))
    shift 2
    until "$@"; do
        [ "$SECONDS" -lt "$fin" ] || echec "$description : toujours pas"
        sleep 0.2
    done
    echo "OK : $description"
}

demander() { # chemin, options de curl. Pose $statut ; la réponse est dans les fichiers « corps » et « entetes ».
    local chemin="$1"
    shift
    # 40 s : base arrêtée, la recherche de son nom peut à elle seule en prendre une dizaine.
    statut="$(curl --silent --show-error --max-time 40 --dump-header "$dossier/entetes" --output "$dossier/corps" \
        --write-out '%{http_code}' "$@" "$site$chemin")" || echec "curl ne joint pas $chemin"
}

page() { # le texte reçu, les espaces insécables des montants remplacés
    sed $'s/\xc2\xa0/ /g; s/\xe2\x80\xaf/ /g' "$dossier/corps"
}

valeur() { # nom : la valeur du premier champ de ce nom dans la page reçue
    sed -n "s/.*name=\"$1\" value=\"\([^\"]*\)\".*/\1/p" "$dossier/corps" | head -n 1
}

installer() { # par la commande de l'image : THEIERE 20, TASSE 50, BOITE 10, INFUSEUR 1
    dc exec -T app php bin/console app:shop:install > "$dossier/installation" 2>&1 \
        || echec 'la boutique ne s’installe pas' "$(cat "$dossier/installation")"
}

# Les envois passent par les formulaires des pages, comme un navigateur. $panier : le cookie, vide au départ, envoyé à la
# main car curl garderait un cookie « Secure » pour lui. $origine : le site, sauf si elle est donnée.
panier=''

envoyer_formulaire() { # chemin, champs et options de curl
    local chemin="$1"
    shift
    demander "$chemin" --header "Origin: ${origine:-$site}" --cookie "cart=$panier" --data-urlencode "_token=$(valeur _token)" "$@"
}

ajouter() { # référence, quantité, options de curl. Pose $panier.
    local ref="$1" quantite="$2" cookie
    shift 2
    demander / --cookie "cart=$panier" "$@"
    envoyer_formulaire /panier/ajouter --data-urlencode "ref=$ref" --data-urlencode "quantity=$quantite" "$@"
    cookie="$(tr -d '\r' < "$dossier/entetes" | sed -n 's/^Set-Cookie: cart=\([^;]*\).*/\1/Ip')"
    panier="${cookie:-$panier}"
}

commander() { # options de curl. Pose $reference et vide $panier si la commande est passée.
    reference=''
    demander /panier --cookie "cart=$panier" "$@"
    [ "$statut" = 200 ] && [ -n "$(valeur total)" ] || echec 'la page du panier n’a rien à commander' "statut : $statut"
    envoyer_formulaire /commander --data-urlencode "cart=$(valeur cart)" --data-urlencode "version=$(valeur version)" \
        --data-urlencode "total=$(valeur total)" "$@"
    [ "$statut" = 303 ] || return 0
    reference="$(tr -d '\r' < "$dossier/entetes" | sed -n 's#^Location: .*/commande/\(C-[0-9A-Z]\{16\}\)$#\1#p')"
    [ -n "$reference" ] || echec 'la réponse ne donne pas la référence de la commande' "$(cat "$dossier/entetes")"
    panier=''
}

etat_commande() { # référence, état
    [ "$(sql "SELECT status FROM ordering.purchase WHERE reference = '$1'")" = "$2" ]
}

stock() { # référence de produit
    sql "SELECT available FROM stock.stock_item WHERE ref = '$1'"
}

file_vide() { # ni message en attente, ni message en échec
    [ "$(sql 'SELECT count(*) FROM messenger_messages')" = 0 ]
}
