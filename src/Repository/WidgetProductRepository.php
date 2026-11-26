<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\Admin\WidgetFilter;
use App\Entity\Product;
use App\Entity\WidgetProduct;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Cache\InvalidArgumentException;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

/**
 * @extends ServiceEntityRepository<WidgetProduct>
 */
class WidgetProductRepository extends ServiceEntityRepository
{
    /** Тег кэша активных виджетов фронта; инвалидируется сервисом админки при сохранении/удалении. */
    public const string TAG_ACTIVE = 'widgetsActive';

    /** Поля, по которым разрешена сортировка записей виджетов. */
    private const array SORT_COLUMNS = [
        'id' => 'w.id',
        'type' => 'w.type',
        'product' => 'p.title',
        'position' => 'w.position',
        'status' => 'w.status',
        'created_at' => 'w.created_at',
        'updated_at' => 'w.updated_at',
    ];

    private TagAwareCacheInterface $cache;

    public function __construct(ManagerRegistry $registry, TagAwareCacheInterface $tagAwareRedisPool)
    {
        parent::__construct($registry, WidgetProduct::class);

        $this->cache = $tagAwareRedisPool;
    }

    /**
     * Активные товары виджета «Новинка» для витрины.
     *
     * @return list<array{id: int, product_id: int, title: string, slug: ?string, price: int, image: ?string}>
     *
     * @throws InvalidArgumentException
     */
    public function homeNew(int $limit = WidgetProduct::MAX_ACTIVE): array
    {
        return $this->homeWidgets(WidgetProduct::TYPE_NEW, $limit);
    }

    /**
     * Активные товары виджета «Хит продаж» для витрины.
     *
     * @return list<array{id: int, product_id: int, title: string, slug: ?string, price: int, image: ?string}>
     *
     * @throws InvalidArgumentException
     */
    public function homeBestsellers(int $limit = WidgetProduct::MAX_ACTIVE): array
    {
        return $this->homeWidgets(WidgetProduct::TYPE_BESTSELLER, $limit);
    }

    /**
     * Активные товары виджета «Акция» для витрины.
     *
     * @return list<array{id: int, product_id: int, title: string, slug: ?string, price: int, image: ?string}>
     *
     * @throws InvalidArgumentException
     */
    public function homePromos(int $limit = WidgetProduct::MAX_ACTIVE): array
    {
        return $this->homeWidgets(WidgetProduct::TYPE_PROMO, $limit);
    }

    /**
     * Активные товары одного виджета главной, порядок position ASC, id ASC.
     * Срез берётся из общего снимка всех виджетов — один кэш на все три блока.
     *
     * @return list<array<string, mixed>>
     *
     * @throws InvalidArgumentException
     */
    public function homeWidgets(string $type, int $limit = WidgetProduct::MAX_ACTIVE): array
    {
        return array_slice($this->activeSnapshot()[$type] ?? [], 0, max(1, $limit));
    }

    /**
     * Кешируемый снимок активных виджетов витрины:
     * [type => [ ['id', 'product_id', 'title', 'slug', 'price', 'image'], ... ]]
     * Товар берётся join'ом, снимок строится одним запросом; записи без товара
     * (товар удалён, SET NULL) и мягко удалённые товары в снимок не попадают.
     * Инвалидация — тегом TAG_ACTIVE при сохранении/удалении записи админкой.
     *
     * @return array<string, list<array<string, mixed>>>
     *
     * @throws InvalidArgumentException
     */
    public function activeSnapshot(): array
    {
        return $this->cache->get('widgetsActiveSnapshot', function (ItemInterface $item): array {
            $item->tag([self::TAG_ACTIVE]);
            $item->expiresAfter(120);

            // innerJoin по товару: виджет без товара витрину не показывает.
            // Мягко удалённые товары исключаются явно: слушатель Gedmo SoftDeleteable
            // в проекте не зарегистрирован, deleted_at остаётся заполненным при status = true.
            $rows = $this->createQueryBuilder('w')
                ->select(
                    'w.id',
                    'w.type',
                    'w.position',
                    'p.id AS product_id',
                    'p.title',
                    'p.slug',
                    'p.price',
                    'p.image'
                )
                ->innerJoin('w.product', 'p')
                ->andWhere('w.status = true')
                ->andWhere('p.status = true')
                ->andWhere('p.deleted_at IS NULL')
                ->orderBy('w.position', 'ASC')
                ->addOrderBy('w.id', 'ASC')
                ->getQuery()
                ->getScalarResult();

            $snapshot = [];

            foreach ($rows as $row) {
                $snapshot[$row['type']][] = [
                    'id' => (int) $row['id'],
                    'product_id' => (int) $row['product_id'],
                    'title' => (string) $row['title'],
                    'slug' => null === $row['slug'] ? null : (string) $row['slug'],
                    'price' => (int) $row['price'],
                    'image' => null === $row['image'] ? null : (string) $row['image'],
                ];
            }

            // Ключи всех типов присутствуют всегда: витрина читает snapshot[TYPE_*] без проверок.
            foreach (WidgetProduct::TYPES as $type) {
                $snapshot[$type] ??= [];
            }

            return $snapshot;
        });
    }

