<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Dto\Admin\CartFilter;
use App\Entity\Cart;
use App\Service\Admin\CartService;
use App\Service\BreadcrumbsService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/admin/carts')]
final class CartsController extends AbstractController
{
    private const int PER_PAGE = 20;

    /**
     * Список корзин. Без параметра empty в запросе показываются пустые корзины.
     */
    #[Route('/', name: 'admin_carts_index', defaults: ['page' => 1])]
    #[Route('/page/{page}', name: 'admin_carts_paginated_index', requirements: ['page' => '\d+'])]
    public function index(
        Request $request,
        int $page,
        CartService $service,
        BreadcrumbsService $breadcrumbs,
    ): Response {
        $breadcrumbs
            ->addRoute('Главная', 'admin_default_index')
            ->add('Корзины');

        $filter = CartFilter::fromRequest($request);
        $page = max(1, $page);

        $result = $service->list($page, self::PER_PAGE, $filter);

        if ($result->maxPages > 0 && $page > $result->maxPages) {
            throw $this->createNotFoundException('Страница не найдена');
        }

        return $this->render('admin/carts/index.html.twig', [
            'carts' => $result->items,
            'total' => $result->total,
            'currentPage' => $result->page,
            'maxPages' => $result->maxPages,
            'perPage' => $result->limit,
            'filter' => $filter,
            'emptyCount' => $service->countEmpty(),
        ]);
    }

    /** Просмотр корзины: карточка + позиции (товары подгружаются по id). */
    #[Route('/{id}', name: 'admin_carts_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(
        Cart $cart,
        CartService $service,
        BreadcrumbsService $breadcrumbs,
    ): Response {
        $breadcrumbs
            ->addRoute('Главная', 'admin_default_index')
            ->addRoute('Корзины', 'admin_carts_index')
            ->add('Корзина #' . (string) $cart->getId());

        return $this->render('admin/carts/show.html.twig', [
            'cart' => $cart,
            'items' => $service->items((int) $cart->getId()),
        ]);
    }

    /** Удаление корзины; позиции удаляются DB-cascade (onDelete: CASCADE). */
    #[Route('/{id}', name: 'admin_carts_delete', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function delete(Request $request, Cart $cart, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete' . (string) $cart->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($cart);
            $entityManager->flush();

            $this->addFlash('success', 'Корзина удалена.');
        }

        return $this->redirectToRoute('admin_carts_index', [], Response::HTTP_SEE_OTHER);
    }

    /** Заглушка: восстановление корзины (например, из удалённой) не реализовано. */
    #[Route('/{id}/restore', name: 'admin_carts_restore', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function restore(Request $request, Cart $cart, BreadcrumbsService $breadcrumbs): Response
    {
        if (!$request->request->has('_token')) {
            $breadcrumbs
                ->addRoute('Главная', 'admin_default_index')
                ->addRoute('Корзины', 'admin_carts_index')
                ->add('Восстановление корзины #' . (string) $cart->getId());

            return $this->render('admin/carts/stub.html.twig', [
                'title' => 'Восстановление корзины #' . (string) $cart->getId(),
                'message' => 'Восстановление корзин в разработке.',
            ]);
        }

        if ($this->isCsrfTokenValid('restore' . (string) $cart->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('success', 'Восстановление корзин в разработке: корзина не изменена.');
        }

        return $this->redirectToRoute('admin_carts_index', [], Response::HTTP_SEE_OTHER);
    }

    /** Заглушка: оформление заказа из корзины в админке не реализовано. */
    #[Route('/{id}/convert', name: 'admin_carts_convert', methods: ['GET', 'POST'], requirements: ['id' => '\d+'])]
    public function convert(Request $request, Cart $cart, BreadcrumbsService $breadcrumbs): Response
    {
        if (!$request->request->has('_token')) {
            $breadcrumbs
                ->addRoute('Главная', 'admin_default_index')
                ->addRoute('Корзины', 'admin_carts_index')
                ->add('Оформление заказа из корзины #' . (string) $cart->getId());

            return $this->render('admin/carts/stub.html.twig', [
                'title' => 'Оформление заказа из корзины #' . (string) $cart->getId(),
                'message' => 'Оформление заказа из корзины в админке в разработке.',
            ]);
        }

        if ($this->isCsrfTokenValid('convert' . (string) $cart->getId(), $request->getPayload()->getString('_token'))) {
            $this->addFlash('success', 'Оформление заказа из корзины в разработке.');
        }

        return $this->redirectToRoute('admin_carts_index', [], Response::HTTP_SEE_OTHER);
    }
}
