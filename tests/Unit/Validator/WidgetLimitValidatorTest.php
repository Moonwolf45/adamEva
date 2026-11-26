<?php

declare(strict_types=1);

namespace App\Tests\Unit\Validator;

use App\Entity\Product;
use App\Entity\WidgetProduct;
use App\Repository\WidgetProductRepository;
use App\Validator\WidgetLimit;
use App\Validator\WidgetLimitValidator;
use Override;
use PHPUnit\Framework\TestCase;
use ReflectionObject;
use Symfony\Component\Validator\ConstraintValidatorInterface;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

final class WidgetLimitValidatorTest extends ConstraintValidatorTestCase
{
    private WidgetProductRepository $widgetRepository;

    #[Override]
    protected function createValidator(): ConstraintValidatorInterface
    {
        $this->widgetRepository = $this->createMock(WidgetProductRepository::class);

        return new WidgetLimitValidator($this->widgetRepository);
    }

    public function testNoViolationWhenActiveCountBelowLimit(): void
    {
        $widget = self::widgetWithId(1, WidgetProduct::TYPE_NEW, self::productWithId(10));

        $this->setObject($widget);

        $this->widgetRepository->method('countActiveByProduct')->willReturn(0);
        $this->widgetRepository->method('countActiveExcluding')->willReturn(9);

        $this->validate(WidgetProduct::TYPE_NEW, new WidgetLimit(max: 10));

        $this->assertNoViolation();
    }

    public function testViolationWhenActiveCountReachesLimit(): void
    {
        $widget = self::widgetWithId(1, WidgetProduct::TYPE_BESTSELLER, self::productWithId(10));

        $this->setObject($widget);

        $this->widgetRepository->method('countActiveByProduct')->willReturn(0);
        $this->widgetRepository->method('countActiveExcluding')->willReturn(10);

        $this->validate(WidgetProduct::TYPE_BESTSELLER, new WidgetLimit(max: 10));

        $this->buildViolation('В активном виджете «Хит продаж» уже 10 товаров — лимит 10.')
            ->setParameter('{{ type }}', 'Хит продаж')
            ->setParameter('{{ count }}', '10')
            ->setParameter('{{ max }}', '10')
            ->assertRaised();
    }

    public function testDuplicateProductViolatesAtProductPath(): void
    {
        $widget = self::widgetWithId(1, WidgetProduct::TYPE_PROMO, self::productWithId(7));

        $this->setObject($widget);

        $this->widgetRepository
            ->expects($this->once())
            ->method('countActiveByProduct')
            ->with(WidgetProduct::TYPE_PROMO, $this->identicalTo($widget->getProduct()), $this->identicalTo($widget))
            ->willReturn(1);

        // Дубль решает исход — счёт лимита не выполняется.
        $this->widgetRepository->expects($this->never())->method('countActiveExcluding');

        $this->validate(WidgetProduct::TYPE_PROMO, new WidgetLimit(max: 10));

        $this->buildViolation('Этот товар уже добавлен в активный виджет «Акция».')
            ->setParameter('{{ type }}', 'Акция')
            ->atPath('product')
            ->assertRaised();
    }

    public function testInactiveWidgetIsNotChecked(): void
    {
        $widget = self::widgetWithId(1, WidgetProduct::TYPE_NEW, self::productWithId(10));
        $widget->setStatus(false);

        $this->setObject($widget);

        $this->widgetRepository->expects($this->never())->method('countActiveByProduct');
        $this->widgetRepository->expects($this->never())->method('countActiveExcluding');

        $this->validate(WidgetProduct::TYPE_NEW, new WidgetLimit(max: 10));

        $this->assertNoViolation();
    }

    public function testWidgetWithoutProductIsNotChecked(): void
    {
        $widget = self::widgetWithId(1, WidgetProduct::TYPE_NEW, null);

        $this->setObject($widget);

        $this->widgetRepository->expects($this->never())->method('countActiveByProduct');
        $this->widgetRepository->expects($this->never())->method('countActiveExcluding');

        $this->validate(WidgetProduct::TYPE_NEW, new WidgetLimit(max: 10));

        $this->assertNoViolation();
    }

    public function testEmptyTypeValueIsNotChecked(): void
    {
        $widget = self::widgetWithId(1, WidgetProduct::TYPE_NEW, self::productWithId(10));

        $this->setObject($widget);

        $this->widgetRepository->expects($this->never())->method('countActiveByProduct');

        $this->validate('', new WidgetLimit(max: 10));

        $this->assertNoViolation();
    }

    /**
     * Репозиторий получает тип из значения поля, а не из сущности: форма может
     * менять тип существующей записи.
     */
    public function testCountsUseTypeFromFieldValue(): void
    {
        // Запись сохранена как «Новинка», в форме выбран «Хит продаж».
        $widget = self::widgetWithId(5, WidgetProduct::TYPE_NEW, self::productWithId(3));

        $this->setObject($widget);

        $this->widgetRepository
            ->expects($this->once())
            ->method('countActiveByProduct')
            ->with(WidgetProduct::TYPE_BESTSELLER)
            ->willReturn(0);

        $this->widgetRepository
            ->expects($this->once())
            ->method('countActiveExcluding')
            ->with(WidgetProduct::TYPE_BESTSELLER)
            ->willReturn(10);

        $this->validate(WidgetProduct::TYPE_BESTSELLER, new WidgetLimit(max: 10));

        self::assertCount(1, $this->context->getViolations());
    }

    private static function widgetWithId(int $id, string $type, ?Product $product): WidgetProduct
    {
        $widget = new WidgetProduct();
        (new ReflectionObject($widget))->getProperty('id')->setValue($widget, $id);
        $widget->setType($type);
        $widget->setProduct($product);

        return $widget;
    }

    private static function productWithId(int $id): Product
    {
        $product = new Product();
        (new ReflectionObject($product))->getProperty('id')->setValue($product, $id);

        return $product;
    }
}
