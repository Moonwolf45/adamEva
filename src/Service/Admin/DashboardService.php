<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Dto\Admin\DashboardChartSeries;
use App\Dto\Admin\DashboardStats;
use App\Repository\CustomerRepository;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use App\Repository\VisitorRepository;

/**
 * Собирает показатели админского дашборда за текущий календарный месяц и за всё время,
 * а также подневные серии для графиков карточек.
 */
final class DashboardService {
    public function __construct(
        private readonly VisitorRepository $visitorRepository,
        private readonly CustomerRepository $customerRepository,
        private readonly OrderRepository $orderRepository,
        private readonly ProductRepository $productRepository,
    ) {}

    /** Основной показатель карточек — текущий календарный месяц, вторичная строка — total за всё время. */
    public function stats(): DashboardStats {
        // Граница текущего периода — из тех же границ месяцев, что используют графики.
        [$periodStart] = self::monthBoundaries()[0];

        return new DashboardStats(
            periodStart: $periodStart,
            registrationsCurrent: $this->customerRepository->countSince($periodStart),
            registrationsTotal: $this->customerRepository->countAll(),
            uniqueVisitorsCurrent: $this->visitorRepository->countUniqueVisitors($periodStart),
            uniqueVisitorsTotal: $this->visitorRepository->countUniqueVisitors(),
            visitsCurrent: $this->visitorRepository->countVisits($periodStart),
            visitsTotal: $this->visitorRepository->countVisits(),
            ordersCurrent: $this->orderRepository->countOrders($periodStart),
            ordersTotal: $this->orderRepository->countOrders(),
            salesCurrent: $this->orderRepository->sumTotal($periodStart),
            salesTotal: $this->orderRepository->sumTotal(),
        );
    }

    /** Последние активные товары для карточки «Товары». @return list<array<string, mixed>> */
    public function recentProducts(int $limit = 5): array { return $this->productRepository->recentForDashboard($limit); }

    /** График посетителей: уникальные посетители (по IP) по дням текущего и предыдущего месяцев. */
    public function visitorsSeries(): DashboardChartSeries {
        [$currentMonth, $previousMonth] = self::monthBoundaries();

        return new DashboardChartSeries(
            labels: DashboardChartSeries::monthLabels($currentMonth[0]),
            series: [
                self::series('Текущий месяц', self::mapByDay(self::daysInMonth($currentMonth[0]), $this->visitorRepository->countUniqueVisitorsByDay(...$currentMonth))),
                self::series('Предыдущий месяц', self::mapByDay(self::daysInMonth($previousMonth[0]), $this->visitorRepository->countUniqueVisitorsByDay(...$previousMonth))),
            ],
        );
    }

    /** График продаж: заказы, сумма заказов в рублях и регистрации по дням текущего месяца. */
    public function salesSeries(): DashboardChartSeries {
        [$currentMonth] = self::monthBoundaries();

        $days = self::daysInMonth($currentMonth[0]);

        // Сумма копеек -> рубли.
        $sums = array_map(static fn(int $kopecks): int => intdiv($kopecks, 100), $this->orderRepository->sumTotalByDay(...$currentMonth));

        return new DashboardChartSeries(
            labels: DashboardChartSeries::monthLabels($currentMonth[0]),
            series: [
                self::series('Заказы', self::mapByDay($days, $this->orderRepository->countOrdersByDay(...$currentMonth))),
                self::series('Сумма, ₽', self::mapByDay($days, $sums)),
                self::series('Регистрации', self::mapByDay($days, $this->customerRepository->countRegistrationsByDay(...$currentMonth))),
            ],
        );
    }

    /** Границы месяцев: [текущий месяц, предыдущий месяц], каждый — пара «начало включительно, конец исключительно». */
    private static function monthBoundaries(): array {
        $firstDayOfThisMonth = new \DateTimeImmutable('first day of this month 00:00:00');

        return [[$firstDayOfThisMonth, $firstDayOfThisMonth->modify('first day of next month 00:00:00')], [$firstDayOfThisMonth->modify('first day of previous month 00:00:00'), $firstDayOfThisMonth]];
    }

    /** Число дней месяца, начинающегося переданной датой. */
    private static function daysInMonth(\DateTimeImmutable $firstDayOfMonth): int { return (int) $firstDayOfMonth->format('t'); }

    /** Выборка «Y-m-d => значение» -> список значений по числам дня 1..$days; дни без данных дают 0. @return list<int|float> */
    private static function mapByDay(int $days, array $byDay): array {
        $result = array_fill(1, $days, 0);

        foreach ($byDay as $dayKey => $value) {
            // Ключу «2025-03-05» соответствует день 5; серия текущего месяца индексируется числом дня.
            if (($day = (int) (new \DateTimeImmutable((string) $dayKey))->format('j')) >= 1 && $day <= $days) {
                $result[$day] = (int) $value;
            }
        }

        return array_values($result);
    }

    /** Серия apexcharts: {name, data}. @param list<int|float> $data @return array{name: string, data: list<int|float>} */
    private static function series(string $name, array $data): array { return ['name' => $name, 'data' => $data]; }
}
