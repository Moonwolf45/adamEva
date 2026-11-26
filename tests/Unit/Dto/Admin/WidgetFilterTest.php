<?php

declare(strict_types=1);

namespace App\Tests\Unit\Dto\Admin;

use App\Entity\WidgetProduct;
use App\Dto\Admin\WidgetFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class WidgetFilterTest extends TestCase
{
    public function testFromRequestDefaultsForEmptyQuery(): void
    {
        $request = Request::create('/admin/widgets/');

        $filter = WidgetFilter::fromRequest($request);

        self::assertNull($filter->id);
        self::assertNull($filter->type);
        self::assertNull($filter->product);
        self::assertNull($filter->status);
        self::assertSame('id', $filter->sortBy);
        self::assertSame('desc', $filter->sortDir);
    }

    public function testFromRequestParsesAllFields(): void
    {
        $request = Request::create('/admin/widgets/', 'GET', [
            'id' => '5',
            'type' => 'promo',
            'product' => '3',
            'status' => '1',
            'sort' => 'position',
            'dir' => 'asc',
        ]);

        $filter = WidgetFilter::fromRequest($request);

        self::assertSame(5, $filter->id);
        self::assertSame(WidgetProduct::TYPE_PROMO, $filter->type);
        self::assertSame(3, $filter->product);
        self::assertTrue($filter->status);
        self::assertSame('position', $filter->sortBy);
        self::assertSame('asc', $filter->sortDir);
    }

    /**
     * @return list<array{string, ?string}>
     */
    public static function typeProvider(): array
    {
        return [
            'new' => ['new', WidgetProduct::TYPE_NEW],
            'bestseller with spaces' => ['  bestseller  ', WidgetProduct::TYPE_BESTSELLER],
            'promo' => ['promo', WidgetProduct::TYPE_PROMO],
            'uppercase is not accepted' => ['NEW', null],
            'unknown value' => ['xyz', null],
            'empty' => ['', null],
            'spaces only' => ['   ', null],
            'sql-like fragment' => ["new' OR 1=1", null],
        ];
    }

    #[DataProvider('typeProvider')]
    public function testTypePassesOnlyKnownValues(string $value, ?string $expected): void
    {
        $request = Request::create('/admin/widgets/', 'GET', ['type' => $value]);

        self::assertSame($expected, WidgetFilter::fromRequest($request)->type);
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
            'negative' => ['-3', null],
            'non digit' => ['abc', null],
            'empty' => ['', null],
            'float-like' => ['5.5', null],
        ];
    }

    #[DataProvider('positiveIntProvider')]
    public function testIdAndProductPassOnlyPositiveIntegers(string $value, ?int $expected): void
    {
        $request = Request::create('/admin/widgets/', 'GET', ['id' => $value, 'product' => $value]);

        $filter = WidgetFilter::fromRequest($request);

        self::assertSame($expected, $filter->id);
        self::assertSame($expected, $filter->product);
    }

    public function testFromRequestStatusIsFalseForZero(): void
    {
        $request = Request::create('/admin/widgets/', 'GET', ['status' => '0']);

        self::assertFalse(WidgetFilter::fromRequest($request)->status);
    }

    public function testFromRequestStatusIsNullForNonBooleanValue(): void
    {
        $request = Request::create('/admin/widgets/', 'GET', ['status' => 'abc']);

        self::assertNull(WidgetFilter::fromRequest($request)->status);
    }

    public function testSortDirNormalizesToAscOrDesc(): void
    {
        $asc = WidgetFilter::fromRequest(Request::create('/admin/widgets/', 'GET', ['dir' => 'ASC']));
        self::assertSame('asc', $asc->sortDir);

        $desc = WidgetFilter::fromRequest(Request::create('/admin/widgets/', 'GET', ['dir' => 'malicious']));
        self::assertSame('desc', $desc->sortDir);

        $default = WidgetFilter::fromRequest(Request::create('/admin/widgets/'));
        self::assertSame('id', $default->sortBy);
        self::assertSame('desc', $default->sortDir);
    }
}
