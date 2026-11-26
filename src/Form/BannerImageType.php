<?php

declare(strict_types=1);

namespace App\Form;

use App\Entity\BannerImage;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @extends AbstractType<BannerImage>
 */
class BannerImageType extends AbstractType
{
    public const array ACCEPTED_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('image', FileType::class, [
                'required' => false,
                'label' => false,
                // Файл обрабатывает сервис админки (BannerService), в сущности хранится путь-строка.
                'mapped' => false,
                'constraints' => [
                    new Assert\File(
                        maxSize: '5M',
                        mimeTypes: self::ACCEPTED_MIME_TYPES,
                        maxSizeMessage: 'Размер файла не может превышать {{ limit }}.',
                    ),
                ],
                'attr' => [
                    'class' => 'js-banner-image-file',
                    'accept' => implode(',', self::ACCEPTED_MIME_TYPES),
                ],
            ])
            ->add('description', TextType::class, [
                'required' => false,
                'label' => false,
                'constraints' => new Assert\Length(max: 255, maxMessage: 'Описание не может превышать {{ limit }} символов'),
            ])
            ->add('link', TextType::class, [
                'required' => false,
                'label' => false,
                'constraints' => new Assert\Length(max: 255, maxMessage: 'Ссылка не может превышать {{ limit }} символов'),
            ])
            ->add('delete', CheckboxType::class, [
                'required' => false,
                'label' => false,
                'mapped' => false,
            ]);
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'app_banner_image';
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => BannerImage::class,
        ]);
    }
}
