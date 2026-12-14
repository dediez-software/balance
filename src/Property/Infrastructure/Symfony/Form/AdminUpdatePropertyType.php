<?php

declare(strict_types=1);

namespace App\Property\Infrastructure\Symfony\Form;

use Symfony\Component\OptionsResolver\OptionsResolver;

class AdminUpdatePropertyType extends UpdatePropertyType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);

        $resolver->setDefault('admin', true);
    }
}
