# 4. Les agrégats

« Un panier contient 20 produits au plus. » « Un stock n'est jamais négatif. » Une règle qui doit rester vraie à tout moment s'appelle un **invariant**. Qui la garde ?

## Un gardien par règle

Un **agrégat** est un objet, ou un petit groupe d'objets, qui garde ses invariants. On ne modifie rien à l'intérieur sans passer par lui. [Cart](../../src/Cart/Domain/Cart.php) en est un :

```php
public function add(string $ref, Quantity $quantity): void
{
    self::assertRef($ref);
    $total = Quantity::of(($this->quantities[$ref] ?? 0) + $quantity->value);
    if (!isset($this->quantities[$ref]) && \count($this->quantities) >= self::MAX_PRODUCTS) {
        throw new TooManyProducts();
    }

    $this->quantities[$ref] = $total->value;
    ++$this->version;
}
```

Deux détails comptent. Chaque règle est vérifiée **avant** de changer quoi que ce soit : un refus laisse le panier intact. Et le tableau `$quantities` est privé : pour ajouter, il n'y a que cette porte.

Les sept agrégats de la boutique :

| Agrégat | Ce qu'il garde vrai |
|---|---|
| [Product](../../src/Catalog/Domain/Product.php) | Une référence, un nom et un prix acceptables |
| [Cart](../../src/Cart/Domain/Cart.php) | 20 produits au plus, de 1 à 10 exemplaires chacun |
| [PromoCode](../../src/Cart/Domain/PromoCode.php) | Un code lisible, un pourcentage et un dernier jour |
| [ThreeForTwo](../../src/Cart/Domain/ThreeForTwo.php) | Une offre qui porte sur au moins un produit, sans doublon ni référence vide |
| [Order](../../src/Ordering/Domain/Order.php) | Un total égal aux lignes moins la remise, un état qui avance dans un seul sens, et des manques qui sont ceux de ses lignes |
| [StockItem](../../src/Stock/Domain/StockItem.php) | Un nombre d'exemplaires qui n'est pas négatif |
| [Reservation](../../src/Stock/Domain/Reservation.php) | Une seule réponse, des manques qui sont ceux des articles demandés, et des articles rendus une seule fois |

« Des manques qui sont ceux de ses lignes » : une commande de deux tasses peut être refusée parce qu'il manque des tasses, avec « 2 demandées ». Elle ne peut pas l'être pour une lampe, ni pour neuf tasses, ni deux fois pour la même tasse. Le Stock ne répond jamais cela, mais `Order` ne lui fait pas confiance : elle vérifie elle-même, à chaque refus.

## Les états d'une commande

Une commande avance, et ne revient pas en arrière :

```mermaid
stateDiagram-v2
    [*] --> pending: la personne commande
    pending --> confirmed: le stock est réservé
    pending --> refused: il manque un article
    confirmed --> cancelled: dans les 24 heures
```

| État | Sur la page | Ce qui est encore possible |
|---|---|---|
| `pending` | en attente de confirmation | Attendre la réponse du stock |
| `confirmed` | confirmée | Annuler, pendant 24 heures |
| `refused` | refusée, avec les manques | Rien |
| `cancelled` | annulée | Rien |

