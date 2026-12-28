# 2. Les contextes

Qu'est-ce qu'une tasse ? Pour le catalogue, un nom et un prix. Pour le stock, un nombre d'exemplaires. Pour une commande passée hier, une ligne à 8 €, même si le prix a changé depuis.

Une seule classe `Product` pour tout cela grossirait à chaque besoin, et chaque changement risquerait de casser les trois autres usages. Le DDD propose l'inverse : **découper là où les mots changent de sens**.

## Quatre contextes

Un **contexte** (*bounded context*) est une partie de l'application où chaque mot a un seul sens. Il a son code, ses règles et ses tables.

| Contexte | Dossier | Une tasse, vue d'ici |
|---|---|---|
| Catalogue | `src/Catalog/` | [Product](../../src/Catalog/Domain/Product.php) : un nom et un prix, qui peut changer |
| Panier | `src/Cart/` | [Offer](../../src/Cart/Domain/Offer.php) : de quoi chiffrer un panier maintenant |
| Commande | `src/Ordering/` | [OrderLine](../../src/Ordering/Domain/OrderLine.php) : ce qui a été acheté, figé |
| Stock | `src/Stock/` | [StockItem](../../src/Stock/Domain/StockItem.php) : un nombre d'exemplaires, sans nom ni prix |

Un seul point commun : la référence, `TASSE`. Ce n'est pas de la répétition inutile : ces quatre classes changent pour des raisons différentes.

## La carte des contextes

La **carte** montre qui dépend de qui. Une flèche suit l'information :

```mermaid
flowchart LR
    Catalog["Catalogue"]
    Cart["Panier"]
    Ordering["Commande"]
    Stock["Stock"]

    Catalog -->|prix et noms| Cart
    Cart -->|panier chiffré| Ordering
    Ordering -.->|OrderPlaced, OrderCancelled| Stock
    Stock -.->|StockReserved, StockRefused| Ordering
```

Il y a deux façons de se parler :

- **La lecture directe** (trait plein). Le Panier a besoin du prix tout de suite, pour l'afficher. Il le demande et attend la réponse.
- **L'événement** (pointillés). La Commande annonce « j'ai été passée » et n'attend pas. Le Stock répond plus tard, par un autre événement. S'il est arrêté, on peut quand même commander ([fiche 7](07-de-la-commande-au-stock.md)).

Ce qui n'est **pas** sur la carte compte autant. Le Panier ne connaît pas le Stock : c'est pourquoi il n'annonce pas une rupture. Le Catalogue ne lit rien chez personne : il connaît seulement l'adresse et les champs du formulaire « Ajouter au panier ».

## Le contrat, une porte étroite

Un contexte ne montre aux autres que son dossier `Contract/`. Celui du Catalogue tient en deux fichiers. Voici ce qu'il publie d'un produit, [PublishedProduct](../../src/Catalog/Contract/PublishedProduct.php) :

```php
final readonly class PublishedProduct
{
    public function __construct(
        public string $ref,
        public string $name,
        public int $cents,
    ) {
    }
}
```

Que des valeurs simples : pas de `Product`, pas même de [Money](../../src/Shared/Money.php). Le Catalogue peut donc réécrire tout son domaine : tant que le contrat tient, personne d'autre ne change.

## Traduire à la frontière

Le Panier ne travaille pas avec `PublishedProduct`. Il le traduit dans ses propres mots, à un seul endroit, [CatalogOffers](../../src/Cart/Infrastructure/CatalogOffers.php) :

```php
return array_map(
    static fn (PublishedProduct $product): Offer => new Offer($product->ref, $product->name, Money::ofCents($product->cents)),
    $this->prices->of($refs),
);
```

Le DDD appelle cette traduction une **couche anticorruption** : les mots d'un voisin n'entrent pas chez soi. Si le Catalogue renomme `cents`, une seule classe du Panier change.

D'autres classes font ce travail. [QuotedCartsToOrder](../../src/Ordering/Infrastructure/QuotedCartsToOrder.php) traduit un panier pour la Commande. [ApplyStockAnswerHandler](../../src/Ordering/Infrastructure/Messaging/ApplyStockAnswerHandler.php) traduit la réponse du Stock. [ReserveOnOrderPlaced](../../src/Stock/Infrastructure/Messaging/ReserveOnOrderPlaced.php) appelle le Stock avec les seules valeurs du message.

