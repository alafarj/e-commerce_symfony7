<?php

namespace App\Controller;

use App\Entity\Product;
use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class CartController extends AbstractController
{
    #[Route('/cart', name: 'app_cart_index', methods: ['GET'])]
    public function index(
        Request $request,
        ProductRepository $productRepository,
        CategoryRepository $categoryRepository
    ): Response {
        $session = $request->getSession();
        $storedCart = $session->get('cart', []);
        $products = $storedCart === []
            ? []
            : $productRepository->findBy(['id' => array_map('intval', array_keys($storedCart))]);

        $items = [];
        $cart = [];
        $total = 0;
        $cartWasAdjusted = false;

        foreach ($products as $product) {
            $productId = $product->getId();
            $quantity = (int) ($storedCart[$productId] ?? 0);
            $stock = $product->getStock() ?? 0;

            if ($quantity < 1 || $stock < 1) {
                $cartWasAdjusted = true;
                continue;
            }

            if ($quantity > $stock) {
                $quantity = $stock;
                $cartWasAdjusted = true;
            }

            $cart[$productId] = $quantity;
            $subtotal = $product->getPrice() * $quantity;
            $items[] = [
                'product' => $product,
                'quantity' => $quantity,
                'subtotal' => $subtotal,
            ];
            $total += $subtotal;
        }

        if (count($cart) !== count($storedCart) || $cartWasAdjusted) {
            $session->set('cart', $cart);
            $this->addFlash('info', 'Le panier a été ajusté selon les produits et les stocks disponibles.');
        }

        return $this->render('cart/index.html.twig', [
            'items' => $items,
            'total' => $total,
            'categories' => $categoryRepository->findAll(),
        ]);
    }

    #[Route('/cart/add/{id}', name: 'app_cart_add', methods: ['POST'])]
    public function add(Product $product, Request $request): Response
    {
        if (!$this->isGranted('ROLE_USER')) {
            if ($request->isXmlHttpRequest()) {
                return $this->json(['message' => 'Connectez-vous pour ajouter un produit au panier.'], Response::HTTP_UNAUTHORIZED);
            }

            return $this->redirectToRoute('app_login');
        }

        if (!$this->isCsrfTokenValid('cart_add_'.$product->getId(), $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $stock = $product->getStock() ?? 0;
        if ($stock < 1) {
            $message = 'Ce produit est en rupture de stock.';
            if ($request->isXmlHttpRequest()) {
                return $this->json(['message' => $message], Response::HTTP_CONFLICT);
            }

            $this->addFlash('danger', $message);
            return $this->redirectToRoute('app_cart_index');
        }

        $cart = $request->getSession()->get('cart', []);
        $quantity = (int) ($cart[$product->getId()] ?? 0);

        if ($quantity >= $stock) {
            $message = 'La quantité maximale disponible est déjà dans votre panier.';
            if ($request->isXmlHttpRequest()) {
                return $this->json(['message' => $message], Response::HTTP_CONFLICT);
            }

            $this->addFlash('info', $message);
        } else {
            $cart[$product->getId()] = $quantity + 1;
            $request->getSession()->set('cart', $cart);
            $message = sprintf('%s a été ajouté au panier.', $product->getName());

            if ($request->isXmlHttpRequest()) {
                return $this->json(['message' => $message]);
            }

            $this->addFlash('cart_added', $message);
            return $this->redirectToShoppingPage($request);
        }

        return $this->redirectToRoute('app_cart_index');
    }

    #[Route('/cart/remove/{id}', name: 'app_cart_remove', methods: ['POST'])]
    public function remove(Product $product, Request $request): Response
    {
        if (!$this->isCsrfTokenValid('cart_remove_'.$product->getId(), $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $cart = $request->getSession()->get('cart', []);
        unset($cart[$product->getId()]);
        $request->getSession()->set('cart', $cart);
        $this->addFlash('success', 'Le produit a été supprimé du panier.');

        return $this->redirectToRoute('app_cart_index');
    }

    #[Route('/cart/clear', name: 'app_cart_clear', methods: ['POST'])]
    public function clear(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('cart_clear', $request->getPayload()->getString('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $request->getSession()->remove('cart');
        $this->addFlash('success', 'Votre panier a été vidé.');

        return $this->redirectToRoute('app_cart_index');
    }

    private function redirectToShoppingPage(Request $request): Response
    {
        $returnTo = $request->getPayload()->getString('_return_to');
        $origin = $request->getSchemeAndHttpHost();

        if (
            !str_starts_with($returnTo, $origin.'/')
            || str_contains($returnTo, '\\')
            || strpbrk($returnTo, "\r\n") !== false
        ) {
            return $this->redirectToRoute('app_cart_index');
        }

        $path = parse_url($returnTo, PHP_URL_PATH);
        $isShoppingPage = $path === '/'
            || $path === '/recherche'
            || (is_string($path) && preg_match('#^/home/product/[0-9]+/show$#D', $path) === 1)
            || (is_string($path) && preg_match('#^/home/product/subcategory/[0-9]+/filtrer$#D', $path) === 1);

        return $isShoppingPage
            ? $this->redirect(substr($returnTo, strlen($origin)))
            : $this->redirectToRoute('app_cart_index');
    }
}
