<?php

namespace App\Cart\Infrastructure\Web;

use App\Cart\Application\FillCart;
use App\Cart\Application\Offers;
use App\Cart\Application\ViewCart;
use App\Platform\Formats;
use App\Platform\RefusalMessages;
use App\Platform\Web\CartCookie;
use App\Platform\Web\PostedForm;
use App\Shared\Refusal;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * Chaque envoi réussi redirige vers le panier ; un refus réaffiche le panier, avec la raison.
 */
final class CartController extends AbstractController
{
    private const UNVERIFIED = 'Cet envoi n\'a pas pu être vérifié, et rien n\'a changé. Repartez du lien « %s », puis recommencez.';

    public function __construct(
        private readonly FillCart $fillCart,
        private readonly ViewCart $viewCart,
        private readonly Offers $offers,
        private readonly CartCookie $cookie,
        private readonly RefusalMessages $messages,
    ) {
    }

    #[Route('/panier', name: 'app_cart', methods: ['GET'])]
    public function show(Request $request): Response
    {
        return $this->page($this->cartId($request));
    }

    #[Route('/panier/ajouter', name: 'app_cart_add', methods: ['POST'])]
    public function add(Request $request): Response
    {
        $existing = $this->cartId($request);
        // Un panier naît au premier ajout, sous un identifiant que le serveur choisit.
        $cartId = $existing ?? Uuid::v4()->toRfc4122();
        $ref = self::ref($request);
        // Aucun champ à désigner : la quantité refusée est celle du formulaire d'ajout, absent de la page du panier.
        $response = $this->apply($request, $existing, fn () => $this->fillCart->add($cartId, $ref, self::quantity($request)), added: $ref);
        if ($response->isRedirection()) {
            $this->cookie->write($response, $request, $cartId);
        }

        return $response;
    }

    #[Route('/panier/changer', name: 'app_cart_change', methods: ['POST'])]
    public function change(Request $request): Response
    {
        return $this->update(
            $request,
            fn (string $cartId) => $this->fillCart->change($cartId, self::ref($request), self::quantity($request)),
            'quantity-'.self::ref($request),
        );
    }

    #[Route('/panier/retirer', name: 'app_cart_remove', methods: ['POST'])]
    public function remove(Request $request): Response
    {
        return $this->update($request, fn (string $cartId) => $this->fillCart->remove($cartId, self::ref($request)));
    }

    #[Route('/panier/code', name: 'app_cart_code', methods: ['POST'])]
    public function useCode(Request $request): Response
    {
        return $this->update($request, fn (string $cartId) => $this->fillCart->useCode($cartId, PostedForm::field($request, 'code')), 'code');
    }

    #[Route('/panier/code/retirer', name: 'app_cart_code_drop', methods: ['POST'])]
    public function dropCode(Request $request): Response
    {
        return $this->update($request, fn (string $cartId) => $this->fillCart->dropCode($cartId));
    }

    /**
     * Sans panier, il n'y a rien à changer : on n'en crée pas pour autant.
     *
     * @param \Closure(string): void $change
     */
    private function update(Request $request, \Closure $change, ?string $field = null): Response
    {
        $cartId = $this->cartId($request);
        if (null === $cartId) {
            return $this->redirectToRoute('app_cart', status: Response::HTTP_SEE_OTHER);
        }

        return $this->apply($request, $cartId, static fn () => $change($cartId), $field);
    }

    /**
     * @param \Closure(): void $change
     * @param ?string          $field  celui auquel relier le message d'un refus
     * @param ?string          $added  la référence du produit, pour un ajout seulement
     */
    private function apply(Request $request, ?string $cartId, \Closure $change, ?string $field = null, ?string $added = null): Response
    {
        if (!$this->isCsrfTokenValid('submit', PostedForm::field($request, '_token'))) {
            // Le lien mène à la page du formulaire envoyé.
            return $this->page($cartId, \sprintf(self::UNVERIFIED, null === $added ? 'Panier' : 'Produits'));
        }
        try {
            $change();
        } catch (Refusal $refusal) {
            // Ce qui a été tapé est réaffiché : nettoyé, car Twig refuse ce qui n'est pas de l'UTF-8.
            $typed = mb_scrub(PostedForm::field($request, 'code' === $field ? 'code' : 'quantity'));

            $message = $this->messages->for($refusal);

            return $this->page($cartId, null === $added ? $message : $this->nothingAdded($added).' '.$message, $field, $typed);
        }

        return $this->redirectToRoute('app_cart', status: Response::HTTP_SEE_OTHER);
    }

    private function nothingAdded(string $ref): string
    {
        $offer = $this->offers->of([$ref])[$ref] ?? null;

        return null === $offer ? 'Rien n\'a été ajouté.' : "Rien n'a été ajouté pour « {$offer->name} ».";
    }

    /** Le panier du cookie, s'il existe. */
    private function cartId(Request $request): ?string
    {
        $cartId = $this->cookie->read($request);

        return null !== $cartId && null !== $this->viewCart->find($cartId) ? $cartId : null;
    }

    private function page(?string $cartId, ?string $error = null, ?string $field = null, string $typed = ''): Response
    {
        $response = $this->render('cart/cart.html.twig', [
            'cartId' => $cartId,
            'quote' => null === $cartId ? null : ($this->viewCart)($cartId),
            'error' => $error,
            'field' => $field,
            'typed' => $typed,
        ], new Response(status: null === $error ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
        // #[Cache] ignorerait les réponses 422. La page porte l'identifiant du panier.
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    private static function ref(Request $request): string
    {
        $ref = PostedForm::field($request, 'ref');

        return 1 === preg_match(Formats::REF, $ref) ? $ref : '';
    }

    /** Ce qui n'est pas un petit nombre devient 0, que le métier refuse. */
    private static function quantity(Request $request): int
    {
        $typed = PostedForm::field($request, 'quantity');

        return 1 === preg_match('/^\d{1,2}$/D', $typed) ? (int) $typed : 0;
    }
}
