# 5. Les promotions

« 3 pour 2 sur les tasses. » « 10 % avec le code BIENVENUE, dès 50 €. » « On ne cumule pas : la meilleure remise s'applique. » Où écrire cela ?

## Une règle sans propriétaire

Passons les agrégats en revue. Le [Cart](../../src/Cart/Domain/Cart.php) connaît les quantités, mais pas les prix. Un [PromoCode](../../src/Cart/Domain/PromoCode.php) connaît son pourcentage, mais pas l'offre « 3 pour 2 ». Aucun ne peut répondre seul à « combien doit-on payer ? ».

Quand une règle dépend de plusieurs objets, le DDD lui donne une classe à elle : un **service de domaine**. Celui-ci s'appelle [Pricing](../../src/Cart/Domain/Pricing.php). Il reçoit tout ce qu'il lui faut et rend une réponse. Il ne lit pas la base, ne garde rien et n'enregistre rien.

Ne le confondez pas avec un service de Symfony. C'est une classe PHP ordinaire, créée avec `new` par le cas d'usage [ViewCart](../../src/Cart/Application/ViewCart.php).

**Le piège** : tout mettre dans des services, et garder des objets vides. Chaque règle reste donc chez son propriétaire quand il existe. `ThreeForTwo` calcule sa propre remise, `PromoCode` sait s'il est périmé. `Pricing` additionne les lignes, vérifie le minimum du code, puis compare les remises et garde la meilleure.

## « 3 pour 2 »

Dans [ThreeForTwo](../../src/Cart/Domain/ThreeForTwo.php) :

```php
foreach ($lines as $line) {
    if (\in_array($line->ref, $this->refs, true)) {
        $gain = $gain->plus($line->unitPrice->times(intdiv($line->quantity, 3)));
    }
}
```

`intdiv` compte les groupes complets de trois. Cinq tasses donnent un groupe, donc une tasse offerte. Deux théières et une tasse n'en donnent aucun : l'offre regarde un produit à la fois.

## La meilleure remise

Le cœur de `Pricing` :

```php
$codeGain = $code->percentage->discountOn($subtotal);
// Pas de cumul : la remise la plus forte, et l'offre à égalité.
$beaten = $offerGain->cents > 0 && !$offerGain->isLessThan($codeGain);
$status = $beaten ? CodeStatus::Beaten : CodeStatus::Applied;
```

L'exemple du [README](../../README.md#démarrage-avec-limage-publiée), avec 3 théières à 30 € et 2 tasses à 8 € :

| Calcul | Montant |
|---|---|
| Sous-total | 106,00 € |
| L'offre retire une théière | 30,00 € |
| Le code retirerait 10 % | 10,60 € |
| Total, avec l'offre | 76,00 € |

## Les cinq états du code

La personne a saisi un code et ne voit pas de remise. Pourquoi ? Rendre seulement un total obligerait la page à refaire le calcul pour l'expliquer. `Pricing` rend donc aussi la raison, avec [CodeStatus](../../src/Cart/Domain/CodeStatus.php) :

| État | Ce que dit la page |
|---|---|
| `None` | Rien : aucun code n'est saisi |
| `Applied` | La remise, avec le nom du code |
| `Beaten` | Ce que le code ferait gagner, et que l'offre est plus ou aussi avantageuse |
| `BelowMinimum` | Le montant à atteindre |
| `Expired` | Le code a expiré, et reste sans effet |

Le résultat complet est un [Quote](../../src/Cart/Domain/Quote.php), le **panier chiffré** : les lignes, la remise, le total et l'état du code. Il calcule lui-même son total. Il refuse aussi un état incohérent, comme un code « battu » sans remise en face.

## Le prix n'est pas dans le panier

Le panier ne garde que des références et des quantités. À chaque affichage, les prix viennent du Catalogue. Un panier ouvert hier montre donc le prix d'aujourd'hui.

La commande fait l'inverse : elle **fige** les noms, les prix et la remise. Le code `BIENVENUE` peut disparaître, la commande reste juste. Entre les deux, un prix peut changer pendant que la personne lit sa page : la [fiche 7](07-de-la-commande-au-stock.md#commander-ce-quon-a-vu) dit comment c'est traité.

## Quand s'en passer

Deux promotions tiennent dans une classe. Un vrai service marketing en demanderait vingt, avec des priorités et des exceptions. Il faudrait alors un modèle plus général, ou un outil du commerce. Le construire dès maintenant serait payer pour un besoin que personne n'a exprimé.

## À essayer

Dans le [terminal de production](index.md#deux-terminaux), créez un code plus fort, puis comparez :

```bash
docker compose exec app php bin/console app:promotion:add MOITIE 50
```

Avec 3 théières et 2 tasses dans le panier, aux prix de départ, saisissez `MOITIE`. Il retire 53 €, plus que l'offre : c'est lui qui s'applique, et le total passe à 53 €.

## À retenir

- Une règle va d'abord à l'objet qui possède les données. Un service de domaine prend ce qui reste.
- Un calcul rend aussi sa raison, si la personne doit la comprendre.
- Un panier suit les prix, une commande les fige.

[Suite : les événements](06-les-evenements.md)
