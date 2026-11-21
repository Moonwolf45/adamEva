<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Dto\Admin\OrderFilter;
use App\Dto\Admin\OrderPage;
use App\Enum\OrderStatus;
use App\Enum\PaymentStatus;
use App\Repository\OrderCustomerRepository;

/**
 * Собирает список заказов админки и справочники статусов для фильтра.
 */
final class OrderService
{
    public function __construct(
        private readonly OrderCustomerRepository $orderCustomerRepository,
    ) {
    }

    /**
     * Список заказов с фильтрацией, сортировкой и постраничной навигацией.
     */
    public function list(int $page, int $limit, OrderFilter $filter): OrderPage
    {
        $result = $this->orderCustomerRepository->findPaginatedWithFilter($filter, $page, $limit);

        return new OrderPage(
            items: $result['items'],
            total: (int) $result['total'],
            page: $page,
            limit: $limit,
            filter: $filter
        );
    }

    /** Данные покупателя заказа (ФИО, e-mail, телефон, адрес, комментарий). @return array<string, mixed>|null */
    public function details(int $orderId): ?array
    {
        return $this->orderCustomerRepository->findOrderDetails($orderId);
    }

    /**
     * Позиции заказа (снапшоты товара, количество, сумма).
     *
     * getScalarResult() для JSON-колонки promotion возвращает строку без декодирования
     * (scalar hydration отдаёт значения «как из БД»), поэтому поле нормализуем к массиву.
     *
     * @return list<array<string, mixed>>
     */
    public function items(int $orderId): array
    {
        $rows = $this->orderCustomerRepository->findOrderItems($orderId);

        foreach ($rows as &$row) {
            $decoded = is_string($row['promotion'] ?? null) ? json_decode((string) $row['promotion'], true) : [];

            $row['promotion'] = is_array($decoded) ? $decoded : [];
        }

        unset($row);

        return $rows;
    }

    /**
     * Статусы заказа для select-фильтра.
     *
     * @return list<array{value: string, label: string}>
     */
    public function statusChoices(): array
    {
        $choices = [];

        foreach (OrderStatus::cases() as $status) {
            $choices[] = ['value' => $status->value, 'label' => $status->label()];
        }

        return $choices;
    }

    /**
     * Статусы оплаты для select-фильтра.
     *
     * @return list<array{value: string, label: string}>
     */
    public function paymentStatusChoices(): array
    {
        $choices = [];

        foreach (PaymentStatus::cases() as $status) {
            $choices[] = ['value' => $status->value, 'label' => $status->label()];
        }

        return $choices;
    }
}
