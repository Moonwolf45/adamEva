<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Category;
use App\Entity\Banner;
use App\Entity\BannerImage;
use PHPUnit\Framework\TestCase;
use ReflectionObject;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validation;

final class BannerTest extends TestCase
{
    public function testDefaultsForNewBanner(): void
    {
        $banner = new Banner();

        self::assertNull($banner->getId());
        self::assertNull($banner->getTitle());
        self::assertNull($banner->getCategory());
        self::assertNull($banner->getCreatedAt());
        self::assertNull($banner->getUpdatedAt());
        self::assertTrue($banner->isStatus());
        self::assertSame(Banner::PLACEMENT_HOME, $banner->getPlacement());
        self::assertCount(0, $banner->getImages());
    }

    /** Размещение зафиксировано константами: home / category. */
    public function testPlacementConstantsAndLabels(): void
    {
        self::assertSame('home', Banner::PLACEMENT_HOME);
        self::assertSame('category', Banner::PLACEMENT_CATEGORY);

        self::assertSame(
            [
                Banner::PLACEMENT_HOME => 'Главная страница',
                Banner::PLACEMENT_CATEGORY => 'Страница категории',
            ],
            Banner::PLACEMENT_LABELS,
        );

        $banner = new Banner();

        self::assertTrue($banner->isHome());
        self::assertFalse($banner->isCategory());
        self::assertSame('Главная страница', $banner->placementLabel());

        $banner->setPlacement(Banner::PLACEMENT_CATEGORY);

        self::assertFalse($banner->isHome());
        self::assertTrue($banner->isCategory());
        self::assertSame('Страница категории', $banner->placementLabel());
    }

    /** Неизвестное размещение даёт «Unknown» — шаблоны не падают на незнакомом значении. */
    public function testPlacementLabelForUnknownValue(): void
    {
        $banner = new Banner();

        $banner->setPlacement('unknown');

        self::assertSame('Unknown', $banner->placementLabel());
    }

    public function testScalarSettersReturnSameBannerForFluentChaining(): void
    {
        $banner = new Banner();
        $category = new Category();

        self::assertSame($banner, $banner->setTitle('Акция'));
        self::assertSame($banner, $banner->setPlacement(Banner::PLACEMENT_CATEGORY));
        self::assertSame($banner, $banner->setCategory($category));
        self::assertSame($banner, $banner->setStatus(false));

        self::assertSame('Акция', $banner->getTitle());
        self::assertSame(Banner::PLACEMENT_CATEGORY, $banner->getPlacement());
        self::assertSame($category, $banner->getCategory());
        self::assertFalse($banner->isStatus());
    }

    public function testSetCategoryAllowsNullForDetaching(): void
    {
        $banner = new Banner();

        $banner->setCategory(new Category());
        self::assertNotNull($banner->getCategory());

        $banner->setCategory(null);
        self::assertNull($banner->getCategory());
    }

    /** addBannerImage связывает картинку с баннером и не дублирует одну и ту же запись. */
    public function testAddBannerImageLinksImageAndIsIdempotent(): void
    {
        $banner = new Banner();
        $image = new BannerImage();

        $banner->addBannerImage($image);

        self::assertCount(1, $banner->getImages());
        self::assertSame($banner, $image->getBanner());

        // Повторное добавление той же картинки не создаёт дубль.
        $banner->addBannerImage($image);

        self::assertCount(1, $banner->getImages());
    }

    /** removeBannerImage отсоединяет картинку, если она принадлежит этому баннеру. */
    public function testRemoveBannerImageDetachesOwnImage(): void
    {
        $banner = new Banner();
        $image = new BannerImage();

        $banner->addBannerImage($image);

        $banner->removeBannerImage($image);

        self::assertCount(0, $banner->getImages());
        self::assertNull($image->getBanner());
    }

