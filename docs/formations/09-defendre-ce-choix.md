# 9. Défendre ce choix

Un choix d'architecture se défend avec son prix, pas seulement avec ses qualités. Cette fiche commence donc par la facture.

## Ce que cela coûte ici

La boutique a quatre produits, trois pages principales et deux sortes de promotions. Elle compte plus de 130 fichiers PHP dans `src/`.

| Coût | Où le voir |
|---|---|
| Chaque champ s'écrit à trois endroits : le domaine, la ligne de la base, le traducteur | [Cart](../../src/Cart/Domain/Cart.php), [CartRecord](../../src/Cart/Infrastructure/Persistence/CartRecord.php), [CartTranslator](../../src/Cart/Infrastructure/Persistence/CartTranslator.php) |
| Un prix change quatre fois de classe entre le Catalogue et une commande | [PublishedProduct](../../src/Catalog/Contract/PublishedProduct.php), [Offer](../../src/Cart/Domain/Offer.php), [QuoteLine](../../src/Cart/Domain/QuoteLine.php), [QuotedLine](../../src/Cart/Contract/QuotedLine.php), [OrderLine](../../src/Ordering/Domain/OrderLine.php) |
| Un événement existe deux fois | [OrderWasPlaced](../../src/Ordering/Domain/Event/OrderWasPlaced.php) et [OrderPlaced](../../src/Ordering/Contract/OrderPlaced.php) |
| Une commande n'est pas confirmée tout de suite | La personne doit recharger la page |
| Il faut un worker, donc le surveiller | [docker.md](../docker.md#le-worker) |
| Une personne qui arrive doit apprendre ces mots avant d'être à l'aise | Ce guide entier |

## Ce que cela apporte ici

- **Une règle se trouve.** « Pourquoi mon code ne s'applique-t-il pas ? » mène à [Pricing](../../src/Cart/Domain/Pricing.php), sans détour par un contrôleur, un écouteur Doctrine et un gabarit.
- **Une règle se teste vite**, sans base ([fiche 8](08-tester-un-domaine.md)).
- **Un changement reste chez lui.** Réécrire le calcul des promotions ne touche ni la Commande ni le Stock : leur contrat ne bouge pas.
- **Un arrêt du worker n'arrête pas la vente.** Les commandes attendent.

Le troisième point est une promesse, pas une mesure : ce projet n'a pas vécu assez longtemps pour la prouver.

## Quand s'en passer

**Pour cette boutique, une application Symfony ordinaire suffirait** : des entités Doctrine, quelques services, et une transaction qui vérifie le stock au moment de commander. Elle serait plus courte, et confirmerait la commande tout de suite.

Le DDD ne vaut pas son prix quand :

- l'application surtout **enregistre et affiche** : des fiches, des formulaires, peu de règles ;
- les règles sont **simples et stables** ;
- **personne du métier** n'est là pour discuter des mots et des cas limites ;
- l'équipe est petite et le produit **cherche encore** ce qu'il doit être : les frontières tracées trop tôt sont souvent mauvaises.

Il commence à valoir son prix quand les règles sont nombreuses, changent souvent, se contredisent d'un service à l'autre, et que se tromper coûte cher.

**On peut aussi en prendre une partie.** Les mots du métier et les objets valeur coûtent peu, et servent presque partout. Les agrégats demandent plus de soin. Des contextes séparés, avec contrats et événements, se justifient bien plus rarement.

## Les choix qu'on a écartés

### Des entités Doctrine comme agrégats

C'est le raccourci le plus courant : mettre les attributs `#[ORM\…]` sur `Cart` et supprimer les doubles. Il fait gagner beaucoup de fichiers, et c'est un choix raisonnable. Le projet l'écarte pour montrer un domaine sans aucune bibliothèque. Dans une vraie équipe, commencez plutôt par là.

### Les collections Doctrine dénormalisées

Symfony 8.2 apporte `CollectionDenormalizer`. **Dénormaliser**, c'est reconstruire des objets à partir de données simples, comme du JSON. Avec cette classe, une API qui reçoit un panier et ses lignes peut remplir directement une `Collection` de Doctrine dans une entité.

Le projet n'en a pas l'usage, pour deux raisons. Il n'y a pas d'API : aucun JSON n'arrive. Et le domaine ne connaît pas Doctrine : ses lignes sont de simples tableaux PHP.

La nouveauté reste utile dans une application ordinaire. Gardez une question en tête : des données de l'extérieur qui remplissent une entité **contournent-elles ses règles** ? Un panier rempli ainsi pourrait dépasser 20 produits, si rien d'autre ne le vérifie.

### Réserver le stock dans la même transaction

Tout est dans une seule base : on aurait pu verrouiller le stock pendant « Commander » et répondre tout de suite. Ce serait plus simple, et souvent le bon choix. L'événement montre comment deux parties travaillent sans s'attendre, ce qui devient nécessaire le jour où le stock est dans un autre service.

### L'event sourcing

Les événements de ce projet **annoncent** un changement. L'état, lui, est enregistré dans une table ordinaire. Avec l'**event sourcing**, les événements seraient la donnée elle-même : on relirait tous ceux d'une commande pour retrouver son état. C'est un autre sujet, avec un autre prix.

## Les questions d'un entretien

**« Le DDD, c'est quoi ? »**
Une façon de concevoir qui part du métier : ses mots, ses règles, ses frontières. Les classes « agrégat » ou « objet valeur » sont des outils, pas le but.

**« Pourquoi quatre classes pour un produit ? »**
Parce que le mot a quatre sens. Le prix du catalogue change, celui d'une commande passée ne doit pas bouger.

**« Comment choisissez-vous la taille d'un agrégat ? »**
Je cherche ce qui doit être juste ensemble, à l'instant même. Le reste peut attendre un événement.

**« Vous modifiez plusieurs agrégats dans une transaction. N'est-ce pas interdit ? »**
C'est une règle de prudence, pas une loi. « Tout ou rien » sur plusieurs articles la justifie ici, dans un seul contexte et une seule base. J'en connais le prix : des verrous à prendre dans le même ordre.

**« Que se passe-t-il si le worker meurt ? »**
La transaction en cours est annulée et le message reprend après une minute environ. Le stock n'est retiré qu'une fois, car la réservation sert de mémoire.

**« Est-ce des microservices ? »**
Non. Une seule application, une seule base, un seul déploiement. Les frontières sont dans le code. On parle de **monolithe modulaire**.

**« Pourrait-on en sortir un contexte ? »**
Le Stock serait le plus facile : il ne parle que par événements. Mais la file partage la base des commandes. Il faudrait un autre transport et une outbox ([fiche 6](06-les-evenements.md#la-commande-et-son-message-ensemble)).

**« Referiez-vous ce choix ? »**
Pas pour cette boutique. Pour un métier où les règles changent chaque mois et où plusieurs équipes travaillent, oui, en commençant par les mots.

## La réponse en une minute

> « J'ai construit une petite boutique en DDD, pour apprendre. Quatre contextes, chacun avec ses mots et ses tables, reliés par des contrats que Deptrac vérifie. Les règles sont dans des objets sans framework, donc testées en quelques secondes. La commande et le stock se parlent par événements, dans la même transaction que les données, et le traitement supporte les doublons. Pour une boutique de cette taille, c'est trop : une application Symfony ordinaire suffirait. Je le choisirais pour un métier riche en règles, et je garderais dans tous les cas les mots du métier et les objets valeur. »

## À retenir

- Le DDD se paie en fichiers, en traductions et en apprentissage.
- Il se justifie par la richesse des règles, pas par la taille du code.
- On peut en prendre une partie, en commençant par les mots.
- Savoir dire « ici, c'était trop » fait partie de la réponse.

[Retour au guide](index.md)
