<?php

declare(strict_types=1);

namespace App\Service\Admin;

use App\Dto\Admin\FormResult;
use App\Dto\Admin\WidgetFilter;
use App\Dto\Admin\WidgetPage;
use App\Entity\WidgetProduct;
use App\Form\WidgetProductType;
use App\Repository\ProductRepository;
use App\Repository\WidgetProductRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\InvalidArgumentException;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

final class WidgetProductService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly FormFactoryInterface $formFactory,
        private readonly WidgetProductRepository $widgetProductRepository,
        private readonly ProductRepository $productRepository,
        private readonly TagAwareCacheInterface $tagAwareRedisPool,
    ) {
    }

    /**
     * Список записей виджетов с фильтрацией, сортировкой и постраничной навигацией.
     */
    public function list(int $page, int $limit, WidgetFilter $filter): WidgetPage
    {
        $result = $this->widgetProductRepository->findPaginatedWithFilter($filter, $page, $limit);

        return new WidgetPage(
            items: $result['items'],
            total: (int) $result['total'],
            page: $page,
            limit: $limit,
            filter: $filter,
        );
    }

    /**
     * Список товаров для select2 формы виджета (id => «Название — Артикул»).
     *
     * @return array<int, string>
     */
    public function productChoices(): array
    {
        return $this->productRepository->findChoicesForFilter();
    }

    /**
     * @throws InvalidArgumentException
     */
    public function create(Request $request): FormResult
    {
        $widget = new WidgetProduct();
        $form = $this->createForm($widget);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->normalizePosition($widget);

            $this->entityManager->persist($widget);
            $this->entityManager->flush();

            $this->invalidateActiveCache();

            return new FormResult($form, true);
        }

        return new FormResult($form, false);
    }

    /**
     * @throws InvalidArgumentException
     */
    public function update(Request $request, WidgetProduct $widget): FormResult
    {
        $form = $this->createForm($widget);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->normalizePosition($widget);

            $this->entityManager->flush();

            $this->invalidateActiveCache();

            return new FormResult($form, true);
        }

        return new FormResult($form, false);
    }

    /**
     * Удаление записи виджета: товар остаётся в каталоге, снимок витрины
     * инвалидируется тегом TAG_ACTIVE.
     *
     * @throws InvalidArgumentException
     */
    public function delete(WidgetProduct $widget): void
    {
        $this->entityManager->remove($widget);
        $this->entityManager->flush();

        $this->invalidateActiveCache();
    }

    /**
     * Позиция вне диапазона сбрасывается на дефолт: снимок витрины сортирует
     * активные записи по position, значение 0 или меньше ломает порядок блоков.
     */
    private function normalizePosition(WidgetProduct $widget): void
    {
        if ($widget->getPosition() < 1) {
            $widget->setPosition(WidgetProduct::DEFAULT_POSITION);
        }
    }

    /**
     * @return FormInterface<WidgetProduct>
     * @throws InvalidArgumentException
     */
    private function createForm(WidgetProduct $widget): FormInterface
    {
        return $this->formFactory->create(WidgetProductType::class, $widget, [
            'product_choices' => $this->productChoices(),
        ]);
    }

    /** Инвалидация снимка активных виджетов витрины. */
    private function invalidateActiveCache(): void
    {
        $this->tagAwareRedisPool->invalidateTags([WidgetProductRepository::TAG_ACTIVE]);
    }
}
