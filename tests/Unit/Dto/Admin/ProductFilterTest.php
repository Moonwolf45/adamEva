<?php
declare(strict_types=1);

namespace App\Tests\Unit\Dto\Admin;

use App\Dto\Admin\ProductFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class ProductFilterTest extends TestCase
{
    public function testFromRequestDefaultsForEmptyQuery(): void
    {
        $request = Request::create('/admin/products/');

        $filter = ProductFilter::fromRequest($request);

        self::assertNull($filter->id);
        self::assertNull($filter->title);
        self::assertNull($filter->category);
        self::assertNull($filter->article);
        self::assertNull($filter->status);
        self::assertSame('id', $filter->sortBy);
        self::assertSame('desc', $filter->sortDir);
    }

    public function testFromRequestParsesAllFields(): void
    {
        $request = Request::create('/admin/products/', 'GET', [
            'id' => '5',
            'title' => '  товар  ',
            'category' => '3',
            'article' => '  ART-1  ',
            'status' => '1',
            'sort' => 'title',
            'dir' => 'asc',
        ]);

        $filter = ProductFilter::fromRequest($request);

        self::assertSame(5, $filter->id);
        self::assertSame('товар', $filter->title);
        self::assertSame(3, $filter->category);
        self::assertSame('ART-1', $filter->article);
        self::assertTrue($filter->status);
        self::assertSame('title', $filter->sortBy);
        self::assertSame('asc', $filter->sortDir);
    }

    public function testFromRequestStatusIsFalseForZero(): void
    {
        $request = Request::create('/admin/products/', 'GET', ['status' => '0']);

        self::assertFalse(ProductFilter::fromRequest($request)->status);
    }

    public function testFromRequestStatusIsNullForNonBooleanValue(): void
    {
        $request = Request::create('/admin/products/', 'GET', ['status' => 'abc']);

        self::assertNull(ProductFilter::fromRequest($request)->status);
    }

    public function testFromRequestSortFallsBackToIdForNonAlphaValue(): void
    {
        // getAlpha() вырезает не-буквы: '123' → '', тогда fallback 'id'.
        $request = Request::create('/admin/products/', 'GET', [
            'sort' => '123',
            'dir' => 'asc',
        ]);

        $filter = ProductFilter::fromRequest($request);

        self::assertSame('id', $filter->sortBy);
        self::assertSame('asc', $filter->sortDir);
    }

    public function testFromRequestSortDirDefaultsToDescForAnythingNotAsc(): void
    {
        $request = Request::create('/admin/products/', 'GET', [
            'sort' => 'title',
            'dir' => 'sideways',
        ]);

        $filter = ProductFilter::fromRequest($request);

        self::assertSame('title', $filter->sortBy);
        self::assertSame('desc', $filter->sortDir);
    }

    public function testFromRequestSortDirIsCaseInsensitive(): void
    {
        self::assertSame('asc', ProductFilter::fromRequest(
            Request::create('/admin/products/', 'GET', ['dir' => 'ASC']),
        )->sortDir);

        self::assertSame('desc', ProductFilter::fromRequest(
            Request::create('/admin/products/', 'GET', ['dir' => 'DESC']),
        )->sortDir);
    }

    public function testTitleAndArticleAreTrimmed(): void
    {
        $request = Request::create('/admin/products/', 'GET', [
            'title' => '  abc  ',
            'article' => '  art-1  ',
        ]);

        $filter = ProductFilter::fromRequest($request);

        self::assertSame('abc', $filter->title);
        self::assertSame('art-1', $filter->article);
    }

    public function testTitleAndArticleBecomeNullForBlankValues(): void
    {
        foreach (['', '   '] as $blank) {
            $request = Request::create('/admin/products/', 'GET', [
                'title' => $blank,
                'article' => $blank,
            ]);

            $filter = ProductFilter::fromRequest($request);
            self::assertNull($filter->title);
            self::assertNull($filter->article);
        }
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
        $request = Request::create('/admin/products/', 'GET', ['id' => $value]);

        self::assertSame($expected, ProductFilter::fromRequest($request)->id);
    }

    #[DataProvider('positiveIntProvider')]
    public function testCategoryParsing(string $value, ?int $expected): void
    {
        $request = Request::create('/admin/products/', 'GET', ['category' => $value]);

        self::assertSame($expected, ProductFilter::fromRequest($request)->category);
    }

    public function testConstructorAssignsAllFieldsVerbatim(): void
    {
        $filter = new ProductFilter(
            id: 1,
            title: 'T',
            category: 2,
            article: 'A',
            status: false,
            sortBy: 'title',
            sortDir: 'asc',
        );

        self::assertSame(1, $filter->id);
        self::assertSame('T', $filter->title);
        self::assertSame(2, $filter->category);
        self::assertSame('A', $filter->article);
        self::assertFalse($filter->status);
        self::assertSame('title', $filter->sortBy);
        self::assertSame('asc', $filter->sortDir);
    }

    /**
     * Регрессия: ProductFilter — readonly-DTO.
     */
    public function testFilterIsReadonlyDto(): void
    {
        $ref = new \ReflectionClass(ProductFilter::class);

        self::assertTrue($ref->isFinal());
        self::assertTrue($ref->isReadOnlyClass());
    }
}
