<?php

namespace App\Ordering\Domain;

/**
 * Le stock dit le contraire de ce qu'il a déjà dit : ce n'est pas un refus à montrer, c'est une anomalie à examiner.
 */
final class ContradictoryAnswer extends \DomainException
{
}
