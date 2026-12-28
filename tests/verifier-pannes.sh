#!/usr/bin/env bash
# Usage : bash tests/verifier-pannes.sh <image>
# Le worker arrêté, arrêté pendant une réservation, puis tué : aucune commande n'est perdue, et le stock n'est retiré qu'une fois.
# Dure plus d'une minute : le délai de reprise est celui de l'image, pas une valeur raccourcie.
cd "$(dirname "$0")/.."
source tests/commun.sh
preparer senior-nv3-pannes "${1:-}"

# 60 secondes pour que la file redonne le message, 10 au plus pour qu'un worker inactif se réveille, et 5 pour la mesure
# sur une machine lente.
limite=75

age() { # secondes écoulées depuis que le worker tué a pris le message
    sql "SELECT floor(extract(epoch FROM clock_timestamp() - '$pris'::timestamptz))"
}

age_atteint() { # secondes
    [ "$(age)" -ge "$1" ]
}

# SHARE laisse lire « reservation » et arrête le worker juste avant d'y écrire, l'article déjà verrouillé.
retenir_la_reservation() { # commande d'une tasse, que le worker commence. Pose $commande.
    sql "SET application_name = 'retenue'; BEGIN; LOCK TABLE stock.reservation IN SHARE MODE; SELECT pg_sleep(60)" > /dev/null 2>&1 &
    retenue=$!
    attendre 'le verrou SQL est posé' 10 retenue_posee
    ajouter TASSE 1
    commander
    verifier 'commande pendant une réservation retenue' 303 "$statut"
    commande="$reference"
    attendre 'la réservation est commencée et retenue' 10 reservation_retenue
}

rendre_la_reservation() {
    sql "SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE application_name = 'retenue'" > /dev/null
    wait "$retenue" || true
}

retenue_posee() {
    [ "$(sql "SELECT count(*) FROM pg_locks JOIN pg_stat_activity USING (pid)
        WHERE application_name = 'retenue' AND granted AND relation = 'stock.reservation'::regclass")" = 1 ]
}

en_attente_d_ecrire() { # nombre de workers arrêtés juste avant d'écrire dans « reservation »
    sql "SELECT count(*) FROM pg_locks WHERE NOT granted AND relation = 'stock.reservation'::regclass"
}

reservation_retenue() {
    [ "$(en_attente_d_ecrire)" = 1 ]
}

# La transaction du worker tué finit après lui : l'article n'est libre qu'ensuite.
article_libre() {
    sql "SELECT 1 FROM stock.stock_item WHERE ref = 'TASSE' FOR UPDATE NOWAIT" > /dev/null 2>&1
}

bilan() { # référence : état de la commande, nombre de ses réservations, tasses restantes
    sql "SELECT status || ', ' || (SELECT count(*) FROM stock.reservation WHERE order_id = p.id) || ' réservation, '
        || (SELECT available FROM stock.stock_item WHERE ref = 'TASSE') || ' tasses' FROM ordering.purchase p WHERE reference = '$1'"
}

page_dit() { # description, texte attendu sur la page de $commande
    demander "/commande/$commande"
    contient "$1" "$2" "$(page)"
}

demarrer
installer
verifier 'tasses en stock' 50 "$(stock TASSE)"
echo "Site, worker et boutique prêts en $SECONDS s."

echo '== Worker arrêté'
dc stop worker > /dev/null 2>&1
ajouter TASSE 1
commander
verifier 'commande sans worker' 303 "$statut"
commande="$reference"
page_dit 'la page dit que la commande attend' 'en attente de confirmation'
verifier 'rien n’est encore réservé' 'pending, 0 réservation, 50 tasses' "$(bilan "$commande")"
verifier 'la file garde le message' 1 "$(sql 'SELECT count(*) FROM messenger_messages')"
dc start worker > /dev/null 2>&1
attendre 'le redémarrage confirme la commande' 15 etat_commande "$commande" confirmed
page_dit 'la page le dit' 'confirmée'
verifier 'une réservation' 'confirmed, 1 réservation, 49 tasses' "$(bilan "$commande")"

echo '== Worker arrêté pendant une réservation'
retenir_la_reservation
ouvrier="$(dc ps -q worker)"
docker stop "$ouvrier" > /dev/null &
arret=$!
# Plus long que le délai de certaines machines, 2 à 3 s : celui de compose.prod.yaml doit s'appliquer.
sleep 5
kill -0 "$arret" 2> /dev/null || echec 'l’arrêt n’a pas attendu la fin de la réservation'
verifier 'le worker finit sa réservation' running "$(docker inspect --format '{{.State.Status}}' "$ouvrier")"
rendre_la_reservation
wait "$arret"
verifier 'le worker s’arrête de lui-même' 'exited 0' "$(docker inspect --format '{{.State.Status}} {{.State.ExitCode}}' "$ouvrier")"
# Aucun autre worker ne tourne : c'est bien lui qui a réservé. Sa réponse attend le suivant.
verifier 'la réservation en cours est finie' 'pending, 1 réservation, 48 tasses' "$(bilan "$commande")"
dc start worker > /dev/null 2>&1
attendre 'le worker relancé confirme la commande' 15 etat_commande "$commande" confirmed
attendre 'la file est vide' 5 file_vide

echo '== Worker tué en pleine réservation'
retenir_la_reservation
pris="$(sql "SELECT delivered_at || '+00' FROM messenger_messages WHERE queue_name = 'default'")"
[ -n "$pris" ] || echec 'aucun message n’est en cours'
tue="$(dc ps -q worker)"
docker kill --signal KILL "$tue" > /dev/null
verifier 'le worker est mort' 'exited 137' "$(docker inspect --format '{{.State.Status}} {{.State.ExitCode}}' "$tue")"
verifier 'sa réservation est encore retenue dans PostgreSQL' 1 "$(en_attente_d_ecrire)"
rendre_la_reservation
attendre 'l’article est libre' 10 article_libre
verifier 'rien n’est gardé de la réservation interrompue' 'pending, 0 réservation, 48 tasses' "$(bilan "$commande")"
page_dit 'la page dit que la commande attend' 'en attente de confirmation'

# Un worker inactif regarde la file à son démarrage, puis à chaque réveil. Démarré 22 s après la prise du message, il la
# regarde vers 63 s avec un réveil toutes les 10 s, et vers 83 s avec celui de Symfony, une minute : un réglage perdu
# est toujours vu, sans dépendre du hasard.
attendre 'le second worker peut démarrer' 40 age_atteint 22
dc run -d --no-deps worker > /dev/null 2>&1
# Un peu plus que le reste : le délai exact est contrôlé juste après.
attendre 'un second worker reprend le message' $((limite - 22 + 3)) etat_commande "$commande" confirmed
repris="$(age)"
# Avant 60 s, ce ne serait pas une reprise : le premier worker aurait fini.
[ "$repris" -ge 59 ] && [ "$repris" -le "$limite" ] || echec "reprise après $repris s" "attendu : de 59 à $limite s"
echo "OK : repris par un second worker $repris s après la prise du message"
verifier 'le worker tué n’a pas été relancé' exited "$(docker inspect --format '{{.State.Status}}' "$tue")"
verifier 'une seule réservation, un seul retrait' 'confirmed, 1 réservation, 47 tasses' "$(bilan "$commande")"
page_dit 'la page le dit' 'confirmée'
attendre 'plus aucun message, ni en attente ni en échec' 5 file_vide

echo "Pannes vérifiées en $SECONDS s."
