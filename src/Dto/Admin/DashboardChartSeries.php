<?php

declare(strict_types=1);

namespace App\Dto\Admin;

/**
 * Данные одного админского графика: подписи дней месяца и серии со значениями по дням.
 */
final readonly class DashboardChartSeries
{
    /**
     * @param list<string> $labels подписи оси X («1», «2», … дни текущего месяца)
     * @param list<array{name: string, data: list<int|float>}> $series
     */
    public function __construct(
        public array $labels,
        public array $series,
    ) {}

    /**
     * Подписи всех дней месяца, начинающегося переданной датой: «1», «2», ..., «31».
     * Серия графика индексируется по числу дня, поэтому дни без данных получают 0.
     *
     * @return list<string>
     */
    public static function monthLabels(\DateTimeImmutable $firstDayOfMonth): array { return array_map(static fn(int $day): string => (string) $day, range(1, (int) $firstDayOfMonth->format('t'))); }

    /** Количество серий — нужно для легенды карточки графика. */
    public function countSeries(): int { return count($this->series); }
}
