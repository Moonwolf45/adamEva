<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\BannerRepository;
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
    public function index(BannerRepository $bannerRepository): Response
    {
        return $this->render('default/index.html.twig', [
            // Активные баннеры главной страницы (кэш, тег bannersActive).
            'banners' => $bannerRepository->homeBanners(),
        ]);
    }
}
