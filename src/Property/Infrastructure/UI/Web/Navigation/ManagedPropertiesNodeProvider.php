<?php

declare(strict_types=1);

namespace App\Property\Infrastructure\UI\Web\Navigation;

use App\Property\Application\Property\PropertyAuthorizer;
use App\Property\Domain\Model\Property\Property;
use App\Property\Domain\Model\Property\PropertyFilter;
use App\Property\Domain\Model\Property\PropertyRepository;
use App\Security\Application\Action;
use App\Security\Domain\Model\User\User;
use App\Security\Infrastructure\Symfony\Security\LoggedUser;
use App\Shared\Infrastructure\UI\Web\Navigation\Node;
use App\Shared\Infrastructure\UI\Web\Navigation\UserNodeProvider;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Translation\TranslatableMessage;

#[AsAlias(UserNodeProvider::class)]
class ManagedPropertiesNodeProvider implements UserNodeProvider
{
    public function __construct(
        private readonly PropertyRepository $propertyRepository,
        private readonly LoggedUser $loggedUser,
        private readonly RouterInterface $router,
        #[Autowire(param: 'app.properties_enabled')]
        private readonly bool $propertiesEnabled = true,
        private readonly ?PropertyAuthorizer $propertyAuthorizer = null,
    ) {}

    public function nodes(?User $user = null): array
    {
        if (!$this->propertiesEnabled) {
            return [];
        }

        $user ??= $this->loggedUser->getLoggedUserOrNull();

        if (!$user instanceof User) {
            return [];
        }

        $property = $this->propertyRepository->findByFilter(new PropertyFilter(limit: 1, managerId: $user->id()))[0] ?? null;

        if (!$property instanceof Property) {
            return [];
        }

        if ($this->propertyAuthorizer instanceof PropertyAuthorizer && !$this->propertyAuthorizer->canDoThat($property, Action::View, $user)) {
            return [];
        }

        return [
            new Node(
                label: new TranslatableMessage('Propiedades'),
                icon: 'solar:buildings-2-line-duotone',
                items: [
                    new Node(
                        label: new TranslatableMessage('Propiedades'),
                        icon: 'solar:buildings-2-line-duotone',
                        target: $this->router->generate('properties'),
                    ),
                ],
            ),
        ];
    }
}
