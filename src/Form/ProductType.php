<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Category;
use App\Entity\Product;
use App\Validator\MaxKeywords;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use EmilePerron\TinymceBundle\Form\Type\TinymceType;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

class ProductType extends AbstractType
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * @param array<string, mixed> $options
     */
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $categoryChoices = $options['category_choices'];
        $categoryIds = array_map(static fn (array $item): int => $item['id'], $categoryChoices);

        $categoryLabels = [];
        foreach ($categoryChoices as $item) {
            $categoryLabels[$item['id']] = str_repeat('— ', $item['depth']) . $item['title'];
        }

        $mainImagePath = $builder->getData() instanceof Product ? $builder->getData()->getImage() : null;

        $builder
            ->add('title', TextType::class, [
                'required' => true,
                'label' => 'Название',
                'constraints' => new Assert\NotBlank(message: 'Название не может быть пустым'),
            ])
            ->add('meta_keywords', TextType::class, [
                'required' => false,
                'label' => 'Meta-ключевые слова',
                'constraints' => new MaxKeywords(max: 8),
            ])
            ->add('meta_description', TextType::class, [
                'required' => false,
                'label' => 'Meta-описание',
                'constraints' => new Assert\Length(max: 155),
            ])
            ->add('main_category', ChoiceType::class, [
                'required' => true,
                'label' => 'Главная категория',
                'placeholder' => '— Выберите категорию —',
                'choices' => $categoryIds,
                'choice_label' => static fn (int $id): string => $categoryLabels[$id] ?? (string) $id,
                'choice_translation_domain' => false,
                'attr' => [
                    'class' => 'select2-product-main-category',
                ],
            ])
            ->add('categories', ChoiceType::class, [
                'label' => 'Категории',
                'required' => false,
                'multiple' => true,
                'expanded' => false,
                'placeholder' => '— Выберите категории —',
                'choices' => $categoryIds,
                'choice_label' => static fn (int $id): string => $categoryLabels[$id] ?? (string) $id,
                'choice_translation_domain' => false,
                'attr' => [
                    'class' => 'select2-product-categories',
                ],
            ])
            ->add('article', TextType::class, [
                'required' => true,
                'label' => 'Артикул',
                'constraints' => new Assert\NotBlank(message: 'Артикул не может быть пустым'),
            ])
            ->add('model', TextType::class, [
                'required' => false,
                'label' => 'Модель',
            ])
            ->add('price', IntegerType::class, [
                'required' => true,
                'label' => 'Цена',
                'constraints' => new Assert\NotBlank(message: 'Цена не может быть пустой'),
            ])
            ->add('main_image', ImageType::class, [
                'required' => false,
                'label' => 'Главная картинка',
                'mapped' => false,
                'preview_path' => $mainImagePath,
            ])
            ->add('images', ProductImageCollectionType::class)
            ->add('description', TinymceType::class, [
                'required' => false,
                'label' => 'Описание',
                'attr' => [
                    'toolbar' => 'undo redo | formatselect | bold italic underline | alignleft aligncenter alignright | bullist numlist outdent indent | link',
                    'plugins' => 'lists link code',
                    'rows' => 10,
                    'height' => 400,
                ],
            ])
            ->add('status', SwitchType::class, [
                'label' => 'Статус',
            ]);

        // main_category хранится как сущность, ChoiceType оперирует id.
        $builder->get('main_category')->addModelTransformer(
            new CallbackTransformer(
                static fn (?Category $category): ?int => $category?->getId(),
                fn (int|string|null $id): ?Category => $this->categoryFromId($id),
            )
        );

        $builder->get('categories')->addModelTransformer(
            new CallbackTransformer(
                fn (Collection $categories): array => array_values(array_map(
                    static fn (Category $category): int => (int) $category->getId(),
                    $categories->toArray(),
                )),
                fn (array $ids): array => array_map(
                    fn(int|string $id): ?Category => $this->categoryFromId($id),
                    $ids,
                )
                |> array_filter(...)
                |> array_values(...),
            )
        );

        // main_image хранится как строка-путь, в форме — файл.
        $builder->get('main_image')->addModelTransformer(
            new CallbackTransformer(
                static fn (?string $path): File => new File($path ?? '', false),
                static fn (File|string|null $file): ?string => $file instanceof File && $file->getPathname() !== ''
                    ? $file->getPathname()
                    : null,
            )
        );
    }

    /**
     * @throws ORMException
     */
    private function categoryFromId(int|string|null $id): ?Category {
        if (null === $id || '' === $id) {
            return null;
        }

        return $this->entityManager->getReference(Category::class, (int) $id);
    }

        /**
     * @param OptionsResolver $resolver
     */
    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Product::class,
            'category_choices' => [],
        ]);

        $resolver->setAllowedTypes('category_choices', 'array');
    }
}
