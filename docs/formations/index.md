# Le guide de formation

Ce niveau apprend à **ranger des règles métier** : leur donner les mots du métier, une seule place, et des limites claires. Il apprend aussi à dire quand cela n'en vaut pas la peine. Les fiches se lisent dans l'ordre. Le code est à côté, et chaque fiche dit où le voir.

## Ce que vous saurez expliquer

- Pourquoi le même produit a-t-il quatre classes dans une petite boutique ?
- Comment deux parties d'une application se parlent-elles sans se mélanger ?
- Qu'est-ce qu'un agrégat, et comment choisir sa taille ?
- Où mettre une règle qui ne dépend d'aucun objet seul ?
- Comment annoncer une commande sans jamais avoir la commande sans l'annonce, ni l'inverse ?
- Que faire quand un message arrive deux fois ?
- Comment tester des règles vite, puis prouver qu'elles tiennent sur la vraie base ?
- Quand le DDD ne vaut-il pas son prix ?

## L'ordre de lecture

| Fiche | Titre | Ce qu'elle répond |
|---|---|---|
| [1](01-parler-comme-le-metier.md) | Parler comme le métier | Des mots communs, des gestes, des refus |
| [2](02-les-contextes.md) | Les contextes | Quatre parties, leur carte et leurs contrats |
| [3](03-les-objets-valeur.md) | Les objets valeur | Montants, pourcentages, arrondis |
| [4](04-les-agregats.md) | Les agrégats | Qui garde une règle, et jusqu'où |
| [5](05-les-promotions.md) | Les promotions | Un service de domaine |
| [6](06-les-evenements.md) | Les événements | Du domaine à la file |
| [7](07-de-la-commande-au-stock.md) | De la commande au stock | Doublons, verrous, pannes |
| [8](08-tester-un-domaine.md) | Tester un domaine | Vite, au hasard, et contre la vraie base |
| [9](09-defendre-ce-choix.md) | Défendre ce choix | Le coût, et les questions d'un entretien |

Les fiches 1 et 2 découpent la boutique. Les fiches 3 à 5 rangent ses règles. Les fiches 6 et 7 font travailler deux contextes ensemble. La fiche 8 donne les preuves, et la fiche 9 remet tout en question.

Un mot vous échappe ? Le [glossaire](../glossaire.md) relie chaque mot de la boutique à sa classe.

## Deux terminaux

Les fiches proposent des commandes à essayer. Elles ne marchent pas toutes au même endroit. Ouvrez deux terminaux, tous les deux dans le dossier du projet :

