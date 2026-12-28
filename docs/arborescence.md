# L'arborescence

Chaque fichier du dépôt et son rôle, sauf les fiches, listées dans [le guide](formations/index.md), et les `.gitignore` qui gardent un dossier vide. [DocsConsistencyTest](../tests/Docs/DocsConsistencyTest.php) échoue si un autre fichier manque ici.

```text
src/
├── Catalog/        les produits et leurs prix
├── Cart/           le panier et les promotions
├── Ordering/       la commande
├── Stock/          le stock et les réservations
├── Shared/         ce que tous partagent : Money et trois outils
├── Platform/       la technique commune
└── Migrations/     les changements de la base
```

Chaque contexte a les mêmes quatre dossiers :

| Dossier | Contenu |
|---|---|
| `Domain` | Les règles, en PHP pur |
| `Application` | Les cas d'usage, et les ports par lesquels ils demandent quelque chose à l'extérieur |
| `Contract` | Ce que les autres contextes peuvent voir |
| `Infrastructure` | Les pages, la console, Doctrine, la file, et la traduction des contrats voisins |

## Les couches

Ce que chaque couche a le droit d'utiliser, dans [deptrac.yaml](../deptrac.yaml). La [fiche 2](formations/02-les-contextes.md#la-règle-est-vérifiée) l'explique.

| Couche | Peut utiliser |
|---|---|
| `CatalogDomain` | `Shared`, `BcMath` |
| `CatalogApplication` | `CatalogDomain`, `Shared`, `Clock` |
| `CatalogContract` | rien |
| `CatalogInfrastructure` | `CatalogDomain`, `CatalogApplication`, `CatalogContract`, `Shared`, `Platform`, `Clock`, `BcMath`, `Vendor` |
| `CartDomain` | `Shared`, `BcMath` |
| `CartApplication` | `CartDomain`, `Shared`, `Clock` |
| `CartContract` | rien |
| `CartInfrastructure` | `CartDomain`, `CartApplication`, `CartContract`, `Shared`, `Platform`, `Clock`, `BcMath`, `Vendor`, `CatalogContract` |
| `OrderingDomain` | `Shared`, `BcMath` |
| `OrderingApplication` | `OrderingDomain`, `Shared`, `Clock` |
| `OrderingContract` | rien |
| `OrderingInfrastructure` | `OrderingDomain`, `OrderingApplication`, `OrderingContract`, `Shared`, `Platform`, `Clock`, `BcMath`, `Vendor`, `CartContract`, `StockContract` |
| `StockDomain` | `Shared`, `BcMath` |
| `StockApplication` | `StockDomain`, `Shared`, `Clock` |
| `StockContract` | rien |
| `StockInfrastructure` | `StockDomain`, `StockApplication`, `StockContract`, `Shared`, `Platform`, `Clock`, `BcMath`, `Vendor`, `OrderingContract` |
| `Shared` | rien |
| `Platform` | `Shared`, `Clock`, `BcMath`, `Vendor` |

`Clock` est l'horloge standard de PHP (`Psr\Clock`), `BcMath` son extension de calcul exact, `Vendor` toutes les autres bibliothèques. `Platform` compte aussi le noyau et les migrations.

## `src/Catalog/` : le catalogue

| Fichier | Rôle |
|---|---|
| [Domain/Product.php](../src/Catalog/Domain/Product.php) | Un produit : sa référence, son nom, son prix |
| [Domain/Refusal/InvalidName.php](../src/Catalog/Domain/Refusal/InvalidName.php) | Refus : nom vide, trop long ou sur deux lignes |
| [Domain/Refusal/InvalidPrice.php](../src/Catalog/Domain/Refusal/InvalidPrice.php) | Refus : prix hors limites |
| [Domain/Refusal/InvalidRef.php](../src/Catalog/Domain/Refusal/InvalidRef.php) | Refus : référence mal écrite |
| [Application/ListProducts.php](../src/Catalog/Application/ListProducts.php) | Cas d'usage : lister les produits |
| [Application/ChangePrice.php](../src/Catalog/Application/ChangePrice.php) | Cas d'usage : changer un prix |
| [Application/Products.php](../src/Catalog/Application/Products.php) | Port vers les produits enregistrés |
| [Application/Refusal/UnknownProduct.php](../src/Catalog/Application/Refusal/UnknownProduct.php) | Refus : aucun produit sous cette référence |
| [Contract/PublishedPrices.php](../src/Catalog/Contract/PublishedPrices.php) | Ce que les autres contextes peuvent demander |
| [Contract/PublishedProduct.php](../src/Catalog/Contract/PublishedProduct.php) | La réponse, en valeurs simples |
| [Infrastructure/DoctrinePublishedPrices.php](../src/Catalog/Infrastructure/DoctrinePublishedPrices.php) | Répond au contrat |
| [Infrastructure/CatalogInstaller.php](../src/Catalog/Infrastructure/CatalogInstaller.php) | Les quatre produits de départ |
| [Infrastructure/CatalogRefusalMessages.php](../src/Catalog/Infrastructure/CatalogRefusalMessages.php) | Le texte des refus du catalogue |
| [Infrastructure/Console/ChangePriceCommand.php](../src/Catalog/Infrastructure/Console/ChangePriceCommand.php) | `app:catalog:price` |
| [Infrastructure/Persistence/DoctrineProducts.php](../src/Catalog/Infrastructure/Persistence/DoctrineProducts.php) | Le port `Products`, avec Doctrine |
| [Infrastructure/Persistence/ProductRecord.php](../src/Catalog/Infrastructure/Persistence/ProductRecord.php) | Une ligne de la table |
| [Infrastructure/Persistence/ProductTranslator.php](../src/Catalog/Infrastructure/Persistence/ProductTranslator.php) | Passe du produit à sa ligne, et retour |
| [Infrastructure/Web/ProductController.php](../src/Catalog/Infrastructure/Web/ProductController.php) | La page des produits |

