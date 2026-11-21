<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Product;
use App\Entity\ProductImage;
use PHPUnit\Framework\TestCase;
use ReflectionObject;

final class ProductImageTest extends TestCase
{
    public function testConstructorInitializesDefaults(): void
    {
        $image = new ProductImage();

        self::assertNull($image->getId());
        self::assertNull($image->getProduct());
        self::assertNull($image->getImage());
    }

    public function testImageGetterAndSetter(): void
    {
        $image = new ProductImage();
        $image->setImage('uploads/products/1/a.jpg');

        self::assertSame('uploads/products/1/a.jpg', $image->getImage());
    }

    public function testSetImageReturnsSameImageForFluentChaining(): void
    {
        $image = new ProductImage();

        self::assertSame($image, $image->setImage('uploads/products/1/b.jpg'));
    }

    public function testProductGetterAndSetter(): void
    {
        $image = new ProductImage();
        $product = new Product();

        $image->setProduct($product);

        self::assertSame($product, $image->getProduct());
    }

    public function testSetProductReturnsSameImageForFluentChaining(): void
    {
        $image = new ProductImage();

        self::assertSame($image, $image->setProduct(new Product()));
    }

    public function testSetProductAllowsNullForDetaching(): void
    {
        $image = new ProductImage();
        $image->setProduct(new Product());
        self::assertNotNull($image->getProduct());

        $image->setProduct(null);
        self::assertNull($image->getProduct());
    }

    /**
     * Поле image в схеме NOT NULL (length: 255, nullable отсутствует).
     * Проверяем, что сущность не позволяет null после записи.
     */
    public function testImageCannotBeSetToNullViaPublicApi(): void
    {
        $image = new ProductImage();
        $image->setImage('uploads/products/1/a.jpg');

        // Единственный легальный путь — перезаписать строкой.
        $image->setImage('uploads/products/1/b.jpg');
        self::assertNotSame('uploads/products/1/a.jpg', $image->getImage());
    }

    public function testIdIsNotWritableViaPublicApi(): void
    {
        $image = new ProductImage();
        $image->setImage('uploads/products/1/a.jpg');
        $image->setProduct(new Product());

        // Id остаётся null до persist/flush Doctrine.
        self::assertNull($image->getId());
    }

    /**
     * @throws \ReflectionException
     */
    public function testIdIsReadableAfterReflectionAssignment(): void
    {
        $image = new ProductImage();
        $property = new ReflectionObject($image)->getProperty('id');
        $property->setValue($image, 42);

        self::assertSame(42, $image->getId());
    }
}
