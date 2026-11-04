<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Dto\Admin\DeliveryFilter;
use App\Entity\Delivery;
use App\Service\Admin\DeliveryService;
use App\Service\BreadcrumbsService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/deliveries')]
final class DeliveriesController extends AbstractController
{
    private const int PER_PAGE = 20;

    #[Route('/', name: 'admin_deliveries_index', defaults: ['page' => 1])]
    #[Route('/page/{page}', name: 'admin_deliveries_paginated_index', requirements: ['page' => '\d+'])]
    public function index(
        Request $request,
        int $page,
        DeliveryService $service,
        BreadcrumbsService $breadcrumbs,
    ): Response {
        $breadcrumbs
            ->addRoute('Главная', 'admin_default_index')
            ->add('Доставки');

        $filter = DeliveryFilter::fromRequest($request);
        $page = max(1, $page);

        $result = $service->list($page, self::PER_PAGE, $filter);

        if ($result->maxPages > 0 && $page > $result->maxPages) {
            throw $this->createNotFoundException('Страница не найдена');
        }

        return $this->render('admin/deliveries/index.html.twig', [
            'deliveries' => $result->items,
            'total' => $result->total,
            'currentPage' => $result->page,
            'maxPages' => $result->maxPages,
            'perPage' => $result->limit,
            'filter' => $filter,
        ]);
    }

    #[Route('/new', name: 'admin_deliveries_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        DeliveryService $service,
        BreadcrumbsService $breadcrumbs,
    ): Response {
        $breadcrumbs
            ->addRoute('Главная', 'admin_default_index')
            ->addRoute('Доставки', 'admin_deliveries_index')
            ->add('Создание доставки');

        $result = $service->create($request);

        if ($result->saved) {
            $this->addFlash('success', 'Доставка создана.');

            return $this->redirectToRoute('admin_deliveries_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/deliveries/new.html.twig', [
            'delivery' => $result->form->getData(),
            'form' => $result->form,
        ]);
    }

    #[Route('/{id}', name: 'admin_deliveries_show', methods: ['GET'])]
    public function show(
        Delivery $delivery,
        BreadcrumbsService $breadcrumbs,
    ): Response {
        $breadcrumbs
            ->addRoute('Главная', 'admin_default_index')
            ->addRoute('Доставки', 'admin_deliveries_index')
            ->add('Просмотр доставки ' . $delivery->getTitle());

        return $this->render('admin/deliveries/show.html.twig', [
            'delivery' => $delivery,
        ]);
    }

    #[Route('/{id}/edit', name: 'admin_deliveries_edit', methods: ['GET', 'POST'])]
    public function edit(
        Delivery $delivery,
        Request $request,
        DeliveryService $service,
        BreadcrumbsService $breadcrumbs,
    ): Response {
        $breadcrumbs
            ->addRoute('Главная', 'admin_default_index')
            ->addRoute('Доставки', 'admin_deliveries_index')
            ->add('Редактирование доставки ' . $delivery->getTitle());

        $result = $service->update($request, $delivery);

        if ($result->saved) {
            $this->addFlash('success', 'Доставка обновлена.');

            return $this->redirectToRoute('admin_deliveries_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/deliveries/edit.html.twig', [
            'delivery' => $delivery,
            'form' => $result->form,
        ]);
    }

    #[Route('/{id}', name: 'admin_deliveries_delete', methods: ['POST'])]
    public function delete(Request $request, Delivery $delivery, DeliveryService $service): Response
    {
        if ($this->isCsrfTokenValid('delete' . (string) $delivery->getId(), $request->getPayload()->getString('_token'))) {
            $deleted = $service->delete($delivery);

            $this->addFlash(
                $deleted ? 'success' : 'danger',
                $deleted ? 'Доставка удалена.' : 'Доставку нельзя удалить: она используется в заказах.',
            );
        }

        return $this->redirectToRoute('admin_deliveries_index', [], Response::HTTP_SEE_OTHER);
    }
}
