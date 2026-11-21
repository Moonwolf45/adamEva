<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\Admin\BannerFilter;
use App\Entity\Banner;
use App\Entity\Category;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Cache\InvalidArgumentException;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

/**
 * @extends ServiceEntityRepository<Banner>
 */
class BannerRepository extends ServiceEntityRepository
{
    /** Тег кэша активных баннеров фронта; инвалидируется сервисом админки при сохранении/удалении. */
    public const string TAG_ACTIVE = 'bannersActive';

    /** Поля, по которым разрешена сортировка баннеров. */
    private const array SORT_COLUMNS = [
        'id' => 'b.id',
        'title' => 'b.title',
        'placement' => 'b.placement',
        'status' => 'b.status',
        'category' => 'c.title',
        'created_at' => 'b.created_at',
        'updated_at' => 'b.updated_at',
    ];

    private TagAwareCacheInterface $cache;

    public function __construct(ManagerRegistry $registry, TagAwareCacheInterface $tagAwareRedisPool)
    {
        parent::__construct($registry, Banner::class);

        $this->cache = $tagAwareRedisPool;
    }

    /**
     * Активные баннеры главной страницы для витрины (плоские строки, без N+1).
     *
     * @return list<array{id: int, title: string, images: list<array{image: string, description: ?string, link: ?string}>}>
     *
     * @throws InvalidArgumentException
     */
    public function homeBanners(int $limit = 5): array
    {
        return array_slice($this->activeSnapshot()['home'], 0, max(1, $limit));
    }

    /**
     * Активные баннеры страницы категории для витрины.
     *
     * @return list<array{id: int, title: string, images: list<array{image: string, description: ?string, link: ?string}>}>
     *
     * @throws InvalidArgumentException
     */
    public function categoryBanners(int $categoryId, int $limit = 5): array
    {
        return array_slice($this->activeSnapshot()['categories'][$categoryId] ?? [], 0, max(1, $limit));
    }

    /**
     * Кешируемый снимок активных баннеров витрины:
     * ['home' => [...], 'categories' => [categoryId => [...]]]
     * Картинки берутся join'ом, снимок строится одним запросом. Инвалидация —
     * тегом TAG_ACTIVE при сохранении/удалении баннера в админке.
     *
     * @return array{home: list<array<string, mixed>>, categories: array<int, list<array<string, mixed>>>}
     *
     * @throws InvalidArgumentException
     */
    public function activeSnapshot(): array
    {
        return $this->cache->get('bannersActiveSnapshot', function (ItemInterface $item): array {
            $item->tag([self::TAG_ACTIVE]);
            $item->expiresAfter(120);

            // innerJoin по картинкам: баннер без картинок карусель не показывает.
            $rows = $this->createQueryBuilder('b')
                ->select(
                    'b.id',
                    'b.title',
                    'b.placement',
                    'IDENTITY(c) AS category_id',
                    'i.image',
                    'i.description',
                    'i.link'
                )
                ->leftJoin('b.category', 'c')
                ->innerJoin('b.images', 'i')
                ->andWhere('b.status = true')
                ->orderBy('b.created_at', 'DESC')
                ->addOrderBy('b.id', 'DESC')
                ->addOrderBy('i.id', 'ASC')
                ->getQuery()
                ->getScalarResult();

            $home = [];
            $categories = [];
            $banners = [];

            foreach ($rows as $row) {
                $bannerId = (int) $row['id'];

                if (!isset($banners[$bannerId])) {
                    $banners[$bannerId] = [
                        'id' => $bannerId,
                        'title' => (string) $row['title'],
                        'images' => [],
                    ];

                    if (Banner::PLACEMENT_HOME === $row['placement']) {
                        // Ссылка на элемент снимка: картинка дописывается в тот же баннер.
                        $home[] = &$banners[$bannerId];
                    } elseif (null !== $row['category_id']) {
                        $categoryId = (int) $row['category_id'];
                        $categories[$categoryId] ??= [];
                        $categories[$categoryId][] = &$banners[$bannerId];
                    }
                }

                $banners[$bannerId]['images'][] = [
                    'image' => (string) $row['image'],
                    'description' => null === $row['description'] ? null : (string) $row['description'],
                    'link' => null === $row['link'] ? null : (string) $row['link'],
                ];
            }

            return ['home' => array_values($home), 'categories' => $categories];
        });
    }