## Ce qui est partagé

[src/Shared/](../arborescence.md#srcshared--ce-que-tous-partagent) contient `Money`, que tous les domaines peuvent utiliser. Le DDD parle de **noyau partagé** (*shared kernel*). Il est pratique et dangereux : le modifier touche tout le monde. Ici, il se limite à `Money` et à trois outils techniques : la date à Paris, la classe commune des refus et l'interface de transaction.

La référence d'un produit n'y est pas. Chaque contexte la garde comme une chaîne. C'est un compromis : une classe `Ref` commune éviterait de confondre deux chaînes, mais ajouterait un lien entre les quatre contextes.

## La règle est vérifiée

Une carte dessinée ne protège rien. Celle-ci est écrite dans [deptrac.yaml](../../deptrac.yaml) :

```yaml
CartInfrastructure: [CartDomain, CartApplication, CartContract, Shared, Platform, Clock, BcMath, Vendor, CatalogContract]
```

Le dernier mot, `CatalogContract`, est la flèche du Catalogue vers le Panier. Il n'est permis qu'à l'`Infrastructure` du Panier : son domaine ne sait pas que le Catalogue existe. **Deptrac** lit le code et échoue si une classe utilise autre chose que ce que sa liste permet.

La base suit la même frontière : un schéma PostgreSQL par contexte, sans clé étrangère de l'un à l'autre ([base-de-donnees.md](../base-de-donnees.md#pas-de-lien-entre-deux-schémas)).

**Ce que Deptrac ne voit pas** : ce qui est écrit dans une chaîne de caractères. Une requête SQL pourrait lire ou modifier la table d'un autre contexte, une page pourrait afficher le gabarit du voisin, et Deptrac ne dirait rien. Un test prend donc le relais, [ContextBoundariesTest](../../tests/Architecture/ContextBoundariesTest.php) :

| Une classe d'un contexte, ou son gabarit… | Qui le refuse |
|---|---|
| utilise une classe d'un autre contexte, hors de ce que la carte permet | Deptrac |
| écrit dans une chaîne la table (`cart.cart_line`), le gabarit ou la classe d'un autre | Le test |
| déclare à Doctrine une table hors de son schéma | Le test |
| inclut le gabarit d'un autre | Le test |

**Ce qu'aucun des deux ne voit** : un nom fabriqué pendant l'exécution, comme `'cart.'.$table`, ou une table écrite sans son schéma après un changement de `search_path`, le réglage de PostgreSQL qui dit où chercher. Là, il reste la relecture.

**Ce qui est permis** : un lien ou un formulaire vers la page d'un autre contexte. La page des produits envoie son formulaire au Panier, et la page du panier envoie le sien à la Commande. Ces pages connaissent le nom d'une route, c'est-à-dire une adresse, et les champs qu'elle attend, comme `ref` et `quantity`.

## À essayer

Dans le [terminal de développement](index.md#deux-terminaux) :

```bash
bash tests/verifier-architecture.sh
```

[Ce script](../../tests/verifier-architecture.sh) copie le code, y écrit cinq fautes l'une après l'autre, et vérifie que Deptrac les refuse. Sans cet essai, une règle mal écrite laisserait tout passer en silence.

Pour l'autre moitié, remplacez `ordering/order.html.twig` par `cart/cart.html.twig` dans `src/Ordering/Infrastructure/Web/OrderController.php`, puis :

```bash
docker compose run --rm app vendor/bin/phpunit --filter ContextBoundariesTest
git restore src
```

Le test échoue et nomme le gabarit étranger. Deptrac, lui, ne verrait rien.

## À retenir

- On découpe là où un mot change de sens, pas par type de classe.
- Un contexte ne publie qu'un contrat, fait de valeurs simples.
- On traduit à la frontière, à un seul endroit.
- Une absence de flèche est une décision : elle a un prix, ici la rupture apprise après coup.

[Suite : les objets valeur](03-les-objets-valeur.md)
