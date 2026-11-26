<?php
declare(strict_types=1);

namespace App\Tests\Unit\Dto\Admin;

use App\Dto\Admin\VisitorFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class VisitorFilterTest extends TestCase
{
    public function testFromRequestDefaultsForEmptyQuery(): void
    {
        $request = Request::create('/admin/visitors/');

        $filter = VisitorFilter::fromRequest($request);

        self::assertNull($filter->id);
        self::assertNull($filter->ip);
        self::assertNull($filter->country);
        self::assertNull($filter->city);
        self::assertNull($filter->dateFrom);
        self::assertNull($filter->dateTo);
        // Визиты по умолчанию сортируются от новых к старым.
        self::assertSame('created_at', $filter->sortBy);
        self::assertSame('desc', $filter->sortDir);
    }

    public function testFromRequestParsesAllFields(): void
    {
        $request = Request::create('/admin/visitors/', 'GET', [
            'id' => '7',
            'ip' => '  10.0.0.1  ',
            'country' => ' Россия ',
            'city' => 'Москва',
            'date_from' => '2025-03-01',
            'date_to' => '2025-03-05',
            'sort' => 'ip',
            'dir' => 'asc',
        ]);

        $filter = VisitorFilter::fromRequest($request);

        self::assertSame(7, $filter->id);
        self::assertSame('10.0.0.1', $filter->ip);
        self::assertSame('Россия', $filter->country);
        self::assertSame('Москва', $filter->city);
        self::assertSame('2025-03-01 00:00:00', $filter->dateFrom->format('Y-m-d H:i:s'));
        // dateTo — эксклюзивная граница: начало следующих суток после «по дату».
        self::assertSame('2025-03-06 00:00:00', $filter->dateTo->format('Y-m-d H:i:s'));
        self::assertSame('ip', $filter->sortBy);
        self::assertSame('asc', $filter->sortDir);
    }

    /**
     * @return list<array{string, ?string}>
     */
    public static function dateProvider(): array
    {
        return [
            'valid date' => ['2025-03-01', '2025-03-01 00:00:00'],
            'with spaces' => ['  2025-03-01  ', '2025-03-01 00:00:00'],
            'empty' => ['', null],
            'spaces only' => ['   ', null],
            'datetime fragment' => ['2025-03-01 12:00', null],
            'day out of range' => ['2025-02-30', null],
            'month out of range' => ['2025-13-01', null],
            'non-date text' => ['abc', null],
            'slash format' => ['2025/03/01', null],
        ];
    }

    #[DataProvider('dateProvider')]
    public function testDateFromIsDayStartOrForInvalidNull(string $value, ?string $expected): void
    {
        $request = Request::create('/admin/visitors/', 'GET', ['date_from' => $value]);

        $date = VisitorFilter::fromRequest($request)->dateFrom;

        self::assertSame($expected, null === $date ? null : $date->format('Y-m-d H:i:s'));
    }

    /**
     * dateTo всегда на сутки позже выбранного дня: «по дату включительно» превращается
     * в эксклюзивную границу created_at < :to.
     */
    public function testDateToIsExclusiveBoundaryOneDayAfterChosenDate(): void
    {
        $request = Request::create('/admin/visitors/', 'GET', ['date_to' => '2025-03-05']);

        $filter = VisitorFilter::fromRequest($request);

        self::assertSame('2025-03-06 00:00:00', $filter->dateTo->format('Y-m-d H:i:s'));
    }

    #[DataProvider('dateProvider')]
    public function testDateToStaysExclusiveForEveryParsedDate(string $value, ?string $expected): void
    {
        $request = Request::create('/admin/visitors/', 'GET', ['date_to' => $value]);

        $date = VisitorFilter::fromRequest($request)->dateTo;

        if (null === $expected) {
            self::assertNull($date);

            return;
        }

        self::assertSame(
            (new \DateTimeImmutable($expected))->modify('+1 day')->format('Y-m-d H:i:s'),
            $date->format('Y-m-d H:i:s'),
        );
    }

    /**
     * @return list<array{string, ?string}>
     */
    public static function textProvider(): array
    {
        return [
            'valid' => ['Россия', 'Россия'],
            'trimmed' => ['  Москва ', 'Москва'],
            'empty' => ['', null],
            'spaces only' => ['   ', null],
        ];
    }

    #[DataProvider('textProvider')]
    public function testIpCountryCityAreTrimmedAndBlankBecomesNull(string $value, ?string $expected): void
    {
        foreach (['ip', 'country', 'city'] as $field) {
            $request = Request::create('/admin/visitors/', 'GET', [$field => $value]);

            self::assertSame($expected, VisitorFilter::fromRequest($request)->{$field});
        }
    }

    #[DataProvider('positiveIntProvider')]
    public function testIdParsing(string $value, ?int $expected): void
    {
        $request = Request::create('/admin/visitors/', 'GET', ['id' => $value]);

        self::assertSame($expected, VisitorFilter::fromRequest($request)->id);
    }

    /**
     * @return list<array{string, ?int}>
     */
    public static function positiveIntProvider(): array
    {
        return [
            'valid positive' => ['5', 5],
            'with spaces' => ['  5  ', 5],
            'zero' => ['0', null],
            'negative' => ['-5', null],
            'empty' => ['', null],
            'non-digit' => ['abc', null],
            'mixed digits' => ['1abc', null],
            'leading zeros' => ['005', 5],
        ];
    }

    public function testFromRequestSortFallsBackToCreatedAtForNonAlphaValue(): void
    {
        // getAlpha() вырезает не-буквы: '123' → '', тогда fallback 'created_at'.
        $request = Request::create('/admin/visitors/', 'GET', ['sort' => '123', 'dir' => 'asc']);

        $filter = VisitorFilter::fromRequest($request);

        self::assertSame('created_at', $filter->sortBy);
        self::assertSame('asc', $filter->sortDir);
    }

    public function testFromRequestSortDirDefaultsToDescForAnythingNotAsc(): void
    {
        $request = Request::create('/admin/visitors/', 'GET', ['sort' => 'ip', 'dir' => 'sideways']);

        self::assertSame('desc', VisitorFilter::fromRequest($request)->sortDir);
    }

    public function testConstructorAssignsAllFieldsVerbatim(): void
    {
        $from = new \DateTimeImmutable('2025-03-01 00:00:00');
        $to = new \DateTimeImmutable('2025-03-06 00:00:00');

        $filter = new VisitorFilter(7, '10.0.0.1', 'Россия', 'Москва', $from, $to, 'ip', 'asc');

        self::assertSame(7, $filter->id);
        self::assertSame('10.0.0.1', $filter->ip);
        self::assertSame('Россия', $filter->country);
        self::assertSame('Москва', $filter->city);
        self::assertSame($from, $filter->dateFrom);
        self::assertSame($to, $filter->dateTo);
        self::assertSame('ip', $filter->sortBy);
        self::assertSame('asc', $filter->sortDir);
    }

    /**
     * Регрессия: VisitorFilter — readonly-DTO.
     */
    public function testFilterIsReadonlyDto(): void
    {
        $ref = new \ReflectionClass(VisitorFilter::class);

        self::assertTrue($ref->isFinal());
        self::assertTrue($ref->isReadOnlyClass());
    }
}
