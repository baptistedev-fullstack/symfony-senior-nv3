# 7. De la commande au stock

Sur le papier, le trajet est simple : la commande annonce, le stock répond. En vrai, une personne clique deux fois, un message arrive deux fois, deux commandes veulent la dernière tasse, et un worker meurt au milieu. Cette fiche prend ces cas un par un.

## Commander ce qu'on a vu

La page du panier affiche un total. Avant le clic, un prix peut changer, ou un autre onglet peut ajouter un article. Commander quand même ferait payer autre chose que ce qui était affiché.

Le formulaire renvoie donc ce que la personne a vu : la version du panier et le total. [PlaceOrder](../../src/Ordering/Application/PlaceOrder.php) compare :

```php
// Le total ne suffit pas : un autre contenu peut coûter le même prix.
if ($cart->version !== $seenVersion || $cart->total->cents !== $seenTotalCents) {
    throw new CartChanged($cart->total);
}
```

- **La version** augmente à chaque changement du panier. Elle voit un autre contenu au même prix.
- **Le total** voit ce que la version ignore : un prix changé dans le Catalogue, un code qui vient d'expirer.

En cas d'écart, rien n'est commandé. La personne voit le panier à jour, et confirme si elle est d'accord.

## Cliquer deux fois

Un panier donne une seule commande. Un second clic doit retrouver la première, pas en créer une autre. `PlaceOrder` commence par là :

```php
// En premier : le verrou fait attendre un second clic, qui retrouve alors la commande.
$existing = $this->orders->ofCart($cartId);
if (null !== $existing) {
    return $existing;
}
```

`ofCart()` prend un verrou sur l'identifiant du panier. Un verrou ordinaire porte sur une ligne, et la commande n'en a pas encore. [DoctrineOrders](../../src/Ordering/Infrastructure/Persistence/DoctrineOrders.php) utilise donc un **verrou consultatif** (*advisory lock*) de PostgreSQL, qui porte sur un simple nombre. Une clé unique sur `cart_id` sert de dernière barrière.

### Une limite assumée : la réponse perdue

Supposons que la commande soit enregistrée, mais que la réponse se perde en route. Le navigateur garde son ancien panier. La personne y ajoute un article et commande : elle retrouve la **première** commande, sans l'article ajouté.