## `src/Cart/` : le panier et les promotions

| Fichier | Rôle |
|---|---|
| [Domain/Cart.php](../src/Cart/Domain/Cart.php) | Le panier : des références et des quantités |
| [Domain/Quantity.php](../src/Cart/Domain/Quantity.php) | Un nombre d'exemplaires, de 1 à 10 |
| [Domain/Offer.php](../src/Cart/Domain/Offer.php) | Un produit, vu du panier |
| [Domain/PromoCode.php](../src/Cart/Domain/PromoCode.php) | Un code de réduction |
| [Domain/Percentage.php](../src/Cart/Domain/Percentage.php) | Un pourcentage, et son arrondi |
| [Domain/ThreeForTwo.php](../src/Cart/Domain/ThreeForTwo.php) | L'offre « 3 pour 2 » |
| [Domain/Pricing.php](../src/Cart/Domain/Pricing.php) | Chiffre le panier et choisit la remise |
| [Domain/Quote.php](../src/Cart/Domain/Quote.php) | Le panier chiffré |
| [Domain/QuoteLine.php](../src/Cart/Domain/QuoteLine.php) | Une ligne chiffrée |
| [Domain/Discount.php](../src/Cart/Domain/Discount.php) | Une remise d'au moins un centime |
| [Domain/DiscountKind.php](../src/Cart/Domain/DiscountKind.php) | D'où vient la remise |
| [Domain/CodeStatus.php](../src/Cart/Domain/CodeStatus.php) | Ce que devient le code saisi |
| [Domain/Refusal/InvalidCode.php](../src/Cart/Domain/Refusal/InvalidCode.php) | Refus : code mal écrit |
| [Domain/Refusal/InvalidPercentage.php](../src/Cart/Domain/Refusal/InvalidPercentage.php) | Refus : pourcentage hors limites |
| [Domain/Refusal/InvalidQuantity.php](../src/Cart/Domain/Refusal/InvalidQuantity.php) | Refus : quantité hors limites |
| [Domain/Refusal/LastDayInPast.php](../src/Cart/Domain/Refusal/LastDayInPast.php) | Refus : code créé déjà périmé |
| [Domain/Refusal/TooManyProducts.php](../src/Cart/Domain/Refusal/TooManyProducts.php) | Refus : panier plein |
| [Application/FillCart.php](../src/Cart/Application/FillCart.php) | Cas d'usage : tout ce qu'on fait à son panier |
| [Application/ViewCart.php](../src/Cart/Application/ViewCart.php) | Cas d'usage : voir le panier chiffré |
| [Application/AddPromoCode.php](../src/Cart/Application/AddPromoCode.php) | Cas d'usage : ajouter un code |
| [Application/Carts.php](../src/Cart/Application/Carts.php) | Port vers les paniers enregistrés |
| [Application/Offers.php](../src/Cart/Application/Offers.php) | Port vers le Catalogue |
| [Application/Promotions.php](../src/Cart/Application/Promotions.php) | Port vers les codes et l'offre |
| [Application/Refusal/CodeAlreadyExists.php](../src/Cart/Application/Refusal/CodeAlreadyExists.php) | Refus : code déjà créé |
| [Application/Refusal/UnknownCode.php](../src/Cart/Application/Refusal/UnknownCode.php) | Refus : code inconnu |
| [Application/Refusal/UnknownProduct.php](../src/Cart/Application/Refusal/UnknownProduct.php) | Refus : produit absent du catalogue |
| [Contract/QuotedCarts.php](../src/Cart/Contract/QuotedCarts.php) | Ce que les autres contextes peuvent demander |
| [Contract/QuotedCart.php](../src/Cart/Contract/QuotedCart.php) | Un panier chiffré, avec sa version |
| [Contract/QuotedLine.php](../src/Cart/Contract/QuotedLine.php) | Une de ses lignes |
| [Infrastructure/CatalogOffers.php](../src/Cart/Infrastructure/CatalogOffers.php) | Traduit un produit publié en `Offer` |
| [Infrastructure/PublishedCarts.php](../src/Cart/Infrastructure/PublishedCarts.php) | Répond au contrat |
| [Infrastructure/DiscountLabel.php](../src/Cart/Infrastructure/DiscountLabel.php) | Le nom d'une remise, sur la page et sur la commande |
| [Infrastructure/CartInstaller.php](../src/Cart/Infrastructure/CartInstaller.php) | L'offre et le code de départ |
| [Infrastructure/CartRefusalMessages.php](../src/Cart/Infrastructure/CartRefusalMessages.php) | Le texte des refus du panier |
| [Infrastructure/Console/AddPromotionCommand.php](../src/Cart/Infrastructure/Console/AddPromotionCommand.php) | `app:promotion:add` |
| [Infrastructure/Persistence/DoctrineCarts.php](../src/Cart/Infrastructure/Persistence/DoctrineCarts.php) | Le port `Carts` : verrou, puis lecture d'un seul instant |
| [Infrastructure/Persistence/DoctrinePromotions.php](../src/Cart/Infrastructure/Persistence/DoctrinePromotions.php) | Le port `Promotions` |
| [Infrastructure/Persistence/CartRecord.php](../src/Cart/Infrastructure/Persistence/CartRecord.php) | Une ligne de la table des paniers |
| [Infrastructure/Persistence/CartLineRecord.php](../src/Cart/Infrastructure/Persistence/CartLineRecord.php) | Un produit d'un panier |
| [Infrastructure/Persistence/CartTranslator.php](../src/Cart/Infrastructure/Persistence/CartTranslator.php) | Passe du panier à ses lignes, et retour |
| [Infrastructure/Persistence/PromoCodeRecord.php](../src/Cart/Infrastructure/Persistence/PromoCodeRecord.php) | Une ligne de la table des codes |
| [Infrastructure/Persistence/PromoCodeTranslator.php](../src/Cart/Infrastructure/Persistence/PromoCodeTranslator.php) | Passe du code à sa ligne, et retour |
| [Infrastructure/Persistence/ThreeForTwoRecord.php](../src/Cart/Infrastructure/Persistence/ThreeForTwoRecord.php) | La seule ligne de l'offre |
| [Infrastructure/Persistence/ThreeForTwoTranslator.php](../src/Cart/Infrastructure/Persistence/ThreeForTwoTranslator.php) | Passe de l'offre à sa ligne, et retour |
| [Infrastructure/Web/CartController.php](../src/Cart/Infrastructure/Web/CartController.php) | Les pages du panier |

