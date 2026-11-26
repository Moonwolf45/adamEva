<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\SeoData;
use App\Repository\ProductRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Страница товара витрины: карточка товара по slug.
 */
final class ProductController extends AbstractController
{
    #[Route('/product/{slug}', name: 'app_product_show', methods: ['GET'])]
    public function show(string $slug, ProductRepository $productRepository): Response
    {
        $product = $productRepository->findActiveBySlug($slug);

        if (null === $product) {
            throw new NotFoundHttpException('Товар не найден');
        }

        return $this->render('products/show.html.twig', [
            'product' => $product,
            // SEO из данных товара; canonical — текущий URL запроса.
            'seo' => SeoData::fromProduct(
                title: (string) $product->getTitle(),
                metaDescription: $product->getMetaDescription(),
                metaKeywords: $product->getMetaKeywords(),
                image: $product->getImage(),
                priceCents: $product->getPrice(),
                inStock: $product->isStatus(),
            ),
        ]);
    }
}
