<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Category;
use App\Entity\Product;
use App\Entity\ProductImage;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionObject;

final class ProductTest extends TestCase
{
    public function testConstructorInitializesCollectionsAndDefaults(): void
    {
        $product = new Product();

        self::assertNull($product->getId());
        self::assertNull($product->getSlug());
        self::assertCount(0, $product->getCategories());
        self::assertCount(0, $product->getImages());
        self::assertSame(0, $product->getPrice());
        self::assertTrue($product->isStatus());
        self::assertNull($product->getDeletedAt());
    }

    public function testScalarGettersAndSetters(): void
    {
        $product = new Product();

        $product->setTitle('Товар');
        $product->setArticle('ART-001');
        $product->setModel('M-2');
        $product->setMetaKeywords('товар,купить');
        $product->setMetaDescription('Короткое описание');
        $product->setDescription('<p>Описание</p>');
        $product->setImage('uploads/products/1/a.jpg');

        self::assertSame('Товар', $product->getTitle());
        self::assertSame('ART-001', $product->getArticle());
        self::assertSame('M-2', $product->getModel());
        self::assertSame('товар,купить', $product->getMetaKeywords());
        self::assertSame('Короткое описание', $product->getMetaDescription());
        self::assertSame('<p>Описание</p>', $product->getDescription());
        self::assertSame('uploads/products/1/a.jpg', $product->getImage());
    }

    public function testSettersReturnSameProductForFluentChaining(): void
    {
        $product = new Product();

        self::assertSame($product, $product->setTitle('X'));
        self::assertSame($product, $product->setArticle('A'));
        self::assertSame($product, $product->setModel('M'));
        self::assertSame($product, $product->setPrice(150));
        self::assertSame($product, $product->setStatus(false));
        self::assertSame($product, $product->setMetaKeywords(null));
        self::assertSame($product, $product->setMetaDescription(null));
        self::assertSame($product, $product->setDescription('d'));
        self::assertSame($product, $product->setImage(null));
    }

    public function testSettersAllowNullForNullableFields(): void
    {
        $product = new Product();

        $product->setModel(null);
        $product->setMetaKeywords(null);
        $product->setMetaDescription(null);
        $product->setImage(null);

        self::assertNull($product->getModel());
        self::assertNull($product->getMetaKeywords());
        self::assertNull($product->getMetaDescription());
        self::assertNull($product->getImage());
    }

    public function testMainCategoryIsStoredAndReadable(): void
    {
        $product = new Product();
        $category = new Category();

        self::assertNull($product->getMainCategory());
        $product->setMainCategory($category);

        self::assertSame($category, $product->getMainCategory());
    }

    public function testAddCategoryAddsToBothSidesOfRelation(): void
    {
        $product = new Product();
        $category = new Category();
        self::setEntityId($category, 7);

        $product->addCategory($category);

        self::assertCount(1, $product->getCategories());
        self::assertTrue($product->getCategories()->contains($category));
        self::assertCount(1, $category->getProducts());
        self::assertTrue($category->getProducts()->contains($product));
    }

    public function testAddCategoryDeduplicatesByIdNotObjectIdentity(): void
    {
        $product = new Product();
        $first = new Category();
        $second = new Category();

        // Прокси и управляемая сущность — разные объекты, один id.
        self::setEntityId($first, 3);
        self::setEntityId($second, 3);

        $product->addCategory($first);
        $product->addCategory($second);

        self::assertCount(1, $product->getCategories());
        self::assertFalse($product->getCategories()->contains($second));
        self::assertCount(1, $first->getProducts());
    }

    public function testAddCategoryDeduplicatesUnsavedCategoriesWithNullId(): void
    {
        $product = new Product();
        $first = new Category();
        $second = new Category();

        $product->addCategory($first);
        $product->addCategory($second);

        self::assertCount(1, $product->getCategories());
        self::assertFalse($product->getCategories()->contains($second));
    }

    public function testAddCategoryKeepsDistinctCategories(): void
    {
        $product = new Product();
        $first = new Category();
        $second = new Category();

        self::setEntityId($first, 1);
        self::setEntityId($second, 2);

        $product->addCategory($first);
        $product->addCategory($second);

        self::assertCount(2, $product->getCategories());
        self::assertCount(1, $first->getProducts());
        self::assertCount(1, $second->getProducts());
    }

