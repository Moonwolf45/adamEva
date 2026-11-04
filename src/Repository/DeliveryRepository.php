<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\Admin\DeliveryFilter;
use App\Entity\Delivery;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Delivery>
 */
class DeliveryRepository extends ServiceEntityRepository
{
    /**
     * Поля, по которым разрешена сортировка доставок.
     */
    private const array SORT_COLUMNS = [
        'id' => 'd.id',
        'title' => 'd.title',
        'price' => 'd.price',
        'status' => 'd.status',
        'created_at' => 'd.created_at',
        'updated_at' => 'd.updated_at',
    ];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Delivery::class);
    }

    /**
     * Список доставок с фильтрацией, сортировкой и постраничной навигацией.
     *
     * @return array{items: array, total: int}
     */
    public function findPaginatedWithFilter(
        DeliveryFilter $filter,
        int $page = 1,
        int $limit = 10
    ): array {
        $queryBuilder = $this->createQueryBuilder('d')
            ->select(
                'd.id',
                'd.title',
                'd.price',
                'd.status',
                'd.created_at',
                'd.updated_at'
            );

        if ($filter->id !== null) {
            $queryBuilder->andWhere('d.id = :id')
                ->setParameter('id', $filter->id);
        }

        if ($filter->title !== null && $filter->title !== '') {
            $queryBuilder->andWhere('d.title LIKE :search')
                ->setParameter('search', '%' . $filter->title . '%');
        }

        if ($filter->priceMin !== null) {
            $queryBuilder->andWhere('d.price >= :priceMin')
                ->setParameter('priceMin', $filter->priceMin);
        }

        if ($filter->priceMax !== null) {
            $queryBuilder->andWhere('d.price <= :priceMax')
                ->setParameter('priceMax', $filter->priceMax);
        }

        if ($filter->status !== null) {
            $queryBuilder->andWhere('d.status = :status')
                ->setParameter('status', $filter->status);
        }

        $countQueryBuilder = clone $queryBuilder;

        $sortColumn = self::SORT_COLUMNS[$filter->sortBy] ?? self::SORT_COLUMNS['id'];
        $direction = $filter->sortDir === 'asc' ? 'ASC' : 'DESC';
        $queryBuilder->orderBy($sortColumn, $direction);

        if ($sortColumn !== self::SORT_COLUMNS['id']) {
            $queryBuilder->addOrderBy('d.id', 'DESC');
        }

        $offset = ($page - 1) * $limit;
        $queryBuilder->setFirstResult($offset)->setMaxResults($limit);

        // getScalarResult() возвращает плоский массив (без вложенных индексов)
        $items = $queryBuilder->getQuery()->getScalarResult();

        $countItems = $countQueryBuilder->select('COUNT(d.id)')
            ->setFirstResult(null)
            ->setMaxResults(null)
            ->getQuery()
            ->getSingleScalarResult();

        return [
            'items' => $items,
            'total' => (int) $countItems,
        ];
    }
}
