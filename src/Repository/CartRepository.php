<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\Admin\CartFilter;
use App\Entity\Cart;
use App\Entity\CartItem;
use App\Entity\Product;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

class CartRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Cart::class);
    }

    public function findOneByUuid(string $uuid): ?Cart
    {
        return $this->createQueryBuilder('c')
            ->leftJoin('c.items', 'i')
            ->where('c.uuid = :uuid')
            ->setParameter('uuid', $uuid)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Поля, по которым разрешена сортировка списка корзин.
     * items_count/items_sum не участвуют: ORDER BY в DQL допускает только поля сущности
     * и alias из FROM, alias скалярного подзапроса из SELECT парсером не поддерживается.
     */
    private const array SORT_COLUMNS = [
        'id' => 'c.id',
        'uuid' => 'c.uuid',
        'created_at' => 'c.createdAt',
        'updated_at' => 'c.updatedAt',
    ];

    /**
     * Список корзин с фильтром «пустые/непустые», сортировкой и постраничной навигацией.
     *
     * empty = true делегируется findEmptyPaginated(): там join не плодит строк.
     * Для непустых корзин join непригоден — он даёт по строке на каждую позицию, и
     * LIMIT/OFFSET применялся бы к позициям, а не корзинам; поэтому «непустые»
     * определяются скалярным подзапросом количества позиций.
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function findPaginatedWithFilter(
        CartFilter $filter,
        int $page = 1,
        int $limit = 20
    ): array {
        if ($filter->empty === true) {
            return $this->findEmptyPaginated($filter, $page, $limit);
        }

        $queryBuilder = $this->listQueryBuilder($filter);

        if ($filter->empty === false) {
            $queryBuilder->andWhere('(' . $this->countPositionsDql() . ') > 0');
        }

        return $this->paginate($queryBuilder, $filter, $page, $limit);
    }

    /**
     * Пустые корзины: LEFT JOIN c.items, у корзины без позиций все i.id IS NULL —
     * join даёт ровно одну строку на корзину, постраничная навигация корректна.
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function findEmptyPaginated(
        CartFilter $filter,
        int $page = 1,
        int $limit = 20
    ): array {
        $queryBuilder = $this->listQueryBuilder($filter)
            ->leftJoin('c.items', 'i')
            ->andWhere('i.id IS NULL');

        return $this->paginate($queryBuilder, $filter, $page, $limit);
    }

    /**
     * Базовая выборка корзин: поля корзины + количество и сумма позиций скалярными
     * подзапросами (только для отображения), фильтры ID и UUID.
     * alias подзапросов 'ci' намеренно отличается от alias основной выборки 'c'.
     */
    private function listQueryBuilder(CartFilter $filter): QueryBuilder
    {
        $queryBuilder = $this->createQueryBuilder('c')
            ->select(
                'c.id',
                'c.uuid',
                'c.userId',
                'c.createdAt',
                'c.updatedAt',
                'c.syncedAt',
                '(' . $this->countPositionsDql() . ') AS items_count',
                '(' . $this->sumPositionsDql() . ') AS items_sum'
            );

        if ($filter->id !== null) {
            $queryBuilder->andWhere('c.id = :id')->setParameter('id', $filter->id);
        }

        if ($filter->uuid !== null && $filter->uuid !== '') {
            $queryBuilder->andWhere('c.uuid LIKE :uuid')->setParameter('uuid', '%' . $filter->uuid . '%');
        }

        return $queryBuilder;
    }

    /** Сортировка, постраничная навигация и счётчик для готовой выборки корзин. @return array{items: list<array<string, mixed>>, total: int} */
    private function paginate(QueryBuilder $queryBuilder, CartFilter $filter, int $page, int $limit): array
    {
        $countQueryBuilder = clone $queryBuilder;

        $sortColumn = self::SORT_COLUMNS[$filter->sortBy] ?? self::SORT_COLUMNS['created_at'];
        $direction = $filter->sortDir === 'asc' ? 'ASC' : 'DESC';
        $queryBuilder->orderBy($sortColumn, $direction);

        if ($sortColumn !== self::SORT_COLUMNS['id']) {
            $queryBuilder->addOrderBy('c.id', 'DESC');
        }

        $offset = ($page - 1) * $limit;
        $queryBuilder->setFirstResult($offset)->setMaxResults($limit);

        // getScalarResult() возвращает плоский массив (без вложенных индексов)
        $items = $queryBuilder->getQuery()->getScalarResult();

        $total = $countQueryBuilder->select('COUNT(c.id)')
            ->setFirstResult(null)
            ->setMaxResults(null)
            ->getQuery()
            ->getSingleScalarResult();

        return [
            'items' => $items,
            'total' => (int) $total,
        ];
    }

    /** DQL скалярного подзапроса количества позиций корзины. */
    private function countPositionsDql(): string
    {
        return $this->getEntityManager()->createQueryBuilder()
            ->select('COUNT(ci.id)')
            ->from(CartItem::class, 'ci')
            ->where('ci.cart = c')
            ->getDQL();
    }

    /** DQL скалярного подзапроса суммы позиций корзины в копейках; на пустой корзине SUM() даёт NULL. */
    private function sumPositionsDql(): string
    {
        return $this->getEntityManager()->createQueryBuilder()
            ->select('SUM(ci.price * ci.quantity)')
            ->from(CartItem::class, 'ci')
            ->where('ci.cart = c')
            ->getDQL();
    }

    /**
     * Позиции корзины для карточки «Посмотреть».
     * Товар подгружается left join'ом: при жёстком удалении товара productId остаётся,
     * товар отсутствует, и строка помечается как «товар удалён».
     *
     * @return list<array<string, mixed>>
     */
    public function findCartItems(int $cartId): array
    {
        return $this->createQueryBuilder('ci')
            ->select(
                'ci.id',
                'ci.productId',
                'ci.quantity',
                'ci.price',
                'p.title AS product_title',
                'p.article AS product_article'
            )
            // Позиции выбираются напрямую по association-полю; товар подгружается
            // join'ом по id, без связи с Product в маппинге CartItem.
            ->leftJoin(Product::class, 'p', 'WITH', 'p.id = ci.productId')
            ->where('ci.cart = :cart')
            ->setParameter('cart', $cartId)
            ->orderBy('ci.id', 'ASC')
            ->getQuery()
            ->getScalarResult();
    }

    /** Количество пустых корзин (позиций в корзине нет). */
    public function countEmpty(): int
    {
        // join даёт ровно одну строку с NULL для корзины без позиций, DISTINCT не нужен.
        return (int) $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->leftJoin('c.items', 'i')
            ->andWhere('i.id IS NULL')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Удаляет корзины (вместе с позициями через DB-cascade),
     * не обновлявшиеся раньше указанной даты.
     */
    public function deleteStale(\DateTimeImmutable $boundary): int
    {
        return (int) $this->createQueryBuilder('c')
            ->delete()
            ->where('c.updatedAt < :boundary')
            ->setParameter('boundary', $boundary)
            ->getQuery()
            ->execute();
    }
}
