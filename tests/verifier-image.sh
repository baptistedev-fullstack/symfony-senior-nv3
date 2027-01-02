#!/usr/bin/env bash
# Usage : bash tests/verifier-image.sh <image>
# Essaie la vraie image, lancée par compose.prod.yaml. Le premier écart arrête le script ; il supprime ce qu'il a créé.
cd "$(dirname "$0")/.."
source tests/commun.sh
preparer senior-nv3-image "${1:-}"

# Ce qui ne doit être dans aucun journal : références de commande et paniers, remplis au fil des essais.
prives=()

entete() { # nom
    tr -d '\r' < "$dossier/entetes" | sed -n "s/^$1: //p"
}

refuser() { # description, message attendu, variables d'environnement
    local description="$1" message="$2" sortie
    shift 2
    if sortie="$(lancer "$@" "$IMAGE" php -r 'echo "démarré";' 2>&1)"; then
        echec "$description : le conteneur a démarré"
    fi
    contient "$description" "$message" "$sortie"
}

entetes_de_securite() { # description : sur la dernière réponse, chacun une seule fois
    local csp="default-src 'none'; style-src 'self'; img-src data:; form-action 'self'; base-uri 'none'; frame-ancestors 'none'"
    [ "$(entete Content-Security-Policy)" = "$csp" ] || echec "$1 : Content-Security-Policy" "reçu : $(entete Content-Security-Policy)"
    verifier "$1 : CSP, puis les autres en-têtes" 'nosniff DENY same-origin' \
        "$(entete X-Content-Type-Options) $(entete X-Frame-Options) $(entete Referrer-Policy)"
}

page_muette() { # statut attendu, titre : la page de production, sans rien de technique
    verifier "page $1" "$1" "$statut"
    contient "page $1" "<h1>$2</h1>" "$(cat "$dossier/corps")"
    ! grep -iE 'exception|sqlstate|symfony|doctrine|/app/|vendor|\.php|x-powered-by|x-debug' "$dossier/corps" "$dossier/entetes" \
        || echec "la page $1 montre un détail technique"
    echo "OK : page $1 : aucun détail technique"
    entetes_de_securite "page $1"
}

echo '== Contenu de l’image'
verifier 'utilisateur' 10001 "$(lancer --entrypoint id "$IMAGE" -u)"
verifier 'extensions' 'bcmath intl pcntl pdo_pgsql Zend OPcache' "$(lancer --entrypoint php "$IMAGE" -r '
    echo implode(" ", array_filter(["bcmath", "intl", "pcntl", "pdo_pgsql", "Zend OPcache"], extension_loaded(...)));')"
verifier 'rien de superflu, de local, de modifiable ni de factice' 'image examinée' "$(lancer --entrypoint sh "$IMAGE" -c '
    cd /app
    for chemin in tests docs .git .env.dev .env.test .env.local Dockerfile vendor/phpunit vendor/bin/deptrac; do
        [ ! -e "$chemin" ] || echo "présent : $chemin"
    done
    ! command -v composer || echo "présent : composer"
    [ ! -s .env ] || echo "le fichier .env n’est pas vide"
    find . ! -type l -perm /022 | sed "s/^/modifiable : /"
    find . -name "*.decrypt.private.php" -o -name "* [0-9]" -o -name "* [0-9].*" | sed "s/^/fichier local : /"
    for chemin in src var/cache/prod vendor; do
        ! touch "$chemin/essai" 2> /dev/null || echo "écriture possible : $chemin"
    done
    grep -rl construction-nv3 . | sed "s/^/valeur de construction : /"
    # Les mêmes commandes, là où elles doivent trouver et écrire : sans elles, ce silence ne prouverait rien.
    [ -n "$(grep -rl HealthController var/cache/prod)" ] && [ -n "$(find config -type f -perm /400)" ] \
        && touch /tmp/essai && echo "image examinée"
')"

