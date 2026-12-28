<?php

namespace App\Ordering\Application;

interface OrderReferences
{
    /** Un UUID v7. */
    public function id(): string;

    /** La référence donnée à la personne : la connaître suffit pour voir la commande. */
    public function reference(): string;
}
