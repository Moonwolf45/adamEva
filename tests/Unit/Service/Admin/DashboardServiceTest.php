<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Admin;

use App\Dto\Admin\DashboardChartSeries;
use App\Dto\Admin\DashboardStats;
use App\Repository\CustomerRepository;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use App\Repository\VisitorRepository;
use App\Service\Admin\DashboardService;
use PHPUnit\Framework\TestCase;

final class DashboardServiceTest extends TestCase {
    private VisitorRepository $visitorRepository;
    private CustomerRepository $customerRepository;
    private OrderRepository $orderRepository;
    private ProductRepository $productRepository;
    private DashboardService $service;

    /** Аргументы, с которыми репозитории были вызваны: method -> аргумент (или .current/.total для парных счётчиков). */
    private array $calls = [];

    /** Границы месяцев — те же даты, что вычисляет сервис. */
    private \DateTimeImmutable $monthStart;

    protected function setUp(): void {
        $this->visitorRepository = $this->createMock(VisitorRepository::class);
        $this->customerRepository = $this->createMock(CustomerRepository::class);
        $this->orderRepository = $this->createMock(OrderRepository::class);
        $this->productRepository = $this->createMock(ProductRepository::class);

        $this->calls = [];

        $this->monthStart = new \DateTimeImmutable('first day of this month 00:00:00');

        // Отличительные числа, чтобы проверить маппинг каждого счётчика в DTO.
        $this->recordSingle('customer', 'countSince', 7);
        $this->recordSingle('customer', 'countAll', 300);
        $this->recordPair('visitor', 'countUniqueVisitors', 40, 1500);
        $this->recordPair('visitor', 'countVisits', 90, 6000);
        $this->recordPair('order', 'countOrders', 12, 500);
        $this->recordPair('order', 'sumTotal', 300_000, 7_500_000);

        // Подневные выборки для графиков; дни без данных отсутствуют в выборке (mapByDay даст нули).
        $currentKey = $this->monthStart->format('Y-m-d');
        $fifthKey = $this->monthStart->modify('+4 days')->format('Y-m-d');

        $this->visitorRepository->method('countUniqueVisitorsByDay')
            ->willReturnCallback(function ($from, $to) use ($currentKey, $fifthKey): array {
                if ($from->format('Y-m-d') === $currentKey) {
                    $this->calls['visitorsCurrentRange'] = [$from, $to];

                    return [$currentKey => 7, $fifthKey => 5];
                }

                $this->calls['visitorsPrevRange'] = [$from, $to];

                return [$from->format('Y-m-d') => 3];
            });

        $this->orderRepository->method('countOrdersByDay')
            ->willReturnCallback(function ($from, $to) use ($currentKey): array {
                $this->calls['ordersByDayRange'] = [$from, $to];

                return [$currentKey => 4];
            });

        $this->orderRepository->method('sumTotalByDay')
            ->willReturnCallback(fn($from, $to) => [$currentKey => 129_950]);

        $this->customerRepository->method('countRegistrationsByDay')
            ->willReturnCallback(function ($from, $to) use ($currentKey): array {
                $this->calls['registrationsByDayRange'] = [$from, $to];

                return [$currentKey => 2];
            });

        $this->productRepository->method('recentForDashboard')
            ->willReturnCallback(function ($limit): array {
                $this->calls['recentForDashboard'] = $limit;

                return [['id' => 1]];
            });

        $this->service = new DashboardService($this->visitorRepository, $this->customerRepository, $this->orderRepository, $this->productRepository);
    }

    private function repository(string $key): \PHPUnit\Framework\MockObject\MockObject {
        return match ($key) {
            'visitor' => $this->visitorRepository,
            'customer' => $this->customerRepository,
            'order' => $this->orderRepository,
            'product' => $this->productRepository,
        };
    }

    /** Одиночный счётчик: запоминает переданный аргумент. */
    private function recordSingle(string $repoKey, string $method, int $result): void {
        $this->repository($repoKey)->method($method)
            ->willReturnCallback(function ($from = null) use ($method, $result): int {
                $this->calls[$method] = $from;

                return $result;
            });
    }

    /** Парный счётчик (current/total): вызывается дважды, различается по null-аргументу total. */
    private function recordPair(string $repoKey, string $method, int $currentResult, int $totalResult): void {
        $this->repository($repoKey)->method($method)
            ->willReturnCallback(function ($from = null) use ($method, $currentResult, $totalResult): int {
                if ($from === null) {
                    $this->calls[$method . '.total'] = true;

                    return $totalResult;
                }

                $this->calls[$method . '.current'] = $from;

                return $currentResult;
            });
    }

