<?php

declare(strict_types=1);

namespace App\Tests\Unit\Dto\Admin;

use App\Dto\Admin\DashboardStats;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DashboardStatsTest extends TestCase {
    /** Полная сводка для проверок: все поля заданы явными числами. */
    private function stats(
        string $periodStart = '2025-03-01 00:00:00',
        int $registrationsCurrent = 11,
        int $registrationsTotal = 250,
        int $uniqueVisitorsCurrent = 77,
        int $uniqueVisitorsTotal = 999,
        int $visitsCurrent = 130,
        int $visitsTotal = 4000,
        int $ordersCurrent = 12,
        int $ordersTotal = 500,
        int $salesCurrent = 3_000_000,
        int $salesTotal = 7_567_899,
    ): DashboardStats {
        return new DashboardStats(
            periodStart: new \DateTimeImmutable($periodStart),
            registrationsCurrent: $registrationsCurrent,
            registrationsTotal: $registrationsTotal,
            uniqueVisitorsCurrent: $uniqueVisitorsCurrent,
            uniqueVisitorsTotal: $uniqueVisitorsTotal,
            visitsCurrent: $visitsCurrent,
            visitsTotal: $visitsTotal,
            ordersCurrent: $ordersCurrent,
            ordersTotal: $ordersTotal,
            salesCurrent: $salesCurrent,
            salesTotal: $salesTotal,
        );
    }

    // ===== formatNumber =====

    public function testFormatNumberSeparatesDigitsWithSpace(): void {
        self::assertSame('1 234', DashboardStats::formatNumber(1234));
        self::assertSame('123', DashboardStats::formatNumber(123));
        self::assertSame('1 234 567', DashboardStats::formatNumber(1_234_567));
    }

    public function testFormatNumberHandlesZeroBoundary(): void {
        self::assertSame('0', DashboardStats::formatNumber(0));
        self::assertSame('999', DashboardStats::formatNumber(999));
        self::assertSame('1 000', DashboardStats::formatNumber(1000));
    }

    /** Регрессия: дробная часть не должна появляться — счётчики всегда целые. */
    public function testFormatNumberHasNoDecimals(): void {
        self::assertDoesNotMatchRegularExpression('/[.,]/', DashboardStats::formatNumber(123456));
    }

    // ===== formatMoney =====

    /** Копейки -> рубли с двумя знаками, запятая-разделитель и суффикс «₽». */
    public function testFormatMoneyConvertsKopecksToRubles(): void {
        self::assertSame('1 299,00 ₽', DashboardStats::formatMoney(129_900));
        self::assertSame('15 678,99 ₽', DashboardStats::formatMoney(1_567_899));
        self::assertSame('12,34 ₽', DashboardStats::formatMoney(1_234));
    }

    /** Нулевая сумма и копейки меньше рубля рендерятся корректно (пустая выборка SUM() даёт 0). */
    public function testFormatMoneyHandlesZeroAndSubRubleAmounts(): void {
        self::assertSame('0,00 ₽', DashboardStats::formatMoney(0));
        self::assertSame('0,50 ₽', DashboardStats::formatMoney(50));
    }

    /** Разряды разделяются пробелом, десятичные — запятой: формат для русскоязычного дашборда. */
    public function testFormatMoneyIsNotEnglishFormat(): void {
        $formatted = DashboardStats::formatMoney(1_234_567);

        self::assertMatchesRegularExpression('/^\d{1,3}( \d{3})*,\d{2} ₽$/', $formatted);
        self::assertStringNotContainsStringIgnoringCase('$', $formatted);
    }

    // ===== formatted getters =====

    public function testFormattedGettersMirrorTheirFields(): void {
        $stats = $this->stats();

        self::assertSame('11', $stats->formattedRegistrationsCurrent());
        self::assertSame('250', $stats->formattedRegistrationsTotal());
        self::assertSame('77', $stats->formattedUniqueVisitorsCurrent());
        self::assertSame('999', $stats->formattedUniqueVisitorsTotal());
        self::assertSame('130', $stats->formattedVisitsCurrent());
        self::assertSame('4 000', $stats->formattedVisitsTotal());
        self::assertSame('12', $stats->formattedOrdersCurrent());
        self::assertSame('500', $stats->formattedOrdersTotal());

        // Поля продаж форматируются как деньги из копеек.
        self::assertSame('30 000,00 ₽', $stats->formattedSalesCurrent());
        self::assertSame('75 678,99 ₽', $stats->formattedSalesTotal());
    }

    /** Регрессия: нулевые показатели рендерятся корректно (пустая база). */
    public function testFormattedGettersHandleZeroValues(): void {
        $zeroStats = $this->stats(ordersCurrent: 0, ordersTotal: 0, salesCurrent: 0, salesTotal: 0);

        self::assertSame('0', $zeroStats->formattedOrdersCurrent());
        self::assertSame('0', $zeroStats->formattedOrdersTotal());
        self::assertSame('0,00 ₽', $zeroStats->formattedSalesCurrent());
        self::assertSame('0,00 ₽', $zeroStats->formattedSalesTotal());
    }

    /** Каждое числовое поле DTO имеет formatted-вариант; поля заказов/продаж обязательны для карточек. */
    public function testEveryNumericFieldHasFormattedVariant(): void {
        $ref = new \ReflectionClass(DashboardStats::class);

        foreach (['registrationsCurrent', 'registrationsTotal', 'uniqueVisitorsCurrent', 'uniqueVisitorsTotal', 'visitsCurrent', 'visitsTotal', 'ordersCurrent', 'ordersTotal'] as $field) {
            self::assertTrue($ref->hasProperty($field), sprintf('Field %s is missing.', $field));
            self::assertTrue($ref->hasMethod('formatted' . ucfirst($field)), sprintf('Getter formatted%s() is missing.', ucfirst($field)));
        }

        // Поля продаж хранят копейки и форматируются отдельным money-геттером.
        foreach (['salesCurrent', 'salesTotal'] as $field) {
            self::assertTrue($ref->hasProperty($field), sprintf('Field %s is missing.', $field));
            self::assertTrue($ref->hasMethod('formatted' . ucfirst($field)), sprintf('Getter formatted%s() is missing.', ucfirst($field)));
        }

        self::assertTrue($ref->hasMethod('formatMoney'));
    }

    // ===== periodLabel =====

    /** @return list<array{string, string}> */
    public static function periodLabelProvider(): array {
        return [
            'january' => ['2025-01-01 00:00:00', 'январь 2025'],
            'february' => ['2026-02-01 00:00:00', 'февраль 2026'],
            'march' => ['2025-03-01 00:00:00', 'март 2025'],
            'may' => ['2024-05-01 00:00:00', 'май 2024'],
            'december' => ['2999-12-31 23:59:59', 'декабрь 2999'],
        ];
    }

    #[DataProvider('periodLabelProvider')]
    public function testPeriodLabelIsRussianMonthAndYear(string $periodStart, string $expected): void {
        self::assertSame($expected, $this->stats($periodStart)->periodLabel());
    }

    /** Регрессия: формат('F Y') давал английскую локаль («March 2025»). */
    public function testPeriodLabelIsNotEnglish(): void {
        $label = $this->stats('2025-03-01 00:00:00')->periodLabel();

        self::assertMatchesRegularExpression('/^(январь|февраль|март|апрель|май|июнь|июль|август|сентябрь|октябрь|ноябрь|декабрь) \d{4}$/', $label);
        self::assertStringNotContainsStringIgnoringCase('March', $label);
    }

    // ===== структура DTO =====

    public function testDtoExposesAllFieldsAsPublicProperties(): void {
        $stats = $this->stats();

        self::assertSame(11, $stats->registrationsCurrent);
        self::assertSame(250, $stats->registrationsTotal);
        self::assertSame(77, $stats->uniqueVisitorsCurrent);
        self::assertSame(999, $stats->uniqueVisitorsTotal);
        self::assertSame(130, $stats->visitsCurrent);
        self::assertSame(4000, $stats->visitsTotal);
        self::assertSame(12, $stats->ordersCurrent);
        self::assertSame(500, $stats->ordersTotal);
        self::assertSame(3_000_000, $stats->salesCurrent);
        self::assertSame(7_567_899, $stats->salesTotal);
        self::assertSame('2025-03-01', $stats->periodStart->format('Y-m-d'));
    }

    /** Регрессия: DashboardStats — readonly-DTO. */
    public function testDtoIsReadonlyFinalClass(): void {
        $ref = new \ReflectionClass(DashboardStats::class);

        self::assertTrue($ref->isFinal());
        self::assertTrue($ref->isReadOnlyClass());
    }

    public function testPeriodStartIsImmutableBoundary(): void {
        $periodStart = $this->stats()->periodStart;

        self::assertInstanceOf(\DateTimeImmutable::class, $periodStart);
        self::assertSame('01', $periodStart->format('j'));
        self::assertSame('00:00:00', $periodStart->format('H:i:s'));
    }
}
