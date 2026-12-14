<?php

declare(strict_types=1);

namespace App\Property\Infrastructure\Symfony\Form\Type;

use App\Property\Application\Property\PropertyManagerCandidates;
use App\Property\Domain\Model\Property\Property;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\UserId;
use App\Shared\Infrastructure\Symfony\Form\Type\AggregateRootIdType;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

class PropertyManagerIdType extends AggregateRootIdType
{
    public function __construct(private readonly PropertyManagerCandidates $candidates) {}

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'class' => UserId::class,
            'property' => null,
            'account_id' => null,
        ]);

        $resolver->setAllowedTypes('property', ['null', Property::class]);
        $resolver->setAllowedTypes('account_id', ['null', AccountId::class]);

        $resolver->setNormalizer('choices', function (Options $options): array {
            $candidates = match (true) {
                $options['property'] instanceof Property => $this->candidates->forProperty($options['property']),
                $options['account_id'] instanceof AccountId => $this->candidates->forAccount($options['account_id']),
                default => [],
            };

            return $this->getChoices($candidates);
        });
    }
}
