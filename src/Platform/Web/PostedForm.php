<?php

namespace App\Platform\Web;

use Symfony\Component\HttpFoundation\Request;

/**
 * Les champs d'un formulaire envoyé, qu'on ne croit pas sur parole.
 */
final class PostedForm
{
    public const UNVERIFIED = 'Cet envoi n\'a pas pu être vérifié. Rechargez la page, puis recommencez.';

    /**
     * Un champ absent ou envoyé en tableau se lit comme un champ vide.
     */
    public static function field(Request $request, string $name): string
    {
        $value = $request->request->all()[$name] ?? null;

        return \is_string($value) ? $value : '';
    }
}
