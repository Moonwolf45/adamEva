<?php

declare(strict_types=1);

namespace App\Tests\Form;

use App\Entity\Category;
use App\Entity\Product;
use App\Entity\ProductImage;
use App\Form\ImageType;
use App\Form\ProductImageCollectionType;
use App\Form\ProductImageType;
use App\Form\ProductType;
use App\Form\SwitchType;
use App\Validator\MaxKeywords;
use App\Validator\MaxKeywordsValidator;
use Doctrine\ORM\EntityManagerInterface;
use EmilePerron\TinymceBundle\Form\Type\TinymceType;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\Test\Traits\ValidatorExtensionTrait;
use Symfony\Component\Form\Test\TypeTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\ConstraintViolationInterface;
use Symfony\Component\Validator\Context\ExecutionContextInterface;
use Symfony\Component\Validator\Validation;

final class ProductTypeTest extends TypeTestCase
{
    use ValidatorExtensionTrait;

    private EntityManagerInterface $entityManager;

    /** @var array<int, array{id: int, title: string, depth: int}> */
    private const array CATEGORY_CHOICES = [
        ['id' => 1, 'title' => 'Электроника', 'depth' => 0],
        ['id' => 2, 'title' => 'Телефоны', 'depth' => 1],
        ['id' => 3, 'title' => 'Ноутбуки', 'depth' => 1],
    ];

    protected function setUp(): void
    {
        $this->entityManager = $this->createMock(EntityManagerInterface::class);

        parent::setUp();
    }

    /**
     * @return list<FormInterface>
     */
    protected function getTypes(): array
    {
        return [
            new ProductType($this->entityManager),
            new ImageType(),
            new SwitchType(),
            new ProductImageType(),
            new ProductImageCollectionType(),
            new TinymceType(),
        ];
    }

    // ===== состав формы =====

    public function testFormHasAllExpectedFields(): void
    {
        $form = $this->createForm();
        $this->assertFalse($form->has('id'));

        self::assertTrue($form->has('title'));
        self::assertTrue($form->has('meta_keywords'));
        self::assertTrue($form->has('meta_description'));
        self::assertTrue($form->has('main_category'));
        self::assertTrue($form->has('categories'));
        self::assertTrue($form->has('article'));
        self::assertTrue($form->has('model'));
        self::assertTrue($form->has('price'));
        self::assertTrue($form->has('main_image'));
        self::assertTrue($form->has('images'));
        self::assertTrue($form->has('description'));
        self::assertTrue($form->has('status'));
    }

    public function testFieldTypesAndLabels(): void
    {
        $form = $this->createForm();
        $expected = [
            'title' => TextType::class,
            'meta_keywords' => TextType::class,
            'meta_description' => TextType::class,
            'article' => TextType::class,
            'model' => TextType::class,
            'price' => IntegerType::class,
            'main_image' => ImageType::class,
            'status' => SwitchType::class,
        ];
        foreach ($expected as $name => $type) {
            self::assertInstanceOf($type, $form->get($name)->getConfig()->getType()->getInnerType());
        }

        $expectedLabels = [
            'title' => 'Название',
            'meta_keywords' => 'Meta-ключевые слова',
            'meta_description' => 'Meta-описание',
            'main_category' => 'Главная категория',
            'categories' => 'Категории',
            'article' => 'Артикул',
            'model' => 'Модель',
            'price' => 'Цена',
            'main_image' => 'Главная картинка',
            'description' => 'Описание',
            'status' => 'Статус',
        ];
        foreach ($expectedLabels as $name => $label) {
            self::assertSame($label, $form->get($name)->getConfig()->getOptions()['label']);
        }
    }

    public function testRequiredFields(): void
    {
        $form = $this->createForm();

        self::assertTrue($form->get('title')->isRequired());
        self::assertTrue($form->get('article')->isRequired());
        self::assertTrue($form->get('price')->isRequired());
        self::assertTrue($form->get('main_category')->isRequired());

        self::assertFalse($form->get('meta_keywords')->isRequired());
        self::assertFalse($form->get('meta_description')->isRequired());
        self::assertFalse($form->get('model')->isRequired());
        self::assertFalse($form->get('categories')->isRequired());
    }

    public function testCategoryChoicesAreFlattenedWithDepthLabels(): void
    {
        $form = $this->createForm();
        $main = $form->get('main_category')->getConfig()->getOptions();
        $multi = $form->get('categories')->getConfig()->getOptions();

        self::assertSame([1, 2, 3], $main['choices']);
        self::assertSame([1, 2, 3], $multi['choices']);

        self::assertSame(
            static fn(int $id): string => $main['choice_label']($id),
            $main['choice_label'](1),
        );
        self::assertSame('— ', $main['placeholder']);
        self::assertSame('— Выберите категории —', $multi['placeholder']);
        self::assertTrue($multi['multiple']);
        self::assertFalse($multi['expanded']);
    }