    public function testStatsDelegatesToRepositoryCounters(): void {
        self::assertInstanceOf(DashboardStats::class, $this->service->stats());

        foreach (['countSince', 'countAll', 'countUniqueVisitors.current', 'countUniqueVisitors.total', 'countVisits.current', 'countVisits.total', 'countOrders.current', 'countOrders.total', 'sumTotal.current', 'sumTotal.total'] as $key) {
            self::assertArrayHasKey($key, $this->calls, sprintf('Counter %s was not used.', $key));
        }
    }

    public function testRegistrationsAreMappedFromCountSinceAndCountAll(): void {
        $stats = $this->service->stats();

        self::assertSame(7, $stats->registrationsCurrent);
        self::assertSame(300, $stats->registrationsTotal);
    }

    public function testVisitorsAndVisitsAreMappedWithTotals(): void {
        $stats = $this->service->stats();

        self::assertSame(40, $stats->uniqueVisitorsCurrent);
        self::assertSame(1500, $stats->uniqueVisitorsTotal);
        self::assertSame(90, $stats->visitsCurrent);
        self::assertSame(6000, $stats->visitsTotal);
    }

    /** Регрессия: показатели заказов/продаж приходят из OrderRepository. */
    public function testOrdersAndSalesAreMappedWithTotals(): void {
        $stats = $this->service->stats();

        self::assertSame(12, $stats->ordersCurrent);
        self::assertSame(500, $stats->ordersTotal);
        self::assertSame(300_000, $stats->salesCurrent);
        self::assertSame(7_500_000, $stats->salesTotal);

        // Сумма форматируется как деньги из копеек.
        self::assertSame('3 000,00 ₽', $stats->formattedSalesCurrent());
    }

    /** Граница периода — первый день текущего месяца; total-счётчики вызываются без даты. */
    public function testPeriodStartIsFirstDayOfCurrentMonth(): void {
        $expected = new \DateTimeImmutable('first day of this month 00:00:00');

        $stats = $this->service->stats();

        self::assertSame($expected->format('Y-m-d H:i:s'), $stats->periodStart->format('Y-m-d H:i:s'));

        foreach (['countSince', 'countUniqueVisitors.current', 'countVisits.current', 'countOrders.current', 'sumTotal.current'] as $key) {
            $from = $this->calls[$key];

            self::assertInstanceOf(\DateTimeImmutable::class, $from, sprintf('%s must receive a DateTimeImmutable boundary.', $key));
            self::assertSame($stats->periodStart->format('Y-m-d H:i:s'), $from->format('Y-m-d H:i:s'));
            self::assertSame('1', $from->format('j'));
            self::assertSame('00:00:00', $from->format('H:i:s'));
        }

        foreach (['countAll', 'countUniqueVisitors.total', 'countVisits.total', 'countOrders.total', 'sumTotal.total'] as $key) {
            self::assertNull($this->calls[$key], sprintf('%s must be called without a date.', $key));
        }
    }

    public function testPeriodLabelMatchesComputedMonth(): void {
        $stats = $this->service->stats();

        self::assertMatchesRegularExpression(
            '/^(январь|февраль|март|апрель|май|июнь|июль|август|сентябрь|октябрь|ноябрь|декабрь) \d{4}$/',
            $stats->periodLabel(),
        );
    }

    /** Регрессия: сервис не собирает QueryBuilder сам; публичный API — счётчики, товары и серии. */
    public function testServiceDoesNotBuildQueryBuilderItself(): void {
        $source = (string) file_get_contents((string) (new \ReflectionClass(DashboardService::class))->getFileName());

        self::assertStringNotContainsString('createQueryBuilder', $source);

        $publicMethods = array_map(static fn(\ReflectionMethod $m): string => $m->getName(), (new \ReflectionClass(DashboardService::class))->getMethods(\ReflectionMethod::IS_PUBLIC));
        unset($publicMethods[array_search('__construct', $publicMethods, true)]);

        $actual = $publicMethods;
        sort($actual);

        $expected = ['recentProducts', 'salesSeries', 'stats', 'visitorsSeries'];

        self::assertSame($expected, $actual);
    }

