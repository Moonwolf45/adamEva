<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\SeoData;
use App\Repository\BannerRepository;
use App\Repository\WidgetProductRepository;
use App\Service\BreadcrumbsService;
use Psr\Cache\InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class DefaultController extends AbstractController
{
    /**
     * @throws InvalidArgumentException
     */
    #[Route('/', name: 'app_index')]
    public function index(
        BannerRepository $bannerRepository,
        WidgetProductRepository $widgetProductRepository,
        BreadcrumbsService $breadcrumbs
    ): Response {
        $breadcrumbs->add('Главная');

        return $this->render('default/index.html.twig', [
            'banners' => $bannerRepository->homeBanners(),
            'newProducts' => $widgetProductRepository->homeNew(),
            'bestsellerProducts' => $widgetProductRepository->homeBestsellers(),
            'promoProducts' => $widgetProductRepository->homePromos(),
            'seo' => new SeoData(
                title: 'Адам & Ева — интернет-магазин одежды',
                description: 'Красивая одежда для Адама и Евы. Быстрая доставка.',
            ),
        ]);
    }

    /**
     * @throws InvalidArgumentException
     */
    #[Route('/faq', name: 'app_faq')]
    public function faq(
        BannerRepository $bannerRepository,
    ): Response {
        return $this->render('default/faq.html.twig', [
            'banners' => $bannerRepository->homeBanners(),
            'seo' => new SeoData(
                title: 'Адам & Ева — интернет-магазин одежды',
                description: 'Красивая одежда для Адама и Евы. Быстрая доставка.',
            ),
        ]);
    }
}
