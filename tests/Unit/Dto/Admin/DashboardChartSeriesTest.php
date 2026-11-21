<?php

declare(strict_types=1);

namespace App\Tests\Unit\Dto\Admin;

use App\Dto\Admin\DashboardChartSeries;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DashboardChartSeriesTest extends TestCase {
    /** @return list<array{string, int}> */
    public static function monthDaysProvider(): array {
        return [
            'january' => ['2025-01-01', 31],
            'february-non-leap' => ['2025-02-01', 28],
            'february-leap' => ['2024-02-01', 29],
            'december' => ['2999-12-31', 31],
        ];
    }

    /** labels = все дни месяца («1»..«N»), по числу дней месяца. */
    #[DataProvider('monthDaysProvider')]
    public function testMonthLabelsCoverEveryDayOfMonth(string $firstDay, int $days): void {
        $labels = DashboardChartSeries::monthLabels(new \DateTimeImmutable($firstDay . ' 00:00:00'));

        self::assertCount($days, $labels);
        self::assertSame('1', $labels[0]);
        self::assertSame((string) $days, $labels[$days - 1]);

        // Подписи — строки для apexcharts categories.
        foreach ($labels as $label) {
            self::assertIsString($label);
        }
    }

    /** Регрессия: labels строятся от переданной даты, а не от текущего месяца. */
    public function testMonthLabelsUseGivenDateNotCurrentMonth(): void {
        self::assertCount(28, DashboardChartSeries::monthLabels(new \DateTimeImmutable('2025-02-01')));
    }

    public function testConstructorExposesLabelsAndSeries(): void {
        $series = new DashboardChartSeries(['1', '2'], [['name' => 'Заказы', 'data' => [4, 6]]]);

        self::assertSame(['1', '2'], $series->labels);
        self::assertSame([['name' => 'Заказы', 'data' => [4, 6]]], $series->series);
    }

    public function testCountSeriesCountsSeries(): void {
        self::assertSame(0, (new DashboardChartSeries([], []))->countSeries());

        $single = (new DashboardChartSeries(['1'], [['name' => 'A', 'data' => [1]]]))->countSeries();
        $triple = (new DashboardChartSeries(['1'], [['name' => 'A', 'data' => [1]], ['name' => 'B', 'data' => [2]], ['name' => 'C', 'data' => [3]]]))->countSeries();

        self::assertSame(1, $single);
        self::assertSame(3, $triple);
    }

    /** Регрессия: DTO readonly — серии графиков неизменяемы после построения. */
    public function testDtoIsReadonlyFinalClass(): void {
        $ref = new \ReflectionClass(DashboardChartSeries::class);

        self::assertTrue($ref->isFinal());
        self::assertTrue($ref->isReadOnlyClass());
    }
}
