<?php

namespace App\Catalog\Infrastructure\Web;

use App\Catalog\Application\ListProducts;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ProductController extends AbstractController
{
    public function __construct(private readonly ListProducts $listProducts)
    {
    }

    #[Route('/', name: 'app_products', methods: ['GET'])]
    public function list(): Response
    {
        return $this->render('catalog/products.html.twig', ['products' => ($this->listProducts)()]);
    }
}
