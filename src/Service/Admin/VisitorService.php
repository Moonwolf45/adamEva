<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Dto\Admin\VisitorFilter;
use App\Dto\Admin\VisitorPage;
use App\Repository\VisitorRepository;

final class VisitorService
{
    public function __construct(
        private readonly VisitorRepository $visitorRepository,
    ) {
    }

    /**
     * Список визитов с фильтрацией, сортировкой и постраничной навигацией.
     */
    public function list(int $page, int $limit, VisitorFilter $filter): VisitorPage
    {
        $result = $this->visitorRepository->findPaginatedWithFilter($filter, $page, $limit);

        return new VisitorPage(
            items: $result['items'],
            total: (int) $result['total'],
            page: $page,
            limit: $limit,
            filter: $filter,
        );
    }
}
