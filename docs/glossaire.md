# Le glossaire

Les mots de la boutique, et la classe qui porte chacun. Le même mot peut exister dans deux contextes, avec deux sens : c'est voulu ([fiche 2](formations/02-les-contextes.md)).

[GlossaryTest](../tests/Docs/GlossaryTest.php) compare cette page au code. Il échoue si une classe d'un domaine ou d'un contrat manque ici, si elle est rangée dans le mauvais contexte, ou si le texte d'un refus n'est plus celui que voit la personne.

| Nature | Ce que c'est | Fiche |
|---|---|---|
| agrégat | Un objet qui garde ses règles vraies | [4](formations/04-les-agregats.md) |
| objet valeur | Une valeur qui porte ses règles et ne change pas | [3](formations/03-les-objets-valeur.md) |
| états | Une liste fermée de valeurs | [4](formations/04-les-agregats.md#les-états-dune-commande) |
| service | Une règle qui dépend de plusieurs objets | [5](formations/05-les-promotions.md) |
| événement | Un fait passé, gardé dans son contexte | [6](formations/06-les-evenements.md) |
| publié | Ce que les autres contextes peuvent voir | [2](formations/02-les-contextes.md#le-contrat-une-porte-étroite) |
| refus | Une règle dit non. Le texte est celui que la personne lit | [1](formations/01-parler-comme-le-metier.md#un-refus-a-un-nom) |
| anomalie | Ce qui n'aurait pas dû arriver. La personne n'en lit pas le détail | [1](formations/01-parler-comme-le-metier.md#un-refus-nest-pas-une-anomalie) |

## Catalogue

| Mot | Classe | Nature | Sens |
|---|---|---|---|
| Produit | [Product](../src/Catalog/Domain/Product.php) | agrégat | Une chose à vendre : une référence, un nom, un prix |
| Prix publiés | [PublishedPrices](../src/Catalog/Contract/PublishedPrices.php) | publié | Ce qu'on peut demander au Catalogue |
| Produit publié | [PublishedProduct](../src/Catalog/Contract/PublishedProduct.php) | publié | Sa réponse : référence, nom et centimes |
| Nom refusé | [InvalidName](../src/Catalog/Domain/Refusal/InvalidName.php) | refus | Le nom d'un produit compte de 1 à 80 caractères, sur une ligne. |
| Prix refusé | [InvalidPrice](../src/Catalog/Domain/Refusal/InvalidPrice.php) | refus | Le prix va de 0,01 € à 10 000 €, avec deux décimales au plus. |
| Référence refusée | [InvalidRef](../src/Catalog/Domain/Refusal/InvalidRef.php) | refus | Une référence compte de 2 à 20 majuscules ou chiffres, et commence par une lettre. |
| Produit inconnu | [UnknownProduct](../src/Catalog/Application/Refusal/UnknownProduct.php) | refus | Aucun produit du catalogue ne porte cette référence. |

## Panier

| Mot | Classe | Nature | Sens |
|---|---|---|---|
| Panier | [Cart](../src/Cart/Domain/Cart.php) | agrégat | Des références voulues, en une quantité. Sans prix |
| Quantité | [Quantity](../src/Cart/Domain/Quantity.php) | objet valeur | Le nombre d'exemplaires d'un produit, de 1 à 10 |
| Produit proposé | [Offer](../src/Cart/Domain/Offer.php) | objet valeur | Ce que le Panier sait d'un produit : référence, nom, prix. À ne pas confondre avec l'offre « 3 pour 2 » |
| Code de réduction | [PromoCode](../src/Cart/Domain/PromoCode.php) | agrégat | Un pourcentage, un minimum d'achat et un dernier jour |
| Pourcentage | [Percentage](../src/Cart/Domain/Percentage.php) | objet valeur | De 1 à 50, avec deux décimales au plus |
| Offre « 3 pour 2 » | [ThreeForTwo](../src/Cart/Domain/ThreeForTwo.php) | agrégat | Les produits dont le troisième exemplaire est offert |
| Calcul du prix | [Pricing](../src/Cart/Domain/Pricing.php) | service | Chiffre le panier et choisit la meilleure remise |
| Panier chiffré | [Quote](../src/Cart/Domain/Quote.php) | objet valeur | Les lignes, la remise et le total, aux prix du moment |
| Ligne chiffrée | [QuoteLine](../src/Cart/Domain/QuoteLine.php) | objet valeur | Un produit, son prix, sa quantité et leur total |
| Remise | [Discount](../src/Cart/Domain/Discount.php) | objet valeur | Un montant d'au moins un centime, et son origine |
| Origine de la remise | [DiscountKind](../src/Cart/Domain/DiscountKind.php) | états | Le code, ou l'offre « 3 pour 2 » |
| État du code | [CodeStatus](../src/Cart/Domain/CodeStatus.php) | états | Aucun, appliqué, battu, sous le minimum ou expiré |
| Paniers publiés | [QuotedCarts](../src/Cart/Contract/QuotedCarts.php) | publié | Ce qu'on peut demander au Panier |
| Panier publié | [QuotedCart](../src/Cart/Contract/QuotedCart.php) | publié | Sa réponse, avec la version du panier |
| Ligne publiée | [QuotedLine](../src/Cart/Contract/QuotedLine.php) | publié | Une ligne de ce panier |
| Code mal écrit | [InvalidCode](../src/Cart/Domain/Refusal/InvalidCode.php) | refus | Un code s'écrit avec 3 à 20 lettres ou chiffres. |
| Pourcentage refusé | [InvalidPercentage](../src/Cart/Domain/Refusal/InvalidPercentage.php) | refus | La réduction va de 1 à 50 %, avec deux décimales au plus. |
| Quantité refusée | [InvalidQuantity](../src/Cart/Domain/Refusal/InvalidQuantity.php) | refus | La quantité d'un produit va de 1 à 10 exemplaires dans un panier. |
| Dernier jour passé | [LastDayInPast](../src/Cart/Domain/Refusal/LastDayInPast.php) | refus | Le dernier jour de validité est déjà passé. |
| Panier plein | [TooManyProducts](../src/Cart/Domain/Refusal/TooManyProducts.php) | refus | Un panier compte 20 produits différents au plus. |
| Code déjà pris | [CodeAlreadyExists](../src/Cart/Application/Refusal/CodeAlreadyExists.php) | refus | Ce code de réduction existe déjà. |
| Code inconnu | [UnknownCode](../src/Cart/Application/Refusal/UnknownCode.php) | refus | Ce code de réduction n'existe pas. |
| Produit absent du catalogue | [UnknownProduct](../src/Cart/Application/Refusal/UnknownProduct.php) | refus | Ce produit n'est pas au catalogue. |

## Commande

| Mot | Classe | Nature | Sens |
|---|---|---|---|
| Commande | [Order](../src/Ordering/Domain/Order.php) | agrégat | Des lignes et un total figés, et un état |
| Ligne de commande | [OrderLine](../src/Ordering/Domain/OrderLine.php) | objet valeur | Un produit acheté, au nom et au prix du jour |
| Remise obtenue | [AppliedDiscount](../src/Ordering/Domain/AppliedDiscount.php) | objet valeur | Un libellé et un montant. La Commande ne sait pas comment elle a été calculée |
| État d'une commande | [OrderStatus](../src/Ordering/Domain/OrderStatus.php) | états | En attente, confirmée, refusée ou annulée |
| Manque | [Shortage](../src/Ordering/Domain/Shortage.php) | objet valeur | Pourquoi une commande est refusée : voulu, et disponible |
| Commande passée | [OrderWasPlaced](../src/Ordering/Domain/Event/OrderWasPlaced.php) | événement | La personne a commandé |
| Commande annulée | [OrderWasCancelled](../src/Ordering/Domain/Event/OrderWasCancelled.php) | événement | La personne a annulé |
| Commande passée, publiée | [OrderPlaced](../src/Ordering/Contract/OrderPlaced.php) | publié | Une commande attend la réponse du stock |
| Commande annulée, publiée | [OrderCancelled](../src/Ordering/Contract/OrderCancelled.php) | publié | Ses articles sont à remettre en stock |
| Rien à commander | [NothingToOrder](../src/Ordering/Domain/Refusal/NothingToOrder.php) | refus | Une commande a au moins un article. |
| Annulation impossible | [NotCancellable](../src/Ordering/Domain/Refusal/NotCancellable.php) | refus | Seule une commande confirmée s'annule. |
| Annulation trop tardive | [CancellationTooLate](../src/Ordering/Domain/Refusal/CancellationTooLate.php) | refus | Une commande s'annule pendant 24 heures : ce délai est passé. |
| Panier changé | [CartChanged](../src/Ordering/Application/Refusal/CartChanged.php) | refus | Votre panier ou un prix a changé depuis l'affichage. Rien n'est commandé : vérifiez le nouveau total. |
| Commande inconnue | [OrderNotFound](../src/Ordering/Application/Refusal/OrderNotFound.php) | refus | Cette commande n'existe pas. |
| Réponse contradictoire | [ContradictoryAnswer](../src/Ordering/Domain/ContradictoryAnswer.php) | anomalie | Le stock dit le contraire de ce qu'il a déjà dit |
| Commande abîmée | [CorruptedOrder](../src/Ordering/Domain/CorruptedOrder.php) | anomalie | Des données qui ne forment pas une commande |

## Stock

| Mot | Classe | Nature | Sens |
|---|---|---|---|
| Article en stock | [StockItem](../src/Stock/Domain/StockItem.php) | agrégat | Le nombre d'exemplaires disponibles d'un produit |
| Réservation | [Reservation](../src/Stock/Domain/Reservation.php) | agrégat | La réponse du stock à une commande, une seule |
| État d'une réservation | [ReservationStatus](../src/Stock/Domain/ReservationStatus.php) | états | Acceptée, refusée ou rendue |
| Manque | [Shortage](../src/Stock/Domain/Shortage.php) | objet valeur | Un article demandé au-delà du disponible |
| Réserve | [StockRoom](../src/Stock/Domain/StockRoom.php) | service | Sert toute la commande, ou rien |
| Stock réservé | [StockWasReserved](../src/Stock/Domain/Event/StockWasReserved.php) | événement | Tous les articles sont mis de côté |
| Stock refusé | [StockWasRefused](../src/Stock/Domain/Event/StockWasRefused.php) | événement | Il manque au moins un article |
| Stock réservé, publié | [StockReserved](../src/Stock/Contract/StockReserved.php) | publié | La même réponse, pour la Commande |
| Stock refusé, publié | [StockRefused](../src/Stock/Contract/StockRefused.php) | publié | La même réponse, avec tout ce qui manque |
| Livraison refusée | [InvalidDelivery](../src/Stock/Domain/Refusal/InvalidDelivery.php) | refus | Une livraison compte de 1 à 10 000 exemplaires, et ne porte pas le stock au-delà d'un million. |
| Article inconnu | [UnknownItem](../src/Stock/Application/Refusal/UnknownItem.php) | refus | Aucun article en stock sous cette référence. |

## Partagé

| Mot | Classe | Sens |
|---|---|---|
| Montant | [Money](../src/Shared/Money.php) | Des centimes d'euro, sans jamais descendre sous zéro |
| Jour à Paris | [LocalTime](../src/Shared/LocalTime.php) | Le jour de la personne, quel que soit le fuseau du serveur |
| Refus | [Refusal](../src/Shared/Refusal.php) | La classe commune à tous les refus |
| Transaction | [Transaction](../src/Shared/Transaction.php) | Tout est gardé, ou rien |
