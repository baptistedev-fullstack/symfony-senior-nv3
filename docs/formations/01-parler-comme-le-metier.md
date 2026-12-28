# 1. Parler comme le métier

Une personne qui tient une boutique dit : « cette commande a été refusée, il manquait deux tasses ». Elle ne dit pas : « le statut est passé à 3 ». Le DDD commence là : **le code emploie les mots du métier**.

## Un langage commun

Le DDD appelle cela le **langage omniprésent** (*ubiquitous language*) : les mêmes mots dans les conversations, la documentation et le code. L'intérêt est concret. Quand une règle change, la personne qui la décrit et celle qui la code cherchent le même mot.

Dans ce projet, les noms du code sont en anglais et le reste en français. Il faut donc un dictionnaire : c'est le [glossaire](../glossaire.md). Le comptoir dit « un manque », le code dit `Shortage`.

Un glossaire écrit à côté du code finit souvent par mentir. Celui-ci est contrôlé par [GlossaryTest](../../tests/Docs/GlossaryTest.php) :

- une classe citée doit exister dans le contexte annoncé ;
- une classe du domaine absente du glossaire fait échouer le test ;
- le texte d'un refus doit être celui que la personne lit.

## Des gestes, pas des « set »

Voici ce qu'on peut faire à une commande, dans [Order](../../src/Ordering/Domain/Order.php) : `place`, `confirm`, `refuse`, `cancel`. Il n'y a pas de `setStatus()`.

La différence n'est pas une question de style. `setStatus('cancelled')` accepterait d'annuler une commande déjà refusée. Chaque code qui l'appelle devrait d'abord vérifier, et l'un d'eux finirait par oublier. `cancel()` porte la règle avec elle :

```php
public function cancel(\DateTimeImmutable $now): void
{
    if (OrderStatus::Confirmed !== $this->status) {
        throw new NotCancellable();
    }
    if (!$this->canBeCancelled($now)) {
        throw new CancellationTooLate();
    }

    $this->status = OrderStatus::Cancelled;
    $this->events[] = new OrderWasCancelled($this->id);
}
```

Lisez-la à voix haute : « seule une commande confirmée s'annule, et pas trop tard ». C'est la règle, telle qu'on la dirait au comptoir. [AggregateShapeTest](../../tests/Isolation/AggregateShapeTest.php) refuse toute méthode publique `set…` dans un domaine.

## Un refus a un nom

Quand une règle dit non, le code lance un **refus** : une classe qui porte le nom de la règle, comme `CancellationTooLate`. Elle hérite de [Refusal](../../src/Shared/Refusal.php) et ne contient aucun texte.

Le texte est ailleurs, dans un fichier par contexte. Voici celui de la commande, [OrderingRefusalMessages](../../src/Ordering/Infrastructure/OrderingRefusalMessages.php) :

```php
CancellationTooLate::class => 'Une commande s\'annule pendant 24 heures : ce délai est passé.',
```

Pourquoi séparer ? Le métier sait **que** l'annulation est trop tardive. Comment le dire est l'affaire de la page ou de la console. Changer une phrase ne touche alors aucune règle. Un refus sans texte fait échouer [RefusalMessagesTest](../../tests/Architecture/RefusalMessagesTest.php).

## Un refus n'est pas une anomalie

Deux situations se ressemblent, et le code les distingue :

| Situation | Exemple | Ce que voit la personne |
|---|---|---|
| **Un refus** : la demande est comprise, la règle dit non | Annuler après 24 heures | Une phrase claire |
| **Une anomalie** : cela n'aurait pas dû arriver | Le stock confirme une commande qu'il a refusée | Pas d'explication. Dans le worker, le message est mis de côté pour être examiné, et la commande garde son état. Sur une page, par exemple si la commande lue est abîmée, une page d'erreur 500 sans détail |

[ContradictoryAnswer](../../src/Ordering/Domain/ContradictoryAnswer.php) et [CorruptedOrder](../../src/Ordering/Domain/CorruptedOrder.php) sont des anomalies. Elles n'héritent pas de `Refusal` : les transformer en phrase polie cacherait un défaut.

## À essayer

Dans le [terminal de développement](index.md#deux-terminaux) :

```bash
docker compose run --rm app vendor/bin/phpunit -c phpunit.domain.xml --testdox --filter OrderTest
```

PHPUnit transforme chaque nom de test en phrase, en anglais. La liste se lit presque comme les règles d'une commande : « Only a confirmed order can be cancelled », par exemple.

## À retenir

- Le mot du métier est le mot du code, et un test garde le dictionnaire à jour.
- Une méthode porte le nom d'un geste, et la règle est dedans.
- Un refus nomme une règle. Son texte est ailleurs.
- Une anomalie n'est pas un refus : on ne la rend pas polie, on la montre à qui peut la réparer.

[Suite : les contextes](02-les-contextes.md)
