<?php

declare(strict_types=1);

namespace App\Dto\Admin;

use Symfony\Component\HttpFoundation\Request;

final readonly class VisitorFilter
{
    public function __construct(
        public ?int $id,
        /** Точный IP визита (колонка проиндексирована). */
        public ?string $ip,
        public ?string $country,
        public ?string $city,
        /** Начало периода включительно; null — без нижней границы. */
        public ?\DateTimeImmutable $dateFrom,
        /** Конец периода исключительно (дата «по» + сутки), чтобы последний день выбранного периода попадал в выборку. */
        public ?\DateTimeImmutable $dateTo,
        public string $sortBy,
        public string $sortDir,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $query = $request->query;

        return new self(
            id: self::positiveIntOrNull($query->getString('id')),
            ip: trim($query->getString('ip')) ?: null,
            country: trim($query->getString('country')) ?: null,
            city: trim($query->getString('city')) ?: null,
            dateFrom: self::dayStart($query->getString('date_from')),
            dateTo: self::dayEndExclusive($query->getString('date_to')),
            sortBy: $query->getAlpha('sort') ?: 'created_at',
            sortDir: strtolower($query->getAlpha('dir')) === 'asc' ? 'asc' : 'desc',
        );
    }

    private static function positiveIntOrNull(string $value): ?int
    {
        $value = trim($value);

        return ctype_digit($value) && (int) $value > 0 ? (int) $value : null;
    }

    /**
     * «Y-m-d» => начало дня; некорректная дата даёт null.
     * Строгий разбор: createFromFormat() игнорирует хвост строки («2025-03-01 12:00»)
     * и переносит переполнение («2025-02-30» -> 2025-03-01), поэтому проверяем
     * формат целиком и реальность даты через checkdate().
     */
    private static function dayStart(string $value): ?\DateTimeImmutable
    {
        $value = trim($value);

        if (1 !== preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts)) {
            return null;
        }

        if (!checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return null;
        }

        return new \DateTimeImmutable($value . ' 00:00:00');
    }

    /** «Y-m-d» => начало следующих суток: граница «по дату включительно». */
    private static function dayEndExclusive(string $value): ?\DateTimeImmutable
    {
        $date = self::dayStart($value);

        return null === $date ? null : $date->modify('+1 day');
    }
}
