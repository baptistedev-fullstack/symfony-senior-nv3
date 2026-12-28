<?php

namespace App\Ordering\Domain;

/**
 * Des données qui ne forment pas une commande : une erreur du code ou de la base, jamais de la personne.
 */
final class CorruptedOrder extends \DomainException
{
}
