<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Admin;

use App\Dto\Admin\BannerFilter;
use App\Dto\Admin\BannerPage;
use App\Entity\Banner;
use App\Entity\BannerImage;
use App\Entity\Category;
use App\Enum\ImageType;
use App\Form\BannerType;
use App\Repository\BannerRepository;
use App\Repository\CategoryRepository;
use App\Service\Admin\BannerService;
use App\Service\ImageProcessor;
use ArrayIterator;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionObject;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

final class BannerServiceTest extends TestCase
{
    private EntityManagerInterface $entityManager;
    private FormFactoryInterface $formFactory;
    private BannerRepository $bannerRepository;
    private CategoryRepository $categoryRepository;
    private ImageProcessor $imageProcessor;
    private TagAwareCacheInterface $cachePool;
    private BannerService $service;
    private string $tempFile;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->formFactory = $this->createMock(FormFactoryInterface::class);
        $this->bannerRepository = $this->createMock(BannerRepository::class);
        $this->categoryRepository = $this->createMock(CategoryRepository::class);
        $this->imageProcessor = $this->createMock(ImageProcessor::class);
        $this->cachePool = $this->createMock(TagAwareCacheInterface::class);

        $this->service = new BannerService(
            $this->entityManager,
            $this->formFactory,
            $this->bannerRepository,
            $this->categoryRepository,
            $this->imageProcessor,
            $this->cachePool,
        );

