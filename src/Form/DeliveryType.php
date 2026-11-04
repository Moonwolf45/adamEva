<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\Delivery;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<Delivery>
 */
class DeliveryType extends AbstractType
{
    /**
     * @param array<string, mixed> $options
     */
    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title', TextType::class, [
                'required' => true,
                'label' => 'Название',
                'constraints' => new Assert\NotBlank(message: 'Название не может быть пустым'),
            ])
            ->add('price', IntegerType::class, [
                'required' => false,
                'label' => 'Цена',
                'constraints' => [
                    new Assert\GreaterThanOrEqual(0, message: 'Цена не может быть отрицательной'),
                ],
            ])
            ->add('description', TextareaType::class, [
                'required' => false,
                'label' => 'Описание',
                'constraints' => new Assert\Length(max: 65535),
            ])
            ->add('status', SwitchType::class, [
                'label' => 'Статус',
            ]);
    }

    /**
     * @param OptionsResolver $resolver
     */
    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Delivery::class,
        ]);
    }
}