## `src/Ordering/` : la commande

| Fichier | Rôle |
|---|---|
| [Domain/Order.php](../src/Ordering/Domain/Order.php) | Une commande : lignes, total et état |
| [Domain/OrderLine.php](../src/Ordering/Domain/OrderLine.php) | Une ligne achetée, figée |
| [Domain/AppliedDiscount.php](../src/Ordering/Domain/AppliedDiscount.php) | La remise obtenue, figée |
| [Domain/OrderStatus.php](../src/Ordering/Domain/OrderStatus.php) | Les quatre états |
| [Domain/Shortage.php](../src/Ordering/Domain/Shortage.php) | Un article qui manque |
| [Domain/ContradictoryAnswer.php](../src/Ordering/Domain/ContradictoryAnswer.php) | Anomalie : le stock se contredit |
| [Domain/CorruptedOrder.php](../src/Ordering/Domain/CorruptedOrder.php) | Anomalie : des données impossibles |
| [Domain/Event/OrderWasPlaced.php](../src/Ordering/Domain/Event/OrderWasPlaced.php) | Événement : commande passée |
| [Domain/Event/OrderWasCancelled.php](../src/Ordering/Domain/Event/OrderWasCancelled.php) | Événement : commande annulée |
| [Domain/Refusal/CancellationTooLate.php](../src/Ordering/Domain/Refusal/CancellationTooLate.php) | Refus : plus de 24 heures |
| [Domain/Refusal/NotCancellable.php](../src/Ordering/Domain/Refusal/NotCancellable.php) | Refus : commande non confirmée |
| [Domain/Refusal/NothingToOrder.php](../src/Ordering/Domain/Refusal/NothingToOrder.php) | Refus : panier vide |
| [Application/PlaceOrder.php](../src/Ordering/Application/PlaceOrder.php) | Cas d'usage : commander |
| [Application/ViewOrder.php](../src/Ordering/Application/ViewOrder.php) | Cas d'usage : voir une commande |
| [Application/CancelOrder.php](../src/Ordering/Application/CancelOrder.php) | Cas d'usage : annuler |
| [Application/ApplyStockAnswer.php](../src/Ordering/Application/ApplyStockAnswer.php) | Cas d'usage : reporter la réponse du stock |
| [Application/Orders.php](../src/Ordering/Application/Orders.php) | Port vers les commandes enregistrées |
| [Application/CartsToOrder.php](../src/Ordering/Application/CartsToOrder.php) | Port vers le Panier |
| [Application/CartToOrder.php](../src/Ordering/Application/CartToOrder.php) | Ce qu'on s'apprête à commander |
| [Application/OrderEvents.php](../src/Ordering/Application/OrderEvents.php) | Port qui publie les événements |
| [Application/OrderReferences.php](../src/Ordering/Application/OrderReferences.php) | Port qui tire identifiants et références |
| [Application/Refusal/CartChanged.php](../src/Ordering/Application/Refusal/CartChanged.php) | Refus : panier ou prix changé |
| [Application/Refusal/OrderNotFound.php](../src/Ordering/Application/Refusal/OrderNotFound.php) | Refus : commande inconnue |
| [Contract/OrderPlaced.php](../src/Ordering/Contract/OrderPlaced.php) | Événement publié : commande passée |
| [Contract/OrderCancelled.php](../src/Ordering/Contract/OrderCancelled.php) | Événement publié : commande annulée |
| [Infrastructure/QuotedCartsToOrder.php](../src/Ordering/Infrastructure/QuotedCartsToOrder.php) | Traduit un panier chiffré pour la commande |
| [Infrastructure/RandomOrderReferences.php](../src/Ordering/Infrastructure/RandomOrderReferences.php) | Des références impossibles à deviner en pratique |
| [Infrastructure/OrderingRefusalMessages.php](../src/Ordering/Infrastructure/OrderingRefusalMessages.php) | Le texte des refus de la commande |
| [Infrastructure/Messaging/QueuedOrderEvents.php](../src/Ordering/Infrastructure/Messaging/QueuedOrderEvents.php) | Traduit les événements et les envoie dans la file |
| [Infrastructure/Messaging/ApplyStockAnswerHandler.php](../src/Ordering/Infrastructure/Messaging/ApplyStockAnswerHandler.php) | Reçoit la réponse du stock |
| [Infrastructure/Persistence/DoctrineOrders.php](../src/Ordering/Infrastructure/Persistence/DoctrineOrders.php) | Le port `Orders`, et ses verrous |
| [Infrastructure/Persistence/OrderRecord.php](../src/Ordering/Infrastructure/Persistence/OrderRecord.php) | Une ligne de la table des commandes |
| [Infrastructure/Persistence/OrderLineRecord.php](../src/Ordering/Infrastructure/Persistence/OrderLineRecord.php) | Un produit d'une commande |
| [Infrastructure/Persistence/OrderTranslator.php](../src/Ordering/Infrastructure/Persistence/OrderTranslator.php) | Passe de la commande à ses lignes, et retour |
| [Infrastructure/Web/OrderController.php](../src/Ordering/Infrastructure/Web/OrderController.php) | Commander, suivre, annuler |

