<?php

declare(strict_types=1);

namespace App\Tests\Unit\Property\Infrastructure\Notification;

use App\Notifications\Domain\Model\Notification\NotificationChannel;
use App\Property\Domain\Model\Property\PropertyId;
use App\Property\Domain\Model\Property\PropertyManagerAssigned;
use App\Property\Domain\Model\Property\PropertyManagerUnassigned;
use App\Property\Domain\Model\Property\PropertyRepository;
use App\Property\Infrastructure\Notification\PropertyManagerAssignedNotifier;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\UserId;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Property\Domain\Model\Property\PropertyMother;
use App\Tests\Unit\Property\Domain\Model\Property\PropertyRepositoryMother;
use PHPUnit\Framework\TestCase;

class PropertyManagerAssignedNotifierTest extends TestCase
{
    private SpySystemNotifier $notifier;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();

        $this->notifier = new SpySystemNotifier();
    }

    public function testNotifiesTheManagerThroughTheInternalChannelOnly(): void
    {
        $repository = PropertyRepositoryMother::inMemory();
        $property = PropertyMother::fromNameAndAccountAndId('Hotel', 'account-a', 'hotel');
        $repository->add($property);

        $this->createSUT($repository)->handle(new PropertyManagerAssigned($property->id(), new UserId('ana')));

        $this->assertCount(1, $this->notifier->notifications);

        $notification = $this->notifier->notifications[0];

        $this->assertEquals(new UserId('ana'), $notification->recipientId);
        $this->assertSame(NotificationChannel::Internal, $notification->channel);
        $this->assertSame('Ahora gestionas la propiedad {property}', $notification->subject);
        $this->assertSame(['{property}' => 'Hotel'], $notification->subjectParams);
        $this->assertSame(['property' => $property], $notification->params);
        $this->assertEquals(new AccountId('account-a'), $notification->accountId);
    }

    public function testDoesNotNotifyWhenThePropertyDoesNotExist(): void
    {
        $this->createSUT(PropertyRepositoryMother::inMemory())->handle(new PropertyManagerAssigned(PropertyId::generate(), new UserId('ana')));

        $this->assertSame([], $this->notifier->notifications);
    }

    public function testIsOnlySubscribedToTheAssignment(): void
    {
        $sut = $this->createSUT(PropertyRepositoryMother::inMemory());

        $this->assertTrue($sut->isSubscribedTo(new PropertyManagerAssigned(PropertyId::generate(), new UserId('ana'))));
        $this->assertFalse($sut->isSubscribedTo(new PropertyManagerUnassigned(PropertyId::generate(), new UserId('ana'))));
    }

    private function createSUT(PropertyRepository $repository): PropertyManagerAssignedNotifier
    {
        return new PropertyManagerAssignedNotifier($this->notifier, $repository);
    }
}