    public function testRepositoriesAreInjectedOnceAndUsedOncePerMetric(): void {
        $visitorCalls = 0;
        $orderCalls = 0;

        foreach (['countUniqueVisitors', 'countVisits'] as $method) {
            $this->visitorRepository->method($method)->willReturnCallback(function ($from = null) use (&$visitorCalls): int {
                $visitorCalls++;

                return 1;
            });
        }

        foreach (['countOrders', 'sumTotal'] as $method) {
            $this->orderRepository->method($method)->willReturnCallback(function ($from = null) use (&$orderCalls): int {
                $orderCalls++;

                return 1;
            });
        }

        $this->customerRepository->method('countSince')->willReturn(1);
        $this->customerRepository->method('countAll')->willReturn(1);

        $this->service->stats();

        self::assertSame(4, $visitorCalls, 'Each visitor counter must be called exactly once per stats().');
        self::assertSame(4, $orderCalls, 'Each order counter must be called exactly once per stats().');
    }

    /** Карточка «Товары»: сервис делегирует репозиторию с лимитом по умолчанию 5. */
    public function testRecentProductsDelegatesToProductRepository(): void {
        self::assertSame([['id' => 1]], $this->service->recentProducts());
        self::assertSame(5, $this->calls['recentForDashboard']);
    }

    public function testVisitorsSeriesLabelsAreDaysOfCurrentMonth(): void {
        $series = $this->service->visitorsSeries();

        self::assertInstanceOf(DashboardChartSeries::class, $series);

        $days = (int) $this->monthStart->format('t');

        self::assertSame(array_map(static fn(int $day): string => (string) $day, range(1, $days)), $series->labels);
        self::assertSame(['Текущий месяц', 'Предыдущий месяц'], array_column($series->series, 'name'));
    }

    /** Подневные значения индексируются числом дня; дни без данных получают 0; границы месяцев корректны. */
    public function testVisitorsSeriesDataAndRanges(): void {
        $series = $this->service->visitorsSeries();

        $days = (int) $this->monthStart->format('t');

        // Серия предыдущего месяца строится по числу дней именно предыдущего месяца.
        $previousDays = (int) $this->monthStart->modify('first day of previous month 00:00:00')->format('t');

        [$current, $previous] = $series->series;

        self::assertCount($days, $current['data']);
        self::assertSame(7, $current['data'][0]);
        self::assertSame(5, $current['data'][4]);
        self::assertSame(0, array_sum($current['data']) - 12);

        self::assertCount($previousDays, $previous['data']);
        self::assertSame(3, $previous['data'][0]);

        // Текущий месяц: [first day of this month, first day of next month).
        self::assertSame([$this->monthStart->format('Y-m-d H:i:s'), $this->monthStart->modify('first day of next month 00:00:00')->format('Y-m-d H:i:s')], array_map(static fn(\DateTimeImmutable $d): string => $d->format('Y-m-d H:i:s'), $this->calls['visitorsCurrentRange']));

        // Предыдущий месяц: [first day of prev month, first day of this month).
        self::assertSame([$this->monthStart->modify('first day of previous month 00:00:00')->format('Y-m-d H:i:s'), $this->monthStart->format('Y-m-d H:i:s')], array_map(static fn(\DateTimeImmutable $d): string => $d->format('Y-m-d H:i:s'), $this->calls['visitorsPrevRange']));
    }

    /** График продаж: заказы, сумма в рублях (копейки -> intdiv) и регистрации текущего месяца. */
    public function testSalesSeriesNamesValuesAndRanges(): void {
        $series = $this->service->salesSeries();

        $days = (int) $this->monthStart->format('t');

        self::assertSame(['Заказы', 'Сумма, ₽', 'Регистрации'], array_column($series->series, 'name'));
        self::assertSame(3, $series->countSeries());

        [$orders, $sums, $registrations] = $series->series;

        self::assertCount($days, $orders['data']);
        self::assertSame(4, $orders['data'][0]);

        // 129950 копеек -> 1299 рублей.
        self::assertSame(1299, $sums['data'][0]);

        self::assertSame(2, $registrations['data'][0]);

        self::assertSame([$this->monthStart->format('Y-m-d H:i:s'), $this->monthStart->modify('first day of next month 00:00:00')->format('Y-m-d H:i:s')], array_map(static fn(\DateTimeImmutable $d): string => $d->format('Y-m-d H:i:s'), $this->calls['ordersByDayRange']));

        // Регистрации графика продаж собираются по границам текущего месяца.
        self::assertArrayHasKey('registrationsByDayRange', $this->calls, 'countRegistrationsByDay must be called for the sales chart.');

        self::assertSame([$this->monthStart->format('Y-m-d H:i:s'), $this->monthStart->modify('first day of next month 00:00:00')->format('Y-m-d H:i:s')], array_map(static fn(\DateTimeImmutable $d): string => $d->format('Y-m-d H:i:s'), $this->calls['registrationsByDayRange']));
    }
}
