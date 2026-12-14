<?php

declare(strict_types=1);

namespace App\Tests\Unit\Property\Domain\Event\Property;

use App\Property\Domain\Event\Property\UnassignPropertyManagerOnUserRemovedSubscriber;
use App\Property\Domain\Model\Property\PropertyRepository;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\Account\AccountRemoved;
use App\Security\Domain\Model\User\UserId;
use App\Security\Domain\Model\User\UserRemoved;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Property\Domain\Model\Property\PropertyMother;
use App\Tests\Unit\Property\Domain\Model\Property\PropertyRepositoryMother;
use PHPUnit\Framework\TestCase;

class UnassignPropertyManagerOnUserRemovedSubscriberTest extends TestCase
{
    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();
    }

    public function testIsSubscribedToUserRemoved(): void
    {
        $sut = $this->createSUT(PropertyRepositoryMother::inMemory());

        $this->assertTrue($sut->isSubscribedTo(new UserRemoved(UserId::generate())));
    }

    public function testIsNotSubscribedToOtherEvents(): void
    {
        $sut = $this->createSUT(PropertyRepositoryMother::inMemory());

        $this->assertFalse($sut->isSubscribedTo(new AccountRemoved(AccountId::generate())));
    }

    public function testHandleUnassignsTheUserFromEveryPropertyKeepingOtherManagers(): void
    {
        $repository = PropertyRepositoryMother::inMemory();

        $ana = new UserId('ana');
        $luis = new UserId('luis');

        $first = PropertyMother::managedBy('Hotel 1', 'account-a', 'hotel-1', $ana);
        $second = PropertyMother::managedBy('Hotel 2', 'account-a', 'hotel-2', $ana, $luis);

        $repository->add($first);
        $repository->add($second);

        $this->createSUT($repository)->handle(new UserRemoved($ana));

        $this->assertSame([], $first->managerIds());
        $this->assertEquals([$luis], $second->managerIds());
    }

    public function testHandleWithoutManagedPropertiesChangesNothing(): void
    {
        $repository = PropertyRepositoryMother::inMemory();

        $property = PropertyMother::managedBy('Hotel', 'account-a', 'hotel', new UserId('luis'));
        $repository->add($property);

        $this->createSUT($repository)->handle(new UserRemoved(new UserId('ana')));

        $this->assertEquals([new UserId('luis')], $property->managerIds());
    }

    private function createSUT(PropertyRepository $propertyRepository): UnassignPropertyManagerOnUserRemovedSubscriber
    {
        return new UnassignPropertyManagerOnUserRemovedSubscriber($propertyRepository);
    }
}
