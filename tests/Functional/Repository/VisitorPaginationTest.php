<?php

declare(strict_types=1);

namespace App\Tests\Functional\Repository;

use App\Dto\Admin\VisitorFilter;
use App\Entity\Visitor;
use App\Repository\VisitorRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Functional-тесты админского списка визитов через dama/doctrine-test-bundle (rollback после теста).
 * created_at проставляется прямой вставкой, чтобы границы периода проверялись явно.
 */
final class VisitorPaginationTest extends KernelTestCase {
    private VisitorRepository $repository;

    private EntityManagerInterface $entityManager;

    protected function setUp(): void {
        parent::setUp();

        self::bootKernel();

        $manager = static::getContainer()->get('doctrine');

        $this->entityManager = $manager->getManager();

        $this->repository = $manager->getRepository(Visitor::class);
    }

    /** Прямая вставка визита с контролируемой датой и опциональной страной/городом. */
    private function insertVisit(string $ip, \DateTimeImmutable $createdAt, ?string $country = null, ?string $city = null): int {
        $this->entityManager->getConnection()->executeStatement(
            'INSERT INTO visitors (ip, country, city, created_at)'
            . ' VALUES (:ip, :country, :city, :created_at)',
            [
                'ip' => $ip,
                'country' => $country,
                'city' => $city,
                'created_at' => $createdAt->format('Y-m-d H:i:s'),
            ],
        );

        return (int) $this->entityManager->getConnection()->lastInsertId();
    }

    private function filter(
        ?int $id = null,
        ?string $ip = null,
        ?string $country = null,
        ?string $city = null,
        ?\DateTimeImmutable $dateFrom = null,
        ?\DateTimeImmutable $dateTo = null,
        string $sortBy = 'created_at',
        string $sortDir = 'desc',
    ): VisitorFilter {
        return new VisitorFilter($id, $ip, $country, $city, $dateFrom, $dateTo, $sortBy, $sortDir);
    }

    /** Список визитов без фильтра содержит все созданные строки; колонки скалярной выборки. */
    public function testFindPaginatedWithFilterReturnsCreatedRowsAndColumns(): void {
        $first = $this->insertVisit('10.20.1.1', new \DateTimeImmutable('2001-06-01 10:00:00'), 'СтранаА', 'ГородА');

        $second = $this->insertVisit('10.20.2.2', new \DateTimeImmutable('2001-06-02 10:00:00'), 'СтранаБ', 'ГородБ');

        $result = $this->repository->findPaginatedWithFilter($this->filter(), 1, 50);

        $ids = array_map(static fn(array $row): int => (int) $row['id'], $result['items']);

        self::assertContains($first, $ids);

        self::assertContains($second, $ids);

        self::assertSame(
            ['id', 'ip', 'country', 'city', 'latitude', 'longitude', 'created_at'],
            array_keys($result['items'][array_key_first($result['items'])]),
        );

        self::assertGreaterThanOrEqual(2, $result['total']);
    }

    /** Точный IP: строка совпадает, похожий IP не попадает (LIKE не используется). */
    public function testIpFilterIsExactMatch(): void {
        $exact = $this->insertVisit('10.30.1.1', new \DateTimeImmutable('2001-07-01 10:00:00'));

        $similar = $this->insertVisit('10.30.1.10', new \DateTimeImmutable('2001-07-02 10:00:00'));

        $ids = array_map(
            static fn(array $row): int => (int) $row['id'],
            $this->repository->findPaginatedWithFilter($this->filter(ip: '10.30.1.1'), 1, 50)['items'],
        );

        self::assertContains($exact, $ids);

        self::assertNotContains($similar, $ids, 'Точный фильтр IP не должен подбирать похожие адреса.');
    }

