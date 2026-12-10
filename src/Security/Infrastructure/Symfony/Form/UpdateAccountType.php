<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Symfony\Form;

use App\Security\Application\Account\Update\UpdateAccountRequest;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\Account\AccountType;
use App\Security\Infrastructure\Symfony\Form\Type\ConsultantAccountChoiceType;
use App\Shared\Infrastructure\Symfony\Form\DataTransformer\AggregateRootIdTransformer;
use App\Shared\Infrastructure\Symfony\Form\Type\BooleanType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\SubmitType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;

/**
 * @extends AbstractType<UpdateAccountRequest>
 */
class UpdateAccountType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', TextType::class, [
                'label' => new TranslatableMessage('Nombre'),
                'required' => true,
                'disabled' => $options['synchronized'],
            ])
            ->add('active', BooleanType::class, [
                'label' => new TranslatableMessage('Activa'),
                'required' => true,
                'disabled' => $options['synchronized'],
            ])
            ->add('type', EnumType::class, [
                'class' => AccountType::class,
                'label' => new TranslatableMessage('Tipo de cuenta'),
                'required' => true,
                'choice_translation_domain' => 'accountType',
                'disabled' => $options['synchronized'],
            ])
            ->add('consultantAccountId', ConsultantAccountChoiceType::class, [
                'label' => new TranslatableMessage('Consultora'),
                'placeholder' => new TranslatableMessage('Sin consultora'),
                'required' => false,
                'disabled' => $options['synchronized'],
            ])
            ->add('apiTokensEnabled', BooleanType::class, [
                'label' => new TranslatableMessage('Permitir tokens de API'),
                'required' => true,
            ])
            ->add('save', SubmitType::class, [
                'label' => new TranslatableMessage('Guardar'),
            ])
            ->add('saveAndReturn', SubmitType::class, [
                'label' => new TranslatableMessage('Guardar y salir'),
            ])
        ;

        $builder->get('consultantAccountId')->addModelTransformer(
            new AggregateRootIdTransformer(AccountId::class),
        );
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => UpdateAccountRequest::class,
            'synchronized' => false,
        ]);

        $resolver->setAllowedTypes('synchronized', 'bool');
    }
}
