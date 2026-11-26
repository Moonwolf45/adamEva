<?php
declare(strict_types=1);

namespace App\Tests\Unit\Dto\Admin;

use App\Dto\Admin\TestimonialFilter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;

final class TestimonialFilterTest extends TestCase
{
    public function testFromRequestDefaultsForEmptyQuery(): void
    {
        $request = Request::create('/admin/testimonials/');

        $filter = TestimonialFilter::fromRequest($request);

        self::assertNull($filter->id);
        self::assertNull($filter->name);
        self::assertNull($filter->rating);
        self::assertNull($filter->customer);
        self::assertNull($filter->status);
        self::assertSame('id', $filter->sortBy);
        self::assertSame('desc', $filter->sortDir);
    }

    public function testFromRequestParsesAllFields(): void
    {
        $request = Request::create('/admin/testimonials/', 'GET', [
            'id' => '5',
            'name' => '  иван  ',
            'rating' => '3',
            'customer' => '2',
            'status' => '1',
            'sort' => 'rating',
            'dir' => 'asc',
        ]);

        $filter = TestimonialFilter::fromRequest($request);

        self::assertSame(5, $filter->id);
        self::assertSame('иван', $filter->name);
        self::assertSame(3, $filter->rating);
        self::assertSame(2, $filter->customer);
        self::assertTrue($filter->status);
        self::assertSame('rating', $filter->sortBy);
        self::assertSame('asc', $filter->sortDir);
    }

    public function testFromRequestStatusIsFalseForZero(): void
    {
        $request = Request::create('/admin/testimonials/', 'GET', ['status' => '0']);

        self::assertFalse(TestimonialFilter::fromRequest($request)->status);
    }

    public function testFromRequestStatusIsNullForNonBooleanValue(): void
    {
        $request = Request::create('/admin/testimonials/', 'GET', ['status' => 'abc']);

        self::assertNull(TestimonialFilter::fromRequest($request)->status);
    }

    public function testFromRequestSortFallsBackToIdForNonAlphaValue(): void
    {
        // getAlpha() вырезает не-буквы: '123' → '', тогда fallback 'id'.
        $request = Request::create('/admin/testimonials/', 'GET', [
            'sort' => '123',
            'dir' => 'asc',
        ]);

        $filter = TestimonialFilter::fromRequest($request);

        self::assertSame('id', $filter->sortBy);
        self::assertSame('asc', $filter->sortDir);
    }

    public function testFromRequestSortDirDefaultsToDescForAnythingNotAsc(): void
    {
        $request = Request::create('/admin/testimonials/', 'GET', [
            'sort' => 'rating',
            'dir' => 'sideways',
        ]);

        $filter = TestimonialFilter::fromRequest($request);

        self::assertSame('rating', $filter->sortBy);
        self::assertSame('desc', $filter->sortDir);
    }

    public function testFromRequestSortDirIsCaseInsensitive(): void
    {
        self::assertSame('asc', TestimonialFilter::fromRequest(
            Request::create('/admin/testimonials/', 'GET', ['dir' => 'ASC']),
        )->sortDir);

        self::assertSame('desc', TestimonialFilter::fromRequest(
            Request::create('/admin/testimonials/', 'GET', ['dir' => 'DESC']),
        )->sortDir);
    }

    public function testNameIsTrimmed(): void
    {
        $request = Request::create('/admin/testimonials/', 'GET', ['name' => '  иван  ']);

        self::assertSame('иван', TestimonialFilter::fromRequest($request)->name);
    }

    public function testNameBecomesNullForBlankValues(): void
    {
        foreach (['', '   '] as $blank) {
            $request = Request::create('/admin/testimonials/', 'GET', ['name' => $blank]);

            self::assertNull(TestimonialFilter::fromRequest($request)->name);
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
        $request = Request::create('/admin/testimonials/', 'GET', ['id' => $value]);

        self::assertSame($expected, TestimonialFilter::fromRequest($request)->id);
    }

    #[DataProvider('positiveIntProvider')]
    public function testCustomerParsingIsSharedWithIdParsing(string $value, ?int $expected): void
    {
        // Значение customer ограничено положительными id, поэтому для
        // '99999' ожидаем 99999 — фильтр не валидирует существование покупателя.
        $request = Request::create('/admin/testimonials/', 'GET', ['customer' => $value]);

        self::assertSame($expected, TestimonialFilter::fromRequest($request)->customer);
    }

    /**
     * @return list<array{string, ?int}>
     */
    public static function ratingProvider(): array
    {
        return [
            'one' => ['1', 1],
            'five' => ['5', 5],
            'with spaces' => ['  3  ', 3],
            'leading zero' => ['03', 3],
            'zero' => ['0', null],
            'six' => ['6', null],
            'large' => ['99', null],
            'negative' => ['-1', null],
            'empty' => ['', null],
            'spaces only' => ['   ', null],
            'non-digit' => ['abc', null],
            'float-like' => ['4.5', null],
        ];
    }

    #[DataProvider('ratingProvider')]
    public function testRatingParsing(string $value, ?int $expected): void
    {
        $request = Request::create('/admin/testimonials/', 'GET', ['rating' => $value]);

        self::assertSame($expected, TestimonialFilter::fromRequest($request)->rating);
    }

    public function testConstructorAssignsAllFieldsVerbatim(): void
    {
        $filter = new TestimonialFilter(
            id: 1,
            name: 'Иван',
            rating: 4,
            customer: 2,
            status: false,
            sortBy: 'rating',
            sortDir: 'asc',
        );

        self::assertSame(1, $filter->id);
        self::assertSame('Иван', $filter->name);
        self::assertSame(4, $filter->rating);
        self::assertSame(2, $filter->customer);
        self::assertFalse($filter->status);
        self::assertSame('rating', $filter->sortBy);
        self::assertSame('asc', $filter->sortDir);
    }

    /**
     * Регрессия: TestimonialFilter — readonly-DTO.
     */
    public function testFilterIsReadonlyDto(): void
    {
        $ref = new \ReflectionClass(TestimonialFilter::class);

        self::assertTrue($ref->isFinal());
        self::assertTrue($ref->isReadOnlyClass());
    }
}