    /** Страна и город фильтруются LIKE; отсутствующее значение (NULL) не проходит фильтр. */
    public function testCountryAndCityFiltersUseLikeAndSkipNulls(): void {
        $matched = $this->insertVisit('10.40.1.1', new \DateTimeImmutable('2001-08-01 10:00:00'), 'Страна-Баннер', 'Город-Баннер');

        $notMatched = $this->insertVisit('10.40.2.2', new \DateTimeImmutable('2001-08-02 10:00:00'), 'ДругаяСтрана', 'ДругойГород');

        $nullRow = $this->insertVisit('10.40.3.3', new \DateTimeImmutable('2001-08-03 10:00:00'));

        $byCountry = array_map(
            static fn(array $row): int => (int) $row['id'],
            $this->repository->findPaginatedWithFilter($this->filter(country: 'Баннер'), 1, 50)['items'],
        );

        self::assertContains($matched, $byCountry);

        self::assertNotContains($notMatched, $byCountry);

        self::assertNotContains($nullRow, $byCountry, 'Строка без страны не проходит фильтр по стране.');

        $byCity = array_map(
            static fn(array $row): int => (int) $row['id'],
            $this->repository->findPaginatedWithFilter($this->filter(city: 'Баннер'), 1, 50)['items'],
        );

        self::assertContains($matched, $byCity);

        self::assertNotContains($notMatched, $byCity);
    }

    /** Границы периода: dateFrom включительно (>=), dateTo исключительно (<). */
    public function testDateRangeBoundariesAreInclusiveFromExclusiveTo(): void {
        $from = new \DateTimeImmutable('2001-09-10 00:00:00');

        $to = new \DateTimeImmutable('2001-09-12 00:00:00');

        $before = $this->insertVisit('10.50.1.1', $from->modify('-1 second'));

        $onFrom = $this->insertVisit('10.50.2.2', $from);

        $inside = $this->insertVisit('10.50.3.3', new \DateTimeImmutable('2001-09-11 12:00:00'));

        $onTo = $this->insertVisit('10.50.4.4', $to);

        $ids = array_map(
            static fn(array $row): int => (int) $row['id'],
            $this->repository->findPaginatedWithFilter($this->filter(dateFrom: $from, dateTo: $to), 1, 50)['items'],
        );

        self::assertNotContains($before, $ids, 'Визит до границы периода не учитывается.');

        self::assertContains($onFrom, $ids, 'Визит ровно на границе from учитывается включительно.');

        self::assertContains($inside, $ids);

        self::assertNotContains($onTo, $ids, 'Визит на границе to не учитывается (граница эксклюзивна).');
    }

    /** Сортировка created_at DESC + второй ключ id DESC даёт стабильный порядок внутри одной даты. */
    public function testSortingByCreatedAtDescIsStableWithinSameDate(): void {
        // Даты в будущем и узкий период: в окне только строки, созданные тестом,
        // поэтому порядок проверим без зависимости от данных тестовой БД.
        $date = new \DateTimeImmutable('2099-10-05 12:00:00');

        $first = $this->insertVisit('10.60.1.1', $date);

        $second = $this->insertVisit('10.60.2.2', $date);

        $older = $this->insertVisit('10.60.3.3', $date->modify('-1 day'));

        $rows = $this->repository->findPaginatedWithFilter(
            $this->filter(dateFrom: new \DateTimeImmutable('2099-10-04 00:00:00'), dateTo: new \DateTimeImmutable('2099-10-06 00:00:00')),
            1,
            50,
        )['items'];

        // Свежие визиты первыми; внутри одной даты — по id DESC.
        self::assertSame($second, (int) $rows[0]['id']);

        self::assertSame($first, (int) $rows[1]['id']);

        self::assertContains($older, array_map(static fn(array $row): int => (int) $row['id'], $rows));

        // created_at убывает по списку: каждый следующий визит не новее предыдущего.
        $timestamps = array_map(static fn(array $row): string => (string) $row['created_at'], $rows);

        for ($i = 1; $i < count($timestamps); $i++) {
            self::assertLessThanOrEqual(
                strtotime($timestamps[$i - 1]),
                strtotime($timestamps[$i]),
                'Порядок created_at DESC нарушен.',
            );
        }
    }

