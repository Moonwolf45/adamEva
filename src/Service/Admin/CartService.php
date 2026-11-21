<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Dto\Admin\CartFilter;
use App\Dto\Admin\CartPage;
use App\Repository\CartRepository;

/**
 * Собирает список корзин админки: пустые корзины и корзины с позициями.
 */
final class CartService
{
    public function __construct(
        private readonly CartRepository $cartRepository,
    ) {
    }

    /**
     * Список корзин с фильтром «пустые/непустые», сортировкой и постраничной навигацией.
     */
    public function list(int $page, int $limit, CartFilter $filter): CartPage
    {
        $result = $this->cartRepository->findPaginatedWithFilter($filter, $page, $limit);

        return new CartPage(
            items: $result['items'],
            total: (int) $result['total'],
            page: $page,
            limit: $limit,
            filter: $filter
        );
    }

    /** Позиции корзины для карточки «Посмотреть». @return list<array<string, mixed>> */
    public function items(int $cartId): array
    {
        return $this->cartRepository->findCartItems($cartId);
    }

    /** Количество пустых корзин; используется заголовком списка. */
    public function countEmpty(): int
    {
        return $this->cartRepository->countEmpty();
    }
}
