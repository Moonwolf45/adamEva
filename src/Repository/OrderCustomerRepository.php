<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\Admin\OrderFilter;
use App\Entity\OrderCustomer;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<OrderCustomer>
 */
class OrderCustomerRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, OrderCustomer::class);
    }

    /** Поля, по которым разрешена сортировка списка заказов. */
    private const array SORT_COLUMNS = [
        'id' => 'o.id',
        'number' => 'o.number',
        'status' => 'o.status',
        'payment_status' => 'o.payment_status',
        'total' => 'o.total',
        'email' => 'oc.customer_email',
        'phone' => 'oc.customer_phone',
        'created_at' => 'o.created_at',
        'updated_at' => 'o.updated_at',
    ];

    /**
     * Список заказов с фильтрацией, сортировкой и постраничной навигацией.
     *
     * Корнем выборки является OrderCustomer: у Order нет ассоциации с покупателем,
     * ФИО, e-mail и телефон заказа лежат только в таблице order_customer.
     * Записей order_customer на заказ ровно одна, поэтому COUNT(oc.id) = количество заказов.
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function findPaginatedWithFilter(
        OrderFilter $filter,
        int $page = 1,
        int $limit = 20
    ): array {
        // 'oc' - данные покупателя заказа, 'o' - заказ, 'cu' - зарегистрированный покупатель
        $queryBuilder = $this->createQueryBuilder('oc')
            ->select(
                // Поле корневого alias обязательно: выборка только полей joined alias
                // ('o') дала бы «Cannot select entity through identification variables…».
                'oc.id AS order_customer_id',
                'o.id',
                'o.number',
                'o.status',
                'o.payment_status',
                'o.total',
                'o.delivery_name',
                'o.payment_name',
                'o.created_at',
                'o.updated_at',
                'oc.customer_name',
                'oc.customer_email',
                'oc.customer_phone',
                'cu.id AS customer_id'
            )
            ->innerJoin('oc.order', 'o')
            ->leftJoin('oc.customer', 'cu');

        if ($filter->id !== null) {
            $queryBuilder->andWhere('o.id = :id')->setParameter('id', $filter->id);
        }

        if ($filter->number !== null && $filter->number !== '') {
            $queryBuilder->andWhere('o.number LIKE :number')->setParameter('number', '%' . $filter->number . '%');
        }

        if ($filter->status !== null) {
            $queryBuilder->andWhere('o.status = :status')->setParameter('status', $filter->status);
        }

        if ($filter->paymentStatus !== null) {
            $queryBuilder->andWhere('o.payment_status = :payment_status')
                ->setParameter('payment_status', $filter->paymentStatus);
        }

        if ($filter->email !== null && $filter->email !== '') {
            $queryBuilder->andWhere('oc.customer_email LIKE :email')->setParameter('email', '%' . $filter->email . '%');
        }

        if ($filter->phone !== null && $filter->phone !== '') {
            $queryBuilder->andWhere('oc.customer_phone LIKE :phone')->setParameter('phone', '%' . $filter->phone . '%');
        }

        $countQueryBuilder = clone $queryBuilder;

        $sortColumn = self::SORT_COLUMNS[$filter->sortBy] ?? self::SORT_COLUMNS['id'];
        $direction = $filter->sortDir === 'asc' ? 'ASC' : 'DESC';
        $queryBuilder->orderBy($sortColumn, $direction);

        if ($sortColumn !== self::SORT_COLUMNS['id']) {
            $queryBuilder->addOrderBy('o.id', 'DESC');
        }

        $offset = ($page - 1) * $limit;
        $queryBuilder->setFirstResult($offset)->setMaxResults($limit);

        // getScalarResult() возвращает плоский массив (без вложенных индексов)
        $items = $queryBuilder->getQuery()->getScalarResult();

        $total = $countQueryBuilder->select('COUNT(oc.id)')
            ->setFirstResult(null)
            ->setMaxResults(null)
            ->getQuery()
            ->getSingleScalarResult();

        return [
            'items' => $items,
            'total' => (int) $total,
        ];
    }

    /**
     * Данные покупателя заказа для карточки «Посмотреть».
     * Записей order_customer на заказ ровно одна, поэтому getOneOrNullResult() безопасен.
     *
     * @return array<string, mixed>|null
     */
    public function findOrderDetails(int $orderId): ?array
    {
        // 'oc' - данные покупателя заказа, 'cu' - зарегистрированный покупатель
        return $this->createQueryBuilder('oc')
            ->select(
                'oc.id',
                'oc.customer_name',
                'oc.customer_email',
                'oc.customer_phone',
                'oc.address',
                'oc.customer_comment',
                'cu.id AS customer_id'
            )
            ->leftJoin('oc.customer', 'cu')
            ->innerJoin('oc.order', 'o')
            ->andWhere('o.id = :order')
            ->setParameter('order', $orderId)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Позиции заказа для карточки «Посмотреть»: снапшоты товара, количество и сумма.
     *
     * @return list<array<string, mixed>>
     */
    public function findOrderItems(int $orderId): array
    {
        return $this->createQueryBuilder('oi')
            ->select(
                'oi.id',
                'oi.product_id',
                'oi.product_title',
                'oi.product_article',
                'oi.quantity',
                'oi.price',
                'oi.total',
                'oi.promotion'
            )
            ->andWhere('oi.order = :order')
            ->setParameter('order', $orderId)
            ->orderBy('oi.id', 'ASC')
            ->getQuery()
            ->getScalarResult();
    }
}
