<?php

declare(strict_types=1);

namespace App\Repository;

use App\Enum\OrderStatus;
use App\Entity\Order;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Order>
 */
class OrderRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry) { parent::__construct($registry, Order::class); }

    /** Количество заказов; без даты — за всё время. Отменённые заказы не учитываются. */
    public function countOrders(?\DateTimeImmutable $from = null): int { return (int) $this->countersQuery('COUNT(o.id)', $from)->getQuery()->getSingleScalarResult(); }

    /** Сумма заказов в копейках; без даты — за всё время. Отменённые не учитываются. SUM() на пустой выборке даёт NULL -> 0. */
    public function sumTotal(?\DateTimeImmutable $from = null): int { return (int) $this->countersQuery('SUM(o.total)', $from)->getQuery()->getSingleScalarResult(); }

    /** Заказы по дням периода «from..to»: «2025-03-01» => количество. Отменённые не учитываются. DQL не имеет DATE(), группировка в PHP над created_at. @return array<string,int> */
    public function countOrdersByDay(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $result = [];

        foreach ($this->dayRows($from, $to, ['o.created_at']) as $row) {
            $day = self::dayKey($row['created_at']);

            $result[$day] = ($result[$day] ?? 0) + 1;
        }

        ksort($result);

        return $result;
    }

    /** Сумма заказов в копейках по дням периода «from..to». Отменённые не учитываются. @return array<string,int> */
    public function sumTotalByDay(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $result = [];

        foreach ($this->dayRows($from, $to, ['o.total', 'o.created_at']) as $row) {
            $day = self::dayKey($row['created_at']);

            $result[$day] = ($result[$day] ?? 0) + (int) $row['total'];
        }

        ksort($result);

        return $result;
    }

    private function countersQuery(string $expression, ?\DateTimeImmutable $from): QueryBuilder
    {
        $queryBuilder = $this->createQueryBuilder('o')->select($expression)->andWhere('o.status != :cancelled')->setParameter('cancelled', OrderStatus::CANCELLED->value);

        if ($from !== null) {
            $queryBuilder->andWhere('o.created_at >= :from')->setParameter('from', $from);
        }

        return $queryBuilder;
    }

    /** Строки заказов периода для группировки по дням в PHP. Отменённые не учитываются. @param list<string> $columns @return list<array<string,mixed>> */
    private function dayRows(\DateTimeImmutable $from, \DateTimeImmutable $to, array $columns): array
    {
        return $this->createQueryBuilder('o')->select(...$columns)->andWhere('o.status != :cancelled')->andWhere('o.created_at >= :from')->andWhere('o.created_at < :to')->setParameter('cancelled', OrderStatus::CANCELLED->value)->setParameter('from', $from)->setParameter('to', $to)->getQuery()->getScalarResult();
    }

    /** Нормализация DATETIME к ключу дня «Y-m-d» (PDO — строка, PostgreSQL — DateTime). */
    private static function dayKey(mixed $value): string { return $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : (new \DateTimeImmutable((string) $value))->format('Y-m-d'); }
}
