<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Banner;
use App\Entity\Category;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Exception\ORMException;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<Banner>
 */
class BannerType extends AbstractType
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

        // Размещение: «Главная страница» / «Страница категории».
        $placementChoices = [];
        foreach (Banner::PLACEMENT_LABELS as $placement => $label) {
            $placementChoices[$label] = $placement;
        }

        $builder
            ->add('title', TextType::class, [
                'required' => true,
                'label' => 'Название',
                'constraints' => new Assert\NotBlank(message: 'Название не может быть пустым'),
            ])
            ->add('placement', ChoiceType::class, [
                'required' => true,
                'label' => 'Размещение',
                'choices' => $placementChoices,
                'choice_value' => static fn (?string $placement): ?string => null === $placement ? '' : $placement,
                'choice_translation_domain' => false,
            ])
            ->add('category', ChoiceType::class, [
                'required' => false,
                'label' => 'Категория',
                'placeholder' => '— Без категории —',
                'choices' => $categoryIds,
                'choice_label' => static fn (int $id): string => $categoryLabels[$id] ?? (string) $id,
                'choice_translation_domain' => false,
                'attr' => [
                    'class' => 'select2-banner-category',
                ],
            ])
            ->add('images', BannerImageCollectionType::class)
            ->add('status', SwitchType::class, [
                'label' => 'Статус',
            ]);

        // category хранится как сущность, ChoiceType оперирует id.
        $builder->get('category')->addModelTransformer(
            new CallbackTransformer(
                static fn (?Category $category): ?int => $category?->getId(),
                fn (int|string|null $id): ?Category => $this->categoryFromId($id),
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
            'data_class' => Banner::class,
            'category_choices' => [],
        ]);

        $resolver->setAllowedTypes('category_choices', 'array');
    }
}