echo '== Refus de démarrer'
base=(-e DATABASE_URL=postgresql://app:x@database:5432/app)
refuser 'sans secret' 'APP_SECRET : est absente' "${base[@]}" -e DEFAULT_URI=http://boutique.example
refuser 'secret du dépôt' 'écrite dans le dépôt' "${base[@]}" -e DEFAULT_URI=http://boutique.example \
    -e "$(grep '^APP_SECRET=' .env.dev)"
refuser 'https sans proxy déclaré' 'SYMFONY_TRUSTED_PROXIES : est vide' "${base[@]}" -e DEFAULT_URI=https://boutique.example -e APP_SECRET

echo '== Démarrage'
debut=$SECONDS
demarrer
echo "OK : base, migration, site et worker prêts en $((SECONDS - debut)) s"
# En mode classique, la même ligne annonce « "worker_threads":0 ».
processus="$(dc logs app | sed -n 's/.*"worker_threads":\([0-9]*\).*/\1/p')"
[ "${processus:-0}" -ge 1 ] || echec 'mode worker de FrankenPHP' "processus : ${processus:-aucune ligne au journal}"
echo "OK : mode worker de FrankenPHP : $processus processus"
migrations="$(find src/Migrations -name 'Version??????????????.php' | wc -l | tr -d ' ')"
contient 'migration relancée' 'Already at the latest version' "$(dc run --rm --no-deps migrate 2>&1)"
verifier 'migrations jouées' "$migrations" "$(sql 'SELECT count(*) FROM doctrine_migration_versions')"
installer
for cas in '200 /' '200 /sante/pret' '200 /style.css' '404 /inconnue' '404 /inconnue.css'; do
    demander "${cas#* }"
    verifier "${cas#* } : statut" "${cas% *}" "$statut"
    entetes_de_securite "${cas#* }"
done

echo '== Durcissement des conteneurs'
for service in app worker; do
    # Le premier essai prouve que « touch » marche là où il doit marcher.
    verifier "$service : écriture seulement en mémoire" '/tmp /app/var/cache/prod/pools' "$(dc exec -T "$service" sh -c '
        for d in /tmp /app /app/public /app/var /app/var/cache/prod /app/var/cache/prod/pools; do touch "$d/essai" 2> /dev/null && echo "$d"; done' \
        | paste -s -d ' ' -)"
    verifier "$service : utilisateur, capacités et nouveaux privilèges" \
        'Uid:10001100011000110001 CapPrm:0000000000000000 CapEff:0000000000000000 CapBnd:0000000000000000 NoNewPrivs:1' \
        "$(dc exec -T "$service" grep -E '^(Uid|CapPrm|CapEff|CapBnd|NoNewPrivs):' /proc/1/status | tr -d '\t' | paste -s -d ' ' -)"
done

echo '== Commande, confirmée par le worker'
origine=https://autre.example ajouter BOITE 4
verifier 'ajout envoyé par un autre site' '422, 0 panier' "$statut, $(sql 'SELECT count(*) FROM cart.cart') panier"
ajouter BOITE 4
verifier 'ajout envoyé par le site' '303 /panier' "$statut $(entete Location)"
prives+=("$panier")
envoyer_code() { # par le formulaire de la page du panier
    demander /panier --cookie "cart=$panier"
    envoyer_formulaire /panier/code --data-urlencode "code=$1"
}
envoyer_code BIENVENUE
demander /panier --cookie "cart=$panier"
# Le pourcentage se calcule avec bcmath.
contient 'réduction de 10 %' '-5,00 €' "$(page)"
commander
verifier 'commande' 303 "$statut"
premiere="$reference"
prives+=("$premiere")
attendre 'le worker a confirmé la commande' 15 etat_commande "$premiere" confirmed
verifier 'boîtes restantes' 6 "$(stock BOITE)"

# Comme un navigateur : le cookie et la page précédente partent avec chaque demande.
tout_dire=(--cookie "cart=${prives[0]}" --header "Referer: $site/commande/$premiere")
encoder() { # texte
    printf '%s' "$1" | od -An -tx1 | tr -d ' \n' | sed 's/../%&/g'
}
acces_a() { # adresse telle que Caddy la journalise : nombre de réponses 200
    dc logs --no-color app | grep '"logger":"http.log.access"' | grep -F "\"uri\":\"$1\"" | grep -cF '"status":200' || true
}
acces_de_plus() { # adresse, nombre d'avant
    [ "$(acces_a "$1")" = $(($2 + 1)) ]
}
encodee="/%63ommande/$(encoder "$premiere")"
for cas in "simple /commande/ /commande/$premiere" "encodée / $encodee"; do
    read -r ecriture journalisee adresse <<< "$cas"
    avant="$(acces_a "$journalisee")"
    demander "$adresse" "${tout_dire[@]}"
    verifier "page de la commande, adresse $ecriture" 200 "$statut"
    # Sans cette ligne, un journal muet passerait plus bas pour un journal discret.
    attendre "le journal d’accès a une ligne de plus, « $journalisee »" 5 acces_de_plus "$journalisee" "$avant"
    contient 'elle est confirmée' 'confirmée' "$(page)"
    contient 'elle porte sa référence' "$premiere" "$(page)"
done
entetes_de_securite 'page de la commande'
demander "/commande%2F$premiere" "${tout_dire[@]}"
demander /style.css "${tout_dire[@]}"

echo '== Hôte étranger'
# Un site malveillant fait pointer son nom vers 127.0.0.1 : son Origin est alors identique à l'hôte.
pirate=(--header 'Host: pirate.example:8080')
demander "/commande/$premiere" "${pirate[@]}"
verifier 'lecture par un hôte étranger' 400 "$statut"
! grep -qF "$premiere" "$dossier/corps" || echec 'un hôte étranger lit la commande'
entetes_de_securite 'page 400'
envoi_etranger() { # origine, options de curl : un ajout écrit à la main, car l'hôte étranger ne reçoit aucun formulaire
    local origine="$1"
    shift
    demander /panier/ajouter --header "Origin: $origine" --data 'ref=TASSE&quantity=1&_token=csrf-token' "$@"
}
envoi_etranger http://pirate.example:8080 "${pirate[@]}"
verifier 'envoi par un hôte étranger, Origin identique' '400, 1 panier' "$statut, $(sql 'SELECT count(*) FROM cart.cart') panier"
# Le même envoi avec le bon hôte : sans cela, le refus pourrait venir d'un formulaire mal écrit.
envoi_etranger "$site"
verifier 'le même envoi par le site' '303, 2 panier' "$statut, $(sql 'SELECT count(*) FROM cart.cart') panier"
# Assez de demandes pour passer par tous les processus : chacun garde l'application en mémoire.
verifier 'chaque processus refuse' '100 400' "$(curl --silent --max-time 40 --parallel --output /dev/null --write-out '%{http_code}\n' \
    "${pirate[@]}" "$site/panier?[1-100]" | sort | uniq -c | xargs)"
demander / --header "Host: localhost:${site##*:}"
verifier 'localhost est accepté' 200 "$statut"

echo '== Mémoire et arrêt du worker'
# Au-delà de la limite de PHP, le worker s'arrêterait sur une erreur, au milieu d'une réservation.
limites="$(dc exec -T worker php -r '
    preg_match("/--memory-limit=(\w+)/", strtr((string) file_get_contents("/proc/1/cmdline"), "\0", " "), $worker);
    echo ini_parse_quantity($worker[1]) < ini_parse_quantity(ini_get("memory_limit")) ? "avant PHP" : "trop tard", " : $worker[1], ", ini_get("memory_limit");')"
verifier 'le worker s’arrête avant de manquer de mémoire' 'avant PHP : 96M, 128M' "$limites"
ouvrier="$(dc ps -q worker)"
debut=$SECONDS
docker stop "$ouvrier" > /dev/null
duree=$((SECONDS - debut))
# Sans pcntl, il n'entendrait pas la demande : Docker le tuerait après 30 s, avec le code 137.
[ "$duree" -lt 5 ] || echec 'le worker tarde à s’arrêter' "durée : $duree s"
verifier 'le worker s’arrête de lui-même' 'exited 0' "$(docker inspect --format '{{.State.Status}} {{.State.ExitCode}}' "$ouvrier")"
echo "OK : arrêté en $duree s"

echo '== Conteneurs recréés, derrière un proxy en https'
dc logs --no-color > "$dossier/journaux"
avant="$(dc ps -q app)"
export SITE_URL=https://boutique.example SYMFONY_TRUSTED_PROXIES=private_ranges
demarrer --force-recreate
[ "$avant" != "$(dc ps -q app)" ] || echec 'le conteneur n’a pas été recréé'
proxy=(--header 'Host: boutique.example' --header 'X-Forwarded-Proto: https')
demander "/commande/$premiere" "${proxy[@]}"
contient 'la commande est toujours là' 'confirmée' "$(page)"
# La même adresse en http n'est plus celle du site.
panier=''
origine=http://boutique.example ajouter TASSE 1 "${proxy[@]}"
verifier 'formulaire envoyé en http' 422 "$statut"
origine=https://boutique.example
ajouter TASSE 1 "${proxy[@]}"
verifier 'formulaire envoyé en https' 303 "$statut"
contient 'le cookie du panier ne part qu’en https' '; secure; httponly; samesite=lax' "$(entete Set-Cookie)"
prives+=("$panier")
# Une page piégée peut annoncer le bon hôte dans X-Forwarded-Host : c'est toujours Host qui compte.
deguise=(--header 'Host: pirate.example' --header 'X-Forwarded-Proto: https' --header 'X-Forwarded-Host: boutique.example')
envoi_etranger https://pirate.example "${deguise[@]}" --header 'Sec-Fetch-Site: same-origin'
verifier 'envoi par un hôte étranger déguisé' '400, 3 panier' "$statut, $(sql 'SELECT count(*) FROM cart.cart') panier"
demander "/commande/$premiere" "${deguise[@]}"
verifier 'lecture par un hôte étranger déguisé' 400 "$statut"
demander / "${proxy[@]}" --header 'X-Forwarded-Host: pirate.example'
verifier 'X-Forwarded-Host étranger ignoré' 200 "$statut"
# Une barre finale en trop : la redirection est une adresse complète.
demander /panier/ "${proxy[@]}" --header 'X-Forwarded-Host: pirate.example'
verifier 'l’adresse générée garde l’hôte du site' https://boutique.example/panier "$(entete Location)"
commander "${proxy[@]}"
verifier 'commande par le proxy' 303 "$statut"
prives+=("$reference")
attendre 'le nouveau worker a confirmé la commande' 15 etat_commande "$reference" confirmed

echo '== Erreurs et journaux'
demander '/inconnue?nom=essai-prive' "${proxy[@]}" "${tout_dire[@]}"
page_muette 404 'Page introuvable'
ajouter TASSE 1 "${proxy[@]}"
refuse="$panier"
prives+=("$refuse")
# Une vraie erreur : PostgreSQL refuse la ligne, et décrit alors tout ce qu'elle contient.
sql 'ALTER TABLE ordering.purchase ADD CONSTRAINT refus_essai CHECK (total_cents < 0) NOT VALID'
commander "${proxy[@]}"
page_muette 500 'Une erreur est survenue'
# La même erreur sans l'application : la requête porte elle-même les valeurs.
! sql "INSERT INTO ordering.purchase VALUES (gen_random_uuid(), 'C-ESSAIESSAIESSAIE', '$refuse', now(), NULL, NULL, 1, 'pending', '[]')" 2> "$dossier/refus" \
    || echec 'la contrainte d’essai n’a rien refusé'
contient 'PostgreSQL décrit la ligne à celui qui l’envoie' "C-ESSAIESSAIESSAIE, $refuse" "$(cat "$dossier/refus")"
# Une erreur du worker aussi : la réponse du stock ne peut plus être enregistrée.
dc stop worker > /dev/null 2>&1
sql 'ALTER TABLE ordering.purchase DROP CONSTRAINT refus_essai'
commander "${proxy[@]}"
prives+=("$reference")
sql "ALTER TABLE ordering.purchase ADD CONSTRAINT refus_worker CHECK (status = 'pending') NOT VALID"
dc start worker > /dev/null 2>&1
worker_en_erreur() {
    [ "$(dc logs --no-color worker | grep -c refus_worker)" -ge 1 ]
}
attendre 'le worker échoue et le dit' 15 worker_en_erreur
dc stop database > /dev/null 2>&1
for adresse in "/commande/$premiere" "$encodee" /panier; do
    demander "$adresse" "${proxy[@]}" "${tout_dire[@]}"
    page_muette 500 'Une erreur est survenue'
done
demander /sante/vivant
verifier 'base arrêtée : /sante/vivant' 200 "$statut"
# Dans un conteneur à part : le worker s'arrête sans sa base, et « exec » serait tué avec lui, sans rien afficher.
! dc run --rm --no-deps -T worker php bin/console messenger:stats async > "$dossier/sante" 2>&1 || echec 'base arrêtée : le contrôle du worker réussit'
contient 'base arrêtée : le contrôle de santé du worker échoue' 'SQLSTATE' "$(cat "$dossier/sante")"

dc logs --no-color >> "$dossier/journaux"
acces="$(grep '"logger":"http.log.access"' "$dossier/journaux" || true)"
absent() { # description, texte
    [ -n "$2" ] || echec "$1 : rien à chercher"
    ! grep -qiF -- "$2" "$dossier/journaux" || echec "« $2 » est dans les journaux : $1" "$(grep -iF -m 1 -- "$2" "$dossier/journaux")"
}
# D'abord la preuve que ces erreurs et ces requêtes sont bien dans ce qui est lu.
verifier 'journal de PostgreSQL : les refus' 2 "$(grep '^database' "$dossier/journaux" | grep -c 'violates check constraint "refus_essai"')"
contient 'journal de Symfony : le refus' 'refus_essai' "$(grep '^app' "$dossier/journaux" | grep '"channel":"request"' || true)"
contient 'journal de Symfony : la ligne refusée, sans son panier' '(panier)' "$(grep '^app' "$dossier/journaux" | grep 'Failing row contains' || true)"
contient 'journal du worker : la ligne refusée' 'Failing row contains' "$(grep '^worker' "$dossier/journaux" || true)"
contient 'journal de Caddy : la page inconnue, sans ses paramètres' '"uri":"/inconnue"' "$acces"
contient 'journal de Caddy : la commande passée, sans l’adresse rendue' '"uri":"/commander"' "$acces"
contient 'journal de Caddy : la commande ouverte, base arrêtée' '"uri":"/commande/"' "$(grep -F '"status":500' <<< "$acces" || true)"

for prive in "${prives[@]}"; do
    # Sans « C- », que l'une des écritures encode ; puis tout encodé.
    absent 'une commande ou un panier' "${prive#C-}"
    absent 'une commande ou un panier, encodé' "$(encoder "${prive#C-}")"
done
for prive in essai-prive Referer '"Cookie"' Set-Cookie Location '"remote_ip"' '"client_ip"' "$APP_SECRET" "$POSTGRES_PASSWORD"; do
    absent 'une donnée privée' "$prive"
done
# Et toute autre commande, tout autre panier : leur forme suffit.
! grep -qE 'C-[0-9A-Z]{16}|[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}' "$dossier/journaux" \
    || echec 'une commande ou un panier est dans les journaux' "$(grep -m 1 -E 'C-[0-9A-Z]{16}|-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-' "$dossier/journaux")"
for service in app worker database; do
    echo "OK : rien de privé dans $(grep -c "^$service" "$dossier/journaux") lignes de $service"
done

echo "Image vérifiée en $SECONDS s."
