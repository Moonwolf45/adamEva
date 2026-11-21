<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class FaviconController extends AbstractController
{
    #[Route('/manifest.json', name: 'app_manifest')]
    public function manifest(): Response
    {
        $response = $this->render('favicon/manifest.json.twig');
        $response->headers->set('Content-Type', 'application/manifest+json; charset=utf-8');

        $response->setPublic();
        $response->setMaxAge(86400);

        return $response;
    }
}
