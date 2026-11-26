<?php

declare(strict_types=1);

namespace App\Form;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Form\FormView;
use Symfony\Component\Form\FormInterface;


class ImageType extends AbstractType
{
    public const array ACCEPTED_MIME_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    #[Override]
    public function getBlockPrefix(): string {
        return 'app_image';
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'label' => 'Изображение',
            'help' => 'JPEG, JPG, PNG или WebP, до 5МБ',
            'preview_path' => null,
            'attr' => [
                'accept' => implode(',', self::ACCEPTED_MIME_TYPES),
            ],
            'constraints' => [
                new Assert\File(
                    maxSize: '5M',
                    mimeTypes: self::ACCEPTED_MIME_TYPES,
                    maxSizeMessage: 'Размер файла не может превышать {{ limit }}.',
                ),
            ],
        ]);

        $resolver->setAllowedTypes('preview_path', ['null', 'string']);
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['preview_path'] = $options['preview_path'];
    }

    #[Override]
    public function getParent(): ?string
    {
        return FileType::class;
    }
}
