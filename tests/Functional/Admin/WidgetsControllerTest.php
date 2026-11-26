<?php

declare(strict_types=1);

namespace App\Tests\Functional\Admin;

use App\Entity\Category;
use App\Entity\Product;
use App\Entity\User;
use App\Entity\WidgetProduct;
use App\Repository\WidgetProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use ReflectionObject;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Functional-тест админки виджетов главной: доступ под ROLE_ADMIN, лимит 10
 * активных записей одного типа, инвалидация кэш-снимка витрины тегом widgetsActive.
 *
 * Требуются тестовая БД и Redis (REDIS_URL): тегированный пул обязателен,
 * как и в tests баннеров.
 */
final class WidgetsControllerTest extends WebTestCase
{
    private KernelBrowser $client;
    private EntityManagerInterface $entityManager;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->client->loginUser($this->adminUser(), 'admin');

        $this->entityManager = $this->client->getContainer()->get('doctrine')->getManager();

        // Redis живёт между тестами, DAMA откатывает только БД: снимок снимается
        // тегом перед каждым тестом, чтобы витрина стартовала с чистого состояния.
        $this->client->getContainer()
            ->get('cache.app.tag_aware_redis_pool')
            ->invalidateTags([WidgetProductRepository::TAG_ACTIVE]);
    }

    // ===== доступ =====

    public function testIndexIsNotAvailableForAnonymous(): void
    {
        $anonymous = static::createClient();

        $anonymous->request('GET', '/admin/widgets/');

        // access_control ^/admin требует ROLE_ADMIN; login_path = admin_login.
        self::assertResponseRedirects('/admin/login');
    }

    public function testIndexRendersForAdmin(): void
    {
        $crawler = $this->client->request('GET', '/admin/widgets/');

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Виджеты главной');
        self::assertCount(1, $crawler->filter('a[href="/admin/widgets/new"]'));
    }

    // ===== создание =====

    public function testCreatePersistsWidgetAndRefreshesFrontSnapshot(): void
    {
        $product = $this->persistProduct('Куртка', 'ART-101');

        // Снимок витрины до создания: виджет пуст.
        self::assertSame([], $this->widgetRepository()->homeNew());

        $this->submitNewWidget('new', (string) $product->getId(), '3');

        self::assertResponseRedirects('/admin/widgets/');

        $widget = $this->client->getContainer()->get('doctrine')
            ->getRepository(WidgetProduct::class)
            ->findOneBy(['type' => WidgetProduct::TYPE_NEW, 'product' => $product]);

        self::assertNotNull($widget);
        self::assertSame(3, $widget->getPosition());

        // Инвалидация тегом widgetsActive: снимок перестроен и содержит новый товар.
        $snapshot = $this->widgetRepository()->homeNew();

        self::assertCount(1, $snapshot);
        self::assertSame((int) $product->getId(), $snapshot[0]['product_id']);
    }

    // ===== лимит 10 =====

    public function testCreateIsRejectedWhenTypeAlreadyHasTenActiveWidgets(): void
    {
        // Десять активных записей «Новинка» с разными товарами.
        for ($i = 1; $i <= WidgetProduct::MAX_ACTIVE; $i++) {
            $this->persistWidget(WidgetProduct::TYPE_NEW, $this->persistProduct("Товар {$i}", "ART-{$i}"), $i);
        }

        $product = $this->persistProduct('Одиннадцатый', 'ART-11');

        $crawler = $this->submitNewWidget('new', (string) $product->getId(), '11');

        // Форма возвращает нарушение лимита; запись в БД не появляется.
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('лимит 10', $crawler->filter('form')->text());

        $count = $this->client->getContainer()->get('doctrine')
            ->getRepository(WidgetProduct::class)
            ->count(['type' => WidgetProduct::TYPE_NEW, 'status' => true]);

        self::assertSame(WidgetProduct::MAX_ACTIVE, $count);

        // Снимок витрины не изменился: инвалидации при отказе не было.
        self::assertCount(WidgetProduct::MAX_ACTIVE, $this->widgetRepository()->homeNew());
    }

    public function testDuplicateProductInActiveWidgetIsRejected(): void
    {
        $product = $this->persistProduct('Куртка', 'ART-201');
        $this->persistWidget(WidgetProduct::TYPE_NEW, $product, 1);

        $crawler = $this->submitNewWidget('new', (string) $product->getId(), '2');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('уже добавлен', $crawler->filter('form')->text());

        self::assertSame(1, $this->client->getContainer()->get('doctrine')
            ->getRepository(WidgetProduct::class)
            ->count(['type' => WidgetProduct::TYPE_NEW, 'status' => true]));
    }

    // ===== удаление =====

    public function testDeleteRemovesWidgetAndRefreshesFrontSnapshot(): void
    {
        $product = $this->persistProduct('Платье', 'ART-301');
        $widget = $this->persistWidget(WidgetProduct::TYPE_PROMO, $product, 1);

        self::assertCount(1, $this->widgetRepository()->homePromos());

        $crawler = $this->client->request('GET', '/admin/widgets/' . (string) $widget->getId());
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Удалить')->form();
        $this->client->submit($form);

        self::assertResponseRedirects('/admin/widgets/');

        self::assertNull($this->client->getContainer()->get('doctrine')
            ->getRepository(WidgetProduct::class)->find((int) $widget->getId()));

        // Снимок витрины инвалидирован тегом: акция пуста.
        self::assertSame([], $this->widgetRepository()->homePromos());
    }

    // ===== helpers =====

    /**
     * Отправка формы создания; возвращает crawler ответа.
     */
    private function submitNewWidget(string $type, string $productId, string $position): Crawler
    {
        $crawler = $this->client->request('GET', '/admin/widgets/new');
        self::assertResponseIsSuccessful();

        $form = $crawler->selectButton('Сохранить')->form([
            'widget_product[type]' => $type,
            'widget_product[product]' => $productId,
            'widget_product[position]' => $position,
            'widget_product[status]' => '1',
        ]);

        return $this->client->submit($form);
    }

    private function widgetRepository(): WidgetProductRepository
    {
        return $this->client->getContainer()->get('doctrine')->getRepository(WidgetProduct::class);
    }

    private function persistProduct(string $title, string $article): Product
    {
        $category = new Category();
        $category->setTitle('Категория ' . $article);
        $this->entityManager->persist($category);

        $product = new Product();
        $product->setTitle($title);
        $product->setArticle($article);
        $product->setPrice(1299000);
        $product->setMainCategory($category);
        $this->entityManager->persist($product);

        $this->entityManager->flush();

        return $product;
    }

    private function persistWidget(string $type, Product $product, int $position): WidgetProduct
    {
        $widget = new WidgetProduct();
        $widget->setType($type);
        $widget->setProduct($product);
        $widget->setPosition($position);
        $widget->setStatus(true);

        $this->entityManager->persist($widget);
        $this->entityManager->flush();

        return $widget;
    }

    /** Админ с ROLE_ADMIN; пароль хешируется штатным хешером. */
    private function adminUser(): User
    {
        $user = new User();
        $user->setUsername('widgets-admin');
        $user->setEmail('widgets-admin@example.test');
        $user->setRoles(['ROLE_ADMIN']);

        $hasher = self::getContainer()->get(UserPasswordHasherInterface::class);
        $user->setPassword($hasher->hashPassword($user, 'widgets-admin-password'));

        // Functional-тесты видят пользователя через token-storage, запись в БД не требуется.
        (new ReflectionObject($user))->getProperty('id')->setValue($user, 1);

        return $user;
    }
}