## `src/Stock/` : le stock

| Fichier | Rôle |
|---|---|
| [Domain/StockItem.php](../src/Stock/Domain/StockItem.php) | Le nombre d'exemplaires d'un produit |
| [Domain/Reservation.php](../src/Stock/Domain/Reservation.php) | La réponse à une commande |
| [Domain/ReservationStatus.php](../src/Stock/Domain/ReservationStatus.php) | Les trois états d'une réservation |
| [Domain/Shortage.php](../src/Stock/Domain/Shortage.php) | Un article qui manque |
| [Domain/StockRoom.php](../src/Stock/Domain/StockRoom.php) | Réserve tout, ou rien |
| [Domain/Event/StockWasReserved.php](../src/Stock/Domain/Event/StockWasReserved.php) | Événement : stock réservé |
| [Domain/Event/StockWasRefused.php](../src/Stock/Domain/Event/StockWasRefused.php) | Événement : stock refusé |
| [Domain/Refusal/InvalidDelivery.php](../src/Stock/Domain/Refusal/InvalidDelivery.php) | Refus : livraison impossible |
| [Application/ReserveStock.php](../src/Stock/Application/ReserveStock.php) | Cas d'usage : répondre à une commande |
| [Application/ReleaseStock.php](../src/Stock/Application/ReleaseStock.php) | Cas d'usage : rendre les articles |
| [Application/ReceiveStock.php](../src/Stock/Application/ReceiveStock.php) | Cas d'usage : enregistrer une livraison |
| [Application/StockItems.php](../src/Stock/Application/StockItems.php) | Port vers les articles enregistrés |
| [Application/Reservations.php](../src/Stock/Application/Reservations.php) | Port vers les réservations |
| [Application/StockEvents.php](../src/Stock/Application/StockEvents.php) | Port qui publie les réponses |
| [Application/Refusal/UnknownItem.php](../src/Stock/Application/Refusal/UnknownItem.php) | Refus : article inconnu |
| [Contract/StockReserved.php](../src/Stock/Contract/StockReserved.php) | Événement publié : stock réservé |
| [Contract/StockRefused.php](../src/Stock/Contract/StockRefused.php) | Événement publié : stock refusé |
| [Infrastructure/StockInstaller.php](../src/Stock/Infrastructure/StockInstaller.php) | Le stock de départ |
| [Infrastructure/StockRefusalMessages.php](../src/Stock/Infrastructure/StockRefusalMessages.php) | Le texte des refus du stock |
| [Infrastructure/Console/ReceiveStockCommand.php](../src/Stock/Infrastructure/Console/ReceiveStockCommand.php) | `app:stock:receive` |
| [Infrastructure/Messaging/ReserveOnOrderPlaced.php](../src/Stock/Infrastructure/Messaging/ReserveOnOrderPlaced.php) | Reçoit une commande passée |
| [Infrastructure/Messaging/ReleaseOnOrderCancelled.php](../src/Stock/Infrastructure/Messaging/ReleaseOnOrderCancelled.php) | Reçoit une commande annulée |
| [Infrastructure/Messaging/QueuedStockEvents.php](../src/Stock/Infrastructure/Messaging/QueuedStockEvents.php) | Traduit les réponses et les envoie dans la file |
| [Infrastructure/Persistence/DoctrineStockItems.php](../src/Stock/Infrastructure/Persistence/DoctrineStockItems.php) | Le port `StockItems` : verrous triés |
| [Infrastructure/Persistence/DoctrineReservations.php](../src/Stock/Infrastructure/Persistence/DoctrineReservations.php) | Le port `Reservations` |
| [Infrastructure/Persistence/StockItemRecord.php](../src/Stock/Infrastructure/Persistence/StockItemRecord.php) | Une ligne de la table du stock |
| [Infrastructure/Persistence/StockItemTranslator.php](../src/Stock/Infrastructure/Persistence/StockItemTranslator.php) | Passe de l'article à sa ligne, et retour |
| [Infrastructure/Persistence/ReservationRecord.php](../src/Stock/Infrastructure/Persistence/ReservationRecord.php) | Une ligne de la table des réservations |
| [Infrastructure/Persistence/ReservationTranslator.php](../src/Stock/Infrastructure/Persistence/ReservationTranslator.php) | Passe de la réservation à sa ligne, et retour |

## `src/Shared/` : ce que tous partagent

| Fichier | Rôle |
|---|---|
| [Money.php](../src/Shared/Money.php) | Un montant en centimes |
| [LocalTime.php](../src/Shared/LocalTime.php) | Le jour à Paris |
| [Refusal.php](../src/Shared/Refusal.php) | La classe commune des refus |
| [Transaction.php](../src/Shared/Transaction.php) | L'interface « tout ou rien » |

## `src/Platform/` et le reste

La technique commune : aucune classe d'un contexte n'y est utilisée.

