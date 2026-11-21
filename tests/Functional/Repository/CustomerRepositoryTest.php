<?php

declare(strict_types=1);

namespace App\Tests\Functional\Repository;

use App\Entity\Customer;
use App\Repository\CustomerRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Functional-тесты счётчиков регистраций дашборда через dama/doctrine-test-bundle (rollback после каждого теста).
 */
final class CustomerRepositoryTest extends KernelTestCase {
    private CustomerRepository $repository;
    private EntityManagerInterface $entityManager;

    protected function setUp(): void {
        parent::setUp();
        self::bootKernel();

        $manager = static::getContainer()->get('doctrine');
        $this->entityManager = $manager->getManager();
        $this->repository = $manager->getRepository(Customer::class);
    }

    /** Покупатель с явной датой регистрации; .env.test не задаёт APP_TIMEZONE, поэтому дата задаётся явно. */
    private function createCustomer(string $email, \DateTimeImmutable $createdAt): Customer {
        $customer = new Customer();
        $customer->setFirstName('Тест');
        $customer->setLastName('Покупатель');
        $customer->setSecondName('Дашборд');
        $customer->setEmail($email);
        $customer->setPassword('hash');
        $customer->setCreatedAt($createdAt);

        $this->entityManager->persist($customer);

        return $customer;
    }

    /**
     * Timestampable заполняет created_at при flush (null-значение подставляется),
     * поэтому NULL-дата снимается прямым UPDATE после вставки (колонка nullable).
     */
    private function nullifyCreatedAt(Customer $customer): void {
        $this->entityManager->getConnection()->executeStatement(
            'UPDATE customers SET created_at = NULL WHERE id = :id',
            ['id' => (int) $customer->getId()],
        );
    }

    public function testCountAllCountsEveryCustomerIncludingNullDates(): void {
        $baseline = $this->repository->countAll();

        // Один покупатель с created_at, один без даты — оба должны попасть в total за всё время.
        $dated = $this->createCustomer('dashboard-countall-1@example.test', new \DateTimeImmutable('2001-03-05 12:00:00'));
        $undated = $this->createCustomer('dashboard-countall-2@example.test', new \DateTimeImmutable('2001-04-05 12:00:00'));

        $this->entityManager->flush();

        // Timestampable не даёт оставить created_at = null через ORM, дата снимается прямым UPDATE.
        $this->nullifyCreatedAt($undated);

        self::assertSame($baseline + 2, $this->repository->countAll());
    }

    /** Граница «first day of this month»: регистрации до границы не попадают в текущий месяц. */
    public function testCountSinceUsesBoundaryExclusivelyBeforeIt(): void {
        $boundary = new \DateTimeImmutable('first day of this month 00:00:00');

        $baseline = $this->repository->countSince($boundary);

        // До границы (предыдущие годы) и ровно на границе.
        $this->createCustomer('dashboard-since-old@example.test', new \DateTimeImmutable('2001-03-05 12:00:00'));
        $this->createCustomer('dashboard-since-boundary@example.test', $boundary);
        $this->createCustomer('dashboard-since-current@example.test', $boundary->modify('+3 days 12:00:00'));

        $this->entityManager->flush();

        // На границе включительно (>=), после — включительно; старая дата исключена.
        self::assertSame($baseline + 2, $this->repository->countSince($boundary));
    }

    /** Покупатель без даты регистрации не учитывается ни в одном «текущем» показателе. */
    public function testNullCreatedAtIsNotCountedInCurrentPeriod(): void {
        $boundary = new \DateTimeImmutable('first day of this month 00:00:00');

        $baseline = $this->repository->countSince($boundary);

        // Явная историческая дата, затем снятие даты прямым UPDATE — иначе Timestampable подставит «сегодня».
        $customer = $this->createCustomer('dashboard-null-date@example.test', new \DateTimeImmutable('2001-03-05 12:00:00'));

        $this->entityManager->flush();

        $this->nullifyCreatedAt($customer);

        self::assertSame($baseline, $this->repository->countSince($boundary));
    }

    /** Регистрации по дням периода; to исключительна, покупатель без даты не попадает ни в один день. */
    public function testCountRegistrationsByDayGroupsByDayWithinRange(): void {
        $firstDay = new \DateTimeImmutable('first day of this month 00:00:00');

        $nextMonth = $firstDay->modify('first day of next month 00:00:00');

        $dayOne = $firstDay->modify('+1 day')->format('Y-m-d');

        $dayTwo = $firstDay->modify('+2 days')->format('Y-m-d');

        // Baseline до вставок: фикстуры регистраций этих дат не создают, но учитываем уже существующие строки.
        $byDayBefore = $this->repository->countRegistrationsByDay($firstDay, $nextMonth);

        $this->createCustomer('dashboard-byday-1@example.test', new \DateTimeImmutable($dayOne . ' 10:00:00'));
        $this->createCustomer('dashboard-byday-2@example.test', new \DateTimeImmutable($dayOne . ' 23:59:59'));
        $this->createCustomer('dashboard-byday-3@example.test', new \DateTimeImmutable($dayTwo . ' 09:00:00'));

        // Покупатель первой секунды следующего месяца — за бортом периода (to исключительна).
        $this->createCustomer('dashboard-byday-next@example.test', $nextMonth);

        // Покупатель с NULL-датой не должен попасть ни в один день периода.
        $nullDateCustomer = $this->createCustomer('dashboard-byday-null@example.test', new \DateTimeImmutable($dayOne . ' 12:00:00'));

        $this->entityManager->flush();

        $this->nullifyCreatedAt($nullDateCustomer);

        $byDay = $this->repository->countRegistrationsByDay($firstDay, $nextMonth);

        self::assertSame(($byDayBefore[$dayOne] ?? 0) + 2, $byDay[$dayOne]);

        self::assertSame(($byDayBefore[$dayTwo] ?? 0) + 1, $byDay[$dayTwo]);

        self::assertArrayNotHasKey($nextMonth->format('Y-m-d'), $byDay);
    }
}
