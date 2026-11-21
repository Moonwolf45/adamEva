<?php

declare(strict_types=1);

namespace App\Tests\Functional\Repository;

use App\Entity\Category;
use App\Entity\Product;
use App\Repository\ProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Functional-тесты карточки дашборда «Товары» через dama/doctrine-test-bundle (rollback после теста).
 * Фикстуры товаров не создают, поэтому список recentForDashboard состоит ровно из строк, созданных тестом.
 */
final class ProductRepositoryTest extends KernelTestCase {
    private ProductRepository $repository;

    private EntityManagerInterface $entityManager;

    private Category $category;

    protected function setUp(): void {
        parent::setUp();

        self::bootKernel();

        $manager = static::getContainer()->get('doctrine');

        $this->entityManager = $manager->getManager();

        $this->repository = $manager->getRepository(Product::class);

        // FK main_category обязателен (nullable: false), категория создаётся один раз на тест.
        $this->category = new Category();

        $this->category->setTitle('Тестовая категория дашборда');

        $this->entityManager->persist($this->category);
    }

    /** Товар с уникальным артикулом; created_at и slug проставляются Gedmo при flush. */
    private function createProduct(string $article, string $title, int $price, bool $status): Product {
        $product = new Product();

        $product->setTitle($title);

        $product->setArticle($article);

        $product->setPrice($price);

        $product->setStatus($status);

        $product->setMainCategory($this->category);

        $this->entityManager->persist($product);

        return $product;
    }

    /** Карточка показывает только активные и не мягко удалённые товары. */
    public function testRecentForDashboardSkipsDisabledAndSoftDeletedProducts(): void {
        $activeFirst = $this->createProduct('DASH-A1', 'Активный первый', 129_900, true);

        $activeSecond = $this->createProduct('DASH-A2', 'Активный второй', 250_000, true);

        $disabled = $this->createProduct('DASH-DIS', 'Отключенный товар', 10_000, false);

        $softDeleted = $this->createProduct('DASH-DEL', 'Мягко удалённый товар', 30_000, true);

        $this->entityManager->flush();

        // ProductService::delete() помечает deleted_at, статус при этом остаётся активным.
        $softDeleted->setDeletedAt(new \DateTimeImmutable('2001-03-05 12:00:00'));

        $this->entityManager->flush();

        $ids = array_map(static fn(array $row): int => (int) $row['id'], $this->repository->recentForDashboard(50));

        self::assertContains((int) $activeFirst->getId(), $ids);

        self::assertContains((int) $activeSecond->getId(), $ids);

        self::assertNotContains((int) $disabled->getId(), $ids, 'Disabled product must not be shown on the dashboard.');

        self::assertNotContains((int) $softDeleted->getId(), $ids, 'Soft deleted product must not be shown on the dashboard.');
    }

    /** Limit и порядок «последние товары»: created_at DESC, id DESC; колонки карточки — id, title, price, status. */
    public function testRecentForDashboardLimitAndOrder(): void {
        $products = [];

        foreach ([129_900, 250_000, 300_000] as $index => $price) {
            $products[] = $this->createProduct('DASH-L' . ($index + 1), 'Товар ' . ($index + 1), $price, true);
        }

        $this->entityManager->flush();

        // created_at усечён колонкой DATETIME до секунд и совпадает у созданных одним flush,
        // поэтому порядок задаёт второй ключ сортировки: id DESC — последним показан последний созданный.
        $last = $products[2];

        $rows = $this->repository->recentForDashboard(2);

        self::assertCount(2, $rows);

        self::assertSame((int) $last->getId(), (int) $rows[0]['id']);

        self::assertSame(['id', 'title', 'price', 'status'], array_keys($rows[0]));

        self::assertSame(300_000, (int) $rows[0]['price']);

        self::assertTrue((bool) $rows[0]['status']);
    }
}
