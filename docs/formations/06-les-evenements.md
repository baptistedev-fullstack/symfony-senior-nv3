# 6. Les événements

Une commande vient d'être passée. Le stock doit le savoir. La Commande pourrait appeler le Stock directement, mais elle dépendrait alors de lui : s'il tombe en panne, on ne vend plus rien.

Elle fait autre chose : elle **annonce un fait**, et continue.

## Un fait, au passé

Un **événement de domaine** dit ce qui vient de se passer. Son nom est au passé : [OrderWasPlaced](../../src/Ordering/Domain/Event/OrderWasPlaced.php), « la commande a été passée ». Ce n'est pas un ordre : il ne dit pas « réserve ces articles », et ne sait pas qui l'écoute.

L'agrégat le note au moment où il change. Dans [Order](../../src/Ordering/Domain/Order.php) :

```php
$order = new self($id, $reference, $cartId, $lines, $discount, $now, OrderStatus::Pending, []);
$order->events[] = new OrderWasPlaced($id, $lines);
```

L'agrégat ne l'envoie pas : le domaine ne connaît ni bus, ni file. Il le garde dans une liste. Le cas d'usage la vide avec `pullEvents()`, une fois la commande enregistrée. Un événement ne peut donc pas partir pour une commande que ses règles ont refusée.

`pullEvents()` est écrit deux fois, dans `Order` et dans [Reservation](../../src/Stock/Domain/Reservation.php). C'est voulu : une classe mère commune lierait les deux contextes pour économiser quelques lignes.

## Deux sortes d'événements

Le même fait existe sous deux formes :

| | Événement de domaine | Événement publié |
|---|---|---|
| Exemple | `OrderWasPlaced` | `OrderPlaced` |
| Dossier | `Domain/Event/` | `Contract/` |
| Pour qui | Le contexte lui-même | Les autres contextes |
| Contenu | Des objets du domaine | Des chaînes, des entiers, des tableaux |
| Peut changer | Librement | Avec précaution : des messages attendent peut-être dans la file |

Cette double écriture protège un point précis. Un message peut attendre dans la file pendant une mise en production. S'il contenait un `OrderLine` et que cette classe venait d'être renommée, il deviendrait illisible. [PublishedEventsTest](../../tests/Messaging/PublishedEventsTest.php) vérifie que la file ne contient que des classes de contrat et des valeurs simples.

**Renommer une classe de `Contract/` reste risqué**, pour la même raison. Il faut d'abord vider la file.

## La traduction

[QueuedOrderEvents](../../src/Ordering/Infrastructure/Messaging/QueuedOrderEvents.php) passe d'une forme à l'autre :

```php
$this->eventBus->dispatch(match ($event::class) {
    OrderWasPlaced::class => new OrderPlaced($event->orderId, array_column($event->lines, 'quantity', 'ref')),
    OrderWasCancelled::class => new OrderCancelled($event->orderId),
    default => throw new \LogicException('Événement sans traduction : '.$event::class),
});
```

Remarquez ce qui disparaît : les noms et les prix. Le Stock n'en a pas besoin, donc il ne les reçoit pas. Et le `default` compte : un événement oublié provoque une erreur, au lieu de se perdre en silence.

## La liste des événements publiés

| Événement | Contenu | Publié par | Reçu par |
|---|---|---|---|
| [OrderPlaced](../../src/Ordering/Contract/OrderPlaced.php) | `orderId`, `quantities` | Commande | [ReserveOnOrderPlaced](../../src/Stock/Infrastructure/Messaging/ReserveOnOrderPlaced.php) |
| [OrderCancelled](../../src/Ordering/Contract/OrderCancelled.php) | `orderId` | Commande | [ReleaseOnOrderCancelled](../../src/Stock/Infrastructure/Messaging/ReleaseOnOrderCancelled.php) |
| [StockReserved](../../src/Stock/Contract/StockReserved.php) | `orderId` | Stock | [ApplyStockAnswerHandler](../../src/Ordering/Infrastructure/Messaging/ApplyStockAnswerHandler.php) |
| [StockRefused](../../src/Stock/Contract/StockRefused.php) | `orderId`, `shortages` | Stock | [ApplyStockAnswerHandler](../../src/Ordering/Infrastructure/Messaging/ApplyStockAnswerHandler.php) |

Il n'y a pas de réponse à `OrderCancelled` : la commande est déjà annulée, elle n'attend rien.

## La commande et son message, ensemble

Imaginez l'ordre naïf : enregistrer la commande, puis envoyer le message. Si le serveur s'arrête entre les deux, la commande existe et le stock ne le saura jamais. Dans l'autre ordre, le stock réserve pour une commande qui n'existe pas.

La solution tient au choix de la file. Elle est dans **la même base** que les commandes, donc dans **la même transaction**. L'envoi est une ligne insérée dans `messenger_messages` : elle est gardée avec la commande, ou effacée avec elle. [messenger.yaml](../../config/packages/messenger.yaml) l'impose :

```yaml
async:
    dsn: 'doctrine://default?auto_setup=0&redeliver_timeout=60&get_notify_timeout=10000'
```

Du côté du worker, la même garantie vaut pour la réponse. Le middleware `doctrine_transaction` ouvre une transaction autour du handler : la réservation et le message `StockReserved` partent ensemble, ou pas du tout. [FailureTest](../../tests/Messaging/FailureTest.php) provoque une panne à chacun de ces moments.

**Avec une file séparée**, comme RabbitMQ, cette transaction commune n'existe plus. Il faut alors une table intermédiaire, l'**outbox** : on y écrit le message avec la commande, et un programme l'envoie ensuite.

## Le bus n'accepte que ces quatre classes

L'option `messages`, nouvelle avec Symfony 8.2, donne la liste des messages permis. Dans le même fichier :

```yaml
event.bus:
    messages:
        - App\Ordering\Contract\OrderPlaced
        - App\Ordering\Contract\OrderCancelled
        - App\Stock\Contract\StockReserved
        - App\Stock\Contract\StockRefused
```

Envoyer par erreur un événement de domaine lance donc une exception. Le projet n'a qu'un bus : les cas d'usage sont appelés directement, comme des fonctions. Le [niveau précédent](https://github.com/baptistedev-fullstack/symfony-senior-nv2) en a trois, car le CQRS était son sujet.

## À essayer

Dans le [terminal de développement](index.md#deux-terminaux), voyez qui reçoit quoi :

```bash
docker compose run --rm app php bin/console debug:messenger
```

La fin de la sortie montre les quatre événements envoyés dans la file `async`.

## À retenir

- Un événement est un fait passé. Celui qui l'annonce ne sait pas qui l'écoute.
- L'événement de domaine reste chez soi. L'événement publié est un contrat.
- La donnée et son message partent dans la même transaction.
- Un événement publié contient ce dont l'autre a besoin, et rien de plus.

[Suite : de la commande au stock](07-de-la-commande-au-stock.md)