    public function testRemoveCategoryRemovesFromBothSides(): void
    {
        $product = new Product();
        $category = new Category();
        self::setEntityId($category, 5);

        $product->addCategory($category);
        $product->removeCategory($category);

        self::assertCount(0, $product->getCategories());
        self::assertCount(0, $category->getProducts());
    }

    public function testRemoveCategoryIgnoresAnotherObjectWithSameId(): void
    {
        $product = new Product();
        $stored = new Category();
        $other = new Category();

        self::setEntityId($stored, 9);
        self::setEntityId($other, 9);

        $product->addCategory($stored);
        $product->removeCategory($other);

        self::assertCount(1, $product->getCategories());
        self::assertCount(0, $other->getProducts());
        self::assertCount(1, $stored->getProducts());
    }

    public function testRemoveCategoryForUnknownCategoryIsNoOp(): void
    {
        $product = new Product();
        $category = new Category();
        self::setEntityId($category, 11);

        $product->removeCategory($category);

        self::assertCount(0, $product->getCategories());
        self::assertCount(0, $category->getProducts());
    }

    public function testAddProductImageLinksImageToProduct(): void
    {
        $product = new Product();
        $image = new ProductImage();

        $product->addProductImage($image);

        self::assertCount(1, $product->getImages());
        self::assertSame($product, $image->getProduct());
    }

    public function testAddProductImageIsIdempotentForSameObject(): void
    {
        $product = new Product();
        $image = new ProductImage();

        $product->addProductImage($image);
        $product->addProductImage($image);

        self::assertCount(1, $product->getImages());
    }

    public function testRemoveProductImageResetsOwningProduct(): void
    {
        $product = new Product();
        $image = new ProductImage();

        $product->addProductImage($image);
        $product->removeProductImage($image);

        self::assertCount(0, $product->getImages());
        self::assertNull($image->getProduct());
    }

    public function testRemoveProductImageKeepsForeignOwnerIntact(): void
    {
        $product = new Product();
        $other = new Product();
        $image = new ProductImage();

        $image->setProduct($other);
        $product->addProductImage($image);

        $product->removeProductImage($image);

        self::assertCount(0, $product->getImages());
        self::assertSame($other, $image->getProduct());
    }

    public function testRemoveProductImageForUnknownImageIsNoOp(): void
    {
        $product = new Product();
        $image = new ProductImage();

        $product->removeProductImage($image);

        self::assertCount(0, $product->getImages());
        self::assertNull($image->getProduct());
    }

    public function testPrice(): void
    {
        $product = new Product();
        $product->setPrice(25050);

        self::assertSame(25050, $product->getPrice());
        self::assertSame(250.5, $product->getPriceAsFloat());
    }

    /**
     * @return list<array{int, float}>
     */
    public static function priceProvider(): array
    {
        return [
            [0, 0.0],
            [1, 0.01],
            [100, 1.0],
            [1, 0.01],
            [99, 0.99],
            [123456, 1234.56],
            [1000000, 10000.0],
        ];
    }

    #[DataProvider('priceProvider')]
    public function testGetPriceAsFloatConvertsKopecksToRubles(int $price, float $expected): void
    {
        $product = new Product();
        $product->setPrice($price);

        self::assertSame($expected, $product->getPriceAsFloat());
    }

    public function testStatusFlipping(): void
    {
        $product = new Product();
        self::assertTrue($product->isStatus());

        $product->setStatus(false);
        self::assertFalse($product->isStatus());

        $product->setStatus(true);
        self::assertTrue($product->isStatus());
    }

    public function testSoftDeleteSetsDeletedAt(): void
    {
        $product = new Product();
        $deletedAt = new DateTimeImmutable('2024-05-01 12:00:00');

        $product->setDeletedAt($deletedAt);

        self::assertSame($deletedAt, $product->getDeletedAt());
        self::assertNull($product->getCreatedAt());
        self::assertNull($product->getUpdatedAt());
    }

    public function testSoftDeleteCanBeUndone(): void
    {
        $product = new Product();
        $product->setDeletedAt(new DateTimeImmutable());
        $product->setDeletedAt(null);

        self::assertNull($product->getDeletedAt());
    }

    /**
     * @throws \ReflectionException
     */
    private static function setEntityId(object $entity, int $id): void
    {
        $property = (new ReflectionObject($entity))->getProperty('id');
        $property->setValue($entity, $id);
    }
}
