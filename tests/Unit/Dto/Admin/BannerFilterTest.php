<?php
declare(strict_types=1);

namespace App\Tests\Unit\Dto\Admin;

use App\Dto\Admin\BannerFilter;
use App\Entity\Banner;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class BannerFilterTest extends TestCase
{
    public function testFromRequestDefaultsForEmptyQuery(): void
    {
        $request = Request::create('/admin/banners/');

        $filter = BannerFilter::fromRequest($request);

        self::assertNull($filter->id);
        self::assertNull($filter->title);
        self::assertNull($filter->placement);
        self::assertNull($filter->category);
        self::assertNull($filter->status);
        self::assertSame('id', $filter->sortBy);
        self::assertSame('desc', $filter->sortDir);
    }

    public function testFromRequestParsesAllFields(): void
    {
        $request = Request::create('/admin/banners/', 'GET', [
            'id' => '5',
            'title' => '  акция  ',
            'placement' => 'category',
            'category' => '3',
            'status' => '1',
            'sort' => 'title',
            'dir' => 'asc',
        ]);

        $filter = BannerFilter::fromRequest($request);

        self::assertSame(5, $filter->id);
        self::assertSame('акция', $filter->title);
        self::assertSame(Banner::PLACEMENT_CATEGORY, $filter->placement);
        self::assertSame(3, $filter->category);
        self::assertTrue($filter->status);
        self::assertSame('title', $filter->sortBy);
        self::assertSame('asc', $filter->sortDir);
    }

    /**
     * @return list<array{string, ?string}>
     */
    public static function placementProvider(): array
    {
        return [
            'home' => ['home', Banner::PLACEMENT_HOME],
            'category with spaces' => ['  category  ', Banner::PLACEMENT_CATEGORY],
            'uppercase is not accepted' => ['HOME', null],
            'unknown value' => ['xyz', null],
            'empty' => ['', null],
            'spaces only' => ['   ', null],
            'sql-like fragment' => ["home' OR 1=1", null],
        ];
    }

    #[DataProvider('placementProvider')]
    public function testPlacementPassesOnlyKnownValues(string $value, ?string $expected): void
    {
        $request = Request::create('/admin/banners/', 'GET', ['placement' => $value]);

        self::assertSame($expected, BannerFilter::fromRequest($request)->placement);
    }

    public function testFromRequestStatusIsFalseForZero(): void
    {
        $request = Request::create('/admin/banners/', 'GET', ['status' => '0']);

        self::assertFalse(BannerFilter::fromRequest($request)->status);
    }

    public function testFromRequestStatusIsNullForNonBooleanValue(): void
    {
        $request = Request::create('/admin/banners/', 'GET', ['status' => 'abc']);

        self::assertNull(BannerFilter::fromRequest($request)->status);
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
            'spaces only' => ['   ', null],
            'non-digit' => ['abc', null],
            'mixed digits' => ['1abc', null],
            'float-like' => ['5.5', null],
            'leading zeros' => ['005', 5],
            'large' => ['99999', 99999],
        ];
    }

    #[DataProvider('positiveIntProvider')]
    public function testIdParsing(string $value, ?int $expected): void
    {
        $request = Request::create('/admin/banners/', 'GET', ['id' => $value]);

        self::assertSame($expected, BannerFilter::fromRequest($request)->id);
    }

    #[DataProvider('positiveIntProvider')]
    public function testCategoryParsing(string $value, ?int $expected): void
    {
        $request = Request::create('/admin/banners/', 'GET', ['category' => $value]);

        self::assertSame($expected, BannerFilter::fromRequest($request)->category);
    }

    public function testTitleBecomesNullForBlankValues(): void
    {
        foreach (['', '   '] as $blank) {
            $request = Request::create('/admin/banners/', 'GET', ['title' => $blank]);

            self::assertNull(BannerFilter::fromRequest($request)->title);
        }
    }

    public function testFromRequestSortFallsBackToIdForNonAlphaValue(): void
    {
        // getAlpha() вырезает не-буквы: '123' → '', тогда fallback 'id'.
        $request = Request::create('/admin/banners/', 'GET', ['sort' => '123', 'dir' => 'asc']);

        $filter = BannerFilter::fromRequest($request);

        self::assertSame('id', $filter->sortBy);
        self::assertSame('asc', $filter->sortDir);
    }

    public function testFromRequestSortDirDefaultsToDescForAnythingNotAsc(): void
    {
        $request = Request::create('/admin/banners/', 'GET', ['sort' => 'title', 'dir' => 'sideways']);

        self::assertSame('desc', BannerFilter::fromRequest($request)->sortDir);
    }

    public function testFromRequestSortDirIsCaseInsensitive(): void
    {
        self::assertSame('asc', BannerFilter::fromRequest(
            Request::create('/admin/banners/', 'GET', ['dir' => 'ASC']),
        )->sortDir);

        self::assertSame('desc', BannerFilter::fromRequest(
            Request::create('/admin/banners/', 'GET', ['dir' => 'DESC']),
        )->sortDir);
    }

    public function testConstructorAssignsAllFieldsVerbatim(): void
    {
        $filter = new BannerFilter(1, 'T', Banner::PLACEMENT_HOME, 2, false, 'title', 'asc');

        self::assertSame(1, $filter->id);
        self::assertSame('T', $filter->title);
        self::assertSame(Banner::PLACEMENT_HOME, $filter->placement);
        self::assertSame(2, $filter->category);
        self::assertFalse($filter->status);
        self::assertSame('title', $filter->sortBy);
        self::assertSame('asc', $filter->sortDir);
    }

    /**
     * Регрессия: BannerFilter — readonly-DTO.
     */
    public function testFilterIsReadonlyDto(): void
    {
        $ref = new \ReflectionClass(BannerFilter::class);

        self::assertTrue($ref->isFinal());
        self::assertTrue($ref->isReadOnlyClass());
    }
}
