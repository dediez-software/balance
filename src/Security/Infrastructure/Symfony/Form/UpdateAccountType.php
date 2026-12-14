<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Symfony\Form;

use App\CarbonFootprint\Domain\Model\EmissionFactorGroup\EmissionFactorGroupId;
use App\CarbonFootprint\Infrastructure\Symfony\Form\Type\EmissionFactorGroupChoiceType;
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
            ->add('emissionFactorGroupId', EmissionFactorGroupChoiceType::class, [
                'label' => new TranslatableMessage('Grupo de coeficientes por defecto'),
                'required' => false,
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
            ->add('reportCanEditTexts', BooleanType::class, [
                'label' => new TranslatableMessage('Puede editar los textos del informe de huella'),
                'required' => true,
            ])
            ->add('reportAutoReview', BooleanType::class, [
                'label' => new TranslatableMessage('Autorrevisión del informe de huella'),
                'required' => true,
            ])
            ->add('featureAccountTripCalculator', BooleanType::class, [
                'label' => new TranslatableMessage('Calculadora de viajes de la cuenta'),
                'required' => true,
            ])
            ->add('featurePropertyTripCalculators', BooleanType::class, [
                'label' => new TranslatableMessage('Calculadoras de viajes de las propiedades'),
                'required' => true,
            ])
            ->add('featureEvents', BooleanType::class, [
                'label' => new TranslatableMessage('Eventos'),
                'required' => true,
            ])
            ->add('featureCompensation', BooleanType::class, [
                'label' => new TranslatableMessage('Compensación (proyectos, créditos, aportaciones y saldo)'),
                'required' => true,
            ])
            ->add('featureOrganizationalCarbonFootprint', BooleanType::class, [
                'label' => new TranslatableMessage('Huella de carbono de propiedades y empresas (alcances 1, 2, 3 y materialidad)'),
                'required' => true,
            ])
            ->add('featureContests', BooleanType::class, [
                'label' => new TranslatableMessage('Concursos'),
                'required' => true,
            ])
            ->add('save', SubmitType::class, [
                'label' => new TranslatableMessage('Guardar'),
            ])
            ->add('saveAndReturn', SubmitType::class, [
                'label' => new TranslatableMessage('Guardar y salir'),
            ])
        ;

        $builder->get('emissionFactorGroupId')->addModelTransformer(
            new AggregateRootIdTransformer(EmissionFactorGroupId::class),
        );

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