Une réponse du stock peut arriver deux fois, ou après une annulation. `Order` le sait : un doublon ne change rien. Une réponse **contraire** à la précédente, elle, lance une anomalie ([fiche 7](07-de-la-commande-au-stock.md#la-réponse-contradictoire)).

## Des frontières petites

On pourrait faire un seul agrégat « boutique ». Toutes les règles y seraient gardées, mais deux personnes ne pourraient plus rien faire en même temps : chaque geste verrouillerait tout.

La question utile est : **quelles données doivent être justes ensemble, à l'instant même ?**

- Les lignes d'une commande et son total : oui, donc un seul agrégat.
- Une commande et le stock : non. Une commande peut attendre une seconde de savoir si elle est confirmée. Ce sont donc deux agrégats, reliés par des événements.

Un agrégat en désigne un autre par son **identifiant**, sans le contenir. `Order` garde `cartId`, pas un `Cart`.

## La règle, et son exception

La règle habituelle est : **une transaction modifie un seul agrégat**. Commander enregistre une `Order`, et aucun autre agrégat. Changer un panier ne touche que ce `Cart`.

La réservation du stock ne suit pas cette règle. Dans une même transaction, [ReserveStock](../../src/Stock/Application/ReserveStock.php) modifie **plusieurs** `StockItem` et crée une `Reservation` :

```php
$reservation = (new StockRoom())->reserve($orderId, $wanted, $items);
$this->reservations->add($reservation);
foreach ($items as $item) {
    $this->items->save($item);
}
```

Pourquoi ? La boutique promet « tout ou rien » : une commande de trois articles n'est pas servie à moitié. Avec une transaction par article, il faudrait savoir rendre le premier quand le troisième manque, et tenir compte de ce qui se passe entre les deux. Beaucoup plus de code, pour un besoin qu'une transaction couvre bien.

Le prix de l'exception est réel : plusieurs lignes verrouillées ensemble, donc un risque de blocage entre deux commandes. La [fiche 7](07-de-la-commande-au-stock.md#lordre-des-verrous) montre la parade. L'exception reste dans **un seul contexte et une seule base** : elle ne serait pas possible si chaque article vivait dans un service séparé.

[ReleaseStock](../../src/Stock/Application/ReleaseStock.php), qui rend les articles, suit la même exception. La commande `app:shop:install` aussi : elle crée toute la boutique d'un coup, avant l'ouverture.

## Relire sans croire la base

Un agrégat se crée par une fabrique au nom du métier, comme `Order::place()`, et se relit par `restore()`. `Reservation` a deux fabriques, une par réponse : `accepted()` et `refused()`. `ThreeForTwo` n'en a qu'une, `on()`, qui sert aussi à relire : l'offre n'a pas d'autre état que sa liste de produits.

La relecture **revérifie les invariants**. Les contrôles de la création sont refaits, sauf deux qui ne valent qu'à l'entrée. « Le dernier jour d'un code n'est pas passé » dépend du jour : sinon, un vieux code deviendrait illisible. Le plafond d'un million d'exemplaires limite les livraisons, et un retour peut le dépasser ([fiche 7](07-de-la-commande-au-stock.md#si-lannulation-passe-avant)). Si une ligne a été changée à la main en SQL et que le total ne correspond plus, la relecture échoue au lieu d'afficher un montant faux. [CorruptedRowsTest](../../tests/Persistence/CorruptedRowsTest.php) abîme de vraies lignes et le vérifie. PostgreSQL ajoute sa propre barrière, avec des contraintes `CHECK` ([base-de-donnees.md](../base-de-donnees.md#les-contraintes)).

## Et Doctrine ?

Aucun agrégat ne porte d'attribut Doctrine. Chacun a un double pour la base, comme [CartRecord](../../src/Cart/Infrastructure/Persistence/CartRecord.php), et un traducteur, comme [CartTranslator](../../src/Cart/Infrastructure/Persistence/CartTranslator.php). Le domaine reste libre de sa forme : le panier est un simple tableau, alors que la base a deux tables.

C'est le coût le plus visible du projet : chaque champ s'écrit à trois endroits. La [fiche 9](09-defendre-ce-choix.md#ce-que-cela-coûte-ici) en reparle.

## À essayer

Dans le [terminal de développement](index.md#deux-terminaux), cassez une règle. Dans `src/Stock/Domain/StockItem.php`, méthode `take()`, remplacez `$count > $this->available` par `false`, puis :

```bash
docker compose run --rm app composer test:domaine
git restore src
```

Un test échoue, sans toucher à la base : la règle est gardée par l'objet lui-même.

## À retenir

- Un agrégat garde ses invariants, et on ne le modifie qu'à travers ses gestes.
- Sa frontière suit une question : qu'est-ce qui doit être juste ensemble, tout de suite ?
- Une transaction, un agrégat. Une exception se justifie, s'écrit et se paie.
- La base n'est pas crue sur parole.

[Suite : les promotions](05-les-promotions.md)