        $this->tempFile = tempnam(sys_get_temp_dir(), 'banner-test');
        file_put_contents($this->tempFile, 'fake-image-content');
    }

    protected function tearDown(): void
    {
        if (is_file($this->tempFile)) {
            unlink($this->tempFile);
        }
    }

    // ===== list / categoryChoices =====

    public function testListBuildsBannerPage(): void
    {
        $filter = new BannerFilter(null, 'акция', Banner::PLACEMENT_CATEGORY, 3, true, 'title', 'asc');

        $items = [['id' => 1, 'title' => 'Акция 1']];

        $this->bannerRepository
            ->expects($this->once())
            ->method('findPaginatedWithFilter')
            ->with($this->identicalTo($filter), 2, 20)
            ->willReturn(['items' => $items, 'total' => 25]);

        $page = $this->service->list(2, 20, $filter);

        self::assertInstanceOf(BannerPage::class, $page);
        self::assertSame($items, $page->items);
        self::assertSame(25, $page->total);
        self::assertSame(2, $page->page);
        self::assertSame(20, $page->limit);
        self::assertSame($filter, $page->filter);
        self::assertSame(2, $page->maxPages); // ceil(25 / 20)
    }

    public function testCategoryChoicesDelegatesToRepository(): void
    {
        $choices = [['id' => 1, 'title' => 'Категория', 'depth' => 0]];

        $this->categoryRepository
            ->expects($this->once())
            ->method('findChoicesForFilter')
            ->willReturn($choices);

        self::assertSame($choices, $this->service->categoryChoices());
    }

    // ===== create =====

    /**
     * Новый баннер: новые картинки снимаются с коллекции до первого flush
     * (cascade persist вставил бы их с image = NULL, колонка NOT NULL),
     * обработка файлов пропускается — id баннера ещё нет.
     */
    public function testCreateDetachesNewImagesBeforeFirstFlush(): void
    {
        $request = Request::create('/admin/banners/new', 'POST');

        $form = $this->mockForm(submitted: true, valid: true, request: $request, children: [
            'images' => $this->mockCollectionForm([]),
        ]);

        $this->categoryRepository->method('findChoicesForFilter')->willReturn([]);

        $captured = null;

        $this->formFactory
            ->expects($this->once())
            ->method('create')
            ->with(BannerType::class, $this->isInstanceOf(Banner::class), ['category_choices' => []])
            ->willReturnCallback(
                static function (string $type, Banner $banner, array $options) use ($form, &$captured): FormInterface {
                    $banner->setTitle('Новый баннер');
                    $banner->setPlacement(Banner::PLACEMENT_HOME);

                    // Новая строка формы: картинка без id попадает в collection до detach.
                    $banner->addBannerImage(new BannerImage());

                    $captured = $banner;

                    return $form;
                }
            );

        // Первый flush — баннер без картинок; второй flush — после обработки файлов.
        $this->entityManager->expects($this->exactly(2))->method('flush');

        $this->imageProcessor->expects($this->never())->method('upload');

        $this->cachePool->expects($this->once())
            ->method('invalidateTags')
            ->with([BannerRepository::TAG_ACTIVE]);

        $result = $this->service->create($request);

        self::assertTrue($result->saved);
        self::assertCount(0, $captured->getImages());
    }

    /** Размещение «Главная страница» сбрасывает привязку к категории. */
    public function testCreateForHomePlacementClearsCategory(): void
    {
        $request = Request::create('/admin/banners/new', 'POST');

        $form = $this->mockForm(submitted: true, valid: true, request: $request, children: [
            'images' => $this->mockCollectionForm([]),
        ]);

        $category = new Category();
        self::setProperty($category, 'id', 3);

        $this->categoryRepository->method('findChoicesForFilter')->willReturn([]);

        $captured = null;

        $this->formFactory->method('create')->willReturnCallback(
            static function (string $type, Banner $banner) use ($form, $category, &$captured): FormInterface {
                $banner->setTitle('Главный баннер');
                $banner->setPlacement(Banner::PLACEMENT_HOME);
                $banner->setCategory($category);

                $captured = $banner;

                return $form;
            }
        );

        $this->service->create($request);

        self::assertNull($captured->getCategory());
    }

    public function testCreateInvalidFormDoesNotPersist(): void
    {
        $request = Request::create('/admin/banners/new', 'POST');

        $form = $this->mockForm(submitted: true, valid: false, request: $request);

        $this->categoryRepository->method('findChoicesForFilter')->willReturn([]);
        $this->formFactory->method('create')->willReturn($form);

        $this->entityManager->expects($this->never())->method('persist');
        $this->entityManager->expects($this->never())->method('flush');
        $this->cachePool->expects($this->never())->method('invalidateTags');

        self::assertFalse($this->service->create($request)->saved);
    }

    // ===== update =====

    /** Существующая запись с новым файлом: upload + persist + удаление старого файла. */
    public function testUpdateUploadsFileAndDeletesOldPath(): void
    {
        $banner = $this->bannerWithId(1);
        $banner->setTitle('Акция')->setPlacement(Banner::PLACEMENT_HOME);

        $existing = new BannerImage();
        self::setProperty($existing, 'id', 7);
        $existing->setImage('uploads/banners/1/old7.jpg');
        $banner->addBannerImage($existing);

        $request = Request::create('/admin/banners/1/edit', 'POST');
        $uploaded = new UploadedFile($this->tempFile, 'banner.jpg', 'image/jpeg', UPLOAD_ERR_OK, true);

        $form = $this->mockForm(submitted: true, valid: true, request: $request, children: [
            'images' => $this->mockCollectionForm([$this->mockEntryForm($existing, false, $uploaded)]),
        ]);

        $this->categoryRepository->method('findChoicesForFilter')->willReturn([]);
        $this->formFactory->method('create')->willReturn($form);

        $this->imageProcessor
            ->expects($this->once())
            ->method('upload')
            ->with($this->identicalTo($uploaded), ImageType::Banner, 1)
            ->willReturn('uploads/banners/1/new7.jpg');

        $this->imageProcessor->expects($this->once())
            ->method('delete')
            ->with('uploads/banners/1/old7.jpg');

        $this->entityManager->expects($this->once())->method('persist')->with($this->identicalTo($existing));
        $this->entityManager->expects($this->once())->method('flush');

        $result = $this->service->update($request, $banner);

        self::assertTrue($result->saved);
        self::assertSame('uploads/banners/1/new7.jpg', $existing->getImage());
    }

    /** Строка, помеченная delete: файл и запись удаляются. */
    public function testUpdateDeletesMarkedImage(): void
    {
        $banner = $this->bannerWithId(1);

        $toDelete = new BannerImage();
        self::setProperty($toDelete, 'id', 6);
        $toDelete->setImage('uploads/banners/1/old6.jpg');
        $banner->addBannerImage($toDelete);

        $request = Request::create('/admin/banners/1/edit', 'POST');

        $form = $this->mockForm(submitted: true, valid: true, request: $request, children: [
            'images' => $this->mockCollectionForm([$this->mockEntryForm($toDelete, true, null)]),
        ]);

        $this->categoryRepository->method('findChoicesForFilter')->willReturn([]);
        $this->formFactory->method('create')->willReturn($form);

        $this->imageProcessor->expects($this->once())->method('delete')->with('uploads/banners/1/old6.jpg');
        $this->entityManager->expects($this->once())->method('remove')->with($this->identicalTo($toDelete));

        $this->service->update($request, $banner);

        self::assertCount(0, $banner->getImages());
    }

    /** Новая строка без файла снимается с коллекции: поле image NOT NULL. */
    public function testUpdateDiscardsEmptyNewEntry(): void
    {
        $banner = $this->bannerWithId(1);

        $newImage = new BannerImage();
        $banner->addBannerImage($newImage);

        $request = Request::create('/admin/banners/1/edit', 'POST');

        $form = $this->mockForm(submitted: true, valid: true, request: $request, children: [
            'images' => $this->mockCollectionForm([$this->mockEntryForm($newImage, false, null)]),
        ]);

        $this->categoryRepository->method('findChoicesForFilter')->willReturn([]);
        $this->formFactory->method('create')->willReturn($form);

        $this->imageProcessor->expects($this->never())->method('upload');
        $this->entityManager->expects($this->never())->method('persist');

        $this->service->update($request, $banner);

        self::assertCount(0, $banner->getImages());
    }

    // ===== delete =====

    /** Полное удаление: remove + flush, каталог файлов баннера, инвалидация снимка витрины. */
    public function testDeleteRemovesBannerFilesAndInvalidatesCache(): void
    {
        $banner = $this->bannerWithId(5);

        $this->entityManager->expects($this->once())->method('remove')->with($this->identicalTo($banner));
        $this->entityManager->expects($this->once())->method('flush');

        $this->imageProcessor->expects($this->once())
            ->method('deleteEntityFiles')
            ->with(ImageType::Banner, 5);

        $this->cachePool->expects($this->once())
            ->method('invalidateTags')
            ->with([BannerRepository::TAG_ACTIVE]);

        $this->service->delete($banner);
    }

    // ===== helpers =====

    private function mockForm(bool $submitted, bool $valid, Request $request, array $children = []): FormInterface
    {
        $form = $this->createMock(FormInterface::class);
        $form->expects($this->once())->method('handleRequest')->with($this->identicalTo($request))->willReturnSelf();
        $form->method('isSubmitted')->willReturn($submitted);
        $form->method('isValid')->willReturn($valid);
        $form->method('get')->willReturnCallback(
            fn(string $name): FormInterface => $children[$name] ?? $this->emptyForm()
        );

        return $form;
    }

    private function emptyForm(): FormInterface
    {
        $child = $this->createMock(FormInterface::class);
        $child->method('getIterator')->willReturn(new ArrayIterator([]));

        return $child;
    }

    private function mockCollectionForm(array $entries): FormInterface
    {
        $collection = $this->createMock(FormInterface::class);
        $collection->method('getIterator')->willReturn(new ArrayIterator($entries));

        return $collection;
    }

    private function mockEntryForm(BannerImage $image, bool $delete, mixed $file): FormInterface
    {
        $deleteChild = $this->createMock(FormInterface::class);
        $deleteChild->method('getData')->willReturn($delete);

        $fileChild = $this->createMock(FormInterface::class);
        $fileChild->method('getData')->willReturn($file);

        $entry = $this->createMock(FormInterface::class);
        $entry->method('getData')->willReturn($image);
        $entry->method('get')->willReturnCallback(
            static fn(string $name): FormInterface => match ($name) {
                'delete' => $deleteChild,
                'image' => $fileChild,
            }
        );

        return $entry;
    }

    private function bannerWithId(int $id): Banner
    {
        $banner = new Banner();
        self::setProperty($banner, 'id', $id);

        return $banner;
    }

    /**
     * @throws \ReflectionException
     */
    private static function setProperty(object $object, string $property, mixed $value): void
    {
        $reflection = (new ReflectionObject($object))->getProperty($property);
        $reflection->setValue($object, $value);
    }
}
