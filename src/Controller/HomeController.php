<?php

namespace App\Controller;

use App\Repository\ProductRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use App\Entity\Product;
use App\Repository\CategoryRepository;
use App\Repository\SubCategoryRepository;

final class HomeController extends AbstractController
{
    private const PRODUCTS_PER_PAGE = 8;

    #[Route('/', name: 'app_home', methods: ['GET'])]
    public function index(Request $request, ProductRepository $productRepository, CategoryRepository $categoryRepository): Response
    {
        $totalProducts = $productRepository->count([]);
        $totalPages = max(1, (int) ceil($totalProducts / self::PRODUCTS_PER_PAGE));
        $currentPage = min(max(1, $request->query->getInt('page', 1)), $totalPages);

        return $this->render('home/index.html.twig', [
            'products' => $productRepository->findBy(
                [],
                ['id' => 'DESC'],
                self::PRODUCTS_PER_PAGE,
                ($currentPage - 1) * self::PRODUCTS_PER_PAGE
            ),
            'categories' => $categoryRepository->findAll(),
            'currentPage' => $currentPage,
            'totalPages' => $totalPages,
        ]);
    }

    #[Route('/recherche', name: 'app_product_search', methods: ['GET'])]
    public function search(
        Request $request,
        ProductRepository $productRepository,
        CategoryRepository $categoryRepository
    ): Response {
        $term = trim($request->query->getString('q'));
        $totalResults = $term === '' ? 0 : $productRepository->countBySearchTerm($term);
        $totalPages = max(1, (int) ceil($totalResults / self::PRODUCTS_PER_PAGE));
        $currentPage = min(max(1, $request->query->getInt('page', 1)), $totalPages);
        $products = $term === ''
            ? []
            : $productRepository->findSearchPage(
                $term,
                self::PRODUCTS_PER_PAGE,
                ($currentPage - 1) * self::PRODUCTS_PER_PAGE
            );

        return $this->render('home/search.html.twig', [
            'products' => $products,
            'categories' => $categoryRepository->findAll(),
            'searchTerm' => $term,
            'currentPage' => $currentPage,
            'totalPages' => $totalPages,
        ]);
    }

    #[Route('/home/product/{id}/show', name: 'app_home_product_show', methods: ['GET'])]
    public function show(Product $product, ProductRepository $productRepository, CategoryRepository $categoryRepository): Response
    {   
        $lastProducts = $productRepository->findBy([], ['id' => 'DESC'], 3);
        return $this->render('home/show.html.twig', [
            'product' => $product,
            'products' => $lastProducts,
            'categories' => $categoryRepository->findAll()
        ]);
    }


    //filtrage
    #[Route('/home/product/subcategory/{id}/filtrer', name: 'app_home_product_filtrer', methods: ['GET'])]
    public function filtrer(
        int $id,
        Request $request,
        ProductRepository $productRepository,
        SubCategoryRepository $subCategoryRepository,
        CategoryRepository $categoryRepository
    ): Response
    {
        $subCategory = $subCategoryRepository->find($id);
        if (!$subCategory) {
            throw $this->createNotFoundException('Sous-catégorie introuvable.');
        }

        $totalProducts = $productRepository->countBySubCategory($subCategory);
        $totalPages = max(1, (int) ceil($totalProducts / self::PRODUCTS_PER_PAGE));
        $currentPage = min(max(1, $request->query->getInt('page', 1)), $totalPages);

        return $this->render('home/filtrer.html.twig', [
            'products' => $productRepository->findPageBySubCategory(
                $subCategory,
                self::PRODUCTS_PER_PAGE,
                ($currentPage - 1) * self::PRODUCTS_PER_PAGE
            ),
            'categories' => $categoryRepository->findAll(),
            'subCategory' => $subCategory,
            'currentPage' => $currentPage,
            'totalPages' => $totalPages,
        ]);
    }
}
