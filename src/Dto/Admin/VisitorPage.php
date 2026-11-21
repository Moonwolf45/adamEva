<?php

declare(strict_types=1);

namespace App\Dto\Admin;

final readonly class VisitorPage
{
    public readonly int $maxPages;

    /**
     * @param list<array<string, mixed>> $items
     * @param int $total
     * @param int $page
     * @param int $limit
     * @param VisitorFilter $filter
     */
    public function __construct(
        public array $items,
        public int $total,
        public int $page,
        public int $limit,
        public VisitorFilter $filter
    ) {
        $this->maxPages = $this->limit > 0 && $this->total > 0 ? (int) ceil($this->total / $this->limit) : 0;
    }
}
