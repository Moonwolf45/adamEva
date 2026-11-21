<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Category;
use App\Repository\BannerRepository;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Cache\InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Страница категории витрины: баннеры категории + место под список товаров.
 */
final class CategoryController extends AbstractController
{
    /**
     * @throws InvalidArgumentException
     */
    #[Route('/category/{slug}', name: 'app_category_show', methods: ['GET'])]
    public function show(string $slug, ManagerRegistry $registry, BannerRepository $bannerRepository): Response
    {
        $category = $registry->getRepository(Category::class)->findOneBy([
            'slug' => $slug,
            'status' => true,
        ]);

        if (null === $category) {
            throw new NotFoundHttpException('Категория не найдена');
        }

        return $this->render('category/show.html.twig', [
            'category' => $category,
            // Активные баннеры этой категории (кэш, тег bannersActive).
            'banners' => $bannerRepository->categoryBanners((int) $category->getId()),
        ]);
    }
}
