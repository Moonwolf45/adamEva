<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Product;
use App\Entity\WidgetProduct;
use App\Validator\WidgetLimit;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Форма записи виджета главной страницы: тип виджета, товар, позиция, статус.
 *
 * @extends AbstractType<WidgetProduct>
 */
class WidgetProductType extends AbstractType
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
        $productChoices = $options['product_choices'];
        $productIds = array_keys($productChoices);

        // Тип виджета: «Новинка» / «Хит продаж» / «Акция».
        $typeChoices = [];
        foreach (WidgetProduct::TYPE_LABELS as $type => $label) {
            $typeChoices[$label] = $type;
        }

        $builder
            ->add('type', ChoiceType::class, [
                'required' => true,
                'label' => 'Виджет',
                'choices' => $typeChoices,
                'choice_value' => static fn (?string $type): ?string => null === $type ? '' : $type,
                'choice_translation_domain' => false,
                'constraints' => [
                    new Assert\Choice(
                        choices: WidgetProduct::TYPES,
                        message: 'Выберите виджет',
                    ),
                    new WidgetLimit(max: WidgetProduct::MAX_ACTIVE),
                ],
            ])
            ->add('product', ChoiceType::class, [
                'required' => true,
                'label' => 'Товар',
                'placeholder' => '— Выберите товар —',
                'choices' => $productIds,
                'choice_label' => static fn (int $id): string => $productChoices[$id] ?? (string) $id,
                'choice_translation_domain' => false,
                'constraints' => new Assert\NotBlank(message: 'Выберите товар'),
                'attr' => [
                    'class' => 'select2-widget-product',
                ],
            ])
            ->add('position', IntegerType::class, [
                'required' => true,
                'label' => 'Позиция',
                'help' => 'Порядок показа в виджете: меньшее число показывается раньше',
                'constraints' => [
                    new Assert\NotBlank(message: 'Позиция не может быть пустой'),
                    new Assert\Range(
                        min: 1,
                        max: WidgetProduct::DEFAULT_POSITION,
                        notInRangeMessage: 'Позиция должна быть от {{ min }} до {{ max }}',
                    ),
                ],
            ])
            ->add('status', SwitchType::class, [
                'label' => 'Статус',
            ]);

        // product хранится как сущность, ChoiceType оперирует id.
        $builder->get('product')->addModelTransformer(
            new CallbackTransformer(
                static fn (?Product $product): ?int => $product?->getId(),
                fn (int|string|null $id): ?Product => $this->productFromId($id),
            )
        );
    }

    private function productFromId(int|string|null $id): ?Product
    {
        if (null === $id || '' === $id) {
            return null;
        }

        return $this->entityManager->getReference(Product::class, (int) $id);
    }

    /**
     * @param OptionsResolver $resolver
     */
    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => WidgetProduct::class,
            'product_choices' => [],
        ]);

        $resolver->setAllowedTypes('product_choices', 'array');
    }
}