| Fichier | Rôle |
|---|---|
| [Platform/DoctrineTransaction.php](../src/Platform/DoctrineTransaction.php) | L'interface `Transaction`, avec Doctrine |
| [Platform/Formats.php](../src/Platform/Formats.php) | Lire et écrire un montant, lire une date |
| [Platform/RefusalMessageProvider.php](../src/Platform/RefusalMessageProvider.php) | Ce que chaque contexte remplit pour expliquer ses refus |
| [Platform/RefusalMessages.php](../src/Platform/RefusalMessages.php) | Trouve le texte d'un refus |
| [Platform/ShopInstaller.php](../src/Platform/ShopInstaller.php) | Ce que chaque contexte remplit pour s'installer |
| [Platform/Console/InstallShopCommand.php](../src/Platform/Console/InstallShopCommand.php) | `app:shop:install` |
| [Platform/Logging/RedactReferences.php](../src/Platform/Logging/RedactReferences.php) | Masque références et paniers dans les journaux |
| [Platform/Web/CartCookie.php](../src/Platform/Web/CartCookie.php) | Le cookie du panier |
| [Platform/Web/PostedForm.php](../src/Platform/Web/PostedForm.php) | Lit un champ envoyé, sans lui faire confiance |
| [Platform/Web/HostPattern.php](../src/Platform/Web/HostPattern.php) | Tire de `DEFAULT_URI` l'hôte accepté |
| [Platform/Web/HealthController.php](../src/Platform/Web/HealthController.php) | Les deux contrôles de santé |
| [Kernel.php](../src/Kernel.php) | Le noyau de Symfony |
| [Migrations/Version20261228153731.php](../src/Migrations/Version20261228153731.php) | Les quatre schémas, leurs tables et leurs contraintes |
| [Migrations/Version20261228155752.php](../src/Migrations/Version20261228155752.php) | La table de la file |

## `templates/` et `public/`

| Fichier | Rôle |
|---|---|
| [templates/base.html.twig](../templates/base.html.twig) | Le cadre commun des pages |
| [templates/catalog/products.html.twig](../templates/catalog/products.html.twig) | Les produits |
| [templates/cart/cart.html.twig](../templates/cart/cart.html.twig) | Le panier |
| [templates/ordering/order.html.twig](../templates/ordering/order.html.twig) | Une commande |
| [templates/ordering/review.html.twig](../templates/ordering/review.html.twig) | « Votre panier a changé » |
| [templates/ordering/impossible.html.twig](../templates/ordering/impossible.html.twig) | Une commande impossible |
| [templates/ordering/_content.html.twig](../templates/ordering/_content.html.twig) | Les lignes et le total, repris par deux pages |
| [templates/bundles/TwigBundle/Exception/error.html.twig](../templates/bundles/TwigBundle/Exception/error.html.twig) | La page d'erreur |
| [templates/bundles/TwigBundle/Exception/error404.html.twig](../templates/bundles/TwigBundle/Exception/error404.html.twig) | La page « introuvable » |
| [public/index.php](../public/index.php) | Le point d'entrée du site |
| [public/style.css](../public/style.css) | Le style |

## `config/` : les réglages

| Fichier | Rôle |
|---|---|
| [services.yaml](../config/services.yaml) | Les services, et trois ports déclarés à la main |
| [bundles.php](../config/bundles.php) | Les bundles |
| [routes.yaml](../config/routes.yaml) | Trouve les routes dans les contrôleurs |
| [routes/framework.yaml](../config/routes/framework.yaml) | Les pages d'erreur, en développement |
| [preload.php](../config/preload.php) | Préchargement de PHP, fourni par Symfony et non utilisé ici |
| [reference.php](../config/reference.php) | La liste des réglages possibles, écrite par Symfony |
| [schema.json](../config/schema.json) | La même, pour les éditeurs |
| [packages/messenger.yaml](../config/packages/messenger.yaml) | Le bus, la file, les nouvelles tentatives |
| [packages/doctrine.yaml](../config/packages/doctrine.yaml) | La base et les entités |
| [packages/doctrine_migrations.yaml](../config/packages/doctrine_migrations.yaml) | Les migrations |
| [packages/framework.yaml](../config/packages/framework.yaml) | L'hôte contrôlé et les proxys |
| [packages/csrf.yaml](../config/packages/csrf.yaml) | La protection des formulaires, sans session |
| [packages/routing.yaml](../config/packages/routing.yaml) | L'adresse publique du site |
| [packages/monolog.yaml](../config/packages/monolog.yaml) | Les journaux |
| [packages/cache.yaml](../config/packages/cache.yaml) | Le cache, avec ses valeurs par défaut. En production, [doctrine.yaml](../config/packages/doctrine.yaml) ajoute deux réserves |
| [packages/translation.yaml](../config/packages/translation.yaml) | Le français par défaut |
| [packages/twig.yaml](../config/packages/twig.yaml) | Les gabarits |
| [packages/validator.yaml](../config/packages/validator.yaml) | Le validateur, avec ses valeurs par défaut |

## Docker et la CI

| Fichier | Rôle |
|---|---|
| [Dockerfile](../Dockerfile) | Les images de développement et de production |
| [.dockerignore](../.dockerignore) | Ce qui n'entre pas dans l'image |
| [compose.yaml](../compose.yaml) | Le projet de développement |
| [compose.prod.yaml](../compose.prod.yaml) | Le projet de production |
| [docker/Caddyfile](../docker/Caddyfile) | Le serveur web : en-têtes et journaux |
| [docker/entrypoint.sh](../docker/entrypoint.sh) | Contrôle les variables, puis lance le programme |
| [docker/verifier-environnement.php](../docker/verifier-environnement.php) | Ce contrôle |
| [docker/php-prod.ini](../docker/php-prod.ini) | Les réglages de PHP en production |
| [.github/workflows/ci.yml](../.github/workflows/ci.yml) | La CI |
| [.trivyignore.yaml](../.trivyignore.yaml) | Les failles acceptées pour un temps : aucune |

