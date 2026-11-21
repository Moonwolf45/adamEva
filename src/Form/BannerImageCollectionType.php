<?php

declare(strict_types=1);

namespace App\Form;

use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\OptionsResolver\OptionsResolver;

final class BannerImageCollectionType extends AbstractType
{
    #[Override]
    public function getParent(): string
    {
        return CollectionType::class;
    }

    #[Override]
    public function getBlockPrefix(): string
    {
        return 'app_banner_images';
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'entry_type' => BannerImageType::class,
            'allow_add' => true,
            'allow_delete' => true,
            'prototype' => true,
            'by_reference' => false,
            'label' => 'Картинки баннера',
        ]);
    }
}
