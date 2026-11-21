<?php

declare(strict_types=1);

namespace App\Tests\Functional\Repository;

use App\Entity\Category;
use App\Entity\Banner;
use App\Repository\BannerRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\InvalidArgumentException;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

/**
 * Functional-тесты витрины баннеров через dama/doctrine-test-bundle (rollback после теста).
 * Фикстуры баннеров не создают, поэтому выборка состоит ровно из строк, созданных тестом.
 * created_at проставляется прямой вставкой: колонка проиндексирована и сортировка проверяется явно.
 *
 * Тесты используют тегированный redis-пул (REDIS_URL из .env), пул подключён и в prod/dev.
 */
final class BannerRepositoryTest extends KernelTestCase {
    private BannerRepository $repository;

    private EntityManagerInterface $entityManager;

    private Category $category;

    /** Пул, которым пользуется репозиторий: тот же сервис, что и в автоу wiring. */
    private TagAwareCacheInterface $cachePool;

    /**
     * @throws InvalidArgumentException
     */
    protected function setUp(): void {
        parent::setUp();

        self::bootKernel();

        $manager = static::getContainer()->get('doctrine');

        $this->entityManager = $manager->getManager();

        $this->repository = $manager->getRepository(Banner::class);

        $this->cachePool = static::getContainer()->get('app.tag_aware_redis_pool');

        // Снимок кэшируется тегом bannersActive: чистим его, чтобы каждый тест видел свои строки.
        $this->cachePool->invalidateTags([BannerRepository::TAG_ACTIVE]);

        // FK banner_category_id ссылается на categories — категория создаётся один раз на тест.
        $this->category = new Category();

        $this->category->setTitle('Тестовая категория баннеров');

        $this->entityManager->persist($this->category);

        $this->entityManager->flush();
    }

    /** Прямая вставка баннера с контролируемой датой создания; дама-транзакция откатится после теста. */
    private function insertBanner(string $title, string $placement, ?int $categoryId, \DateTimeImmutable $createdAt, bool $status = true): int {
        $this->entityManager->getConnection()->executeStatement(
            'INSERT INTO banners (title, placement, banner_category_id, status, created_at, updated_at)'
            . ' VALUES (:title, :placement, :category_id, :status, :created_at, :updated_at)',
            [
                'title' => $title,
                'placement' => $placement,
                'category_id' => $categoryId,
                'status' => $status ? 1 : 0,
                'created_at' => $createdAt->format('Y-m-d H:i:s'),
                'updated_at' => $createdAt->format('Y-m-d H:i:s'),
            ],
        );

        return (int) $this->entityManager->getConnection()->lastInsertId();
    }

    /** Прямая вставка картинки баннера; описание/ссылка могут быть NULL. */
    private function insertBannerImage(int $bannerId, string $image, ?string $description = null, ?string $link = null): int {
        $this->entityManager->getConnection()->executeStatement(
            'INSERT INTO banner_images (banner_id, image, description, link)'
            . ' VALUES (:banner_id, :image, :description, :link)',
            [
                'banner_id' => $bannerId,
                'image' => $image,
                'description' => $description,
                'link' => $link,
            ],
        );

        return (int) $this->entityManager->getConnection()->lastInsertId();
    }