## `tests/` : les preuves

Les tests rapides, sans framework :

| Fichier | Rôle |
|---|---|
| [Catalog/Domain/ProductTest.php](../tests/Catalog/Domain/ProductTest.php) | Les règles d'un produit |
| [Catalog/Application/ProductsUseCasesTest.php](../tests/Catalog/Application/ProductsUseCasesTest.php) | Lister, changer un prix |
| [Cart/Domain/CartTest.php](../tests/Cart/Domain/CartTest.php) | Les règles du panier et sa version |
| [Cart/Domain/PercentageTest.php](../tests/Cart/Domain/PercentageTest.php) | Limites et arrondis |
| [Cart/Domain/PricingTest.php](../tests/Cart/Domain/PricingTest.php) | Le choix de la remise |
| [Cart/Domain/PromoCodeTest.php](../tests/Cart/Domain/PromoCodeTest.php) | Lire, créer et périmer un code |
| [Cart/Domain/RandomCartTest.php](../tests/Cart/Domain/RandomCartTest.php) | Des gestes au hasard sur un panier |
| [Cart/Application/FillCartTest.php](../tests/Cart/Application/FillCartTest.php) | Remplir un panier |
| [Cart/Application/ViewCartTest.php](../tests/Cart/Application/ViewCartTest.php) | Le voir |
| [Cart/Application/AddPromoCodeTest.php](../tests/Cart/Application/AddPromoCodeTest.php) | Ajouter un code |
| [Ordering/Domain/OrderTest.php](../tests/Ordering/Domain/OrderTest.php) | Les états et les délais |
| [Ordering/Domain/RandomOrderTest.php](../tests/Ordering/Domain/RandomOrderTest.php) | Des gestes au hasard sur une commande |
| [Ordering/Application/PlaceOrderTest.php](../tests/Ordering/Application/PlaceOrderTest.php) | Commander, une seule fois et au prix vu |
| [Ordering/Application/OrderFollowUpTest.php](../tests/Ordering/Application/OrderFollowUpTest.php) | Confirmer, refuser, annuler |
| [Stock/Domain/StockItemTest.php](../tests/Stock/Domain/StockItemTest.php) | Prendre, rendre, livrer |
| [Stock/Domain/ReservationTest.php](../tests/Stock/Domain/ReservationTest.php) | Une seule réponse, rendue une fois |
| [Stock/Domain/StockRoomTest.php](../tests/Stock/Domain/StockRoomTest.php) | Tout ou rien |
| [Stock/Application/StockUseCasesTest.php](../tests/Stock/Application/StockUseCasesTest.php) | Réserver, rendre, livrer |
| [Shared/MoneyTest.php](../tests/Shared/MoneyTest.php) | Les montants |
| [Shared/LocalTimeTest.php](../tests/Shared/LocalTimeTest.php) | Le jour à Paris |
| [Isolation/AggregateShapeTest.php](../tests/Isolation/AggregateShapeTest.php) | La forme des classes du domaine |
| [Isolation/NoFrameworkLoadedTest.php](../tests/Isolation/NoFrameworkLoadedTest.php) | Ni Symfony ni Doctrine en mémoire |