    public function testChoiceLabelsContainDepthIndentation(): void
    {
        $form = $this->createForm();
        $label = $form->get('main_category')->getConfig()->getOptions()['choice_label'];

        self::assertSame('Электроника', $label(1));
        self::assertSame('— Телефон', $label(2));
        self::assertSame('— Ноутбуки', $label(3));
    }

    public function testSelect2CssClassesOnCategoryFields(): void
    {
        $form = $this->createForm();

        self::assertSame('select2-product-main-category', $form->get('main_category')->getConfig()->getOptions()['attr']['class']);
        self::assertSame('select2-product-categories', $form->get('categories')->getConfig()->getOptions()['attr']['class']);
    }

    public function testMainImagePreviewPathFromExistingProduct(): void
    {
        $product = new Product();
        $product->setImage('uploads/products/5/preview.jpg');

        $form = $this->factory->create(ProductType::class, $product, ['category_choices' => self::CATEGORY_CHOICES]);

        self::assertSame('uploads/products/5/preview.jpg', $form->get('main_image')->getConfig()->getOptions()['preview_path']);
    }

    public function testMainImagePreviewPathIsNullForNewProduct(): void
    {
        $form = $this->createForm();
        self::assertNull($form->get('main_image')->getConfig()->getOptions()['preview_path']);
    }

    public function testImagesCollectionOptions(): void
    {
        $form = $this->createForm();
        $options = $form->get('images')->getConfig()->getOptions();

        self::assertSame(ProductImageType::class, $options['entry_type']);
        self::assertTrue($options['allow_add']);
        self::assertTrue($options['allow_delete']);
        self::assertTrue($options['prototype']);
        self::assertFalse($options['by_reference']);
    }

    public function testMainImageIsNotMappedAndUsesFileConstraints(): void
    {
        $form = $this->createForm();
        $options = $form->get('main_image')->getConfig()->getOptions();

        self::assertFalse($options['mapped']);

        $constraints = $options['constraints'];
        self::assertContainsOnlyInstancesOf(Assert\File::class, $constraints);
        $file = $constraints[0];
        self::assertSame('5M', $file->maxSize);
        self::assertSame(ImageType::ACCEPTED_MIME_TYPES, $file->mimeTypes);
    }

    public function testMainImageAcceptAttrIncludesWebp(): void
    {
        $form = $this->createForm();
        $attr = $form->get('main_image')->getConfig()->getOptions()['attr'];

        self::assertSame(implode(',', ImageType::ACCEPTED_MIME_TYPES), $attr['accept']);
        self::assertStringContainsString('image/webp', $attr['accept']);
    }

    // ===== constraints в конфигурации =====

    public function testConstraintsOnSimpleFields(): void
    {
        $form = $this->createForm();

        $titleConstraints = $form->get('title')->getConfig()->getOptions()['constraints'];
        self::assertContainsOnlyInstancesOf(Assert\NotBlank::class, $titleConstraints);
        self::assertSame('Название не может быть пустым', $titleConstraints[0]->message);

        $articleConstraints = $form->get('article')->getConfig()->getOptions()['constraints'];
        self::assertContainsOnlyInstancesOf(Assert\NotBlank::class, $articleConstraints);
        self::assertSame('Артикул не может быть пустым', $articleConstraints[0]->message);

        $priceConstraints = $form->get('price')->getConfig()->getOptions()['constraints'];
        self::assertContainsOnlyInstancesOf(Assert\NotBlank::class, $priceConstraints);
        self::assertSame('Цена не может быть пустой', $priceConstraints[0]->message);

        $metaConstraints = $form->get('meta_description')->getConfig()->getOptions()['constraints'];
        self::assertContainsOnlyInstancesOf(Assert\Length::class, $metaConstraints);
        self::assertSame(155, $metaConstraints[0]->max);

        $keywordsConstraints = $form->get('meta_keywords')->getConfig()->getOptions()['constraints'];
        self::assertContainsOnlyInstancesOf(MaxKeywords::class, $keywordsConstraints);
        self::assertSame(8, $keywordsConstraints[0]->max);
    }

    // ===== configureOptions =====

