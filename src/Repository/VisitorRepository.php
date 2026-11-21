<?php

declare(strict_types=1);

namespace App\Repository;

use App\Dto\Admin\VisitorFilter;
use App\Entity\Visitor;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

class VisitorRepository extends ServiceEntityRepository
{
    /** Поля, по которым разрешена сортировка визитов. */
    private const array SORT_COLUMNS = [
        'id' => 'v.id',
        'ip' => 'v.ip',
        'country' => 'v.country',
        'city' => 'v.city',
        'created_at' => 'v.created_at',
    ];

    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Visitor::class);
    }

    /**
     * Список визитов с фильтрацией, сортировкой и постраничной навигацией.
     * Только чтение: визиты создаёт VisitorTrackingSubscriber, админка их не меняет.
     *
     * @return array{items: list<array<string, mixed>>, total: int}
     */
    public function findPaginatedWithFilter(
        VisitorFilter $filter,
        int $page = 1,
        int $limit = 10
    ): array {
        $queryBuilder = $this->createQueryBuilder('v')
            ->select(
                'v.id',
                'v.ip',
                'v.country',
                'v.city',
                'v.latitude',
                'v.longitude',
                'v.created_at'
            );

        if ($filter->id !== null) {
            $queryBuilder->andWhere('v.id = :id')
                ->setParameter('id', $filter->id);
        }

        // IP точным значением: колонка строковая и проиндексирована, LIKE не использует индекс.
        if ($filter->ip !== null && $filter->ip !== '') {
            $queryBuilder->andWhere('v.ip = :ip')
                ->setParameter('ip', $filter->ip);
        }

        if ($filter->country !== null && $filter->country !== '') {
            $queryBuilder->andWhere('v.country LIKE :country')
                ->setParameter('country', '%' . $filter->country . '%');
        }

        if ($filter->city !== null && $filter->city !== '') {
            $queryBuilder->andWhere('v.city LIKE :city')
                ->setParameter('city', '%' . $filter->city . '%');
        }

        if ($filter->dateFrom !== null) {
            $queryBuilder->andWhere('v.created_at >= :from')
                ->setParameter('from', $filter->dateFrom);
        }

        if ($filter->dateTo !== null) {
            $queryBuilder->andWhere('v.created_at < :to')
                ->setParameter('to', $filter->dateTo);
        }

        $countQueryBuilder = clone $queryBuilder;

        $sortColumn = self::SORT_COLUMNS[$filter->sortBy] ?? self::SORT_COLUMNS['created_at'];
        $direction = $filter->sortDir === 'asc' ? 'ASC' : 'DESC';
        $queryBuilder->orderBy($sortColumn, $direction);

        // Второй ключ сортировки: id, чтобы порядок был стабильным внутри одной даты.
        if ($sortColumn !== self::SORT_COLUMNS['id']) {
            $queryBuilder->addOrderBy('v.id', 'DESC');
        }

        $offset = ($page - 1) * $limit;
        $queryBuilder->setFirstResult($offset)->setMaxResults($limit);

        // getScalarResult() возвращает плоский массив (без вложенных индексов)
        $items = $queryBuilder->getQuery()->getScalarResult();

        $countItems = $countQueryBuilder->select('COUNT(v.id)')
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
     * Количество уникальных посетителей: один посетитель считается по IP.
     * Если передан $from — учитываются только посещения начиная с этой даты.
     */
    public function countUniqueVisitors(?\DateTimeImmutable $from = null): int
    {
        return $this->countScalar('COUNT(DISTINCT v.ip)', $from);
    }

    /**
     * Количество визитов (каждая запись visitors - это один визит одной сессии).
     */
    public function countVisits(?\DateTimeImmutable $from = null): int
    {
        return $this->countScalar('COUNT(v.id)', $from);
    }

    /**
     * Визиты по дням периода: «2025-03-01» => количество визитов.
     * DQL не имеет функции DATE(), поэтому группировка по дню выполняется в PHP над выборкой created_at;
     * объём выборки ограничен одним календарным месяцем. При росте трафика стоит кэшировать результат.
     *
     * @return array<string, int>
     */
    public function countVisitsByDay(\DateTimeImmutable $from, ?\DateTimeImmutable $to = null): array
    {
        $result = [];

        foreach ($this->dayRows(['v.id', 'v.created_at'], $from, $to) as $row) {
            $day = self::dayKey($row['created_at']);

            $result[$day] = ($result[$day] ?? 0) + 1;
        }

        ksort($result);

        return $result;
    }

    /**
     * Уникальные посетители по дням периода: один IP считается один раз за день.
     *
     * @return array<string, int>
     */
    public function countUniqueVisitorsByDay(\DateTimeImmutable $from, ?\DateTimeImmutable $to = null): array
    {
        $ipsByDay = [];

        foreach ($this->dayRows(['v.ip', 'v.created_at'], $from, $to) as $row) {
            $ipsByDay[self::dayKey($row['created_at'])][(string) $row['ip']] = true;
        }

        $result = [];
        foreach ($ipsByDay as $day => $ips) {
            $result[$day] = count($ips);
        }

        ksort($result);

        return $result;
    }

    /**
     * @param list<string> $columns
     *
     * @return list<array<string, mixed>>
     */
    private function dayRows(array $columns, \DateTimeImmutable $from, ?\DateTimeImmutable $to): array
    {
        $queryBuilder = $this->createQueryBuilder('v')
            ->select(...$columns)
            ->andWhere('v.created_at >= :from')
            ->setParameter('from', $from);

        if ($to !== null) {
            $queryBuilder->andWhere('v.created_at < :to')
                ->setParameter('to', $to);
        }

        return $queryBuilder->getQuery()->getScalarResult();
    }

    /** Нормализация значения DATETIME к ключу дня «Y-m-d» (PDO возвращает строку, PostgreSQL — со смещением). */
    private static function dayKey(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        return (new \DateTimeImmutable((string) $value))->format('Y-m-d');
    }

    private function countScalar(string $expression, ?\DateTimeImmutable $from): int
    {
        $queryBuilder = $this->createQueryBuilder('v')
            ->select($expression);

        if ($from !== null) {
            $queryBuilder->andWhere('v.created_at >= :from')
                ->setParameter('from', $from);
        }

        return (int) $queryBuilder->getQuery()->getSingleScalarResult();
    }
}
