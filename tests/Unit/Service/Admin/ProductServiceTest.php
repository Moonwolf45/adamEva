<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Admin;

use App\Dto\Admin\ProductFilter;
use App\Dto\Admin\ProductPage;
use App\Entity\Category;
use App\Entity\Product;
use App\Entity\ProductImage;
use App\Enum\ImageType;
use App\Form\ProductType;
use App\Repository\CategoryRepository;
use App\Repository\ProductRepository;
use App\Service\Admin\ProductService;
use App\Service\ImageProcessor;
use ArrayIterator;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Cache\InvalidArgumentException;
use Random\RandomException;
use ReflectionObject;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;

final class ProductServiceTest extends TestCase
{
    private EntityManagerInterface $entityManager;
    private FormFactoryInterface $formFactory;
    private ProductRepository $productRepository;
    private CategoryRepository $categoryRepository;
    private ImageProcessor $imageProcessor;
    private ProductService $service;
    private string $tempFile;

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->formFactory = $this->createMock(FormFactoryInterface::class);
        $this->productRepository = $this->createMock(ProductRepository::class);
        $this->categoryRepository = $this->createMock(CategoryRepository::class);
        $this->imageProcessor = $this->createMock(ImageProcessor::class);

        $this->service = new ProductService(
            $this->entityManager,
            $this->formFactory,
            $this->productRepository,
            $this->categoryRepository,
            $this->imageProcessor,
        );