    public function testConfigureOptionsDefaults(): void
    {
        $type = new ProductType($this->entityManager);
        $resolver = new \Symfony\Component\OptionsResolver\OptionsResolver();
        $type->configureOptions($resolver);

        $defaults = $resolver->getDefaults();

        self::assertSame(Product::class, $defaults['data_class']);
        self::assertSame([], $defaults['category_choices']);

        $allowed = $resolver->getAllowedTypes();
        self::assertArrayHasKey('category_choices', $allowed);
        self::assertSame(['array'], $allowed['category_choices']);
    }

    public function testSubmittingWithoutCategoryChoicesYieldsEmptyChoices(): void
    {
        $form = $this->factory->create(ProductType::class, new Product(), []);

        self::assertSame([], $form->get('main_category')->getConfig()->getOptions()['choices']);
    }

    public function testFormRequiresValidCategoryChoicesType(): void
    {
        $this->expectException(\Symfony\Component\OptionsResolver\Exception\InvalidOptionsException::class);

        $this->factory->create(ProductType::class, new Product(), ['category_choices' => 'not-array']);
    }

    // ===== main_category transformer =====

    public function testMainCategoryModelToViewTransformsCategoryToId(): void
    {
        $category = new Category();
        self::setEntityId($category, 3);

        $form = $this->createForm();
        $form->setData($category);
        self::assertSame(3, $form->get('main_category')->getViewData());
    }

    public function testMainCategoryModelToViewForNullYieldsNull(): void
    {
        $form = $this->createForm();
        $form->setData(null);
        self::assertNull($form->get('main_category')->getViewData());
    }

    public function testMainCategoryViewToModelResolvesIdToCategory(): void
    {
        $this->entityManager
            ->method('getReference')
            ->willReturnCallback(
                static fn(string $class, int $id): Category => self::categoryWithId($id),
            );

        $form = $this->createForm();
        $form->setData(null);
        $form->get('main_category')->submit('3');

        $data = $form->get('main_category')->getData();

        self::assertInstanceOf(Category::class, $data);
        self::assertSame(3, $data->getId());
    }

    public function testMainCategoryViewToModelForEmptySelectionYieldsNull(): void
    {
        $this->entityManager->expects($this->never())->method('getReference');

        $form = $this->createForm();
        $form->get('main_category')->submit('');
        self::assertNull($form->get('main_category')->getData());
    }

    // ===== categories transformer =====

    public function testCategoriesModelToViewMapsCollectionToIds(): void
    {
        $form = $this->createForm();

        $first = self::categoryWithId(2);
        $second = self::categoryWithId(3);

        $product = new Product();
        $product->addCategory($first);
        $product->addCategory($second);

        $form->setData($product->getCategories());
        self::assertSame([2, 3], $form->get('categories')->getViewData());
    }

    public function testCategoriesViewToModelResolvesIdsAndFiltersNulls(): void
    {
        $this->entityManager
            ->method('getReference')
            ->willReturnCallback(
                static fn(string $class, int $id): Category => 5 === $id
                    ? null
                    : self::categoryWithId($id),
            );

        $form = $this->createForm();
        $form->setData([]);
        $form->get('categories')->submit(['2', '5', '3']);

        $data = $form->get('categories')->getData();

        self::assertIsArray($data);
        self::assertCount(2, $data);
        self::assertSame([2, 3], array_map(static fn(Category $c): int => $c->getId(), $data));
    }

    // ===== main_image transformer =====

    public function testMainImageModelToViewTurnsPathIntoFile(): void
    {
        $form = $this->createForm();
        $form->get('main_image')->setData('uploads/products/1/existing.jpg');

        $viewData = $form->get('main_image')->getNormData();

        self::assertInstanceOf(\Symfony\Component\HttpFoundation\File\File::class, $viewData);
        self::assertSame('uploads/products/1/existing.jpg', $viewData->getPathname());
    }

    public function testMainImageModelToViewForNullYieldsEmptyFile(): void
    {
        $form = $this->createForm();
        $form->get('main_image')->setData(null);

        $viewData = $form->get('main_image')->getNormData();

        self::assertInstanceOf(\Symfony\Component\HttpFoundation\File\File::class, $viewData);
        self::assertSame('', $viewData->getPathname());
    }

    public function testMainImageSubmittedUploadedFileBecomesPath(): void
    {
        $temp = tempnam(sys_get_temp_dir(), 'form-img');
        file_put_contents($temp, 'x');

        $uploaded = new UploadedFile($temp, 'main.jpg', 'image/jpeg', UPLOAD_ERR_OK, true);

        $form = $this->createForm();
        $form->get('main_image')->submit($uploaded);
        $data = $form->get('main_image')->getData();

        self::assertIsString($data);
        self::assertSame($uploaded->getPathname(), $data);

        unlink($temp);
    }

