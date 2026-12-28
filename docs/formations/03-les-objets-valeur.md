# 3. Les objets valeur

Que vaut `10` ? Des centimes, des euros, un pourcentage, un nombre de tasses ? Un `int` ne le dit pas. Un **objet valeur** (*value object*) le dit, et refuse ce qui n'a pas de sens.

## Trois propriétés

Voici [Quantity](../../src/Cart/Domain/Quantity.php), le nombre d'exemplaires d'un produit dans un panier :

```php
final readonly class Quantity
{
    public const MAX = 10;

    private function __construct(public int $value)
    {
    }

    public static function of(int $value): self
    {
        if ($value < 1 || $value > self::MAX) {
            throw new InvalidQuantity();
        }

        return new self($value);
    }
}
```

1. **Il est toujours valide.** Le constructeur est privé : il faut passer par `of()`, donc par la règle. Une méthode qui reçoit une `Quantity` n'a rien à vérifier.
2. **Il ne change pas.** `readonly` l'interdit. Pour une autre valeur, on crée un autre objet.
3. **Il se compare par sa valeur.** Deux montants de 8 € sont le même montant. Deux commandes de 8 €, elles, restent deux commandes : ce sont des agrégats ([fiche 4](04-les-agregats.md)).

## Compter en centimes

Un ordinateur garde `19.99` sous une forme approchée. En PHP, `(int) (19.99 * 100)` vaut `1998` : un centime a disparu.

[Money](../../src/Shared/Money.php) évite le problème : il ne connaît que des centimes entiers. Additionner, soustraire et multiplier par un nombre d'exemplaires tombent juste. Il refuse aussi un montant négatif. Une remise plus forte que le total lance donc une erreur, au lieu de donner de l'argent.

La saisie suit la même idée : [Formats](../../src/Platform/Formats.php) lit « 12,50 » comme du texte et en tire 1 250 centimes, sans passer par un nombre à virgule.

## `BcMath\Number` pour les pourcentages

Un pourcentage ne tient pas toujours en entier : 7,5 % existe. `BcMath\Number`, arrivé avec PHP 8.4, calcule avec des décimales **exactes**, et accepte les opérateurs habituels `*`, `/` et `<`. [Percentage](../../src/Cart/Domain/Percentage.php) s'en sert :

```php
public function discountOn(Money $amount): Money
{
    $cents = ($this->value * $amount->cents / 100)->round(0, \RoundingMode::HalfAwayFromZero);

    return Money::ofCents((int) (string) $cents);
}
```

Trois décisions sont dans ces deux instructions :

- **On arrondit une seule fois**, à la fin, sur le total. Arrondir chaque ligne donnerait parfois un centime de différence.
- **Le demi-centime va vers le haut.** 10 % de 19,95 € font 1,995 €, donc 2,00 €. C'est un choix du métier, écrit et testé dans [PercentageTest](../../tests/Cart/Domain/PercentageTest.php).
- **Le résultat redevient un `Money`.** `Number` ne sort pas du calcul.

Le domaine n'a pas le droit d'utiliser une bibliothèque. `BcMath\Number` est permis, car c'est une extension de PHP : [deptrac.yaml](../../deptrac.yaml) la range dans sa propre couche.

### Deux pièges

- `new Number('')` vaut 0, sans erreur. `new Number('abc')` lance une `ValueError`. [AddPromotionCommand](../../src/Cart/Infrastructure/Console/AddPromotionCommand.php) contrôle donc la forme du texte **avant** de le convertir.
- La même commande utilise une nouveauté de Symfony 8.2 : la contrainte `Range` compare un `Number` sans passer par un nombre à virgule. C'est une première barrière, à l'entrée. Le domaine revérifie : c'est lui qui fait foi.

## Quand s'en passer

Chaque objet valeur est une classe de plus, à créer à l'entrée et à défaire en base. Le projet n'en fait pas partout :

- **la référence d'un produit** reste une chaîne, contrôlée par `Product` à sa création ;
- **la version d'un panier** reste un `int` ;
- **la quantité d'une ligne de commande** reste un `int`, contrôlé par [OrderLine](../../src/Ordering/Domain/OrderLine.php).

Un objet valeur vaut son prix quand la valeur a une règle, ou qu'on risque de la confondre avec une autre. Sinon, un type simple suffit.

## À essayer

Dans le [terminal de développement](index.md#deux-terminaux), le centime perdu puis le calcul exact :

```bash
docker compose run --rm app php -r 'var_dump((int) (19.99 * 100));'
docker compose run --rm app php -r 'echo new BcMath\Number("19.99") * 100, "\n";'
```

La première affiche `int(1998)`, la seconde `1999.00`.

## À retenir

- Un objet valeur est valide dès sa création, ne change pas et se compare par sa valeur.
- L'argent se compte en entiers. Une décimale exacte sert le temps d'un calcul.
- Un arrondi est une règle du métier : un seul endroit, un seul moment, un test.

[Suite : les agrégats](04-les-agregats.md)
