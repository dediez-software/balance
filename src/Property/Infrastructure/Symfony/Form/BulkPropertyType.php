<?php

declare(strict_types=1);

namespace App\Property\Infrastructure\Symfony\Form;

use App\Property\Infrastructure\Symfony\Form\Type\PropertyManagerIdType;
use App\Property\Infrastructure\UI\Web\Admin\Property\Bulk\RemoveProperty;
use App\Property\Infrastructure\UI\Web\Property\Bulk\AssignManager;
use App\Property\Infrastructure\UI\Web\Property\Bulk\BulkManagedPropertyRequest;
use App\Security\Domain\Model\Account\AccountId;
use App\Shared\Infrastructure\Symfony\Form\BulkType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Component\Validator\Constraints\Callback;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

class BulkPropertyType extends BulkType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildForm($builder, $options);

        $builder
            ->add('managerId', PropertyManagerIdType::class, [
                'required' => false,
                'placeholder' => new TranslatableMessage('Gestor'),
                'account_id' => $options['account_id'],
                'attr' => [
                    'data-controller' => 'showable',
                    'data-showable-selector-value' => '[name*="action"]',
                    'data-showable-container-value' => 'div:not(.input-group)',
                    'data-showable-condition-value' => 'assign-manager',
                ],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);

        $resolver->setDefaults([
            'actions' => [
                new AssignManager(),
                new RemoveProperty(),
            ],
            'data_class' => BulkManagedPropertyRequest::class,
            'constraints' => [new Callback($this->requireManagerToAssign(...))],
        ]);

        $resolver->setRequired('account_id');
        $resolver->setAllowedTypes('account_id', AccountId::class);
    }

    private function requireManagerToAssign(BulkManagedPropertyRequest $request, ExecutionContextInterface $context): void
    {
        if (!isset($request->action) || !$request->action instanceof AssignManager || null !== $request->managerId) {
            return;
        }

        $context->buildViolation('This value should not be null.')
            ->atPath('managerId')
            ->addViolation()
        ;
    }
}