        $this->tempFile = tempnam(sys_get_temp_dir(), 'product-test');
        file_put_contents($this->tempFile, 'fake-image-content');
    }

    protected function tearDown(): void
    {
        if (is_file($this->tempFile)) {
            unlink($this->tempFile);
        }
    }

    // ===== list / categoryChoices =====

    public function testListBuildsProductPage(): void
    {
        $filter = new ProductFilter(
            id: null,
            title: 'товар',
            category: 3,
            article: null,
            status: true,
            sortBy: 'title',
            sortDir: 'asc',
        );

        $items = [['id' => 1, 'title' => 'Товар 1']];

        $this->productRepository
            ->expects($this->once())
            ->method('findPaginatedWithFilter')
            ->with($this->identicalTo($filter), 2, 20)
            ->willReturn(['items' => $items, 'total' => 25]);

        $page = $this->service->list(2, 20, $filter);

        self::assertInstanceOf(ProductPage::class, $page);
        self::assertSame($items, $page->items);
        self::assertSame(25, $page->total);
        self::assertSame(2, $page->page);
        self::assertSame(20, $page->limit);
        self::assertSame($filter, $page->filter);
        self::assertSame(2, $page->maxPages); // ceil(25 / 20)
    }

    public function testListWithEmptyTotalYieldsZeroMaxPages(): void
    {
        $filter = new ProductFilter(null, null, null, null, null, 'id', 'desc');

        $this->productRepository
            ->method('findPaginatedWithFilter')
            ->willReturn(['items' => [], 'total' => 0]);

        $page = $this->service->list(1, 10, $filter);

        self::assertSame(0, $page->total);
        self::assertSame(0, $page->maxPages);
        self::assertSame([], $page->items);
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

    public function testCreateSuccessPersistsProductAndSyncsMainCategory(): void
    {
        $category = new Category();
        self::setProperty($category, 'id', 3);

        $request = Request::create('/admin/products/new', 'POST');
        $capturedProduct = null;

        $form = $this->mockForm(submitted: true, valid: true, request: $request);

        $this->categoryRepository->method('findChoicesForFilter')->willReturn([]);

        $this->formFactory
            ->expects($this->once())
            ->method('create')
            ->with(ProductType::class, $this->isInstanceOf(Product::class), ['category_choices' => []])
            ->willReturnCallback(
                static function (string $type, Product $product, array $options) use ($form, $category, &$capturedProduct): FormInterface {
                    // Эмуляция связывания формы с моделью.
                    $product->setTitle('Новый товар');
                    $product->setArticle('ART-1');
                    $product->setPrice(10000);
                    $product->setMainCategory($category);
                    $capturedProduct = $product;

                    return $form;
                }
            );

        $this->entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($this->callback(static fn(Product $p): bool => $p->getMainCategory() === $category));
        $this->entityManager->expects($this->exactly(2))->method('flush');

        // У нового товара id отсутствует — обработка картинок пропускается.
        $this->imageProcessor->expects($this->never())->method('upload');
        $this->imageProcessor->expects($this->never())->method('delete');

        $result = $this->service->create($request);

        self::assertTrue($result->saved);
        self::assertSame($form, $result->form);
        self::assertTrue($capturedProduct->getCategories()->contains($category));
        self::assertTrue($category->getProducts()->contains($capturedProduct));
    }

    public function testCreateInvalidFormDoesNotPersist(): void
    {
        $request = Request::create('/admin/products/new', 'POST');
        $form = $this->mockForm(submitted: true, valid: false, request: $request);

        $this->categoryRepository->method('findChoicesForFilter')->willReturn([]);
        $this->formFactory->method('create')->willReturn($form);

        $this->entityManager->expects($this->never())->method('persist');
        $this->entityManager->expects($this->never())->method('flush');

        $result = $this->service->create($request);

        self::assertFalse($result->saved);
        self::assertSame($form, $result->form);
    }

    // ===== update: главная картинка =====

    public function testUpdateReplacesMainImageAndDeletesOldFile(): void
    {
        $product = $this->productWithId(1);
        self::setProperty($product, 'slug', 'товар-1');
        $product->setImage('uploads/products/1/old-main.jpg');

        $mainCategory = new Category();
        self::setProperty($mainCategory, 'id', 4);
        $product->setMainCategory($mainCategory);
        $product->addCategory($mainCategory);

        $request = Request::create('/admin/products/1/edit', 'POST');
        $uploaded = new UploadedFile($this->tempFile, 'main.jpg', 'image/jpeg', UPLOAD_ERR_OK, true);

        $form = $this->mockForm(
            submitted: true,
            valid: true,
            request: $request,
            children: [
                'main_image' => $this->mockNormForm($uploaded),
                'images' => $this->mockCollectionForm([]),
            ],
        );

        $this->categoryRepository->method('findChoicesForFilter')->willReturn([]);
        $this->formFactory->method('create')->willReturn($form);

        $this->imageProcessor
            ->expects($this->once())
            ->method('upload')
            ->with($this->identicalTo($uploaded), ImageType::Product, 1, 'товар-1')
            ->willReturn('uploads/products/1/new-main.jpg');

        $deleted = [];
        $this->imageProcessor
            ->expects($this->once())
            ->method('delete')
            ->willReturnCallback(static function (string $path) use (&$deleted): void {
                $deleted[] = $path;
            });

        $this->entityManager->expects($this->once())->method('flush');

        $result = $this->service->update($request, $product);

        self::assertTrue($result->saved);
        self::assertSame('uploads/products/1/new-main.jpg', $product->getImage());
        self::assertSame(['uploads/products/1/old-main.jpg'], $deleted);
    }

    public function testUpdateDoesNotDeleteOldFileWhenPathUnchanged(): void
    {
        $product = $this->productWithId(1);
        self::setProperty($product, 'slug', 'товар-1');
        $product->setImage('uploads/products/1/same.jpg');

        $request = Request::create('/admin/products/1/edit', 'POST');
        $uploaded = new UploadedFile($this->tempFile, 'main.jpg', 'image/jpeg', UPLOAD_ERR_OK, true);

        $form = $this->mockForm(
            submitted: true,
            valid: true,
            request: $request,
            children: [
                'main_image' => $this->mockNormForm($uploaded),
                'images' => $this->mockCollectionForm([]),
            ],
        );

        $this->categoryRepository->method('findChoicesForFilter')->willReturn([]);
        $this->formFactory->method('create')->willReturn($form);

        $this->imageProcessor
            ->expects($this->once())
            ->method('upload')
            ->willReturn('uploads/products/1/same.jpg');

        $this->imageProcessor->expects($this->never())->method('delete');

        $this->service->update($request, $product);

        self::assertSame('uploads/products/1/same.jpg', $product->getImage());
    }

    public function testUpdateWithoutNewMainImageKeepsCurrentImage(): void
    {
        $product = $this->productWithId(1);
        $product->setImage('uploads/products/1/keep.jpg');

        $request = Request::create('/admin/products/1/edit', 'POST');

        $form = $this->mockForm(
            submitted: true,
            valid: true,
            request: $request,
            children: [
                'main_image' => $this->mockNormForm(null),
                'images' => $this->mockCollectionForm([]),
            ],
        );

        $this->categoryRepository->method('findChoicesForFilter')->willReturn([]);
        $this->formFactory->method('create')->willReturn($form);

        $this->imageProcessor->expects($this->never())->method('upload');
        $this->imageProcessor->expects($this->never())->method('delete');

        $this->entityManager->expects($this->once())->method('flush');

        $this->service->update($request, $product);

        self::assertSame('uploads/products/1/keep.jpg', $product->getImage());
    }

    // ===== update: дополнительные картинки =====

    /**
     * @throws RandomException
     * @throws InvalidArgumentException
     */
    public function testUpdateAdditionalImages(): void
    {
        $product = $this->productWithId(1);

        $mainCategory = new Category();
        self::setProperty($mainCategory, 'id', 4);
        $product->setMainCategory($mainCategory);

        // Существующая запись, помеченная на удаление.
        $toDelete = new ProductImage();
        self::setProperty($toDelete, 'id', 6);
        $toDelete->setImage('uploads/products/1/old6.jpg');

        // Существующая запись с заменой файла.
        $toReplace = new ProductImage();
        self::setProperty($toReplace, 'id', 7);
        $toReplace->setImage('uploads/products/1/old7.jpg');

        // Новая строка без файла.
        $emptyNew = new ProductImage();

        $product->addProductImage($toDelete);
        $product->addProductImage($toReplace);
        $product->addProductImage($emptyNew);

        $request = Request::create('/admin/products/1/edit', 'POST');
        $uploaded = new UploadedFile($this->tempFile, 'gallery.jpg', 'image/jpeg', UPLOAD_ERR_OK, true);

        $form = $this->mockForm(
            submitted: true,
            valid: true,
            request: $request,
            children: [
                'main_image' => $this->mockNormForm(null),
                'images' => $this->mockCollectionForm([
                    $this->mockEntryForm($toDelete, true, null),
                    $this->mockEntryForm($toReplace, false, $uploaded),
                    $this->mockEntryForm($emptyNew, false, null),
                ]),
            ],
        );

        $this->categoryRepository->method('findChoicesForFilter')->willReturn([]);
        $this->formFactory->method('create')->willReturn($form);

        $this->imageProcessor
            ->expects($this->once())
            ->method('upload')
            ->with($this->identicalTo($uploaded), ImageType::Product, 1)
            ->willReturn('uploads/products/1/new7.jpg');

        $deleted = [];
        $this->imageProcessor
            ->expects($this->exactly(2))
            ->method('delete')
            ->willReturnCallback(static function (string $path) use (&$deleted): void {
                $deleted[] = $path;
            });

        $this->entityManager->expects($this->once())->method('persist')->with($this->identicalTo($toReplace));

        $removed = [];
        $this->entityManager
            ->expects($this->once())
            ->method('remove')
            ->willReturnCallback(static function (object $image) use (&$removed): void {
                $removed[] = $image;
            });

        $this->entityManager->expects($this->once())->method('flush');

        $result = $this->service->update($request, $product);

        self::assertTrue($result->saved);
        $product->getImages()->toArray()
            |> array_values(...)
            |> (fn($x) => self::assertSame([$toReplace], $x));
        self::assertSame('uploads/products/1/new7.jpg', $toReplace->getImage());
        self::assertSame([$toDelete], $removed);
        self::assertSame($product, $toReplace->getProduct());
        self::assertContains('uploads/products/1/old6.jpg', $deleted);
        self::assertContains('uploads/products/1/old7.jpg', $deleted);
        self::assertTrue($product->getCategories()->contains($mainCategory));
    }

    public function testUpdateEmptyNewEntryIsDiscardedFromCollection(): void
    {
        $product = $this->productWithId(1);
        $mainCategory = new Category();
        self::setProperty($mainCategory, 'id', 4);
        $product->setMainCategory($mainCategory);

        $newImage = new ProductImage();
        $product->addProductImage($newImage);

        $request = Request::create('/admin/products/1/edit', 'POST');

        $form = $this->mockForm(
            submitted: true,
            valid: true,
            request: $request,
            children: [
                'main_image' => $this->mockNormForm(null),
                'images' => $this->mockCollectionForm([
                    $this->mockEntryForm($newImage, false, null),
                ]),
            ],
        );

        $this->categoryRepository->method('findChoicesForFilter')->willReturn([]);
        $this->formFactory->method('create')->willReturn($form);
        $this->imageProcessor->expects($this->never())->method('upload');
        $this->entityManager->expects($this->never())->method('persist');
        $this->entityManager->expects($this->never())->method('remove');

        $this->service->update($request, $product);

        self::assertCount(0, $product->getImages());
        self::assertTrue($product->getCategories()->contains($mainCategory));
    }

    public function testUpdateDeleteFlagOnUnsavedEntryIsNoOp(): void
    {
        $product = $this->productWithId(1);
        $mainCategory = new Category();
        self::setProperty($mainCategory, 'id', 4);
        $product->setMainCategory($mainCategory);

        $newImage = new ProductImage();
        $product->addProductImage($newImage);

        $request = Request::create('/admin/products/1/edit', 'POST');

        $form = $this->mockForm(
            submitted: true,
            valid: true,
            request: $request,
            children: [
                'main_image' => $this->mockNormForm(null),
                'images' => $this->mockCollectionForm([
                    $this->mockEntryForm($newImage, true, null),
                ]),
            ],
        );

        $this->categoryRepository->method('findChoicesForFilter')->willReturn([]);
        $this->formFactory->method('create')->willReturn($form);
        $this->imageProcessor->expects($this->never())->method('delete');
        $this->entityManager->expects($this->never())->method('remove');

        $this->service->update($request, $product);

        // Запись без id не удаляется из БД и не изымается из коллекции.
        self::assertCount(1, $product->getImages());
    }

    public function testUpdateEntryWithZeroSizeFileIsSkipped(): void
    {
        $product = $this->productWithId(1);
        $mainCategory = new Category();
        self::setProperty($mainCategory, 'id', 4);
        $product->setMainCategory($mainCategory);

        $newImage = new ProductImage();
        $product->addProductImage($newImage);

        $emptyFile = tempnam(sys_get_temp_dir(), 'empty');
        file_put_contents($emptyFile, '');

        $request = Request::create('/admin/products/1/edit', 'POST');

        $form = $this->mockForm(
            submitted: true,
            valid: true,
            request: $request,
            children: [
                'main_image' => $this->mockNormForm(null),
                'images' => $this->mockCollectionForm([
                    $this->mockEntryForm($newImage, false, new UploadedFile($emptyFile, 'x.jpg',
                        'image/jpeg', UPLOAD_ERR_OK, true)),
                ]),
            ],
        );

        $this->categoryRepository->method('findChoicesForFilter')->willReturn([]);
        $this->formFactory->method('create')->willReturn($form);
        $this->imageProcessor->expects($this->never())->method('upload');

        $this->service->update($request, $product);

        self::assertCount(0, $product->getImages());

        unlink($emptyFile);
    }

    public function testUpdateInvalidFormShortCircuits(): void
    {
        $product = $this->productWithId(1);
        $product->setImage('uploads/products/1/keep.jpg');

        $request = Request::create('/admin/products/1/edit', 'POST');
        $form = $this->mockForm(submitted: true, valid: false, request: $request);

        $this->categoryRepository->method('findChoicesForFilter')->willReturn([]);
        $this->formFactory->method('create')->willReturn($form);

        $this->imageProcessor->expects($this->never())->method('upload');
        $this->imageProcessor->expects($this->never())->method('delete');
        $this->entityManager->expects($this->never())->method('flush');

        $result = $this->service->update($request, $product);

        self::assertFalse($result->saved);
        self::assertSame($form, $result->form);
        self::assertSame('uploads/products/1/keep.jpg', $product->getImage());
    }

    // ===== delete =====

    public function testDeleteSoftDeletesProduct(): void
    {
        $product = new Product();

        $this->entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($this->identicalTo($product));
        $this->entityManager->expects($this->once())->method('flush');

        $this->service->delete($product);

        self::assertNotNull($product->getDeletedAt());
    }

    // ===== helpers =====

    private function mockForm(bool $submitted, bool $valid, Request $request, array $children = []): FormInterface
    {
        $form = $this->createMock(FormInterface::class);
        $form->expects($this->once())->method('handleRequest')->with($this->identicalTo($request))->willReturnSelf();
        $form->method('isSubmitted')->willReturn($submitted);
        $form->method('isValid')->willReturn($valid);
        $form->method('get')->willReturnCallback(
            function (string $name) use ($children): FormInterface {
                return $children[$name] ?? $this->emptyForm();
            }
        );

        return $form;
    }

    /**
     * Заглушка для запрошенного, но не заданного дочернего элемента формы.
     * Возвращает нейтральные значения, не провоцируя PHP-предупреждений.
     */
    private function emptyForm(): FormInterface
    {
        $child = $this->createMock(FormInterface::class);
        $child->method('getNormData')->willReturn(null);
        $child->method('getIterator')->willReturn(new ArrayIterator([]));

        return $child;
    }

    private function mockNormForm(mixed $normData): FormInterface
    {
        $child = $this->createMock(FormInterface::class);
        $child->method('getNormData')->willReturn($normData);

        return $child;
    }

    private function mockCollectionForm(array $entries): FormInterface
    {
        $collection = $this->createMock(FormInterface::class);
        $collection->method('getIterator')->willReturn(new ArrayIterator($entries));

        return $collection;
    }

    private function mockEntryForm(ProductImage $image, bool $delete, mixed $file): FormInterface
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

    private function productWithId(int $id): Product
    {
        $product = new Product();
        self::setProperty($product, 'id', $id);

        return $product;
    }

    private static function setProperty(object $object, string $property, mixed $value): void
    {
        $reflection = (new ReflectionObject($object))->getProperty($property);
        $reflection->setValue($object, $value);
    }
}
