<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Customer;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/**
 * @extends ServiceEntityRepository<Customer>
 */
class CustomerRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Customer::class);
    }

    /**
     * Used to upgrade (rehash) the customer's password automatically over time.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $customer, string $newHashedPassword): void
    {
        if (!$customer instanceof Customer) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $customer::class));
        }

        $customer->setPassword($newHashedPassword);
        $this->getEntityManager()->persist($customer);
        $this->getEntityManager()->flush();
    }

    /**
     * Количество всех регистраций за всё время.
     */
    public function countAll(): int
    {
        return (int) $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Количество регистраций начиная с указанной даты.
     */
    public function countSince(\DateTimeImmutable $from): int
    {
        return (int) $this->createQueryBuilder('c')
            ->select('COUNT(c.id)')
            ->andWhere('c.created_at >= :from')
            ->setParameter('from', $from)
            ->getQuery()
            ->getSingleScalarResult();
    }

    /**
     * Регистрации по дням периода «from..to»: «2025-03-01» => количество регистраций.
     * DQL не имеет функции DATE(), группировка по дню выполняется в PHP над выборкой created_at;
     * объём выборки ограничен одним календарным месяцем (дат registrations дашборда).
     * Покупатели с created_at = NULL (созданные до добавления колонки) не попадают ни в один день.
     *
     * @return array<string, int>
     */
    public function countRegistrationsByDay(\DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $rows = $this->createQueryBuilder('c')
            ->select('c.created_at')
            ->andWhere('c.created_at >= :from')
            ->andWhere('c.created_at < :to')
            ->setParameter('from', $from)
            ->setParameter('to', $to)
            ->getQuery()
            ->getScalarResult();

        $result = [];

        foreach ($rows as $row) {
            // PDO возвращает строку, PostgreSQL — DateTimeInterface; нормализуем к ключу дня.
            $value = $row['created_at'];
            $day = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : (new \DateTimeImmutable((string) $value))->format('Y-m-d');

            $result[$day] = ($result[$day] ?? 0) + 1;
        }

        ksort($result);

        return $result;
    }

    /**
     * Список покупателей для select2-выбора в админских формах.
     *
     * @return list<array{id: int, label: string}>
     */
    public function findChoicesForFilter(): array
    {
        $rows = $this->createQueryBuilder('c')
            ->select(
                'c.id',
                'c.last_name',
                'c.first_name',
                'c.second_name',
                'c.email'
            )
            ->orderBy('c.last_name', 'ASC')
            ->orderBy('c.first_name', 'ASC')
            ->orderBy('c.id', 'ASC') 
            ->getQuery() 
            ->getScalarResult();

        $choices = [];
        foreach ($rows as $row) {
            $fullName = trim($row['last_name'] . ' ' . $row['first_name'] . ' ' . $row['second_name']);

            $choices[] = [
                'id' => (int) $row['id'],
                'label' => ($fullName !== '' ? $fullName : 'Без имени') . ' <' . $row['email'] . '>',
            ];
        }

        return $choices;
    }
}