    public function testMainImageSubmittedNullBecomesNull(): void
    {
        $form = $this->createForm();
        $form->get('main_image')->submit(null);

        self::assertNull($form->get('main_image')->getData());
    }

    // ===== полная submit-форма =====

    public function testFullFormSubmissionPopulatesProduct(): void
    {
        $this->entityManager
            ->method('getReference')
            ->willReturnCallback(
                static fn(string $class, int $id): Category => self::categoryWithId($id),
            );

        $product = new Product();
        $form = $this->factory->create(ProductType::class, $product, ['category_choices' => self::CATEGORY_CHOICES]);

        $form->submit([
            'title' => 'Ноутбук X1',
            'meta_keywords' => 'ноутбук,x1',
            'meta_description' => 'Описание',
            'main_category' => '3',
            'categories' => ['2', '3'],
            'article' => 'ART-777',
            'model' => 'X1',
            'price' => '100500',
            'main_image' => null,
            'images' => [],
            'description' => '<p>Описание</p>',
            'status' => true,
        ]);

        self::assertTrue($form->isSynchronized());
        self::assertSame($product, $form->getData());
        self::assertSame('Ноутбук X1', $product->getTitle());
        self::assertSame('ART-777', $product->getArticle());
        self::assertSame(100500, $product->getPrice());
        self::assertSame(3, $product->getMainCategory()?->getId());
        self::assertSame([2, 3], array_map(static fn(Category $c): int => $c->getId(), $product->getCategories()->toArray()));
        self::assertTrue($product->isStatus());
        self::assertSame('<p>Описание</p>', $product->getDescription());
        self::assertNull($product->getImage());
    }

    public function testFullFormSubmissionWithImagesPopulatesCollection(): void
    {
        $this->entityManager
            ->method('getReference')
            ->willReturnCallback(
                static fn(string $class, int $id): Category => self::categoryWithId($id),
            );

        $temp = tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($temp, 'x');

        $product = new Product();
        $form = $this->factory->create(ProductType::class, $product, ['category_choices' => self::CATEGORY_CHOICES]);

        $form->submit([
            'title' => 'Товар',
            'main_category' => '1',
            'article' => 'ART-1',
            'price' => '100',
            'images' => [
                ['image' => new UploadedFile($temp, 'g1.jpg', 'image/jpeg', UPLOAD_ERR_OK, true), 'delete' => false],
                ['image' => new UploadedFile($temp, 'g2.jpg', 'image/jpeg', UPLOAD_ERR_OK, true), 'delete' => false],
            ],
            'status' => false,
        ]);

        $images = $form->get('images')->getData();

        self::assertIsArray($images);
        self::assertCount(2, $images);

        foreach ($images as $image) {
            self::assertInstanceOf(ProductImage::class, $image);
            self::assertInstanceOf(UploadedFile::class, $image->getImage());
            self::assertSame($product, $image->getProduct());
        }

        self::assertFalse($product->isStatus());

        unlink($temp);
    }

    // ===== MaxKeywords constraint =====

    /**
     * @return list<array{string, int, bool}>
     */
    public static function keywordsProvider(): array
    {
        return [
            ['a,b,c', 3, false],
            ['a,b,c,d,e,f,g,h', 8, false],
            ['a,b,c,d,e,f,g,h,i', 9, true],
            ['', 0, false],
            ['   ', 0, false],
            ['a,,b', 2, false],
            ['a, b , c', 3, false],
            [',,,,', 0, false],
        ];
    }

    #[DataProvider('keywordsProvider')]
    public function testMaxKeywordsConstraintCounting(string $value, int $count, bool $mustFail): void
    {
        $validator = Validation::createValidatorBuilder()
            ->addConstraintValidator(new MaxKeywordsValidator())
            ->getValidator();

        $violations = $validator->validate($value, new MaxKeywords(max: 8));
        self::assertSame($mustFail, $violations->count() > 0);
    }

    // ===== helpers =====

    /**
     * @param array<int, array{id: int, title: string, depth: int}> $categoryChoices
     */
    private function createForm(array $categoryChoices = self::CATEGORY_CHOICES): FormInterface
    {
        return $this->factory->create(ProductType::class, new Product(), ['category_choices' => $categoryChoices]);
    }

    private static function categoryWithId(int $id): Category
    {
        $category = new Category();
        self::setEntityId($category, $id);

        return $category;
    }

    private static function setEntityId(object $entity, int $id): void
    {
        $property = (new \ReflectionObject($entity))->getProperty('id');
        $property->setValue($entity, $id);
    }
}
