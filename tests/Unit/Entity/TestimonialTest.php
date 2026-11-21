<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Customer;
use App\Entity\Testimonial;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionObject;

final class TestimonialTest extends TestCase
{
    public function testDefaultsForNewTestimonial(): void
    {
        $testimonial = new Testimonial();

        self::assertNull($testimonial->getId());
        self::assertNull($testimonial->getName());
        self::assertNull($testimonial->getContent());
        self::assertNull($testimonial->getCustomer());
        self::assertNull($testimonial->getCreatedAt());
        self::assertNull($testimonial->getUpdatedAt());
        self::assertSame(Testimonial::MAX_RATING, $testimonial->getRating());
        self::assertTrue($testimonial->isStatus());
    }

    public function testScalarGettersAndSetters(): void
    {
        $testimonial = new Testimonial();

        $testimonial->setName('Иван Петров');
        $testimonial->setContent('Отличный товар, рекомендую!');
        $testimonial->setRating(4);

        self::assertSame('Иван Петров', $testimonial->getName());
        self::assertSame('Отличный товар, рекомендую!', $testimonial->getContent());
        self::assertSame(4, $testimonial->getRating());
    }

    public function testSettersReturnSameTestimonialForFluentChaining(): void
    {
        $testimonial = new Testimonial();
        $customer = new Customer();

        self::assertSame($testimonial, $testimonial->setName('Иван'));
        self::assertSame($testimonial, $testimonial->setContent('Текст отзыва'));
        self::assertSame($testimonial, $testimonial->setRating(3));
        self::assertSame($testimonial, $testimonial->setStatus(false));
        self::assertSame($testimonial, $testimonial->setCustomer($customer));
    }

    public function testStatusFlipping(): void
    {
        $testimonial = new Testimonial();
        self::assertTrue($testimonial->isStatus());

        $testimonial->setStatus(false);
        self::assertFalse($testimonial->isStatus());

        $testimonial->setStatus(true);
        self::assertTrue($testimonial->isStatus());
    }

    public function testCustomerIsAttachedAndReplaceable(): void
    {
        $testimonial = new Testimonial();
        $first = new Customer();
        $second = new Customer();

        self::assertNull($testimonial->getCustomer());

        $testimonial->setCustomer($first);
        self::assertSame($first, $testimonial->getCustomer());

        $testimonial->setCustomer($second);
        self::assertSame($second, $testimonial->getCustomer());
    }

    public function testSetCustomerAllowsNullForDetaching(): void
    {
        $testimonial = new Testimonial();
        $testimonial->setCustomer(new Customer());
        self::assertNotNull($testimonial->getCustomer());

        $testimonial->setCustomer(null);
        self::assertNull($testimonial->getCustomer());
    }

    /**
     * @return list<array{int}>
     */
    public static function allowedRatingProvider(): array
    {
        return [[1], [2], [3], [4], [5]];
    }

    #[DataProvider('allowedRatingProvider')]
    public function testAnyRatingWithinRangeCanBeStored(int $rating): void
    {
        $testimonial = new Testimonial();
        $testimonial->setRating($rating);

        self::assertSame($rating, $testimonial->getRating());
    }

    /**
     * Диапазон 1–5 зафиксирован константами сущности.
     */
    public function testRatingRangeConstants(): void
    {
        self::assertSame(1, Testimonial::MIN_RATING);
        self::assertSame(5, Testimonial::MAX_RATING);
    }

    /**
     * У rating нет публичных границ в сеттере: проверка диапазона
     * выполняется валидатором (Assert\Range) и формой.
     */
    public function testRatingIsNotClampedBySetter(): void
    {
        $testimonial = new Testimonial();

        $testimonial->setRating(0);
        self::assertSame(0, $testimonial->getRating());

        $testimonial->setRating(6);
        self::assertSame(6, $testimonial->getRating());
    }

    /**
     * id назначает Doctrine при persist/flush — публичного сеттера нет.
     */
    public function testIdIsNotWritableViaPublicApi(): void
    {
        $testimonial = new Testimonial();
        $testimonial->setName('Иван')->setContent('Текст')->setRating(5);

        self::assertNull($testimonial->getId());
    }

    /**
     * @throws \ReflectionException
     */
    public function testIdIsReadableAfterReflectionAssignment(): void
    {
        $testimonial = new Testimonial();
        self::setEntityProperty($testimonial, 'id', 42);

        self::assertSame(42, $testimonial->getId());
    }

    /**
     * created_at/updated_at — только геттеры; значения проставляет Gedmo.
     *
     * @throws \ReflectionException
     */
    public function testTimestampsAreReadableAfterGedmoAssignment(): void
    {
        $testimonial = new Testimonial();
        $createdAt = new DateTimeImmutable('2024-01-01 00:00:00');
        $updatedAt = new DateTimeImmutable('2024-02-02 12:00:00');

        self::setEntityProperty($testimonial, 'created_at', $createdAt);
        self::setEntityProperty($testimonial, 'updated_at', $updatedAt);

        self::assertSame($createdAt, $testimonial->getCreatedAt());
        self::assertSame($updatedAt, $testimonial->getUpdatedAt());
    }

    /**
     * @throws \ReflectionException
     */
    private static function setEntityProperty(object $entity, string $property, mixed $value): void
    {
        $reflection = new ReflectionObject($entity)->getProperty($property);
        $reflection->setValue($entity, $value);
    }
}