    /**
     * Активные баннеры главной страницы, свежие первыми.
     *
     * @return list<Banner>
     */
    public function findActiveForHome(int $limit = 5): array
    {
        return $this->activeQueryBuilder()
            ->andWhere('b.placement = :placement')
            ->setParameter('placement', Banner::PLACEMENT_HOME)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Активные баннеры страницы категории, свежие первыми.
     * Размещение проверяется явно: баннер главной не попадает в выборку категории.
     *
     * @return list<Banner>
     */
    public function findActiveForCategory(Category $category, int $limit = 5): array
    {
        return $this->activeQueryBuilder()
            ->andWhere('b.placement = :placement')
            ->andWhere('b.category = :category')
            ->setParameter('placement', Banner::PLACEMENT_CATEGORY)
            ->setParameter('category', $category)
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Список баннеров с фильтрацией, сортировкой и постраничной навигацией.
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function findPaginatedWithFilter(
        BannerFilter $filter,
        int $page = 1,
        int $limit = 10
    ): array {
        // 'b' - текущий баннер, 'c' - категория, к которой он привязан
        $queryBuilder = $this->createQueryBuilder('b')
            ->select(
                'b.id',
                'b.title',
                'b.placement',
                'b.status',
                'b.created_at',
                'b.updated_at',
                'c.id AS category_id',
                'c.title AS category_title'
            )
            ->leftJoin('b.category', 'c');

        if ($filter->id !== null) {
            $queryBuilder->andWhere('b.id = :id')
                ->setParameter('id', $filter->id);
        }

        if ($filter->title !== null && $filter->title !== '') {
            $queryBuilder->andWhere('b.title LIKE :search')
                ->setParameter('search', '%' . $filter->title . '%');
        }

        if ($filter->placement !== null) {
            $queryBuilder->andWhere('b.placement = :placement')
                ->setParameter('placement', $filter->placement);
        }

        if ($filter->category !== null) {
            $queryBuilder->andWhere('c.id = :category')
                ->setParameter('category', $filter->category);
        }

        if ($filter->status !== null) {
            $queryBuilder->andWhere('b.status = :status')
                ->setParameter('status', $filter->status);
        }

        $countQueryBuilder = clone $queryBuilder;

        $sortColumn = self::SORT_COLUMNS[$filter->sortBy] ?? self::SORT_COLUMNS['id'];
        $direction = $filter->sortDir === 'asc' ? 'ASC' : 'DESC';
        $queryBuilder->orderBy($sortColumn, $direction);

        if ($sortColumn !== self::SORT_COLUMNS['id']) {
            $queryBuilder->addOrderBy('b.id', 'DESC');
        }

        $offset = ($page - 1) * $limit;
        $queryBuilder->setFirstResult($offset)->setMaxResults($limit);

        // getScalarResult() возвращает плоский массив (без вложенных индексов)
        $items = $queryBuilder->getQuery()->getScalarResult();

        $countItems = $countQueryBuilder->select('COUNT(b.id)')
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
     * Базовая выборка: только включённые баннеры, свежие первыми.
     * Категория подгружается join'ом, колонка created_at проиндексирована.
     */
    private function activeQueryBuilder(): QueryBuilder
    {
        return $this->createQueryBuilder('b')
            ->addSelect('c')
            ->leftJoin('b.category', 'c')
            ->andWhere('b.status = true')
            ->orderBy('b.created_at', 'DESC')
            ->orderBy('b.id', 'DESC');
    }
}
