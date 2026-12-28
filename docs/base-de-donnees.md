# La base de données

Une seule base PostgreSQL, et **un schéma par contexte**. Un schéma est un dossier de tables : `cart.cart` est la table `cart` du schéma `cart`.

```mermaid
erDiagram
    "catalog.product" {
        varchar ref PK
        varchar name
        int cents
    }
    "cart.cart" {
        uuid id PK
        varchar code
        int version
    }
    "cart.cart_line" {
        uuid cart_id PK, FK
        varchar ref PK
        int quantity
        int position
    }
    "cart.promo_code" {
        varchar code PK
        numeric percentage
        int minimum_cents
        date last_day
    }
    "cart.three_for_two" {
        int id PK
        json refs
    }
    "ordering.purchase" {
        uuid id PK
        varchar reference UK
        uuid cart_id UK
        timestamptz placed_at
        varchar discount_label
        int discount_cents
        int total_cents
        varchar status
        json shortages
    }
    "ordering.purchase_line" {
        uuid order_id PK, FK
        varchar ref PK
        varchar name
        int cents
        int quantity
        int position
    }
    "stock.stock_item" {
        varchar ref PK
        int available
    }
    "stock.reservation" {
        uuid order_id PK
        json quantities
        varchar status
        json shortages
    }
    "cart.cart" ||--o{ "cart.cart_line" : contient
    "ordering.purchase" ||--|{ "ordering.purchase_line" : contient
```

Deux tables techniques sont dans le schéma `public` : `messenger_messages`, la file, et `doctrine_migration_versions`, la liste des migrations déjà jouées.

La table des commandes s'appelle `purchase`, car `order` est un mot réservé du SQL.

## Pas de lien entre deux schémas

Seuls deux traits relient des tables, et chacun reste dans son schéma. `ordering.purchase.cart_id` désigne un panier, mais PostgreSQL ne le vérifie pas. De même pour `ref` et `order_id` d'un contexte à l'autre.

Une clé étrangère entre deux schémas serait une flèche cachée : le Panier ne pourrait plus supprimer un vieux panier sans l'accord de la Commande. [SchemaTest](../tests/Persistence/SchemaTest.php) échoue si l'une d'elles apparaît.

**Le prix** : la base ne garantit pas qu'un article du stock existe au catalogue. Un produit sans article en stock se vend mal, mais proprement : la commande est refusée, avec « il reste 0 ».

## Le trajet d'une classe à une table

| Domaine | Ligne de la base | Traducteur |
|---|---|---|
| [Product](../src/Catalog/Domain/Product.php) | [ProductRecord](../src/Catalog/Infrastructure/Persistence/ProductRecord.php) | [ProductTranslator](../src/Catalog/Infrastructure/Persistence/ProductTranslator.php) |
| [Cart](../src/Cart/Domain/Cart.php) | [CartRecord](../src/Cart/Infrastructure/Persistence/CartRecord.php), [CartLineRecord](../src/Cart/Infrastructure/Persistence/CartLineRecord.php) | [CartTranslator](../src/Cart/Infrastructure/Persistence/CartTranslator.php) |
| [PromoCode](../src/Cart/Domain/PromoCode.php) | [PromoCodeRecord](../src/Cart/Infrastructure/Persistence/PromoCodeRecord.php) | [PromoCodeTranslator](../src/Cart/Infrastructure/Persistence/PromoCodeTranslator.php) |
| [ThreeForTwo](../src/Cart/Domain/ThreeForTwo.php) | [ThreeForTwoRecord](../src/Cart/Infrastructure/Persistence/ThreeForTwoRecord.php) | [ThreeForTwoTranslator](../src/Cart/Infrastructure/Persistence/ThreeForTwoTranslator.php) |
| [Order](../src/Ordering/Domain/Order.php) | [OrderRecord](../src/Ordering/Infrastructure/Persistence/OrderRecord.php), [OrderLineRecord](../src/Ordering/Infrastructure/Persistence/OrderLineRecord.php) | [OrderTranslator](../src/Ordering/Infrastructure/Persistence/OrderTranslator.php) |
| [StockItem](../src/Stock/Domain/StockItem.php) | [StockItemRecord](../src/Stock/Infrastructure/Persistence/StockItemRecord.php) | [StockItemTranslator](../src/Stock/Infrastructure/Persistence/StockItemTranslator.php) |
| [Reservation](../src/Stock/Domain/Reservation.php) | [ReservationRecord](../src/Stock/Infrastructure/Persistence/ReservationRecord.php) | [ReservationTranslator](../src/Stock/Infrastructure/Persistence/ReservationTranslator.php) |

