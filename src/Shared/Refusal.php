<?php

namespace App\Shared;

/**
 * Une règle métier dit non. Aucun message : chaque entrée (web, console) traduit la classe.
 */
abstract class Refusal extends \DomainException
{
}
