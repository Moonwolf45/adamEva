<?php

declare(strict_types=1);

namespace App\Dto\Admin;

/**
 * Сводка админского дашборда: показатели за текущий календарный месяц и за всё время.
 */
final readonly class DashboardStats
{
    /** Названия месяцев в родительной форме для подписи периода: «март 2025». */
    private const array MONTH_NAMES = [
        1 => 'январь',
        2 => 'февраль',
        3 => 'март',
        4 => 'апрель',
        5 => 'май',
        6 => 'июнь',
        7 => 'июль',
        8 => 'август',
        9 => 'сентябрь',
        10 => 'октябрь',
        11 => 'ноябрь',
        12 => 'декабрь',
    ];

    public function __construct(
        /** Первый день текущего месяца — граница «текущего периода». */
        public \DateTimeImmutable $periodStart,
        public int $registrationsCurrent,
        public int $registrationsTotal,
        public int $uniqueVisitorsCurrent,
        public int $uniqueVisitorsTotal,
        public int $visitsCurrent,
        public int $visitsTotal,
        /** Количество заказов (без отменённых). */
        public int $ordersCurrent,
        public int $ordersTotal,
        /** Сумма заказов в копейках (без отменённых). */
        public int $salesCurrent,
        public int $salesTotal,
    ) {}

    /** Подпись текущего периода для карточек: «март 2025». */
    public function periodLabel(): string { return self::MONTH_NAMES[(int) $this->periodStart->format('n')] . ' ' . $this->periodStart->format('Y'); }

    /** Число с разделением разрядов: 1234 -> «1 234». */
    public static function formatNumber(int $value): string { return number_format($value, 0, '.', ' '); }

    /** Деньги из копеек: 129900 -> «1 299,00 ₽». */
    public static function formatMoney(int $kopecks): string { return number_format($kopecks / 100, 2, ',', ' ') . ' ₽'; }

    public function formattedRegistrationsCurrent(): string { return self::formatNumber($this->registrationsCurrent); }

    public function formattedRegistrationsTotal(): string { return self::formatNumber($this->registrationsTotal); }

    public function formattedUniqueVisitorsCurrent(): string { return self::formatNumber($this->uniqueVisitorsCurrent); }

    public function formattedUniqueVisitorsTotal(): string { return self::formatNumber($this->uniqueVisitorsTotal); }

    public function formattedVisitsCurrent(): string { return self::formatNumber($this->visitsCurrent); }

    public function formattedVisitsTotal(): string { return self::formatNumber($this->visitsTotal); }

    public function formattedOrdersCurrent(): string { return self::formatNumber($this->ordersCurrent); }

    public function formattedOrdersTotal(): string { return self::formatNumber($this->ordersTotal); }

    public function formattedSalesCurrent(): string { return self::formatMoney($this->salesCurrent); }

    public function formattedSalesTotal(): string { return self::formatMoney($this->salesTotal); }
}
