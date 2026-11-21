<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Customer;
use App\Entity\Testimonial;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<Testimonial>
 */
class TestimonialType extends AbstractType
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
        $customerChoices = $options['customer_choices'];
        $customerIds = array_map(static fn (array $item): int => $item['id'], $customerChoices);

        $customerLabels = [];
        foreach ($customerChoices as $item) {
            $customerLabels[$item['id']] = $item['label'];
        }

        $builder
            ->add('name', TextType::class, [
                'required' => true,
                'label' => 'Имя',
                'constraints' => new Assert\NotBlank(message: 'Имя не может быть пустым'),
            ])
            ->add('content', TextareaType::class, [
                'required' => true,
                'label' => 'Текст отзыва',
                'constraints' => [
                    new Assert\NotBlank(message: 'Текст отзыва не может быть пустым'),
                    new Assert\Length(max: 65535),
                ],
            ])
            ->add('rating', ChoiceType::class, [
                'required' => true,
                'label' => 'Оценка',
                'choices' => [
                    '1 ★' => 1,
                    '2 ★' => 2,
                    '3 ★' => 3,
                    '4 ★' => 4,
                    '5 ★' => 5,
                ],
                'choice_value' => static fn (?int $rating): ?string => null === $rating ? '' : (string) $rating,
                'choice_translation_domain' => false,
                'constraints' => new Assert\Range(
                    notInRangeMessage: 'Оценка должна быть от 1 до 5',
                    min: Testimonial::MIN_RATING,
                    max: Testimonial::MAX_RATING,
                ),
            ])
            ->add('customer', ChoiceType::class, [
                'label' => 'Покупатель',
                'required' => false,
                'placeholder' => '— Без покупателя —',
                'choices' => $customerIds,
                'choice_label' => static fn (int $id): string => $customerLabels[$id] ?? (string) $id,
                'choice_translation_domain' => false,
                'attr' => [
                    'class' => 'select2-testimonial-customer',
                ],
            ])
            ->add('status', SwitchType::class, [
                'label' => 'Статус',
            ]);

        // Testimonial хранит customer как сущность, а ChoiceType оперирует id.
        $builder->get('customer')->addModelTransformer(
            new CallbackTransformer(
                static fn (?Customer $customer): ?int => $customer?->getId(),
                fn (int|string|null $id): ?Customer => null !== $id && '' !== $id
                    ? $this->entityManager->find(Customer::class, (int) $id)
                    : null,
            )
        );
    }

    /**
     * @param OptionsResolver $resolver
     */
    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Testimonial::class,
            'customer_choices' => [],
        ]);

        $resolver->setAllowedTypes('customer_choices', 'array');
    }
}
