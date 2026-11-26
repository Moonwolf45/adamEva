<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Dto\Admin\WidgetFilter;
use App\Entity\WidgetProduct;
use App\Service\Admin\WidgetProductService;
use App\Service\BreadcrumbsService;
use Psr\Cache\InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/widgets')]
final class WidgetsController extends AbstractController
{
    private const int PER_PAGE = 20;

    /**
     * @throws InvalidArgumentException
     */
    #[Route('/', name: 'admin_widgets_index', defaults: ['page' => 1])]
    #[Route('/page/{page}', name: 'admin_widgets_paginated_index', requirements: ['page' => '\d+'])]
    public function index(
        Request $request,
        int $page,
        WidgetProductService $service,
        BreadcrumbsService $breadcrumbs,
    ): Response {
        $breadcrumbs
            ->addRoute('Главная', 'admin_default_index')
            ->add('Виджеты главной');

        $filter = WidgetFilter::fromRequest($request);
        $page = max(1, $page);

        $result = $service->list($page, self::PER_PAGE, $filter);

        if ($result->maxPages > 0 && $page > $result->maxPages) {
            throw $this->createNotFoundException('Страница не найдена');
        }

        return $this->render('admin/widgets/index.html.twig', [
            'widgets' => $result->items,
            'total' => $result->total,
            'currentPage' => $result->page,
            'maxPages' => $result->maxPages,
            'perPage' => $result->limit,
            'filter' => $filter,
            'productChoices' => $service->productChoices(),
        ]);
    }

    /**
     * @throws InvalidArgumentException
     */
    #[Route('/new', name: 'admin_widgets_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        WidgetProductService $service,
        BreadcrumbsService $breadcrumbs,
    ): Response {
        $breadcrumbs
            ->addRoute('Главная', 'admin_default_index')
            ->addRoute('Виджеты главной', 'admin_widgets_index')
            ->add('Создание записи виджета');

        $result = $service->create($request);

        if ($result->saved) {
            $this->addFlash('success', 'Запись виджета создана.');

            return $this->redirectToRoute('admin_widgets_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/widgets/new.html.twig', [
            'widget' => $result->form->getData(),
            'form' => $result->form,
        ]);
    }

    #[Route('/{id}', name: 'admin_widgets_show', methods: ['GET'])]
    public function show(
        WidgetProduct $widget,
        BreadcrumbsService $breadcrumbs,
    ): Response {
        $breadcrumbs
            ->addRoute('Главная', 'admin_default_index')
            ->addRoute('Виджеты главной', 'admin_widgets_index')
            ->add('Просмотр записи виджета #' . (string) $widget->getId());

        return $this->render('admin/widgets/show.html.twig', [
            'widget' => $widget,
        ]);
    }

    /**
     * @throws InvalidArgumentException
     */
    #[Route('/{id}/edit', name: 'admin_widgets_edit', methods: ['GET', 'POST'])]
    public function edit(
        WidgetProduct $widget,
        Request $request,
        WidgetProductService $service,
        BreadcrumbsService $breadcrumbs,
    ): Response {
        $breadcrumbs
            ->addRoute('Главная', 'admin_default_index')
            ->addRoute('Виджеты главной', 'admin_widgets_index')
            ->add('Редактирование записи виджета #' . (string) $widget->getId());

        $result = $service->update($request, $widget);

        if ($result->saved) {
            $this->addFlash('success', 'Запись виджета обновлена.');

            return $this->redirectToRoute('admin_widgets_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/widgets/edit.html.twig', [
            'widget' => $widget,
            'form' => $result->form,
        ]);
    }

    /**
     * Удаление записи виджета; товар в каталоге остаётся.
     */
    #[Route('/{id}', name: 'admin_widgets_delete', methods: ['POST'])]
    public function delete(Request $request, WidgetProduct $widget, WidgetProductService $service): Response
    {
        if ($this->isCsrfTokenValid('delete' . (string) $widget->getId(), $request->getPayload()->getString('_token'))) {
            $service->delete($widget);

            $this->addFlash('success', 'Запись виджета удалена.');
        }

        return $this->redirectToRoute('admin_widgets_index', [], Response::HTTP_SEE_OTHER);
    }
}
