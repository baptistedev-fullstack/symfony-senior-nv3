<?php

namespace App\Shared;

/**
 * Tout ou rien : ce que le travail écrit ou publie est gardé ensemble, et ses verrous tiennent jusqu'à la fin.
 *
 * Dans une autre transaction, une exception n'annule que cette part. Si l'extérieure continue après ce refus, elle doit
 * recharger ses entités : celles d'avant ne sont plus suivies, et leurs changements ne seraient pas enregistrés.
 * Mais si le travail a caché une erreur SQL, tout peut être annulé, avec une erreur.
 */
interface Transaction
{
    /**
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function run(callable $work): mixed;
}