    /** Пагинация: limit задаёт размер страницы, offset смещает окно; total не зависит от limit. */
    public function testPaginationLimitAndOffset(): void {
        // Окно ограничено периодом: total == 5 только за счёт созданных строк.
        $base = new \DateTimeImmutable('2099-11-01 00:00:00');

        $ids = [];

        for ($i = 1; $i <= 5; $i++) {
            $ids[] = $this->insertVisit('10.70.' . $i . '.1', $base->modify('+' . $i . ' days'));
        }

        $windowTo = $base->modify('+6 days');

        // Сортировка created_at DESC: страницы — свежие визиты первыми.
        $firstPage = $this->repository->findPaginatedWithFilter(
            $this->filter(dateFrom: $base, dateTo: $windowTo),
            1,
            2,
        );

        $secondPage = $this->repository->findPaginatedWithFilter(
            $this->filter(dateFrom: $base, dateTo: $windowTo),
            2,
            2,
        );

        self::assertCount(2, $firstPage['items']);

        self::assertCount(2, $secondPage['items']);

        self::assertSame($ids[4], (int) $firstPage['items'][0]['id'], 'Первая страница начинается с самого свежего визита.');

        self::assertSame($ids[3], (int) $firstPage['items'][1]['id']);

        self::assertSame($ids[2], (int) $secondPage['items'][0]['id'], 'Вторая страница продолжает окно со смещением offset.');

        self::assertSame(5, $firstPage['total']);

        self::assertSame(5, $secondPage['total'], 'Total не зависит от limit.');
    }

    /** Сортировка по ip: asc; второй ключ id DESC сохраняет детерминированный порядок. */
    public function testSortingByIpAsc(): void {
        // Узкий период в будущем: в окне ровно два созданных визита.
        $a = $this->insertVisit('10.80.1.1', new \DateTimeImmutable('2099-12-01 10:00:00'));

        $b = $this->insertVisit('10.80.2.2', new \DateTimeImmutable('2099-12-02 10:00:00'));

        $rows = $this->repository->findPaginatedWithFilter(
            $this->filter(sortBy: 'ip', sortDir: 'asc', dateFrom: new \DateTimeImmutable('2099-12-01 00:00:00'), dateTo: new \DateTimeImmutable('2099-12-03 00:00:00')),
            1,
            50,
        )['items'];

        // ip сортируется лексикографически по возрастанию: каждый следующий не меньше предыдущего.
        $ips = array_map(static fn(array $row): string => (string) $row['ip'], $rows);

        for ($i = 1; $i < count($ips); $i++) {
            self::assertLessThanOrEqual($ips[$i - 1], $ips[$i], 'Порядок ip ASC нарушен.');
        }

        self::assertContains($a, array_map(static fn(array $row): int => (int) $row['id'], $rows));

        self::assertContains($b, array_map(static fn(array $row): int => (int) $row['id'], $rows));

        // ip сортируется лексикографически по возрастанию.
        self::assertSame('10.80.1.1', $rows[0]['ip']);
    }

    /** Фильтр по id: возвращается ровно одна строка. */
    public function testIdFilterReturnsSingleRow(): void {
        $target = $this->insertVisit('10.90.1.1', new \DateTimeImmutable('2002-01-01 10:00:00'), 'СтранаИд', 'ГородИд');

        $this->insertVisit('10.90.2.2', new \DateTimeImmutable('2002-01-02 10:00:00'));

        $result = $this->repository->findPaginatedWithFilter($this->filter(id: $target), 1, 50);

        self::assertCount(1, $result['items']);

        self::assertSame($target, (int) $result['items'][0]['id']);

        self::assertSame(1, $result['total']);
    }
}
