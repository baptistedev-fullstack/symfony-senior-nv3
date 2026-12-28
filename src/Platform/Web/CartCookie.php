<?php

namespace App\Platform\Web;

use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Le seul souvenir que le navigateur garde : l'identifiant de son panier. Ici, et non dans le Panier : la Commande
 * doit aussi l'effacer.
 */
final readonly class CartCookie
{
    private const NAME = 'cart';
    private const LIFETIME = '+30 days';

    public function __construct(private ClockInterface $clock)
    {
    }

    /**
     * Un UUID v4 en minuscules : tout autre texte ne doit pas atteindre la base.
     */
    public static function isId(string $text): bool
    {
        return 1 === preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $text);
    }

    /**
     * Une valeur d'une autre forme vaut une absence de cookie.
     */
    public function read(Request $request): ?string
    {
        // Par all() : get() répond par une erreur 400 à un cookie envoyé en tableau.
        $value = $request->cookies->all()[self::NAME] ?? null;

        return \is_string($value) && self::isId($value) ? $value : null;
    }

    public function write(Response $response, Request $request, string $cartId): void
    {
        $response->headers->setCookie(Cookie::create(
            self::NAME,
            $cartId,
            $this->clock->now()->modify(self::LIFETIME),
            secure: $request->isSecure(),
            httpOnly: true,
            sameSite: Cookie::SAMESITE_LAX,
        ));
    }

    public function forget(Response $response, Request $request): void
    {
        $response->headers->clearCookie(self::NAME, secure: $request->isSecure(), httpOnly: true, sameSite: Cookie::SAMESITE_LAX);
    }
}