| Terminal | Pour les fiches | Ce qui doit être prêt |
|---|---|---|
| **De production** | 5, et une partie de la 7 | Les étapes 1 à 5 du [démarrage avec l'image publiée](../../README.md#démarrage-avec-limage-publiée) : la ligne `export` est faite, le site tourne et la boutique est installée |
| **De développement** | 1, 2, 3, 4, 6, 8, et le reste de la 7 | **Sans** la ligne `export`. Les commandes du [démarrage pour développer](../../README.md#démarrage-pour-développer), jusqu'à un premier `composer test` réussi |

Les deux peuvent tourner ensemble : ils n'ont ni les mêmes conteneurs, ni la même base.

**Le premier `composer test` compte** : il crée la base des tests. Sans elle, un test qui l'utilise échoue pour une mauvaise raison, et vous pourriez croire que votre expérience a réussi. Avant de casser quelque chose, lancez donc le test une fois : il doit passer. Après l'expérience, `git restore src` remet le code en place.

## Le trajet d'une commande

Une personne clique sur « Commander ». Ce qui précède la réponse 303 se passe pendant qu'elle attend. Le reste se passe à côté.

```mermaid
sequenceDiagram
    actor P as Personne
    participant C as Commande
    participant A as Panier
    participant S as PostgreSQL
    participant K as Stock, dans le worker

    P->>C: POST /commander, version et total vus
    rect rgba(128, 128, 128, 0.15)
        Note over C,S: une transaction
        C->>A: le panier chiffré ?
        A-->>C: lignes, remise, version, total
        C->>S: la commande, en attente
        C->>S: le message OrderPlaced
    end
    C-->>P: 303, vers la page de la commande
    S-->>K: OrderPlaced
    rect rgba(128, 128, 128, 0.15)
        Note over S,K: une autre transaction
        K->>S: verrou des articles, puis réservation
        K->>S: le message StockReserved ou StockRefused
    end
    S-->>C: la réponse du stock, lue par le worker
    rect rgba(128, 128, 128, 0.15)
        Note over C,S: une troisième transaction
        C->>S: la commande est confirmée ou refusée
    end
    P->>C: GET /commande/C-…
    C-->>P: confirmée, ou refusée avec les manques
```

| Étape | Où le voir |
|---|---|
| Le contrôleur lit ce que la personne a vu | [OrderController](../../src/Ordering/Infrastructure/Web/OrderController.php) |
| Le cas d'usage vérifie et enregistre | [PlaceOrder](../../src/Ordering/Application/PlaceOrder.php), [fiche 7](07-de-la-commande-au-stock.md) |
| Le panier est chiffré | [Pricing](../../src/Cart/Domain/Pricing.php), [fiche 5](05-les-promotions.md) |
| L'événement devient un message | [QueuedOrderEvents](../../src/Ordering/Infrastructure/Messaging/QueuedOrderEvents.php), [fiche 6](06-les-evenements.md) |
| Le stock réserve et répond | [ReserveStock](../../src/Stock/Application/ReserveStock.php), [fiche 7](07-de-la-commande-au-stock.md) |
| La commande change d'état | [Order](../../src/Ordering/Domain/Order.php), [fiche 4](04-les-agregats.md) |

Une annulation suit le même chemin, plus court : la commande est annulée et annoncée dans une transaction, puis le stock reprend ses articles. Il ne répond pas : la commande n'attend rien de lui.

## Le vocabulaire du DDD

| Mot | Sens ici | Fiche |
|---|---|---|
| Domaine | Les règles du métier, écrites en objets PHP sans framework, dans `Domain/` | [1](01-parler-comme-le-metier.md) |
| Contexte | Une partie de l'application, avec ses mots, ses règles et ses tables | [2](02-les-contextes.md) |
| Contrat | Ce qu'un contexte publie pour les autres | [2](02-les-contextes.md#le-contrat-une-porte-étroite) |
| Objet valeur | Une valeur qui porte ses règles et ne change pas, comme un montant | [3](03-les-objets-valeur.md) |
| Agrégat | Un objet qui garde ses règles vraies, et se modifie d'un bloc | [4](04-les-agregats.md) |
| Invariant | Une règle vraie à tout moment, comme « un stock n'est pas négatif » | [4](04-les-agregats.md) |
| Service de domaine | Une règle qui dépend de plusieurs objets | [5](05-les-promotions.md) |
| Événement | Un fait passé : « la commande a été passée » | [6](06-les-evenements.md) |

Et ceux de l'architecture, déjà vus aux niveaux précédents :

| Mot | Sens ici |
|---|---|
| Cas d'usage | Une action complète, comme « commander », dans `Application/` |
| Port | L'interface par laquelle un cas d'usage demande quelque chose à l'extérieur |
| Adaptateur | La classe qui remplit ce port, avec Doctrine ou en mémoire |
| File | Les messages en attente, dans la table `messenger_messages` |
| Worker | Le programme qui lit la file, à côté du site |
| Idempotent | Même résultat, fait une fois ou plusieurs |

## Les documents autour

| Document | Contenu |
|---|---|
| [README](../../README.md) | Démarrer, les pages, les limites |
| [glossaire.md](../glossaire.md) | Chaque mot du métier et sa classe |
| [arborescence.md](../arborescence.md) | Chaque dossier et fichier |
| [base-de-donnees.md](../base-de-donnees.md) | Un schéma par contexte |
| [docker.md](../docker.md) | L'image, les services, les variables |
| [ci-cd.md](../ci-cd.md) | Les vérifications et la publication |
| [git.md](../git.md) | Les branches et les commits |
| [versions.md](../versions.md) | Paquets, images, nouveautés |