C'est la règle ci-dessus, appliquée jusqu'au bout. Pour l'éviter, le Panier devrait savoir qu'il a été commandé, donc écouter la Commande : une flèche de plus sur la [carte](02-les-contextes.md#la-carte-des-contextes), pour un cas rare. Le projet préfère écrire la limite. L'article se commande de nouveau, dans un nouveau panier.

## Recevoir deux fois

Une file promet de livrer un message **au moins une fois**. Un worker peut finir son travail puis mourir avant de le dire : le message revient. Le traitement doit être **idempotent**, c'est-à-dire donner le même résultat fait une ou deux fois. Dans [ReserveStock](../../src/Stock/Application/ReserveStock.php) :

```php
$items = $this->items->getForChange(array_keys($wanted));
if (null !== $this->reservations->find($orderId)) {
    return;
}
```

La réservation est gardée, même refusée. Elle sert de mémoire : « j'ai déjà répondu à cette commande ».

**L'ordre de ces deux lignes compte.** Si l'on cherchait la réservation avant de verrouiller, deux doublons traités en même temps ne la trouveraient ni l'un ni l'autre. Ici, le second attend le verrou, puis voit la réservation du premier. Cela suppose que PostgreSQL relise les données à chaque requête, ce que fait son niveau d'isolation par défaut, `READ COMMITTED`.

Un cas échappe à l'attente : aucun article demandé n'existe en stock, donc il n'y a rien à verrouiller. Le second doublon est alors refusé par la clé unique, puis réussit à la tentative suivante.

Rendre les articles suit la même idée : `release()`, dans [Reservation](../../src/Stock/Domain/Reservation.php), répond « vrai » la première fois seulement.

## L'ordre des verrous

Deux commandes arrivent ensemble. L'une veut une assiette et une tasse, l'autre une tasse et une assiette. Si chacune verrouille dans son ordre, la première tient l'assiette et attend la tasse, la seconde tient la tasse et attend l'assiette. C'est un **interblocage** (*deadlock*) : PostgreSQL finit par annuler l'une des deux.

La parade tient en un tri, dans [DoctrineStockItems](../../src/Stock/Infrastructure/Persistence/DoctrineStockItems.php) :

```php
sort($refs, \SORT_STRING);
$items = [];
foreach ($refs as $ref) {
    // Avec un verrou, find() relit la ligne même si Doctrine la connaît déjà.
    $record = $this->manager->find(StockItemRecord::class, $ref, LockMode::PESSIMISTIC_WRITE);
```

Tout le monde verrouille dans le même ordre : le second attend dès le premier article, sans rien tenir que l'autre voudrait.

Un essai fait avant d'écrire ce projet l'a mesuré : 40 commandes de deux articles, demandés dans des ordres opposés, avec deux workers et un traitement ralenti exprès. **Sans le tri, 7 interblocages. Avec, aucun.** Le ralentissement grossit le problème : dans une boutique calme, il pourrait rester invisible des mois. Le projet garde donc un test qui le provoque à coup sûr : `testOppositeOrdersDoNotDeadlock`, dans [LastItemRaceTest](../../tests/Messaging/LastItemRaceTest.php).

C'est le prix de l'exception « une transaction, plusieurs agrégats » de la [fiche 4](04-les-agregats.md#la-règle-et-son-exception). Avec un seul article verrouillé par transaction, ce croisement n'existerait pas.

## Quand cela échoue

Un handler lance une exception. Que devient le message ?

1. Sa transaction est annulée : ni réservation, ni réponse.
2. Il est essayé de nouveau après 1, 3, 9, 27 et 81 secondes, à 10 % près. Une panne courte se répare donc seule.
3. Après cinq nouvelles tentatives, soit environ deux minutes, il va dans la file `failed`. Il y reste jusqu'à ce que quelqu'un s'en occupe.

Dans le [terminal de production](index.md#deux-terminaux), pour regarder les deux files, puis le détail des messages mis de côté :

```bash
docker compose exec worker php bin/console messenger:stats
docker compose exec worker php bin/console messenger:failed:show
```

Une fois la cause réparée, `messenger:failed:retry` les rejoue. S'ils échouent encore, ils restent dans `failed`.

**Attention à ce que cette commande affiche.** Une erreur de PostgreSQL recopie la ligne refusée. `messenger:failed:show` peut donc montrer la référence d'une commande, qui suffit pour l'annuler, et l'identifiant d'un panier. Ne collez pas sa sortie dans un ticket public.

Et personne n'est prévenu : il n'y a pas d'alerte sur `failed`. Pendant ce temps, la commande reste en attente.

### La réponse contradictoire

Le stock confirme une commande qu'il avait refusée. Réessayer n'y changera rien. On pourrait mettre le message de côté tout de suite, avec l'exception `UnrecoverableMessageHandlingException` de Messenger. Mais un message ainsi marqué serait **supprimé** au premier rejeu depuis `failed`.

Le projet préfère attendre deux minutes de tentatives inutiles et ne rien perdre. `FailureTest` rejoue une telle réponse et vérifie qu'elle est toujours là : [FailureTest](../../tests/Messaging/FailureTest.php).

## Le worker tué

Un arrêt normal, avec `docker compose stop`, laisse au worker le temps de finir son message. Une coupure de courant, non. La transaction en cours disparaît, et le message reste marqué « en cours de traitement ». Un autre worker le reprend, avec deux délais :

| Réglage | Valeur | Rôle |
|---|---|---|
| `redeliver_timeout` | 60 s | Un message pris depuis plus longtemps est considéré comme abandonné |
| `get_notify_timeout` | 10 s | Un worker inactif regarde la file au moins aussi souvent |

La reprise prend donc de 60 à 70 secondes. Avec un worker tué par `SIGKILL` et un second démarré ensuite, elle a pris 63 secondes sur un Mac. [verifier-pannes.sh](../../tests/verifier-pannes.sh) refait la mesure et vérifie que le stock n'est retiré qu'une fois.

**L'envers** : un traitement qui durerait plus de 60 secondes serait commencé une seconde fois par un autre worker. Ici, une réservation prend bien moins de temps.

## Si l'annulation passe avant

Une commande ne s'annule qu'une fois confirmée, donc après la réservation. Si un message `OrderCancelled` arrivait malgré tout sans réservation, [ReleaseStock](../../src/Stock/Application/ReleaseStock.php) lancerait une erreur. Il sera essayé de nouveau, au lieu d'être oublié.

Rendre des articles peut porter le stock un peu au-dessus de son plafond d'un million. C'est voulu. Le plafond protège d'une faute de frappe dans une livraison. Une annulation, elle, ne doit pas échouer à cause d'une livraison arrivée entre-temps.

## À essayer

**Voir le message attendre**, dans le [terminal de production](index.md#deux-terminaux) :

```bash
docker compose stop worker
```

Commandez une tasse sur <http://127.0.0.1:8080>, puis :

```bash
docker compose exec database psql -U app -d app -c 'SELECT id, queue_name, created_at FROM messenger_messages'
docker compose start worker
```

La requête montre le message. Après le redémarrage, la file se vide et la commande est confirmée.

**Provoquer l'interblocage**, dans le [terminal de développement](index.md#deux-terminaux). Dans `src/Stock/Infrastructure/Persistence/DoctrineStockItems.php`, supprimez la ligne `sort(…)`, puis :

```bash
docker compose run --rm app vendor/bin/phpunit --filter testOppositeOrdersDoNotDeadlock
git restore src
```

Le test échoue, et sa sortie contient « deadlock detected ».

## À retenir

- On commande ce qu'on a vu : la version et le total voyagent avec le formulaire.
- « Au moins une fois » est la promesse d'une file. L'idempotence est la réponse.
- Verrouiller d'abord, chercher ensuite, et toujours dans le même ordre.
- Un message qui échoue est gardé, jamais jeté. Encore faut-il regarder la file `failed`.

[Suite : tester un domaine](08-tester-un-domaine.md)
