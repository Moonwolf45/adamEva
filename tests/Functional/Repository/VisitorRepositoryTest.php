<?php

declare(strict_types=1);

namespace App\Tests\Functional\Repository;

use App\Entity\Visitor;
use App\Repository\VisitorRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Functional-тесты счётчиков посетителей дашборда через dama/doctrine-test-bundle (rollback после теста).
 * created_at проставляется Gedmo Timestampable при flush, поэтому точные даты для границ задаются прямой вставкой.
 */
final class VisitorRepositoryTest extends KernelTestCase {
    private VisitorRepository $repository;

    private EntityManagerInterface $entityManager;

    protected function setUp(): void {
        parent::setUp();

        self::bootKernel();

        $manager = static::getContainer()->get('doctrine');

        $this->entityManager = $manager->getManager();

        $this->repository = $manager->getRepository(Visitor::class);
    }

    /** Прямая вставка строки visitors с контролируемой датой визита; дама-транзакция откатится после теста. */
    private function insertVisit(string $ip, \DateTimeImmutable $createdAt): void {
        $this->entityManager->getConnection()->executeStatement(
            'INSERT INTO visitors (ip, created_at) VALUES (:ip, :created_at)',
            ['ip' => $ip, 'created_at' => $createdAt->format('Y-m-d H:i:s')],
        );
    }

    public function testCountVisitsCountsEveryRowAndCountUniqueVisitorsByIp(): void {
        // Один IP дважды + один уникальный IP: визитов 3, уникальных 2.
        $baselineVisits = $this->repository->countVisits();

        $baselineUnique = $this->repository->countUniqueVisitors();

        foreach (['10.77.1.1', '10.77.1.1', '10.77.2.2'] as $ip) {
            $this->insertVisit($ip, new \DateTimeImmutable('2001-03-05 12:00:00'));
        }

        self::assertSame($baselineVisits + 3, $this->repository->countVisits());

        self::assertSame($baselineUnique + 2, $this->repository->countUniqueVisitors());
    }

    /** Граница from включительна (>=): строка на границе учитывается, строка до границы — нет. */
    public function testCountersFilterByFromBoundaryInclusively(): void {
        $boundary = new \DateTimeImmutable('first day of this month 00:00:00');

        $baselineCurrent = $this->repository->countVisits($boundary);

        $baselineTotal = $this->repository->countVisits();

        // Строки до границы и ровно на границе (секунда позже тоже включительно).
        $this->insertVisit('10.99.1.1', $boundary->modify('-1 second'));

        $this->insertVisit('10.99.2.2', $boundary);

        // На границе включительно: видна только строка, созданная на границе.
        self::assertSame($baselineCurrent + 1, $this->repository->countVisits($boundary));

        // Total-счётчик без даты учитывает обе строки.
        self::assertSame($baselineTotal + 2, $this->repository->countVisits());
    }

    /** Визиты по дням: каждая строка — один визит своего дня; дни без данных отсутствуют в выборке. */
    public function testCountVisitsByDayGroupsByDayWithinRange(): void {
        $firstDay = new \DateTimeImmutable('first day of this month 00:00:00');

        $dayOne = $firstDay->modify('+1 day')->format('Y-m-d');

        $dayTwo = $firstDay->modify('+2 days')->format('Y-m-d');

        $this->insertVisit('10.88.1.1', new \DateTimeImmutable($dayOne . ' 10:00:00'));

        $this->insertVisit('10.88.2.2', new \DateTimeImmutable($dayOne . ' 23:59:59'));

        $this->insertVisit('10.88.3.3', new \DateTimeImmutable($dayTwo . ' 09:00:00'));

        $byDay = $this->repository->countVisitsByDay($firstDay, $firstDay->modify('first day of next month 00:00:00'));

        self::assertSame(2, $byDay[$dayOne]);

        self::assertSame(1, $byDay[$dayTwo]);
    }

    /** Уникальные посетители по дням: один IP считается один раз за день, но учитывается в каждом своём дне. */
    public function testCountUniqueVisitorsByDayCountsIpOncePerDay(): void {
        $firstDay = new \DateTimeImmutable('first day of this month 00:00:00');

        $dayOne = $firstDay->modify('+1 day')->format('Y-m-d');

        $dayTwo = $firstDay->modify('+2 days')->format('Y-m-d');

        // Тот же IP трижды в первый день и один раз во второй.
        foreach (['10.55.1.1', '10.55.1.1', '10.55.1.1'] as $ip) {
            $this->insertVisit($ip, new \DateTimeImmutable($dayOne . ' 08:00:00'));
        }

        $this->insertVisit('10.55.1.1', new \DateTimeImmutable($dayTwo . ' 08:00:00'));

        $byDay = $this->repository->countUniqueVisitorsByDay($firstDay, $firstDay->modify('first day of next month 00:00:00'));

        self::assertSame(1, $byDay[$dayOne]);

        self::assertSame(1, $byDay[$dayTwo]);
    }

    /** Граница to исключительна (< :to): строка на границе следующего месяца не попадает в период. */
    public function testByDayExcludesRowsAtToBoundary(): void {
        $firstDay = new \DateTimeImmutable('first day of this month 00:00:00');

        $nextMonth = $firstDay->modify('first day of next month 00:00:00');

        // Последняя секунда месяца включительно, первая секунда следующего месяца — нет.
        $this->insertVisit('10.66.1.1', $nextMonth->modify('-1 second'));

        $this->insertVisit('10.66.2.2', $nextMonth);

        $byDay = $this->repository->countVisitsByDay($firstDay, $nextMonth);

        self::assertArrayHasKey($nextMonth->modify('-1 day')->format('Y-m-d'), $byDay);

        self::assertArrayNotHasKey($nextMonth->format('Y-m-d'), $byDay);
    }

    /** ORM-путь (Timestampable) тоже даёт визит: сущность создаётся без явной даты и попадает в текущий месяц. */
    public function testPersistedVisitorIsCountedInCurrentMonth(): void {
        $boundary = new \DateTimeImmutable('first day of this month 00:00:00');

        $baseline = $this->repository->countVisits($boundary);

        $this->entityManager->persist(new Visitor('10.44.1.1'));

        $this->entityManager->flush();

        self::assertSame($baseline + 1, $this->repository->countVisits($boundary));
    }
}