    /**
     * Главная: только включённые баннеры размещения «home», имеющие хотя бы одну картинку.
     * Отключённый баннер, баннер категории и баннер без картинок не показываются.
     *
     * @throws InvalidArgumentException
     */
    public function testHomeBannersSkipDisabledCategoryPlacementAndImagelessBanners(): void {
        $activeHome = $this->insertBanner('Активный главный', Banner::PLACEMENT_HOME, null, new \DateTimeImmutable('2001-03-01 12:00:00'));

        $this->insertBannerImage($activeHome, 'uploads/banners/1/a.jpg');

        $disabled = $this->insertBanner('Отключённый главный', Banner::PLACEMENT_HOME, null, new \DateTimeImmutable('2001-03-02 12:00:00'), false);

        $this->insertBannerImage($disabled, 'uploads/banners/1/d.jpg');

        $categoryBanner = $this->insertBanner('Баннер категории', Banner::PLACEMENT_CATEGORY, (int) $this->category->getId(), new \DateTimeImmutable('2001-03-03 12:00:00'));

        $this->insertBannerImage($categoryBanner, 'uploads/banners/1/c.jpg');

        // Баннер главной без картинок: innerJoin по картинкам исключает его из снимка.
        $imageless = $this->insertBanner('Главный без картинок', Banner::PLACEMENT_HOME, null, new \DateTimeImmutable('2001-03-04 12:00:00'));

        $ids = array_map(static fn(array $banner): int => $banner['id'], $this->repository->homeBanners(50));

        self::assertContains($activeHome, $ids);

        self::assertNotContains($disabled, $ids, 'Отключённый баннер не должен попадать в выборку витрины.');

        self::assertNotContains($categoryBanner, $ids, 'Баннер категории не показывается на главной.');

        self::assertNotContains($imageless, $ids, 'Баннер без картинок не показывает карусель.');
    }

    /**
     * Порядок «свежие первыми» (created_at DESC, id DESC) и limit; структура строки снимка.
     *
     * @throws InvalidArgumentException
     */
    public function testHomeBannersOrderAndLimit(): void {
        $first = $this->insertBanner('Первый', Banner::PLACEMENT_HOME, null, new \DateTimeImmutable('2001-01-01 12:00:00'));

        $second = $this->insertBanner('Второй', Banner::PLACEMENT_HOME, null, new \DateTimeImmutable('2001-01-02 12:00:00'));

        $third = $this->insertBanner('Третий', Banner::PLACEMENT_HOME, null, new \DateTimeImmutable('2001-01-03 12:00:00'));

        foreach ([$first, $second, $third] as $id) {
            $this->insertBannerImage($id, 'uploads/banners/' . $id . '/x.jpg');
        }

        $banners = $this->repository->homeBanners(2);

        self::assertCount(2, $banners);

        self::assertSame($third, $banners[0]['id'], 'Самый свежий баннер показывается первым.');

        self::assertSame($second, $banners[1]['id']);

        self::assertSame(['id', 'title', 'images'], array_keys($banners[0]));

        self::assertSame('Третий', $banners[0]['title']);

        self::assertSame(['image', 'description', 'link'], array_keys($banners[0]['images'][0]));
    }

    /**
     * Категория: только её активные баннеры размещения «category»; главная и чужие категории исключены.
     *
     * @throws InvalidArgumentException
     */
    public function testCategoryBannersSkipHomeAndForeignCategories(): void {
        $ownFirst = $this->insertBanner('Свой первый', Banner::PLACEMENT_CATEGORY, (int) $this->category->getId(), new \DateTimeImmutable('2001-02-01 12:00:00'));

        $ownSecond = $this->insertBanner('Свой второй', Banner::PLACEMENT_CATEGORY, (int) $this->category->getId(), new \DateTimeImmutable('2001-02-02 12:00:00'));

        $home = $this->insertBanner('Главный баннер', Banner::PLACEMENT_HOME, null, new \DateTimeImmutable('2001-02-03 12:00:00'));

        // Вторая категория — баннер на неё не должен попасть в выборку первой.
        $otherCategory = new Category();

        $otherCategory->setTitle('Чужая категория баннеров');

        $this->entityManager->persist($otherCategory);

        $this->entityManager->flush();

        $foreign = $this->insertBanner('Чужой баннер', Banner::PLACEMENT_CATEGORY, (int) $otherCategory->getId(), new \DateTimeImmutable('2001-02-04 12:00:00'));

        foreach ([$ownFirst, $ownSecond, $home, $foreign] as $id) {
            $this->insertBannerImage($id, 'uploads/banners/' . $id . '/x.jpg');
        }

        $ids = array_map(static fn(array $banner): int => $banner['id'], $this->repository->categoryBanners((int) $this->category->getId(), 50));

        self::assertContains($ownFirst, $ids);

        self::assertContains($ownSecond, $ids);

        self::assertNotContains($home, $ids, 'Баннер главной страницы не показывается на категории.');

        self::assertNotContains($foreign, $ids, 'Баннер другой категории не показывается на этой категории.');

        // Свежий баннер категории — первым.
        self::assertSame($ownSecond, $ids[0]);
    }

