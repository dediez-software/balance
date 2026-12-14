<?php

declare(strict_types=1);

namespace App\Property\Infrastructure\Notification;

use App\Notifications\Application\Notification\Notify\SystemNotification;
use App\Notifications\Application\Notification\Notify\SystemNotifier;
use App\Notifications\Domain\Model\Notification\NotificationChannel;
use App\Property\Domain\Model\Property\Property;
use App\Property\Domain\Model\Property\PropertyManagerAssigned;
use App\Property\Domain\Model\Property\PropertyRepository;
use App\Shared\Domain\Event\DomainEvent;
use App\Shared\Domain\Event\DomainEventSubscriber;
use App\Shared\Domain\Event\RegisterTrait;

class PropertyManagerAssignedNotifier implements DomainEventSubscriber
{
    use RegisterTrait;

    public function __construct(
        private SystemNotifier $notifier,
        private PropertyRepository $propertyRepository,
    ) {
        $this->register();
    }

    public function handle(DomainEvent $event): void
    {
        if (!$event instanceof PropertyManagerAssigned) {
            throw new \RuntimeException('Incorrect event!');
        }

        $this->handlePropertyManagerAssigned($event);
    }

    private function handlePropertyManagerAssigned(PropertyManagerAssigned $event): void
    {
        $property = $this->propertyRepository->find($event->propertyId());

        if (!$property instanceof Property) {
            return;
        }

        $this->notifier->notify(new SystemNotification(
            recipientId: $event->userId(),
            channel: NotificationChannel::Internal,
            subject: 'Ahora gestionas la propiedad {property}',
            template: '@property/properties/manager-assigned.notification.html.twig',
            params: ['property' => $property],
            accountId: $property->accountId(),
            subjectParams: ['{property}' => $property->name()],
        ));
    }

    public function isSubscribedTo(DomainEvent $event): bool
    {
        return $event instanceof PropertyManagerAssigned;
    }
}
