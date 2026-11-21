<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\Admin\TestimonialFilter;
use App\Entity\Testimonial;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Testimonial>
 */
class TestimonialRepository extends ServiceEntityRepository
{
    /**
     * Поля, по которым разрешена сортировка отзывов.
     */
    private const array SORT_COLUMNS = [
        'id' => 't.id',
        'name' => 't.name',
        'rating' => 't.rating',
        'status' => 't.status',
        'customer' => 'cu.email',
        'created_at' => 't.created_at',
        'updated_at' => 't.updated_at',
    ];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Testimonial::class);
    }

    /**
     * Список отзывов с фильтрацией, сортировкой и постраничной навигацией.
     *
     * @return array{items: array, total: int}
     */
    public function findPaginatedWithFilter(
        TestimonialFilter $filter,
        int $page = 1,
        int $limit = 10
    ): array {
        // 't' - текущий отзыв, 'cu' - привязанный покупатель
        $queryBuilder = $this->createQueryBuilder('t')
            ->select(
                't.id',
                't.name',
                't.content',
                't.rating',
                't.status',
                't.created_at',
                't.updated_at',
                'cu.id AS customer_id',
                'cu.email AS customer_email'
            )
            ->leftJoin('t.customer', 'cu');

        if ($filter->id !== null) {
            $queryBuilder->andWhere('t.id = :id')
                ->setParameter('id', $filter->id);
        }

        if ($filter->name !== null && $filter->name !== '') {
            $queryBuilder->andWhere('t.name LIKE :search')
                ->setParameter('search', '%' . $filter->name . '%');
        }

        if ($filter->rating !== null) {
            $queryBuilder->andWhere('t.rating = :rating')
                ->setParameter('rating', $filter->rating);
        }

        if ($filter->customer !== null) {
            $queryBuilder->andWhere('cu.id = :customer')
                ->setParameter('customer', $filter->customer);
        }

        if ($filter->status !== null) {
            $queryBuilder->andWhere('t.status = :status')
                ->setParameter('status', $filter->status);
        }

        $countQueryBuilder = clone $queryBuilder;

        $sortColumn = self::SORT_COLUMNS[$filter->sortBy] ?? self::SORT_COLUMNS['id'];
        $direction = $filter->sortDir === 'asc' ? 'ASC' : 'DESC';
        $queryBuilder->orderBy($sortColumn, $direction);

        if ($sortColumn !== self::SORT_COLUMNS['id']) {
            $queryBuilder->addOrderBy('t.id', 'DESC');
        }

        $offset = ($page - 1) * $limit;
        $queryBuilder->setFirstResult($offset)->setMaxResults($limit);

        // getScalarResult() возвращает плоский массив (без вложенных индексов)
        $items = $queryBuilder->getQuery()->getScalarResult();

        $countItems = $countQueryBuilder->select('COUNT(t.id)')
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