    /**
     * Картинки баннера идут в порядке id, описание/ссылка сохраняют NULL;
     * внешняя и внутренняя ссылки различимы по схеме.
     *
     * @throws InvalidArgumentException
     */
    public function testBannerImagesAreOrderedAndNullableFieldsArePreserved(): void {
        $bannerId = $this->insertBanner('Картинки', Banner::PLACEMENT_HOME, null, new \DateTimeImmutable('2001-04-01 12:00:00'));

        $firstImage = $this->insertBannerImage($bannerId, 'uploads/banners/1/first.jpg', 'Первое описание', '/category/testovaya-kategoriya-bannerov');

        $secondImage = $this->insertBannerImage($bannerId, 'uploads/banners/1/second.jpg', null, 'https://example.com/promo');

        $thirdImage = $this->insertBannerImage($bannerId, 'uploads/banners/1/third.jpg', null, null);

        // Один снимок: баннер подбирался по id, без повторного обращения к репозиторию.
        $banners = array_values(array_filter(
            $this->repository->homeBanners(50),
            static fn(array $banner): bool => $banner['id'] === $bannerId,
        ));

        self::assertCount(1, $banners);

        $images = $banners[0]['images'];

        self::assertSame([$firstImage, $secondImage, $thirdImage], array_map(static fn(array $image): string => $image['image'], $images));

        self::assertSame('Первое описание', $images[0]['description']);

        self::assertNull($images[1]['description'], 'Пустое описание остаётся NULL.');

        self::assertSame('/category/testovaya-kategoriya-bannerov', $images[0]['link'], 'Внутренняя ссылка сохраняется как путь сайта.');

        self::assertSame('https://example.com/promo', $images[1]['link'], 'Внешняя ссылка сохраняется как http(s)-URL.');

        self::assertNull($images[2]['link'], 'Пустая ссылка остаётся NULL: карусель выводит картинку без href.');
    }

    /**
     * Снимок активен кэшем: новая строка в БД не видна, пока тег TAG_ACTIVE не инвалидирован.
     * Так админка (BannerService) обновляет витрину без обращения к БД на каждый запрос.
     *
     * @throws InvalidArgumentException
     */
    public function testSnapshotIsCachedAndRebuiltAfterTagInvalidation(): void {
        $cached = $this->insertBanner('Кэшированный баннер', Banner::PLACEMENT_HOME, null, new \DateTimeImmutable('2001-05-01 12:00:00'));

        $this->insertBannerImage($cached, 'uploads/banners/1/cached.jpg');

        $idsBefore = array_map(static fn(array $banner): int => $banner['id'], $this->repository->homeBanners(50));

        self::assertContains($cached, $idsBefore);

        $fresh = $this->insertBanner('Свежий баннер', Banner::PLACEMENT_HOME, null, new \DateTimeImmutable('2001-05-02 12:00:00'));

        $this->insertBannerImage($fresh, 'uploads/banners/1/fresh.jpg');

        // Снимок из кэша не содержит новую строку.
        self::assertNotContains($fresh, array_map(static fn(array $banner): int => $banner['id'], $this->repository->homeBanners(50)));

        // Инвалидация тега (как делает BannerService при сохранении) перестраивает снимок.
        $this->cachePool->invalidateTags([BannerRepository::TAG_ACTIVE]);

        self::assertContains($fresh, array_map(static fn(array $banner): int => $banner['id'], $this->repository->homeBanners(50)));
    }
}
