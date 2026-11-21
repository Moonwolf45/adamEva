<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Dto\Admin\OrderFilter;
use App\Entity\Order;
use App\Service\Admin\OrderService;
use App\Service\BreadcrumbsService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/orders')]
final class OrdersController extends AbstractController
{
    private const int PER_PAGE = 20;

    #[Route('/', name: 'admin_orders_index', defaults: ['page' => 1])]
    #[Route('/page/{page}', name: 'admin_orders_paginated_index', requirements: ['page' => '\d+'])]
    public function index(
        Request $request,
        int $page,
        OrderService $service,
        BreadcrumbsService $breadcrumbs,
    ): Response {
        $breadcrumbs
            ->addRoute('Главная', 'admin_default_index')
            ->add('Заказы');

        $filter = OrderFilter::fromRequest($request);
        $page = max(1, $page);

        $result = $service->list($page, self::PER_PAGE, $filter);

        if ($result->maxPages > 0 && $page > $result->maxPages) {
            throw $this->createNotFoundException('Страница не найдена');
        }

        return $this->render('admin/orders/index.html.twig', [
            'orders' => $result->items,
            'total' => $result->total,
            'currentPage' => $result->page,
            'maxPages' => $result->maxPages,
            'perPage' => $result->limit,
            'filter' => $filter,
            'statusChoices' => $service->statusChoices(),
            'paymentStatusChoices' => $service->paymentStatusChoices(),
        ]);
    }

    /**
     * Read-only карточка заказа: заказ, данные покупателя и позиции.
     * Изменений нет — редактирование и обработка пока заглушки.
     */
    #[Route('/{id}', name: 'admin_orders_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(
        Order $order,
        OrderService $service,
        BreadcrumbsService $breadcrumbs,
    ): Response {
        $breadcrumbs
            ->addRoute('Главная', 'admin_default_index')
            ->addRoute('Заказы', 'admin_orders_index')
            ->add('Заказ #' . (string) $order->getId());

        return $this->render('admin/orders/show.html.twig', [
            'order' => $order,
            // Данные покупателя: ФИО, e-mail, телефон, адрес, комментарий.
            'details' => $service->details((int) $order->getId()),
            'items' => $service->items((int) $order->getId()),
        ]);
    }

    /** Заглушка: создание заказа в админке не реализовано. */
    #[Route('/new', name: 'admin_orders_new', methods: ['GET'])]
    public function new(BreadcrumbsService $breadcrumbs): Response
    {
        $breadcrumbs
            ->addRoute('Главная', 'admin_default_index')
            ->addRoute('Заказы', 'admin_orders_index')
            ->add('Создание заказа');

        $this->addFlash('info', 'Создание заказа в админке в разработке.');

        return $this->redirectToRoute('admin_orders_index', [], Response::HTTP_SEE_OTHER);
    }

    /** Заглушка: редактирование заказа не реализовано. */
    #[Route('/{id}/edit', name: 'admin_orders_edit', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function edit(Order $order, BreadcrumbsService $breadcrumbs): Response
    {
        $breadcrumbs
            ->addRoute('Главная', 'admin_default_index')
            ->addRoute('Заказы', 'admin_orders_index')
            ->add('Редактирование заказа #' . (string) $order->getId());

        $this->addFlash('info', 'Редактирование заказа в разработке.');

        return $this->redirectToRoute('admin_orders_index', [], Response::HTTP_SEE_OTHER);
    }

    /**
     * Заглушка: обработка заказа (смена статуса). Фактической записи в БД нет,
     * переходы статусов описаны в Order::STATUS_TRANSITIONS и будут реализованы позже.
     */
    #[Route('/{id}/status/{status}', name: 'admin_orders_status', methods: ['POST'], requirements: ['id' => '\d+', 'status' => '[a-z]+'])]
    public function changeStatus(Request $request, Order $order, string $status): Response
    {
        if ($this->isCsrfTokenValid('status' . (string) $order->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('info', 'Обработка заказов в разработке: статус не изменён.');
        }

        return $this->redirectToRoute('admin_orders_index', [], Response::HTTP_SEE_OTHER);
    }

    /** Заглушка: удаление заказа не реализовано. */
    #[Route('/{id}', name: 'admin_orders_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(Request $request, Order $order): Response
    {
        if ($this->isCsrfTokenValid('delete' . (string) $order->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('info', 'Удаление заказов в разработке: заказ не удалён.');
        }

        return $this->redirectToRoute('admin_orders_index', [], Response::HTTP_SEE_OTHER);
    }
}