Les contrats des ports ([fiche 8](formations/08-tester-un-domaine.md#des-ports-en-mémoire-qui-ne-mentent-pas)) :

| Fichier | Rôle |
|---|---|
| [CartsContract.php](../tests/Contract/CartsContract.php) | Ce que tout adaptateur doit faire pour les paniers |
| [InMemoryCartsTest.php](../tests/Contract/InMemoryCartsTest.php) | Le contrat, en mémoire |
| [DoctrineCartsTest.php](../tests/Contract/DoctrineCartsTest.php) | Le contrat, avec PostgreSQL |
| [OrdersContract.php](../tests/Contract/OrdersContract.php) | Ce que tout adaptateur doit faire pour les commandes |
| [InMemoryOrdersTest.php](../tests/Contract/InMemoryOrdersTest.php) | Le contrat, en mémoire |
| [DoctrineOrdersTest.php](../tests/Contract/DoctrineOrdersTest.php) | Le contrat, avec PostgreSQL |
| [ProductsContract.php](../tests/Contract/ProductsContract.php) | Ce que tout adaptateur doit faire pour les produits |
| [InMemoryProductsTest.php](../tests/Contract/InMemoryProductsTest.php) | Le contrat, en mémoire |
| [DoctrineProductsTest.php](../tests/Contract/DoctrineProductsTest.php) | Le contrat, avec PostgreSQL |
| [PromotionsContract.php](../tests/Contract/PromotionsContract.php) | Ce que tout adaptateur doit faire pour les promotions |
| [InMemoryPromotionsTest.php](../tests/Contract/InMemoryPromotionsTest.php) | Le contrat, en mémoire |
| [DoctrinePromotionsTest.php](../tests/Contract/DoctrinePromotionsTest.php) | Le contrat, avec PostgreSQL |
| [ReservationsContract.php](../tests/Contract/ReservationsContract.php) | Ce que tout adaptateur doit faire pour les réservations |
| [InMemoryReservationsTest.php](../tests/Contract/InMemoryReservationsTest.php) | Le contrat, en mémoire |
| [DoctrineReservationsTest.php](../tests/Contract/DoctrineReservationsTest.php) | Le contrat, avec PostgreSQL |
| [StockItemsContract.php](../tests/Contract/StockItemsContract.php) | Ce que tout adaptateur doit faire pour le stock |
| [InMemoryStockItemsTest.php](../tests/Contract/InMemoryStockItemsTest.php) | Le contrat, en mémoire |
| [DoctrineStockItemsTest.php](../tests/Contract/DoctrineStockItemsTest.php) | Le contrat, avec PostgreSQL |
| [DoctrineAdapter.php](../tests/Contract/DoctrineAdapter.php) | Ce que les versions avec PostgreSQL partagent |

Avec Symfony et la vraie base :

| Fichier | Rôle |
|---|---|
| [Architecture/LayersTest.php](../tests/Architecture/LayersTest.php) | Chaque classe a une couche |
| [Architecture/ContextBoundariesTest.php](../tests/Architecture/ContextBoundariesTest.php) | Aucun contexte ne nomme la table ou le gabarit d'un autre |
| [Architecture/EntryPointsTest.php](../tests/Architecture/EntryPointsTest.php) | Une page ou une commande passe par un cas d'usage |
| [Architecture/RefusalMessagesTest.php](../tests/Architecture/RefusalMessagesTest.php) | Chaque refus a son texte |
| [Persistence/SchemaTest.php](../tests/Persistence/SchemaTest.php) | Pas de lien entre schémas, et des contraintes actives |
| [Persistence/TranslatorsTest.php](../tests/Persistence/TranslatorsTest.php) | Aucun champ oublié |
| [Persistence/CorruptedRowsTest.php](../tests/Persistence/CorruptedRowsTest.php) | Une ligne abîmée est refusée |
| [Persistence/BoundariesTest.php](../tests/Persistence/BoundariesTest.php) | Ce qui passe d'un contexte à l'autre |
| [Persistence/DoctrineTransactionTest.php](../tests/Persistence/DoctrineTransactionTest.php) | Tout ou rien, même après un refus |
| [Persistence/SimultaneousRequestsTest.php](../tests/Persistence/SimultaneousRequestsTest.php) | Deux gestes au même instant |
| [Persistence/RandomOrderReferencesTest.php](../tests/Persistence/RandomOrderReferencesTest.php) | Les références au hasard |
| [Messaging/OrderToStockTest.php](../tests/Messaging/OrderToStockTest.php) | L'aller-retour entre commande et stock |
| [Messaging/PublishedEventsTest.php](../tests/Messaging/PublishedEventsTest.php) | Ce qui entre dans la file |
| [Messaging/FailureTest.php](../tests/Messaging/FailureTest.php) | Une panne à chaque étape |
| [Messaging/LastItemRaceTest.php](../tests/Messaging/LastItemRaceTest.php) | De vrais workers en concurrence |
| [Console/CommandsTest.php](../tests/Console/CommandsTest.php) | Les quatre commandes |
| [Web/ProductPageTest.php](../tests/Web/ProductPageTest.php) | La page des produits |
| [Web/CartPageTest.php](../tests/Web/CartPageTest.php) | Le panier |
| [Web/OrderPageTest.php](../tests/Web/OrderPageTest.php) | La commande |
| [Web/HealthTest.php](../tests/Web/HealthTest.php) | Les contrôles de santé |
| [Web/ErrorPagesTest.php](../tests/Web/ErrorPagesTest.php) | Les pages d'erreur |
| [Web/TrustedHostsTest.php](../tests/Web/TrustedHostsTest.php) | L'hôte étranger refusé |
| [Web/DeclaredProxyTest.php](../tests/Web/DeclaredProxyTest.php) | Derrière un proxy |
| [Docker/DockerSetupTest.php](../tests/Docker/DockerSetupTest.php) | Les règles des fichiers Docker |
| [Docker/VerifyEnvironmentTest.php](../tests/Docker/VerifyEnvironmentTest.php) | Le refus de démarrer |
| [Docker/CiWorkflowTest.php](../tests/Docker/CiWorkflowTest.php) | Les règles de la CI |
| [Docs/DocsConsistencyTest.php](../tests/Docs/DocsConsistencyTest.php) | Cette documentation, comparée au projet |
| [Docs/GlossaryTest.php](../tests/Docs/GlossaryTest.php) | Le glossaire, comparé au code |

Les outils des tests :

| Fichier | Rôle |
|---|---|
| [bootstrap.php](../tests/bootstrap.php) | Prépare PHPUnit |
| [Support/Shop.php](../tests/Support/Shop.php) | Une boutique en mémoire |
| [Support/BuysInShop.php](../tests/Support/BuysInShop.php) | Des commandes dans la vraie base |
| [Support/DrainsQueue.php](../tests/Support/DrainsQueue.php) | Traite les messages en attente |
| [Support/InterruptedTransaction.php](../tests/Support/InterruptedTransaction.php) | Une panne au pire moment |
| [Support/Ports.php](../tests/Support/Ports.php) | Les ports tels que l'application les branche |
| [Support/ShopState.php](../tests/Support/ShopState.php) | Une photo de la base |
| [Support/ShopWebTestCase.php](../tests/Support/ShopWebTestCase.php) | Une visite de la boutique |
| [Support/SourceClasses.php](../tests/Support/SourceClasses.php) | La liste des classes de `src/` |
| [Support/Race/RaceTestCase.php](../tests/Support/Race/RaceTestCase.php) | Prouve que deux processus s'attendent |
| [Support/Race/Person.php](../tests/Support/Race/Person.php) | Une personne, dans son processus |
| [Support/Race/Worker.php](../tests/Support/Race/Worker.php) | Un worker, dans son processus |
| [Support/Race/act.php](../tests/Support/Race/act.php) | L'action d'une personne |
| [Support/Memory/InMemoryCarts.php](../tests/Support/Memory/InMemoryCarts.php) | Des paniers en mémoire |
| [Support/Memory/InMemoryOrders.php](../tests/Support/Memory/InMemoryOrders.php) | Des commandes en mémoire |
| [Support/Memory/InMemoryProducts.php](../tests/Support/Memory/InMemoryProducts.php) | Des produits en mémoire |
| [Support/Memory/InMemoryPromotions.php](../tests/Support/Memory/InMemoryPromotions.php) | Des promotions en mémoire |
| [Support/Memory/InMemoryReservations.php](../tests/Support/Memory/InMemoryReservations.php) | Des réservations en mémoire |
| [Support/Memory/InMemoryStockItems.php](../tests/Support/Memory/InMemoryStockItems.php) | Un stock en mémoire |
| [Support/Memory/InMemoryOrderEvents.php](../tests/Support/Memory/InMemoryOrderEvents.php) | Retient les événements de la commande |
| [Support/Memory/InMemoryStockEvents.php](../tests/Support/Memory/InMemoryStockEvents.php) | Retient les réponses du stock |
| [Support/Memory/InMemoryTransaction.php](../tests/Support/Memory/InMemoryTransaction.php) | Refuse une écriture hors transaction |
| [Support/Memory/CartsToOrderFromViewCart.php](../tests/Support/Memory/CartsToOrderFromViewCart.php) | Relie Panier et Commande, sans base |
| [Support/Memory/OffersFromProducts.php](../tests/Support/Memory/OffersFromProducts.php) | Relie Catalogue et Panier, sans base |
| [Support/Memory/FrozenClock.php](../tests/Support/Memory/FrozenClock.php) | Une horloge arrêtée |
| [Support/Memory/SequentialOrderReferences.php](../tests/Support/Memory/SequentialOrderReferences.php) | Des références prévisibles |

Les scripts, lancés aussi par la CI ([ci-cd.md](ci-cd.md)) :

| Fichier | Rôle |
|---|---|
| [verifier-architecture.sh](../tests/verifier-architecture.sh) | Deptrac détecte-t-il cinq fautes ? |
| [verifier-image.sh](../tests/verifier-image.sh) | L'image de production, essayée comme un visiteur |
| [verifier-pannes.sh](../tests/verifier-pannes.sh) | Un worker arrêté, puis tué |
| [verifier-charge.sh](../tests/verifier-charge.sh) | 50 commandes pour 10 boîtes |
| [charge/commandes.js](../tests/charge/commandes.js) | Ce que fait chaque personne pendant cet essai |
| [verifier-envoi.sh](../tests/verifier-envoi.sh) | L'envoi d'une image, avec un registre en panne |
| [envoyer-image.sh](../tests/envoyer-image.sh) | Cet envoi, en trois essais |
| [scanner-image.sh](../tests/scanner-image.sh) | Les failles de l'image |
| [verifier-couverture.php](../tests/verifier-couverture.php) | Le seuil de couverture |
| [commun.sh](../tests/commun.sh) | Ce que les scripts partagent |

## À la racine et ailleurs

| Fichier | Rôle |
|---|---|
| [README.md](../README.md) | Démarrer, les pages, les limites |
| [AGENTS.md](../AGENTS.md) | Les règles pour un assistant de code |
| [LICENSE](../LICENSE) | La licence MIT |
| [composer.json](../composer.json) | Les paquets et les commandes `composer` |
| [composer.lock](../composer.lock) | Les versions exactes |
| [symfony.lock](../symfony.lock) | Les recettes de Symfony déjà appliquées |
| [deptrac.yaml](../deptrac.yaml) | La carte des contextes et des couches |
| [phpstan.dist.neon](../phpstan.dist.neon) | Les réglages de PHPStan |
| [phpunit.dist.xml](../phpunit.dist.xml) | La suite complète |
| [phpunit.domain.xml](../phpunit.domain.xml) | La suite rapide, sans framework |
| [infection/domaine.json5](../infection/domaine.json5) | La mutation des règles seules |
| [infection/infection.json5](../infection/infection.json5) | La mutation des règles et des cas d'usage |
| [infection/phpunit.xml](../infection/phpunit.xml) | La suite utilisée par la mutation |
| [.php-cs-fixer.dist.php](../.php-cs-fixer.dist.php) | Le style du code |
| [.editorconfig](../.editorconfig) | Les réglages des éditeurs |
| [.symfony.local.yaml](../.symfony.local.yaml) | Les réglages de l'outil `symfony`, non utilisé ici |
| [.gitignore](../.gitignore) | Ce que Git ignore |
| [.env](../.env) | Les valeurs par défaut de développement |
| [.env.dev](../.env.dev) | Celles de l'environnement `dev` |
| [.env.test](../.env.test) | Celles des tests |
| [bin/console](../bin/console) | La console de Symfony |
| [bin/phpunit](../bin/phpunit) | Un raccourci vers PHPUnit |
| [docs/glossaire.md](../docs/glossaire.md) | Les mots du métier et leurs classes |
| [docs/base-de-donnees.md](../docs/base-de-donnees.md) | Les schémas et les tables |
| [docs/docker.md](../docs/docker.md) | L'image et les services |
| [docs/ci-cd.md](../docs/ci-cd.md) | Les vérifications et la publication |
| [docs/git.md](../docs/git.md) | Les branches et les commits |
| [docs/versions.md](../docs/versions.md) | Paquets, images, nouveautés |
