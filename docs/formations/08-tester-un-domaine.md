# 8. Tester un domaine

Un domaine sans framework se teste vite. C'est le meilleur retour sur l'effort des fiches précédentes. Mais un domaine juste ne suffit pas : il faut aussi prouver que la base, la file et les verrous tiennent leurs promesses.

Les commandes de cette fiche se lancent dans le [terminal de développement](index.md#deux-terminaux).

## Trois étages

| Étage | Dossiers | Ce qui tourne |
|---|---|---|
| Les règles | `tests/*/Domain/` | Des objets PHP, rien d'autre |
| Les cas d'usage | `tests/*/Application/` | Les mêmes, avec des ports en mémoire |
| Le reste | `tests/Contract/`, `tests/Persistence/`, `tests/Messaging/`, `tests/Web/`… | Symfony, PostgreSQL, parfois de vrais processus |

```bash
docker compose run --rm app composer test:domaine
```

Cette suite couvre les deux premiers étages en une à deux secondes sur un Mac, démarrage du conteneur non compris. On peut la lancer à chaque modification.

**Est-ce vraiment sans framework ?** [NoFrameworkLoadedTest](../../tests/Isolation/NoFrameworkLoadedTest.php) charge tout le domaine et les cas d'usage, puis cherche une classe de Symfony ou de Doctrine en mémoire. Il n'en faut aucune.

## Des ports en mémoire, qui ne mentent pas

Les cas d'usage parlent à des ports, comme [Carts](../../src/Cart/Application/Carts.php). En test, un tableau remplace la base : [InMemoryCarts](../../tests/Support/Memory/InMemoryCarts.php).

Le risque est connu : la doublure est plus gentille que la vraie base, et les tests passent sur une illusion. La parade est le **test de contrat**. Les mêmes tests, écrits dans [CartsContract](../../tests/Contract/CartsContract.php), s'appliquent aux deux versions : [en mémoire](../../tests/Contract/InMemoryCartsTest.php) et [avec PostgreSQL](../../tests/Contract/DoctrineCartsTest.php).

```php
final class InMemoryCartsTest extends TestCase
{
    use CartsContract;
```

[InMemoryTransaction](../../tests/Support/Memory/InMemoryTransaction.php) va plus loin : elle refuse une écriture faite hors transaction, et note l'ordre des étapes. Un cas d'usage qui oublierait sa transaction échoue donc dès l'étage rapide.

## Des gestes au hasard

Un test ordinaire vérifie les cas auxquels on a pensé. [RandomCartTest](../../tests/Cart/Domain/RandomCartTest.php) fait autre chose : il ajoute, change et retire au hasard, 500 suites de 30 gestes, et vérifie les invariants après chacun. « Jamais plus de 20 produits, jamais plus de 10 exemplaires, un total juste. » [RandomOrderTest](../../tests/Ordering/Domain/RandomOrderTest.php) fait de même avec une commande.

Un test au hasard qui échoue une fois sur mille ne sert à rien si l'on ne peut pas le rejouer. Le message d'échec donne donc la **graine** (*seed*), le nombre qui a produit la suite :

```bash
docker compose run --rm -e SEED=1234 app composer test:domaine
```

La même graine redonne les mêmes gestes.

## La vraie base, la vraie file

Un tableau en mémoire ne prouve rien sur les verrous. [LastItemRaceTest](../../tests/Messaging/LastItemRaceTest.php) lance donc de **vrais workers**, chacun dans son processus :

1. le test verrouille lui-même la dernière tasse ;
2. il démarre deux workers, avec deux commandes pour cette tasse ;
3. il attend que PostgreSQL les montre **tous les deux bloqués** ;
4. il rend le verrou, puis compte : une commande confirmée, une refusée.

L'étape 3 fait toute la valeur du test. Une pause d'une seconde passerait aussi, le plus souvent, y compris quand rien n'est en concurrence. Ici, la rencontre est prouvée.

[FailureTest](../../tests/Messaging/FailureTest.php) provoque une panne après chaque étape. Il vérifie deux choses : tout était écrit au moment de la panne, et rien ne reste après. Sans la première, un test vide réussirait.

## La mutation

La couverture dit qu'une ligne a été **exécutée**, pas qu'elle a été **vérifiée**. Infection modifie le code, par exemple `<` en `<=`, et relance les tests. Si aucun n'échoue, cette règle n'était sans doute gardée par personne.

```bash
docker compose run --rm app composer mutation
```

Le seuil est de 80 % de modifications détectées, dans [domaine.json5](../../infection/domaine.json5) pour les règles et dans [infection.json5](../../infection/infection.json5) avec les cas d'usage. Les règles ont leur propre mesure : sinon, de bons tests de cas d'usage pourraient cacher un domaine mal testé.

## La carte et les mots

Deux familles de tests ne regardent pas ce que fait le code, mais sa forme :

- [tests/Architecture/](../arborescence.md#tests--les-preuves) : chaque classe a sa couche, chaque refus a son texte, une page passe par un cas d'usage, aucun contexte ne nomme la table ou le gabarit d'un autre ;
- [tests/Docs/](../arborescence.md#tests--les-preuves) : le glossaire, la carte et les extraits de ces fiches correspondent au code.

## Ce que ces tests ne prouvent pas

- **Que les règles sont les bonnes.** Un test vérifie ce qu'on a compris du métier. Seule une personne du métier peut dire si c'est juste.
- **La tenue sous une vraie charge.** [verifier-charge.sh](../../tests/verifier-charge.sh) envoie 50 commandes dans la même seconde. Il prouve qu'on ne vend pas trop, pas qu'on tient mille visiteurs.

## À essayer

Dans `src/Cart/Domain/Pricing.php`, remplacez `$offerGain->cents > 0 && !$offerGain->isLessThan($codeGain)` par `$codeGain->isLessThan($offerGain)`. L'offre ne gagne plus à égalité. Puis :

```bash
docker compose run --rm app composer test:domaine
git restore src
```

Un test échoue : la règle de l'égalité était bien gardée.

## À retenir

- Les règles se testent sans framework, en quelques secondes.
- Une doublure en mémoire se vérifie avec les mêmes tests que la vraie.
- Une course se prouve en montrant l'attente, pas avec une pause.
- La couverture montre ce qui est exécuté, la mutation ce qui est vérifié.

[Suite : défendre ce choix](09-defendre-ce-choix.md)
