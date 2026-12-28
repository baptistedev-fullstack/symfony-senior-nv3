<?php

/*
 * Lancé avant le serveur : sort avec le code 1 et une phrase par problème. Aucune valeur n'est répétée, car
 * elle peut contenir un secret. Ni Composer ni Symfony ici : ils ne sont pas encore chargés.
 */

/** Publics, donc refusés. VerifyEnvironmentTest les relit dans le dépôt. */
const SECRETS_DU_DEPOT = [
    'becf4077b00f857dc96d395d75b25f0e', // .env.dev
    '$ecretf0rt3st', // .env.test
];

const CONSEIL_PROXY = 'Donnez l’adresse ou le sous-réseau exact du proxy, par exemple 172.18.0.0/16.';

function probleme_secret(string $secret): ?string
{
    return match (true) {
        in_array($secret, SECRETS_DU_DEPOT, true) => 'vaut une valeur écrite dans le dépôt, donc publique. Tirez-en une : openssl rand -hex 32.',
        strlen(trim($secret)) < 32 => 'fait moins de 32 octets. Tirez-en une : openssl rand -hex 32.',
        default => null,
    };
}

function probleme_port(string $port): ?string
{
    return '' !== $port && ((int) $port < 1 || (int) $port > 65535) ? 'a un port impossible : il va de 1 à 65535.' : null;
}

function probleme_base(string $adresse): ?string
{
    if (1 !== preg_match('~^postgres(?:ql)?://([^/?#]*)(.*)\z~is', $adresse, $parties)) {
        return 'doit commencer par postgresql://.';
    }

    // Un « / », « ? » ou « # » non encodé coupe l'adresse trop tôt : le « @ » se retrouve alors dans la suite.
    $identifiants = '(?:[A-Za-z0-9._\~!$&\'()*+,;=:-]|%[0-9A-Fa-f]{2})*';
    $serveur = '(?:\[[0-9A-Fa-f:.]+\]|[A-Za-z0-9._-]+)';
    if (str_contains($parties[2], '@') || 1 !== preg_match("~^(?:$identifiants@)?$serveur(?::([0-9]+))?\z~", $parties[1], $trouve)) {
        return 'ne se lit pas. Un caractère spécial du mot de passe doit être encodé, par exemple %40 pour @.';
    }

    return probleme_port($trouve[1] ?? '');
}

/** L'application n'accepte que l'hôte de cette adresse : mal écrit, il ferait refuser toutes les demandes. */
function probleme_adresse(string $adresse): ?string
{
    if (1 !== preg_match('~^https?://\S+\z~i', $adresse)) {
        return 'doit commencer par http:// ou https://, sans espace.';
    }

    if (1 !== preg_match('~^https?://(?:[A-Za-z0-9._-]+|\[[0-9A-Fa-f:.]+\])(?::([0-9]+))?(?:[/?#]|\z)~i', $adresse, $trouve)) {
        return 'n’a pas de nom d’hôte lisible. Un nom accentué s’écrit sous sa forme « xn-- ».';
    }

    return probleme_port($trouve[1] ?? '');
}

function probleme_proxys(string $liste, string $adressePublique): ?string
{
    $proxys = array_filter(array_map(trim(...), explode(',', $liste)));
    if ([] !== preg_grep('~/\s*0+\z~', $proxys)) {
        return 'contient un sous-réseau « /0 » : n’importe qui pourrait se faire passer pour le proxy. '.CONSEIL_PROXY;
    }

    // L'image ne parle que HTTP : un site en https est derrière un proxy. Non déclaré, Symfony se croirait en http :
    // l'en-tête Origin, en https, ne serait pas le sien, et tous les formulaires seraient refusés.
    return [] === $proxys && 0 === stripos($adressePublique, 'https://')
        ? 'est vide alors que DEFAULT_URI est en https : un proxy est devant le conteneur. '.CONSEIL_PROXY
        : null;
}

$valeurs = [];
foreach (['APP_SECRET', 'DATABASE_URL', 'DEFAULT_URI'] as $nom) {
    $valeurs[$nom] = (string) getenv($nom);
}

$problemes = array_filter([
    ...array_map(static fn (string $valeur): ?string => '' === $valeur ? 'est absente ou vide.' : null, $valeurs),
    'SYMFONY_TRUSTED_PROXIES' => probleme_proxys((string) getenv('SYMFONY_TRUSTED_PROXIES'), $valeurs['DEFAULT_URI']),
]);
$problemes += array_filter([
    'APP_SECRET' => probleme_secret($valeurs['APP_SECRET']),
    'DATABASE_URL' => probleme_base($valeurs['DATABASE_URL']),
    'DEFAULT_URI' => probleme_adresse($valeurs['DEFAULT_URI']),
]);

if ([] !== $problemes) {
    fwrite(STDERR, "Démarrage refusé, l’environnement du conteneur n’est pas bon.\n");
    foreach ($problemes as $nom => $phrase) {
        fwrite(STDERR, "  - $nom : $phrase\n");
    }

    exit(1);
}
