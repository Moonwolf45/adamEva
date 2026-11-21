<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Dto\Admin\BannerFilter;
use App\Entity\Banner;
use App\Service\Admin\BannerService;
use App\Service\BreadcrumbsService;
use Psr\Cache\InvalidArgumentException;
use Random\RandomException;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/banners')]
final class BannersController extends AbstractController
{
    private const int PER_PAGE = 20;

    /**
     * @throws InvalidArgumentException
     */
    #[Route('/', name: 'admin_banners_index', defaults: ['page' => 1])]
    #[Route('/page/{page}', name: 'admin_banners_paginated_index', requirements: ['page' => '\d+'])]
    public function index(
        Request $request,
        int $page,
        BannerService $service,
        BreadcrumbsService $breadcrumbs,
    ): Response {
        $breadcrumbs
            ->addRoute('Главная', 'admin_default_index')
            ->add('Баннеры');

        $filter = BannerFilter::fromRequest($request);
        $page = max(1, $page);

        $result = $service->list($page, self::PER_PAGE, $filter);

        if ($result->maxPages > 0 && $page > $result->maxPages) {
            throw $this->createNotFoundException('Страница не найдена');
        }

        return $this->render('admin/banners/index.html.twig', [
            'banners' => $result->items,
            'total' => $result->total,
            'currentPage' => $result->page,
            'maxPages' => $result->maxPages,
            'perPage' => $result->limit,
            'filter' => $filter,
            'categoryChoices' => $service->categoryChoices(),
        ]);
    }

    /**
     * @throws InvalidArgumentException
     * @throws RandomException
     */
    #[Route('/new', name: 'admin_banners_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        BannerService $service,
        BreadcrumbsService $breadcrumbs,
    ): Response {
        $breadcrumbs
            ->addRoute('Главная', 'admin_default_index')
            ->addRoute('Баннеры', 'admin_banners_index')
            ->add('Создание баннера');

        $result = $service->create($request);

        if ($result->saved) {
            $this->addFlash('success', 'Баннер создан.');

            return $this->redirectToRoute('admin_banners_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/banners/new.html.twig', [
            'banner' => $result->form->getData(),
            'form' => $result->form,
        ]);
    }

    #[Route('/{id}', name: 'admin_banners_show', methods: ['GET'])]
    public function show(
        Banner $banner,
        BreadcrumbsService $breadcrumbs,
    ): Response {
        $breadcrumbs
            ->addRoute('Главная', 'admin_default_index')
            ->addRoute('Баннеры', 'admin_banners_index')
            ->add('Просмотр баннера #' . (string) $banner->getId());

        return $this->render('admin/banners/show.html.twig', [
            'banner' => $banner,
        ]);
    }

    /**
     * @throws InvalidArgumentException
     * @throws RandomException
     */
    #[Route('/{id}/edit', name: 'admin_banners_edit', methods: ['GET', 'POST'])]
    public function edit(
        Banner $banner,
        Request $request,
        BannerService $service,
        BreadcrumbsService $breadcrumbs,
    ): Response {
        $breadcrumbs
            ->addRoute('Главная', 'admin_default_index')
            ->addRoute('Баннеры', 'admin_banners_index')
            ->add('Редактирование баннера #' . (string) $banner->getId());

        $result = $service->update($request, $banner);

        if ($result->saved) {
            $this->addFlash('success', 'Баннер обновлён.');

            return $this->redirectToRoute('admin_banners_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/banners/edit.html.twig', [
            'banner' => $banner,
            'form' => $result->form,
        ]);
    }

    /**
     * Полное удаление баннера; строки картинок и файлы на диске удаляет сервис.
     */
    #[Route('/{id}', name: 'admin_banners_delete', methods: ['POST'])]
    public function delete(Request $request, Banner $banner, BannerService $service): Response
    {
        if ($this->isCsrfTokenValid('delete' . (string) $banner->getId(), $request->getPayload()->getString('_token'))) {
            $service->delete($banner);

            $this->addFlash('success', 'Баннер удалён.');
        }

        return $this->redirectToRoute('admin_banners_index', [], Response::HTTP_SEE_OTHER);
    }
}
