<?php

declare(strict_types=1);

namespace App\Property\Domain\Event\Property;

use App\Property\Domain\Model\Property\PropertyFilter;
use App\Property\Domain\Model\Property\PropertyRepository;
use App\Security\Domain\Model\User\UserRemoved;
use App\Shared\Domain\Event\DomainEvent;
use App\Shared\Domain\Event\DomainEventSubscriber;
use App\Shared\Domain\Event\RegisterTrait;

class UnassignPropertyManagerOnUserRemovedSubscriber implements DomainEventSubscriber
{
    use RegisterTrait;

    public function __construct(
        private PropertyRepository $propertyRepository,
    ) {
        $this->register();
    }

    public function handle(DomainEvent $event): void
    {
        if (!$this->isSubscribedTo($event)) {
            throw new \RuntimeException('Incorrect event!');
        }

        assert($event instanceof UserRemoved);
        $this->handleUserRemoved($event);
    }

    private function handleUserRemoved(UserRemoved $event): void
    {
        $properties = $this->propertyRepository->findByFilter(
            new PropertyFilter(limit: 0, managerId: $event->userId()),
        );

        foreach ($properties as $property) {
            $property->unassignManager($event->userId());
            $this->propertyRepository->add($property);
        }
    }

    public function isSubscribedTo(DomainEvent $event): bool
    {
        return $event instanceof UserRemoved;
    }
}