    /** Чужая картинка не изымается и не отсоединяется. */
    public function testRemoveBannerImageIgnoresForeignImage(): void
    {
        $banner = new Banner();
        $own = new BannerImage();
        $foreign = new BannerImage();

        $banner->addBannerImage($own);
        $foreign->setBanner(new Banner());

        $banner->removeBannerImage($foreign);

        self::assertCount(1, $banner->getImages());
        self::assertNotNull($foreign->getBanner());
    }

    /** id назначает Doctrine при persist/flush — публичного сеттера нет. */
    public function testIdIsNotWritableViaPublicApi(): void
    {
        $banner = new Banner();
        $banner->setTitle('Акция');

        self::assertNull($banner->getId());
    }

    /**
     * @throws \ReflectionException
     */
    public function testIdIsReadableAfterReflectionAssignment(): void
    {
        $banner = new Banner();

        self::setProperty($banner, 'id', 42);

        self::assertSame(42, $banner->getId());
    }

    /**
     * created_at/updated_at — только геттеры; значения проставляет Gedmo.
     *
     * @throws \ReflectionException
     */
    public function testTimestampsAreReadableAfterGedmoAssignment(): void
    {
        $banner = new Banner();
        $createdAt = new \DateTimeImmutable('2024-01-01 00:00:00');
        $updatedAt = new \DateTimeImmutable('2024-02-02 12:00:00');

        self::setProperty($banner, 'created_at', $createdAt);
        self::setProperty($banner, 'updated_at', $updatedAt);

        self::assertSame($createdAt, $banner->getCreatedAt());
        self::assertSame($updatedAt, $banner->getUpdatedAt());
    }

    /**
     * Размещение «Страница категории» без категории даёт нарушение на поле category;
     * баннер главной со сброшенной категорией проходит проверку.
     */
    public function testValidatePlacementRequiresCategoryForCategoryPlacement(): void
    {
        $banner = new Banner();
        $banner->setTitle('Акция')->setPlacement(Banner::PLACEMENT_CATEGORY);

        $violations = self::validate($banner);

        self::assertCount(1, $violations);

        $violation = iterator_to_array($violations)[0];

        self::assertSame('category', $violation->getPropertyPath());

        self::assertSame('Для размещения «Страница категории» нужно выбрать категорию', $violation->getMessage());

        // Баннер главной без категории — нарушений по размещению нет.
        $home = new Banner();
        $home->setTitle('Главный баннер')->setPlacement(Banner::PLACEMENT_HOME);

        $paths = array_map(
            static fn(object $v): string => $v->getPropertyPath(),
            iterator_to_array(self::validate($home)),
        );

        self::assertNotContains('category', $paths);
    }

    /** Пустое название нарушает NotBlank; заполненное — проходит. */
    public function testTitleNotBlankConstraint(): void
    {
        $banner = new Banner();
        $banner->setPlacement(Banner::PLACEMENT_HOME);

        $paths = array_map(
            static fn(object $violation): string => $violation->getPropertyPath(),
            iterator_to_array(self::validate($banner)),
        );

        self::assertContains('title', $paths, 'Пустое название должно нарушать NotBlank.');

        $banner->setTitle('Акция');

        self::assertCount(0, self::validate($banner));
    }

    /** Значение размещения вне констант нарушает Assert\Choice. */
    public function testPlacementMustBeOneOfConstants(): void
    {
        $banner = new Banner();
        $banner->setTitle('Акция')->setPlacement('unknown');

        $violations = self::validate($banner);

        $paths = array_map(
            static fn(object $violation): string => $violation->getPropertyPath(),
            iterator_to_array($violations),
        );

        self::assertContains('placement', $paths);

        $index = array_search('placement', $paths, strict: true);

        self::assertSame('Выберите размещение баннера', iterator_to_array($violations)[$index]->getMessage());
    }

    /**
     * Валидация через симфоновский валидатор с attribute-маппингом:
     * атрибуты полей + class-level Assert\Callback.
     */
    private static function validate(Banner $banner): ConstraintViolationListInterface
    {
        return Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator()
            ->validate($banner);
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
