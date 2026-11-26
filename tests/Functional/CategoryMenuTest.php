<?php
declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Category;
use App\Repository\CategoryRepository;
use App\Service\Admin\CategoryService;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Functional-тест виджета меню категорий в base.html.twig (list-group):
 * на главной — только корни без active; на странице категории активный пункт получает
 * класс active, а подкатегории активной ветки дописываются ниже.
 *
 * Требуются тестовая БД и Redis (REDIS_URL): снимок меню кэшируется тегированным пулом
 * tag_aware_redis_pool, тег CategoryRepository::TAG_TREE. Перед каждым тестом тег
 * снимается вручную — Redis живёт между тестами, DAMA откатывает только БД.
 */
final class CategoryMenuTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->entityManager = $this->client->getContainer()->get('doctrine')->getManager();

        $this->invalidateMenuSnapshot();
    }

    // ===== главная: только корни, active не проставляется =====

    public function testHomePageShowsRootsWithoutActive(): void
    {
        $root = $this->persistCategory('БДСМ|FETISH');
        $this->persistCategory('Наручники|Оковы|Фиксаторы', $root);

        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();

        $items = self::texts($crawler->filter('.list-group .list-group-item'));

        self::assertContains('БДСМ|FETISH', $items);

        // На главной active не проставляется ни у одного пункта.
        self::assertCount(0, $crawler->filter('.list-group-item.active'));

        // Подкатегория корня на главной не раскрывается.
        self::assertStringNotContainsString('Наручники', implode('|', $items));
    }

    // ===== страница категории: active + подкатегории ниже =====

    public function testCategoryPageMarksActiveAndExpandsChildren(): void
    {
        $root = $this->persistCategory('БДСМ|FETISH');
        $child = $this->persistCategory('Наручники|Оковы|Фиксаторы', $root);
        $otherRoot = $this->persistCategory('SEX игрушки');

        $crawler = $this->client->request('GET', '/category/' . (string) $root->getSlug());

        self::assertResponseIsSuccessful();

        // Активный пункт — корень страницы; класс active добавлен к list-group-item.
        $active = $crawler->filter('a.list-group-item.active');

        self::assertCount(1, $active);
        self::assertStringContainsString('БДСМ|FETISH', $active->text());
        self::assertSame('/category/' . (string) $root->getSlug(), $active->attr('href'));

        $items = self::texts($crawler->filter('.list-group .list-group-item'));

        // Подкатегория дописана ниже активного корня с отступом («- Название»).
        $subIndex = array_search(true, array_map(
            static fn(string $text): bool => str_contains($text, 'Наручники'),
            $items,
        ), true);

        self::assertNotFalse($subIndex);
        self::assertStringContainsString('- Наручники', $items[$subIndex]);
        self::assertGreaterThan(0, $subIndex);

        // Ссылка подкатегории ведёт на её страницу.
        self::assertCount(1, $crawler->filter('a[href="/category/' . (string) $child->getSlug() . '"]'));

        // Корень вне активной ветки остаётся плоским — его дети не раскрываются.
        self::assertContains('SEX игрушки', $items);
    }

    public function testChildPageMarksItselfActiveAndExpandsItsChildren(): void
    {
        $root = $this->persistCategory('БДСМ|FETISH');
        $child = $this->persistCategory('Наручники|Оковы|Фиксаторы', $root);
        $grandChild = $this->persistCategory('Фиксаторы', $child);

        $crawler = $this->client->request('GET', '/category/' . (string) $child->getSlug());

        self::assertResponseIsSuccessful();

        $active = $crawler->filter('a.list-group-item.active');

        self::assertCount(1, $active);
        self::assertStringContainsString('Наручники', $active->text());

        // Активная ветка разворачивается вниз: корень, активный узел, его дети.
        $flat = implode('|', self::texts($crawler->filter('.list-group .list-group-item')));

        self::assertStringContainsString('БДСМ|FETISH', $flat);
        self::assertStringContainsString('- Фиксаторы', $flat);
    }

    // ===== категория без slug показывается без ссылки =====

    public function testCategoryWithoutSlugRendersWithoutLink(): void
    {
        $category = $this->persistCategory('Без адреса');
        $this->clearSlug($category);

        $crawler = $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();

        // Пункт без ссылки — span.list-group-item; единственный пункт меню.
        self::assertCount(1, $crawler->filter('span.list-group-item'));
        self::assertStringContainsString('Без адреса', self::texts($crawler->filter('span.list-group-item'))[0]);
    }

    // ===== инвалидация снимка правкой админки =====

    public function testAdminDeleteRefreshesMenuSnapshot(): void
    {
        $root = $this->persistCategory('БДСМ|FETISH');
        $child = $this->persistCategory('Наручники|Оковы|Фиксаторы', $root);

        $slugs = self::slugs($this->categoryRepository()->homeMenu());

        self::assertContains((string) $child->getSlug(), $slugs);

        // CategoryService::delete() инвалидирует тег categoriesTreeList — снимок перестроен.
        self::assertTrue($this->client->getContainer()->get(CategoryService::class)->delete($child));

        $refreshed = self::slugs($this->categoryRepository()->homeMenu());

        self::assertContains((string) $root->getSlug(), $refreshed);
        self::assertStringNotContainsString((string) $child->getSlug(), implode('|', $refreshed));
    }

    // ===== helpers =====

    private function persistCategory(string $title, ?Category $parent = null): Category
    {
        $category = new Category();
        $category->setTitle($title);
        $category->setStatus(true);

        if (null !== $parent) {
            $category->setParent($parent);
        }

        $this->entityManager->persist($category);
        $this->entityManager->flush();

        return $category;
    }

    /**
     * Ручная правка slug в БД: у сущности нет сеттера slug (генерирует Gedmo Sluggable).
     * Правка идёт прямым UPDATE, чтобы Sluggable не пересчитал slug при flush;
     * пустой slug — категория без ссылки в меню.
     */
    private function clearSlug(Category $category): void
    {
        $this->entityManager->getConnection()->update(
            'categories',
            ['slug' => ''],
            ['id' => (string) $category->getId()],
        );
    }

    private function categoryRepository(): CategoryRepository
    {
        return $this->client->getContainer()->get('doctrine')->getRepository(Category::class);
    }

    /** Снимок меню снимается тегом: Redis живёт между тестами. */
    private function invalidateMenuSnapshot(): void
    {
        $this->client->getContainer()
            ->get('cache.app.tag_aware_redis_pool')
            ->invalidateTags([CategoryRepository::TAG_TREE]);
    }

    /**
     * Тексты пунктов меню; &nbsp; (U+00A0) нормализуется к обычному пробелу —
     * отступ подкатегорий задан последовательностью &nbsp;, и без нормализации
     * сравнение «- Наручники» не совпало бы.
     *
     * @param Crawler $crawler
     */
    private static function texts(Crawler $crawler): array
    {
        return $crawler->reduce(static fn(Crawler $node): string => str_replace("\xa0", ' ', $node->text()));
    }

    /** Плоский список slug'ов дерева (корни + дети). */
    private static function slugs(array $nodes): array
    {
        $slugs = [];

        foreach ($nodes as $node) {
            if (null !== $node['slug']) {
                $slugs[] = (string) $node['slug'];
            }

            $slugs = [...$slugs, ...self::slugs($node['children'])];
        }

        return $slugs;
    }
}