[TranslatorsTest](../tests/Persistence/TranslatorsTest.php) vérifie qu'aucun champ n'est oublié en route.

**Pourquoi du JSON pour certaines listes ?** Les manques d'une commande ou les quantités d'une réservation se lisent et s'écrivent d'un bloc. Aucune requête ne cherche dedans. Une table de plus n'apporterait rien.

## Les contraintes

Les règles sont dans le domaine. La base en répète quelques-unes, avec des contraintes `CHECK`, pour arrêter une écriture qui ne passerait pas par lui. Dans la [première migration](../src/Migrations/Version20261228153731.php) :

```php
$this->addSql('ALTER TABLE stock.stock_item ADD CONSTRAINT stock_item_available CHECK (available >= 0)');
```

Elles portent surtout sur les montants et les quantités, et aussi sur la version du panier, le pourcentage d'un code, le libellé d'une remise et l'offre, qui est unique. Une référence vide, ou un manque qui ne correspond à aucun article de la commande, n'est arrêté qu'à la relecture, par `restore()` ([fiche 4](formations/04-les-agregats.md#relire-sans-croire-la-base)).

Pour voir agir celle du stock, dans le [terminal de production](formations/index.md#deux-terminaux) :

```bash
docker compose exec database psql -U app -d app -c "UPDATE stock.stock_item SET available = -1 WHERE ref = 'TASSE'"
```

```text
ERROR:  new row for relation "stock_item" violates check constraint "stock_item_available"
DETAIL:  Failing row contains (TASSE, -1).
```

**Doctrine ne compare pas les `CHECK`.** `doctrine:schema:validate` ne dirait rien si l'un d'eux disparaissait. `SchemaTest` essaie donc une valeur interdite pour chacun.

## Regarder dans la base

Toujours dans le terminal de production, une fois une commande passée :

```bash
docker compose exec database psql -U app -d app -c 'SELECT status, total_cents FROM ordering.purchase ORDER BY placed_at'
docker compose exec database psql -U app -d app -c 'SELECT status, quantities, shortages FROM stock.reservation'
docker compose exec database psql -U app -d app -c 'SELECT ref, available FROM stock.stock_item ORDER BY ref'
```

Arrêtez le worker avant de commander, et la première requête montre `pending`. La réservation, elle, n'existe pas encore.

## Ce qui reste

Rien n'est supprimé : ni les commandes, ni les réservations, ni les **vieux paniers**. Le navigateur oublie son panier trente jours après le dernier ajout, mais la ligne reste. Une vraie boutique ajouterait un nettoyage régulier. Un panier commandé doit garder son identifiant dans `ordering.purchase`, mais sa ligne dans `cart.cart` peut partir : aucune clé ne les relie.

## Changer le schéma

Le schéma change seulement par une migration, dans [src/Migrations/](arborescence.md#srcplatform-et-le-reste). Dans le [terminal de développement](formations/index.md#deux-terminaux), après avoir changé un `Record` :

```bash
docker compose run --rm app php bin/console doctrine:migrations:migrate --no-interaction
docker compose run --rm app php bin/console doctrine:migrations:diff
```

La première commande met la base à jour, la seconde compare et écrit une migration. Relisez-la avant de la garder. Sans changement, la seconde répond « No changes detected » et se termine par une erreur : c'est normal.

La première migration a été complétée à la main sur deux points : les `CHECK`, et la suppression des schémas quand on revient en arrière. Sans elle, les rejouer échouerait, car les schémas existeraient déjà.
