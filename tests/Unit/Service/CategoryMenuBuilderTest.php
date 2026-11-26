<?php
declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\Repository\CategoryRepository;
use App\Service\CategoryMenuBuilder;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Unit-тест построителя меню категорий: корни, раскрытие активной ветки, класс active,
 * отступ по depth, отсутствие ссылки у категории без slug.
 *
 * Репозиторий и url-generator моканы — дерево передаётся массивом в формате снимка
 * CategoryRepository::homeMenu(), контейнер и БД не нужны.
 */
final class CategoryMenuBuilderTest extends TestCase
{
    /** Дерево в формате снимка homeMenu(): id, title, slug, children. */
    private function tree(): array
    {
        return [
            ['id' => 1, 'title' => 'Новинки', 'slug' => 'novinki', 'children' => []],
            ['id' => 2, 'title' => 'БДСМ|FETISH', 'slug' => 'bdsm-fetish', 'children' => [
                ['id' => 3, 'title' => 'Наручники|Оковы|Фиксаторы', 'slug' => 'naruchniki', 'children' => [
                    ['id' => 4, 'title' => 'Фиксаторы', 'slug' => 'fiksatovy', 'children' => []],
                ]],
                ['id' => 5, 'title' => 'Плети|Стэки|Шлёпалки', 'slug' => 'pleti', 'children' => []],
            ]],
            ['id' => 6, 'title' => 'SEX игрушки', 'slug' => 'sex-igrushki', 'children' => []],
        ];
    }

    private function builder(array $tree, ?RequestStack $stack = null): CategoryMenuBuilder
    {
        $repository = $this->createMock(CategoryRepository::class);
        $repository->method('homeMenu')->willReturn($tree);

        $urlGenerator = $this->createMock(UrlGeneratorInterface::class);
        $urlGenerator->method('generate')
            ->willReturnCallback(
                static fn(string $route, $parameters = []): string => '/category/' . ($parameters['slug'] ?? '')
            );

        return new CategoryMenuBuilder($repository, $urlGenerator, $stack ?? new RequestStack());
    }

    // ===== главная: только корни, active не проставляется =====

    public function testHomeShowsOnlyRoots(): void
    {
        $items = $this->builder($this->tree())->items();

        self::assertSame(
            ['Новинки', 'БДСМ|FETISH', 'SEX игрушки'],
            array_map(static fn($item): string => $item->getLabel(), $items),
        );

        foreach ($items as $item) {
            self::assertSame(0, $item->getDepth());
            self::assertFalse($item->isActive());
        }
    }

    public function testEmptyTreeRendersNoItems(): void
    {
        self::assertSame([], $this->builder([])->items());
    }

    // ===== активная ветка: подкатегории дописываются ниже =====

    public function testActiveBranchExpandsItsChildren(): void
    {
        $items = $this->builder($this->tree())->items('bdsm-fetish');

        self::assertSame(
            ['Новинки', 'БДСМ|FETISH', 'Наручники|Оковы|Фиксаторы', 'Плети|Стэки|Шлёпалки', 'SEX игрушки'],
            array_map(static fn($item): string => $item->getLabel(), $items),
        );

        self::assertSame([0, 0, 1, 1, 0], array_map(static fn($item): int => $item->getDepth(), $items));

        $active = array_values(array_filter($items, static fn($item): bool => $item->isActive()));

        self::assertCount(1, $active);
        self::assertSame('БДСМ|FETISH', $active[0]->getLabel());
        self::assertSame('/category/bdsm-fetish', $active[0]->getUrl());
    }

    public function testDeepestNodeExpandsWholeChainAndMarksItActive(): void
    {
        $items = $this->builder($this->tree())->items('fiksatovy');

        self::assertSame(
            ['Новинки', 'БДСМ|FETISH', 'Наручники|Оковы|Фиксаторы', 'Фиксаторы', 'Плети|Стэки|Шлёпалки', 'SEX игрушки'],
            array_map(static fn($item): string => $item->getLabel(), $items),
        );

        self::assertSame([0, 0, 1, 2, 1, 0], array_map(static fn($item): int => $item->getDepth(), $items));

        // Активна только сама категория страницы; её дети (их нет) не раскрываются.
        $active = array_values(array_filter($items, static fn($item): bool => $item->isActive()));

        self::assertCount(1, $active);
        self::assertSame('Фиксаторы', $active[0]->getLabel());
    }

    public function testUnknownActiveSlugLeavesMenuFlat(): void
    {
        $items = $this->builder($this->tree())->items('net-takoy-kategorii');

        self::assertCount(3, $items);

        foreach ($items as $item) {
            self::assertFalse($item->isActive());
            self::assertSame(0, $item->getDepth());
        }
    }

    // ===== категория без slug: пункт без ссылки =====

    public function testCategoryWithoutSlugHasNoUrl(): void
    {
        $tree = [['id' => 7, 'title' => 'Без адреса', 'slug' => null, 'children' => []]];

        $items = $this->builder($tree)->items();

        self::assertCount(1, $items);
        self::assertNull($items[0]->getUrl());
        self::assertSame('Без адреса', $items[0]->getLabel());
    }

    // ===== активная категория из текущего Request =====

    public function testBuildMarksActiveFromCategoryRoute(): void
    {
        $stack = new RequestStack();
        $request = Request::create('/category/bdsm-fetish');
        $request->attributes->set('_route', 'app_category_show');
        $request->attributes->set('_route_params', ['slug' => 'bdsm-fetish']);
        $stack->push($request);

        $items = $this->builder($this->tree(), $stack)->build();

        $active = array_values(array_filter($items, static fn($item): bool => $item->isActive()));

        self::assertCount(1, $active);
        self::assertSame('БДСМ|FETISH', $active[0]->getLabel());
    }

    public function testBuildOnHomePageHasNoActiveItem(): void
    {
        $stack = new RequestStack();
        $request = Request::create('/');
        $request->attributes->set('_route', 'app_index');
        $request->attributes->set('_route_params', []);
        $stack->push($request);

        foreach ($this->builder($this->tree(), $stack)->build() as $item) {
            self::assertFalse($item->isActive());
            self::assertSame(0, $item->getDepth());
        }
    }

    public function testBuildWithoutRequestShowsRoots(): void
    {
        // Console-контекст / CLI: RequestStack пустой — меню плоское, без active.
        $items = $this->builder($this->tree())->build();

        self::assertCount(3, $items);

        foreach ($items as $item) {
            self::assertFalse($item->isActive());
        }
    }
}
