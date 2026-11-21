<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Dto\Admin\VisitorFilter;
use App\Service\Admin\VisitorService;
use App\Service\BreadcrumbsService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Визиты только для чтения: создаёт их VisitorTrackingSubscriber,
 * админка не изменяет и не удаляет записи.
 */
#[Route('/admin/visitors')]
final class VisitorsController extends AbstractController
{
    private const int PER_PAGE = 20;

    #[Route('/', name: 'admin_visitors_index', defaults: ['page' => 1])]
    #[Route('/page/{page}', name: 'admin_visitors_paginated_index', requirements: ['page' => '\d+'])]
    public function index(
        Request $request,
        int $page,
        VisitorService $service,
        BreadcrumbsService $breadcrumbs,
    ): Response {
        $breadcrumbs
            ->addRoute('Главная', 'admin_default_index')
            ->add('Визиты');

        $filter = VisitorFilter::fromRequest($request);
        $page = max(1, $page);

        $result = $service->list($page, self::PER_PAGE, $filter);

        if ($result->maxPages > 0 && $page > $result->maxPages) {
            throw $this->createNotFoundException('Страница не найдена');
        }

        return $this->render('admin/visitors/index.html.twig', [
            'visitors' => $result->items,
            'total' => $result->total,
            'currentPage' => $result->page,
            'maxPages' => $result->maxPages,
            'perPage' => $result->limit,
            'filter' => $filter,
        ]);
    }
}
