<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\CategoryMenuItem;
use App\Repository\CategoryRepository;
use Psr\Cache\InvalidArgumentException;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Плоский список пунктов меню категорий витрины (list-group).
 *
 * На главной выводятся только корневые категории. На странице категории (/category/{slug})
 * к корням добавляются подкатегории открытой ветки: узел, содержащий текущую категорию,
 * разворачивается вниз по детям, остальные корни остаются без детей — как в эталонном
 * списке OpenCart (активный пункт получает класс active, подкатегории идут ниже).
 *
 * Текущая категория берётся из Request: маршрут app_category_show, параметр slug.
 * Дерево читается из кэш-снимка CategoryRepository::homeMenu() (тег categoriesTreeList).
 */
final class CategoryMenuBuilder
{
    /** Маршрут страницы категории: по нему определяем активную ветку меню. */
    private const string CATEGORY_ROUTE = 'app_category_show';

    public function __construct(
        private readonly CategoryRepository $categoryRepository,
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly RequestStack $requestStack,
    ) {
    }

    /**
     * Меню для текущего запроса.
     *
     * @return list<CategoryMenuItem>
     *
     * @throws InvalidArgumentException
     */
    public function build(): array
    {
        return $this->items($this->currentSlug());
    }

    /**
     * Плоский список пунктов для переданной активной категории; чистая функция,
     * удобна unit-тестам без RequestStack. null — только корни, active не проставляется.
     *
     * @return list<CategoryMenuItem>
     *
     * @throws InvalidArgumentException
     */
    public function items(?string $activeSlug = null): array
    {
        $items = [];

        foreach ($this->categoryRepository->homeMenu() as $root) {
            $this->collect($root, 0, $activeSlug, $items);
        }

        return $items;
    }

    /**
     * slug активной категории из текущего Request; null на маршруте вне страницы категории.
     */
    private function currentSlug(): ?string
    {
        $request = $this->requestStack->getCurrentRequest();

        if ($request === null) {
            return null;
        }

        if ($request->attributes->get('_route') !== self::CATEGORY_ROUTE) {
            return null;
        }

        $params = $request->attributes->get('_route_params', []);

        if (!is_array($params)) {
            return null;
        }

        $slug = $params['slug'] ?? null;

        return is_string($slug) && $slug !== '' ? $slug : null;
    }

    /**
     * Один узел + его дети, если ветка содержит активную категорию.
     * Узел вне активной ветки добавляется без детей — меню остаётся плоским списком.
     *
     * @param array<string, mixed>       $node      узел снимка homeMenu()
     * @param int                        $depth      уровень: 0 = корень
     * @param array<int, CategoryMenuItem> $items    accumulator, заполняется по обходу
     *
     * @throws InvalidArgumentException
     */
    private function collect(array $node, int $depth, ?string $activeSlug, array &$items): void
    {
        $slug = null === ($node['slug'] ?? null) ? null : (string) $node['slug'];

        $items[] = new CategoryMenuItem(
            label: (string) $node['title'],
            url: $this->url($slug),
            depth: $depth,
            active: $activeSlug !== null && $slug === $activeSlug,
        );

        if ($activeSlug === null || !self::contains($node, $activeSlug)) {
            return;
        }

        foreach ($node['children'] ?? [] as $child) {
            $this->collect($child, $depth + 1, $activeSlug, $items);
        }
    }

    /** Содержит ли поддерево узла активную категорию. */
    private static function contains(array $node, string $slug): bool
    {
        if (($node['slug'] ?? null) === $slug) {
            return true;
        }

        foreach ($node['children'] ?? [] as $child) {
            if (self::contains($child, $slug)) {
                return true;
            }
        }

        return false;
    }

    /** Ссылка на страницу категории; категория без slug (ручная правка в БД) — без ссылки. */
    private function url(?string $slug): ?string
    {
        if (null === $slug || '' === $slug) {
            return null;
        }

        return $this->urlGenerator->generate(self::CATEGORY_ROUTE, ['slug' => $slug]);
    }
}
