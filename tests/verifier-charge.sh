#!/usr/bin/env bash
# Usage : bash tests/verifier-charge.sh <image>
# 50 personnes commandent au même moment un article présent 10 fois, avec deux workers : 10 commandes confirmées, 40 refusées.
cd "$(dirname "$0")/.."
source tests/commun.sh
preparer senior-nv3-charge "${1:-}"
# k6 joint le site par le nom de son service, dans le réseau de Compose : c'est alors l'hôte du site.
export SITE_URL=http://app:8080

# grafana/k6:2.4.0
k6='grafana/k6@sha256:3d8e5c7f1d53ec59408c2ffbd9943602a0985ffcbd4a2430ec00f3ffca89796e'

journal_contient() { # texte : nombre de lignes du journal de PostgreSQL
    dc logs --no-color database | grep -cF -- "$1" || true
}

etats() { # table : nombre de lignes par état
    sql "SELECT string_agg(n || ' ' || status, ', ' ORDER BY status) FROM (SELECT status, count(*) AS n FROM $1 GROUP BY status) e"
}

# Une machine neuve n'a pas encore l'image.
docker image inspect "$k6" > /dev/null 2>&1 || docker pull --quiet "$k6" || echec 'l’image de k6 n’a pas pu être téléchargée'

demarrer --scale worker=2
verifier 'workers en marche' 2 "$(dc ps -q --status running worker | wc -l | tr -d ' ')"
installer
verifier 'boîtes en stock' 10 "$(stock BOITE)"
echo "Site, workers et boutique prêts en $SECONDS s."

lancer -i --network "${projet}_default" -e "SITE=$SITE_URL" "$k6" run --quiet - < tests/charge/commandes.js > "$dossier/k6" 2>&1 \
    || echec 'k6' "$(tail -n 5 "$dossier/k6")" "interblocages : $(journal_contient 'deadlock detected')"
echo "OK : k6 : $(tail -n 1 "$dossier/k6")"

debut=$SECONDS
attendre 'file vide et aucun message en échec, en 30 s au plus' 30 file_vide
echo "File vidée $((SECONDS - debut)) s après la dernière commande."
# Sans les 100 messages passés par elle, une file vide ne prouverait rien : 50 commandes et 50 réponses du stock.
# Un message retenté en ajouterait un.
verifier 'messages passés par la file' 100 "$(sql "SELECT pg_sequence_last_value(pg_get_serial_sequence('messenger_messages', 'id'))")"
# Dans la base, et non d'après les réponses : une commande acceptée par le site peut rester sans suite. Aucune en attente.
verifier 'commandes par état' '10 confirmed, 40 refused' "$(etats ordering.purchase)"
verifier 'réservations par état' '10 accepted, 40 refused' "$(etats stock.reservation)"
verifier 'boîtes restantes' 0 "$(stock BOITE)"
verifier 'workers toujours en marche' 2 "$(dc ps -q --status running worker | wc -l | tr -d ' ')"

# D'abord la preuve qu'une erreur SQL se lit bien dans ce journal.
! sql 'SELECT 1/0' > /dev/null 2>&1 || echec 'la division par zéro devait échouer'
verifier 'erreur témoin dans le journal de PostgreSQL' 1 "$(journal_contient 'division by zero')"
verifier 'interblocages dans le journal de PostgreSQL' 0 "$(journal_contient 'deadlock detected')"

echo "Charge vérifiée en $SECONDS s."
