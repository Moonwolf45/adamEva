<?php
declare(strict_types=1);

namespace App\Tests\Unit\Dto\Admin;

use App\Dto\Admin\VisitorFilter;
use App\Dto\Admin\VisitorPage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class VisitorPageTest extends TestCase
{
    private function filter(): VisitorFilter
    {
        return new VisitorFilter(null, null, null, null, null, null, 'created_at', 'desc');
    }

    /**
     * @return list<array{list<array<string, mixed>>, int, int, int}>
     */
    public static function maxPagesProvider(): array
    {
        return [
            'exact fit' => [[], 20, 20, 1],
            'ceil 25 of 20' => [[], 25, 20, 2],
            'ceil 41 of 20' => [[], 41, 20, 3],
            'zero total' => [[], 0, 20, 0],
            'zero limit' => [[], 10, 0, 0],
            'single row' => [[], 1, 20, 1],
            'total equal limit' => [[], 10, 10, 1],
            'total one more' => [[], 11, 10, 2],
        ];
    }

    #[DataProvider('maxPagesProvider')]
    public function testMaxPagesComputedFromTotalAndLimit(
        array $items,
        int $total,
        int $limit,
        int $expectedMaxPages,
    ): void {
        $pageDto = new VisitorPage($items, $total, 1, $limit, $this->filter());

        self::assertSame($expectedMaxPages, $pageDto->maxPages);
    }

    public function testDtoExposesAllFields(): void
    {
        $items = [['id' => 1, 'ip' => '10.0.0.1']];
        $from = new \DateTimeImmutable('2025-03-01 00:00:00');
        $to = new \DateTimeImmutable('2025-03-06 00:00:00');
        $filter = new VisitorFilter(7, '10.0.0.1', 'Россия', null, $from, $to, 'ip', 'asc');

        $page = new VisitorPage($items, 42, 7, 10, $filter);

        self::assertSame($items, $page->items);
        self::assertSame(42, $page->total);
        self::assertSame(7, $page->page);
        self::assertSame(10, $page->limit);
        self::assertSame($filter, $page->filter);
        self::assertSame(5, $page->maxPages); // ceil(42/10)
    }

    /**
     * Регрессия: VisitorPage — readonly-DTO.
     */
    public function testPageIsReadonlyDto(): void
    {
        $ref = new \ReflectionClass(VisitorPage::class);

        self::assertTrue($ref->isFinal());
        self::assertTrue($ref->isReadOnlyClass());
    }
}
