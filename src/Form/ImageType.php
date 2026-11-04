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
    #[Override]
    public function getBlockPrefix(): string {
        return 'app_image';
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'label' => 'Изображение',
            'help' => 'JPEG, JPG или PNG, до 5МБ',
            'preview_path' => null,
            'constraints' => [
                new Assert\File(
                    maxSize: '5M',
                    mimeTypes: ['image/jpeg', 'image/png'],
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
