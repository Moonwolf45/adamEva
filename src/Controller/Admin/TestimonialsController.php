<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Dto\Admin\TestimonialFilter;
use App\Entity\Testimonial;
use App\Service\Admin\TestimonialService;
use App\Service\BreadcrumbsService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/testimonials')]
final class TestimonialsController extends AbstractController
{
    private const int PER_PAGE = 20;

    #[Route('/', name: 'admin_testimonials_index', defaults: ['page' => 1])]
    #[Route('/page/{page}', name: 'admin_testimonials_paginated_index', requirements: ['page' => '\d+'])]
    public function index(
        Request $request,
        int $page,
        TestimonialService $service,
        BreadcrumbsService $breadcrumbs,
    ): Response {
        $breadcrumbs
            ->addRoute('Главная', 'admin_default_index')
            ->add('Отзывы');

        $filter = TestimonialFilter::fromRequest($request);
        $page = max(1, $page);

        $result = $service->list($page, self::PER_PAGE, $filter);

        if ($result->maxPages > 0 && $page > $result->maxPages) {
            throw $this->createNotFoundException('Страница не найдена');
        }

        return $this->render('admin/testimonials/index.html.twig', [
            'testimonials' => $result->items,
            'total' => $result->total,
            'currentPage' => $result->page,
            'maxPages' => $result->maxPages,
            'perPage' => $result->limit,
            'filter' => $filter,
        ]);
    }

    #[Route('/new', name: 'admin_testimonials_new', methods: ['GET', 'POST'])]
    public function new(
        Request $request,
        TestimonialService $service,
        BreadcrumbsService $breadcrumbs,
    ): Response {
        $breadcrumbs
            ->addRoute('Главная', 'admin_default_index')
            ->addRoute('Отзывы', 'admin_testimonials_index')
            ->add('Создание отзыва');

        $result = $service->create($request);

        if ($result->saved) {
            $this->addFlash('success', 'Отзыв создан.');

            return $this->redirectToRoute('admin_testimonials_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/testimonials/new.html.twig', [
            'testimonial' => $result->form->getData(),
            'form' => $result->form,
        ]);
    }

    #[Route('/{id}', name: 'admin_testimonials_show', methods: ['GET'])]
    public function show(
        Testimonial $testimonial,
        BreadcrumbsService $breadcrumbs,
    ): Response {
        $breadcrumbs
            ->addRoute('Главная', 'admin_default_index')
            ->addRoute('Отзывы', 'admin_testimonials_index')
            ->add('Просмотр отзыва #' . (string) $testimonial->getId());

        return $this->render('admin/testimonials/show.html.twig', [
            'testimonial' => $testimonial,
        ]);
    }

    #[Route('/{id}/edit', name: 'admin_testimonials_edit', methods: ['GET', 'POST'])]
    public function edit(
        Testimonial $testimonial,
        Request $request,
        TestimonialService $service,
        BreadcrumbsService $breadcrumbs,
    ): Response {
        $breadcrumbs
            ->addRoute('Главная', 'admin_default_index')
            ->addRoute('Отзывы', 'admin_testimonials_index')
            ->add('Редактирование отзыва #' . (string) $testimonial->getId());

        $result = $service->update($request, $testimonial);

        if ($result->saved) {
            $this->addFlash('success', 'Отзыв обновлён.');

            return $this->redirectToRoute('admin_testimonials_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('admin/testimonials/edit.html.twig', [
            'testimonial' => $testimonial,
            'form' => $result->form,
        ]);
    }

    #[Route('/{id}', name: 'admin_testimonials_delete', methods: ['POST'])]
    public function delete(Request $request, Testimonial $testimonial, TestimonialService $service): Response
    {
        if ($this->isCsrfTokenValid('delete' . (string) $testimonial->getId(), $request->getPayload()->getString('_token'))) {
            $deleted = $service->delete($testimonial);

            $this->addFlash(
                $deleted ? 'success' : 'danger',
                $deleted ? 'Отзыв удалён.' : 'Отзыв не удалён.',
            );
        }

        return $this->redirectToRoute('admin_testimonials_index', [], Response::HTTP_SEE_OTHER);
    }
}