    /**
     * Список записей виджетов с фильтрацией, сортировкой и постраничной навигацией.
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function findPaginatedWithFilter(
        WidgetFilter $filter,
        int $page = 1,
        int $limit = 10
    ): array {
        // 'w' - запись виджета, 'p' - товар, который она показывает
        $queryBuilder = $this->createQueryBuilder('w')
            ->select(
                'w.id',
                'w.type',
                'w.position',
                'w.status',
                'w.created_at',
                'w.updated_at',
                'p.id AS product_id',
                'p.title AS product_title',
                'p.article AS product_article'
            )
            ->leftJoin('w.product', 'p');

        if ($filter->id !== null) {
            $queryBuilder->andWhere('w.id = :id')
                ->setParameter('id', $filter->id);
        }

        if ($filter->type !== null) {
            $queryBuilder->andWhere('w.type = :type')
                ->setParameter('type', $filter->type);
        }

        if ($filter->product !== null) {
            $queryBuilder->andWhere('p.id = :product')
                ->setParameter('product', $filter->product);
        }

        if ($filter->status !== null) {
            $queryBuilder->andWhere('w.status = :status')
                ->setParameter('status', $filter->status);
        }

        $countQueryBuilder = clone $queryBuilder;

        $sortColumn = self::SORT_COLUMNS[$filter->sortBy] ?? self::SORT_COLUMNS['id'];
        $direction = $filter->sortDir === 'asc' ? 'ASC' : 'DESC';
        $queryBuilder->orderBy($sortColumn, $direction);

        if ($sortColumn !== self::SORT_COLUMNS['id']) {
            $queryBuilder->addOrderBy('w.id', 'DESC');
        }

        $offset = ($page - 1) * $limit;
        $queryBuilder->setFirstResult($offset)->setMaxResults($limit);

        // getScalarResult() возвращает плоский массив (без вложенных индексов)
        $items = $queryBuilder->getQuery()->getScalarResult();

        $countItems = $countQueryBuilder->select('COUNT(w.id)')
            ->setFirstResult(null)
            ->setMaxResults(null)
            ->getQuery()
            ->getSingleScalarResult();

        return [
            'items' => $items,
            'total' => (int) $countItems,
        ];
    }

    /**
     * Число активных записей виджета выбранного типа, кроме редактируемой.
     * Нужен сервису админки для лимита MAX_ACTIVE на тип.
     */
    public function countActiveExcluding(string $type, ?WidgetProduct $exclude): int
    {
        $queryBuilder = $this->createQueryBuilder('w')
            ->select('COUNT(w.id)')
            ->andWhere('w.type = :type')
            ->andWhere('w.status = true')
            ->setParameter('type', $type);

        if (null !== $exclude && null !== $exclude->getId()) {
            $queryBuilder->andWhere('w.id != :exclude')
                ->setParameter('exclude', (int) $exclude->getId());
        }

        return (int) $queryBuilder->getQuery()->getSingleScalarResult();
    }

    /**
     * Число активных записей выбранного типа с тем же товаром, кроме редактируемой.
     * Один товар не показывается в активном виджете дважды.
     */
    public function countActiveByProduct(string $type, Product $product, ?WidgetProduct $exclude): int
    {
        $queryBuilder = $this->createQueryBuilder('w')
            ->select('COUNT(w.id)')
            ->andWhere('w.type = :type')
            ->andWhere('w.status = true')
            ->andWhere('w.product = :product')
            ->setParameter('type', $type)
            ->setParameter('product', $product);

        if (null !== $exclude && null !== $exclude->getId()) {
            $queryBuilder->andWhere('w.id != :exclude')
                ->setParameter('exclude', (int) $exclude->getId());
        }

        return (int) $queryBuilder->getQuery()->getSingleScalarResult();
    }
}
