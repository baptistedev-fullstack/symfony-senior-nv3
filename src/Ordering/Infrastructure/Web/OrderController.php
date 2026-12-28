<?php

namespace App\Ordering\Infrastructure\Web;

use App\Ordering\Application\CancelOrder;
use App\Ordering\Application\CartsToOrder;
use App\Ordering\Application\PlaceOrder;
use App\Ordering\Application\Refusal\CartChanged;
use App\Ordering\Application\Refusal\OrderNotFound;
use App\Ordering\Application\ViewOrder;
use App\Ordering\Domain\Order;
use App\Ordering\Domain\Refusal\NothingToOrder;
use App\Ordering\Infrastructure\RandomOrderReferences;
use App\Platform\RefusalMessages;
use App\Platform\Web\CartCookie;
use App\Platform\Web\PostedForm;
use App\Shared\Refusal;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class OrderController extends AbstractController
{
    private const NUMBER = '/^\d{1,9}$/D';
    private const NOT_PLACED = 'Cet envoi n\'a pas pu être vérifié : rien n\'est commandé. Retournez au panier, puis commandez depuis cette page.';
    private const NOT_CANCELLED = 'Cet envoi n\'a pas pu être vérifié : la commande n\'est pas annulée. Rouvrez-la par le lien ci-dessous, puis recommencez.';
    private const STALE_PAGE = 'Cette page n\'est plus à jour. Retournez au panier, puis commandez de nouveau.';

    public function __construct(
        private readonly PlaceOrder $placeOrder,
        private readonly ViewOrder $viewOrder,
        private readonly CancelOrder $cancelOrder,
        private readonly CartsToOrder $carts,
        private readonly CartCookie $cookie,
        private readonly RefusalMessages $messages,
        private readonly ClockInterface $clock,
    ) {
    }

    /**
     * Le formulaire porte ce que la personne a vu : le panier, sa version et le total.
     */
    #[Route('/commander', name: 'app_order_place', methods: ['POST'])]
    public function place(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('submit', PostedForm::field($request, '_token'))) {
            return $this->impossible(self::NOT_PLACED);
        }
        $cartId = PostedForm::field($request, 'cart');
        $version = PostedForm::field($request, 'version');
        $total = PostedForm::field($request, 'total');
        if (!CartCookie::isId($cartId) || 1 !== preg_match(self::NUMBER, $version) || 1 !== preg_match(self::NUMBER, $total)) {
            return $this->impossible(self::STALE_PAGE);
        }

        try {
            $order = ($this->placeOrder)($cartId, (int) $version, (int) $total);
        } catch (CartChanged $changed) {
            return $this->review($cartId, $changed);
        } catch (Refusal $refusal) {
            return $this->impossible($this->messages->for($refusal));
        }

        $response = $this->redirectToRoute('app_order', ['reference' => $order->reference], Response::HTTP_SEE_OTHER);
        // Une ancienne page renvoyée ne doit pas faire oublier le panier commencé depuis.
        if ($this->cookie->read($request) === $order->cartId) {
            $this->cookie->forget($response, $request);
        }

        return $response;
    }

    #[Route('/commande/{reference}', name: 'app_order', requirements: ['reference' => RandomOrderReferences::PATTERN], methods: ['GET'])]
    public function show(string $reference): Response
    {
        return $this->orderPage($this->find($reference));
    }

    #[Route('/commande/{reference}/annuler', name: 'app_order_cancel', requirements: ['reference' => RandomOrderReferences::PATTERN], methods: ['POST'])]
    public function cancel(Request $request, string $reference): Response
    {
        $order = $this->find($reference);
        if (!$this->isCsrfTokenValid('submit', PostedForm::field($request, '_token'))) {
            return $this->orderPage($order, self::NOT_CANCELLED, Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            ($this->cancelOrder)($reference);
        } catch (Refusal $refusal) {
            // Relue : elle a pu changer entre-temps.
            return $this->orderPage($this->find($reference), $this->messages->for($refusal), Response::HTTP_CONFLICT);
        }

        return $this->redirectToRoute('app_order', ['reference' => $reference], Response::HTTP_SEE_OTHER);
    }

    private function find(string $reference): Order
    {
        try {
            return ($this->viewOrder)($reference);
        } catch (OrderNotFound $notFound) {
            throw $this->createNotFoundException(previous: $notFound);
        }
    }

    private function orderPage(Order $order, ?string $error = null, int $status = Response::HTTP_OK): Response
    {
        return $this->respond('ordering/order.html.twig', [
            'order' => $order,
            'cancellable' => $order->canBeCancelled($this->clock->now()),
            'error' => $error,
        ], $status);
    }

    /**
     * Le panier relu : la personne voit ce qu'elle commanderait maintenant.
     */
    private function review(string $cartId, CartChanged $changed): Response
    {
        $cart = $this->carts->find($cartId);
        if (null === $cart || [] === $cart->lines) {
            return $this->impossible($this->messages->for(new NothingToOrder()));
        }

        return $this->respond('ordering/review.html.twig', [
            'cartId' => $cartId,
            'cart' => $cart,
            'error' => $this->messages->for($changed),
        ], Response::HTTP_CONFLICT);
    }

    private function impossible(string $error): Response
    {
        return $this->respond('ordering/impossible.html.twig', ['error' => $error], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * La référence et le panier ne doivent rester ni dans un cache, ni dans un moteur de recherche, ni dans le
     * « Referer » envoyé ailleurs.
     *
     * @param array<string, mixed> $parameters
     */
    private function respond(string $template, array $parameters, int $status): Response
    {
        $response = $this->render($template, $parameters, new Response(status: $status));
        $response->headers->add([
            'Cache-Control' => 'no-store',
            'X-Robots-Tag' => 'noindex',
            // Et non « no-referrer » : l'en-tête Origin serait nul, et la protection CSRF refuserait « Annuler ».
            'Referrer-Policy' => 'same-origin',
        ]);

        return $response;
    }
}
