<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Product;
use App\Entity\WidgetProduct;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WidgetProductTest extends TestCase
{
    public function testDefaultsMatchConstants(): void
    {
        $widget = new WidgetProduct();

        self::assertNull($widget->getId());
        self::assertSame(WidgetProduct::TYPE_NEW, $widget->getType());
        self::assertNull($widget->getProduct());
        self::assertSame(WidgetProduct::DEFAULT_POSITION, $widget->getPosition());
        self::assertTrue($widget->isStatus());
        self::assertNull($widget->getCreatedAt());
        self::assertNull($widget->getUpdatedAt());
    }

    /**
     * Маппинг типа виджета => подпись.
     *
     * @return list<array{string, string}>
     */
    public static function typeLabelProvider(): array
    {
        return [
            'new' => [WidgetProduct::TYPE_NEW, 'Новинка'],
            'bestseller' => [WidgetProduct::TYPE_BESTSELLER, 'Хит продаж'],
            'promo' => [WidgetProduct::TYPE_PROMO, 'Акция'],
            'unknown' => ['mystery', 'Unknown'],
            'uppercase is not mapped' => ['NEW', 'Unknown'],
            'empty' => ['', 'Unknown'],
        ];
    }

    #[DataProvider('typeLabelProvider')]
    public function testTypeLabelMapsKnownTypes(string $type, string $label): void
    {
        $widget = new WidgetProduct();
        $widget->setType($type);

        self::assertSame($label, $widget->typeLabel());
    }

    /**
     * Маппинг типа виджета => предикаты isNew/isBestseller/isPromo.
     *
     * @return list<array{string, bool, bool, bool}>
     */
    public static function typePredicateProvider(): array
    {
        return [
            [WidgetProduct::TYPE_NEW, true, false, false],
            [WidgetProduct::TYPE_BESTSELLER, false, true, false],
            [WidgetProduct::TYPE_PROMO, false, false, true],
            ['mystery', false, false, false],
        ];
    }

    #[DataProvider('typePredicateProvider')]
    public function testTypePredicates(string $type, bool $isNew, bool $isBestseller, bool $isPromo): void
    {
        $widget = new WidgetProduct();
        $widget->setType($type);

        self::assertSame($isNew, $widget->isNew());
        self::assertSame($isBestseller, $widget->isBestseller());
        self::assertSame($isPromo, $widget->isPromo());
    }

    public function testLabelsCoverEveryTypeInTypesList(): void
    {
        // Каждый тип из TYPES имеет подпись: форма и админские списки строятся из TYPE_LABELS.
        foreach (WidgetProduct::TYPES as $type) {
            self::assertArrayHasKey($type, WidgetProduct::TYPE_LABELS);
            self::assertNotSame('Unknown', (new WidgetProduct())->setType($type)->typeLabel());
        }

        self::assertCount(3, WidgetProduct::TYPES);
    }

    public function testLimitIsTen(): void
    {
        self::assertSame(10, WidgetProduct::MAX_ACTIVE);
    }

    public function testSettersFluentReturn(): void
    {
        $widget = new WidgetProduct();
        $product = new Product();

        self::assertSame($widget, $widget->setType(WidgetProduct::TYPE_PROMO));
        self::assertSame($widget, $widget->setProduct($product));
        self::assertSame($widget, $widget->setPosition(3));
        self::assertSame($widget, $widget->setStatus(false));

        self::assertSame(WidgetProduct::TYPE_PROMO, $widget->getType());
        self::assertSame($product, $widget->getProduct());
        self::assertSame(3, $widget->getPosition());
        self::assertFalse($widget->isStatus());
    }

    public function testSetProductNullIsAllowed(): void
    {
        // SET NULL при удалении товара из каталога: сущность допускает null.
        $widget = new WidgetProduct();
        $widget->setProduct(new Product());
        $widget->setProduct(null);

        self::assertNull($widget->getProduct());
    }
}
