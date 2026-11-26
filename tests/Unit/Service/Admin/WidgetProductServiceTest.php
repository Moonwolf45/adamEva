<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\Admin;

use App\Dto\Admin\WidgetFilter;
use App\Dto\Admin\WidgetPage;
use App\Entity\Product;
use App\Entity\WidgetProduct;
use App\Form\WidgetProductType;
use App\Repository\ProductRepository;
use App\Repository\WidgetProductRepository;
use App\Service\Admin\WidgetProductService;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use PHPUnit\Framework\TestCase;
use ReflectionObject;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

final class WidgetProductServiceTest extends TestCase
{
    private EntityManagerInterface $entityManager;
    private FormFactoryInterface $formFactory;
    private WidgetProductRepository $widgetRepository;
    private ProductRepository $productRepository;
    private TagAwareCacheInterface $cachePool;
    private WidgetProductService $service;

    #[Override]
    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);
        $this->formFactory = $this->createMock(FormFactoryInterface::class);
        $this->widgetRepository = $this->createMock(WidgetProductRepository::class);
        $this->productRepository = $this->createMock(ProductRepository::class);
        $this->cachePool = $this->createMock(TagAwareCacheInterface::class);

        $this->service = new WidgetProductService(
            $this->entityManager,
            $this->formFactory,
            $this->widgetRepository,
            $this->productRepository,
            $this->cachePool,
        );
    }

    // ===== list / productChoices =====

    public function testListBuildsWidgetPage(): void
    {
        $filter = new WidgetFilter(id: null, type: 'new', product: null, status: true, sortBy: 'position', sortDir: 'asc');

        $items = [['id' => 1, 'type' => 'new']];

        $this->widgetRepository
            ->expects($this->once())
            ->method('findPaginatedWithFilter')
            ->with($this->identicalTo($filter), 2, 20)
            ->willReturn(['items' => $items, 'total' => 25]);

        $page = $this->service->list(2, 20, $filter);

        self::assertInstanceOf(WidgetPage::class, $page);
        self::assertSame($items, $page->items);
        self::assertSame(25, $page->total);
        self::assertSame(2, $page->page);
        self::assertSame(20, $page->limit);
        self::assertSame($filter, $page->filter);
        self::assertSame(2, $page->maxPages); // ceil(25 / 20)
    }

    public function testProductChoicesDelegatesToProductRepository(): void
    {
        $choices = [7 => 'Товар — ART-7'];

        $this->productRepository
            ->expects($this->once())
            ->method('findChoicesForFilter')
            ->willReturn($choices);

        self::assertSame($choices, $this->service->productChoices());
    }

    // ===== create =====

    public function testCreateSuccessPersistsAndInvalidatesCacheTag(): void
    {
        $request = Request::create('/admin/widgets/new', 'POST');
        $form = $this->mockForm(submitted: true, valid: true, request: $request);

        $this->productRepository->method('findChoicesForFilter')->willReturn([]);

        $captured = null;

        $this->formFactory
            ->expects($this->once())
            ->method('create')
            ->with(WidgetProductType::class, $this->isInstanceOf(WidgetProduct::class), ['product_choices' => []])
            ->willReturnCallback(
                static function (string $type, WidgetProduct $widget, array $options) use ($form, &$captured): FormInterface {
                    // Эмуляция связывания формы с моделью.
                    $widget->setType(WidgetProduct::TYPE_BESTSELLER);
                    $widget->setProduct(new Product());
                    $widget->setPosition(5);
                    $captured = $widget;

                    return $form;
                }
            );

        $this->entityManager
            ->expects($this->once())
            ->method('persist')
            ->with($this->callback(static fn(WidgetProduct $w): bool => $w->isBestseller() && 5 === $w->getPosition()));

        $this->entityManager->expects($this->once())->method('flush');

        $this->cachePool
            ->expects($this->once())
            ->method('invalidateTags')
            ->with([WidgetProductRepository::TAG_ACTIVE]);

        $result = $this->service->create($request);

        self::assertTrue($result->saved);
        self::assertSame($form, $result->form);
        self::assertTrue($captured->isBestseller());
    }

    public function testCreateInvalidFormDoesNotPersistOrInvalidate(): void
    {
        $request = Request::create('/admin/widgets/new', 'POST');
        $form = $this->mockForm(submitted: true, valid: false, request: $request);

        $this->productRepository->method('findChoicesForFilter')->willReturn([]);
        $this->formFactory->method('create')->willReturn($form);

        $this->entityManager->expects($this->never())->method('persist');
        $this->entityManager->expects($this->never())->method('flush');
        $this->cachePool->expects($this->never())->method('invalidateTags');

        $result = $this->service->create($request);

        self::assertFalse($result->saved);
        self::assertSame($form, $result->form);
    }

    // ===== update =====

    public function testUpdateSuccessFlushesAndInvalidatesCacheTag(): void
    {
        $widget = self::widgetWithId(3);
        $request = Request::create('/admin/widgets/3/edit', 'POST');
        $form = $this->mockForm(submitted: true, valid: true, request: $request);

        $this->productRepository->method('findChoicesForFilter')->willReturn([]);
        $this->formFactory->method('create')->willReturn($form);

        $this->entityManager->expects($this->once())->method('flush');

        $this->cachePool
            ->expects($this->once())
            ->method('invalidateTags')
            ->with([WidgetProductRepository::TAG_ACTIVE]);

        $result = $this->service->update($request, $widget);

        self::assertTrue($result->saved);
    }

    public function testUpdateNormalizesPositionBelowOneToDefault(): void
    {
        $widget = self::widgetWithId(3);
        $widget->setPosition(0);

        $request = Request::create('/admin/widgets/3/edit', 'POST');
        $form = $this->mockForm(submitted: true, valid: true, request: $request);

        $this->productRepository->method('findChoicesForFilter')->willReturn([]);
        $this->formFactory->method('create')->willReturn($form);

        $this->entityManager->expects($this->once())->method('flush');

        $this->service->update($request, $widget);

        self::assertSame(WidgetProduct::DEFAULT_POSITION, $widget->getPosition());
    }

    public function testUpdateInvalidFormDoesNotFlushOrInvalidate(): void
    {
        $widget = self::widgetWithId(3);
        $request = Request::create('/admin/widgets/3/edit', 'POST');
        $form = $this->mockForm(submitted: true, valid: false, request: $request);

        $this->productRepository->method('findChoicesForFilter')->willReturn([]);
        $this->formFactory->method('create')->willReturn($form);

        $this->entityManager->expects($this->never())->method('flush');
        $this->cachePool->expects($this->never())->method('invalidateTags');

        $result = $this->service->update($request, $widget);

        self::assertFalse($result->saved);
    }

    // ===== delete =====

    public function testDeleteRemovesAndInvalidatesCacheTag(): void
    {
        $widget = self::widgetWithId(4);

        $this->entityManager
            ->expects($this->once())
            ->method('remove')
            ->with($this->identicalTo($widget));
        $this->entityManager->expects($this->once())->method('flush');

        $this->cachePool
            ->expects($this->once())
            ->method('invalidateTags')
            ->with([WidgetProductRepository::TAG_ACTIVE]);

        $this->service->delete($widget);
    }

    // ===== helpers =====

    private function mockForm(bool $submitted, bool $valid, Request $request): FormInterface
    {
        $form = $this->createMock(FormInterface::class);
        $form->expects($this->once())->method('handleRequest')->with($this->identicalTo($request))->willReturnSelf();
        $form->method('isSubmitted')->willReturn($submitted);
        $form->method('isValid')->willReturn($valid);

        return $form;
    }

    private static function widgetWithId(int $id): WidgetProduct
    {
        $widget = new WidgetProduct();
        (new ReflectionObject($widget))->getProperty('id')->setValue($widget, $id);

        return $widget;
    }
}
