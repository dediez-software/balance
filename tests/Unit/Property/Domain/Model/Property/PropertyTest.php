<?php

declare(strict_types=1);

namespace App\Tests\Unit\Property\Domain\Model\Property;

use App\Property\Domain\Model\Company\CompanyId;
use App\Property\Domain\Model\Property\ExternalId;
use App\Property\Domain\Model\Property\Property;
use App\Property\Domain\Model\Property\PropertyAccountReleased;
use App\Property\Domain\Model\Property\PropertyId;
use App\Property\Domain\Model\Property\PropertyInfo;
use App\Property\Domain\Model\Property\PropertyManagerAssigned;
use App\Property\Domain\Model\Property\PropertyManagerUnassigned;
use App\Property\Domain\Model\Property\PropertyUpdated;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\UserId;
use App\Shared\Domain\Event\DomainEvent;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;

class PropertyTest extends TestCase
{
    private SpyDomainEventSubscriber $spySubscriber;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();

        $this->spySubscriber = new SpyDomainEventSubscriber();
    }

    public function testReleaseAccountClearsAccountAndCompanyKeepingTheRest(): void
    {
        $info = new PropertyInfo(address: 'Calle Mayor 1', rooms: 40);
        $externalId = new ExternalId(hotelbeds: 'HB-1');

        $property = PropertyMother::from(
            propertyId: PropertyId::generate(),
            name: 'Hotel',
            accountId: AccountId::generate(),
            info: $info,
            externalId: $externalId,
            companyId: CompanyId::generate(),
            numberOfEmployees: 25,
            dailyClients: 300,
        );

        $property->releaseAccount();

        $this->assertNull($property->accountId());
        $this->assertNull($property->companyId());
        $this->assertSame('Hotel', $property->name());
        $this->assertTrue($info->equals($property->info()));
        $this->assertTrue($externalId->equals($property->externalId()));
        $this->assertSame(25, $property->numberOfEmployees());
        $this->assertSame(300, $property->dailyClients());

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertInstanceOf(PropertyAccountReleased::class, $lastEvent);
        $this->assertTrue($property->id()->equals($lastEvent->propertyId()));
    }

    public function testReleaseAccountClearsOrphanCompany(): void
    {
        $property = PropertyMother::from(
            propertyId: PropertyId::generate(),
            name: 'Hotel',
            companyId: CompanyId::generate(),
        );

        $property->releaseAccount();

        $this->assertNull($property->accountId());
        $this->assertNull($property->companyId());
        $this->assertInstanceOf(PropertyAccountReleased::class, $this->spySubscriber->lastEvent());
    }

    public function testReleaseAccountWithoutAccountNorCompanyPublishesNothing(): void
    {
        $property = PropertyMother::from(propertyId: PropertyId::generate(), name: 'Hotel');

        $eventsBefore = count($this->spySubscriber->events());

        $property->releaseAccount();

        $this->assertCount($eventsBefore, $this->spySubscriber->events());
        $this->assertNull($property->accountId());
        $this->assertNull($property->companyId());
    }

    public function testMatchKeepsCompanyEmployeesAndDailyClients(): void
    {
        $accountId = AccountId::generate();
        $companyId = CompanyId::generate();

        $property = PropertyMother::from(
            propertyId: PropertyId::generate(),
            name: 'Hotel',
            accountId: $accountId,
            info: new PropertyInfo(address: 'Calle Mayor 1'),
            companyId: $companyId,
            numberOfEmployees: 25,
            dailyClients: 300,
        );

        $property->match(
            name: 'Hotel',
            info: new PropertyInfo(address: 'Calle Mayor 1', web: 'https://hotel.example'),
            externalId: new ExternalId(),
        );

        $updatedEvents = array_filter($this->spySubscriber->events(), static fn($event) => $event instanceof PropertyUpdated);

        $this->assertCount(1, $updatedEvents);
        $this->assertSame('https://hotel.example', $property->info()->web());
        $this->assertNotNull($property->accountId());
        $this->assertTrue($accountId->equals($property->accountId()));
        $this->assertNotNull($property->companyId());
        $this->assertTrue($companyId->equals($property->companyId()));
        $this->assertSame(25, $property->numberOfEmployees());
        $this->assertSame(300, $property->dailyClients());
    }

    public function testAssignManagerPublishesEvent(): void
    {
        $property = PropertyMother::managedBy('Hotel', 'account-a', 'hotel');
        $userId = UserId::generate();

        $property->assignManager($userId);

        $this->assertTrue($property->isManagedBy($userId));
        $this->assertFalse($property->isManagedBy(UserId::generate()));

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertInstanceOf(PropertyManagerAssigned::class, $lastEvent);
        $this->assertTrue($property->id()->equals($lastEvent->propertyId()));
        $this->assertTrue($userId->equals($lastEvent->userId()));
        $this->assertSame(['propertyId' => 'hotel', 'userId' => (string) $userId], $lastEvent->payload());
    }

    public function testAssignManagerTwicePublishesOnce(): void
    {
        $property = PropertyMother::managedBy('Hotel', 'account-a', 'hotel');

        $property->assignManager(new UserId('ana'));
        $property->assignManager(new UserId('ana'));

        $this->assertSame(['ana'], $this->managerIdsOf($property));
        $this->assertCount(1, $this->eventsOf(PropertyManagerAssigned::class));
    }

    public function testManagerIdsKeepAssignmentOrder(): void
    {
        $property = PropertyMother::managedBy('Hotel', 'account-a', 'hotel', new UserId('luis'), new UserId('ana'));

        $this->assertSame(['luis', 'ana'], $this->managerIdsOf($property));
    }

    public function testUnassignManagerPublishesEventAndKeepsTheRest(): void
    {
        $property = PropertyMother::managedBy('Hotel', 'account-a', 'hotel', new UserId('ana'), new UserId('luis'));

        $property->unassignManager(new UserId('ana'));

        $this->assertSame(['luis'], $this->managerIdsOf($property));

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertInstanceOf(PropertyManagerUnassigned::class, $lastEvent);
        $this->assertTrue($property->id()->equals($lastEvent->propertyId()));
        $this->assertSame('ana', (string) $lastEvent->userId());
    }

    public function testUnassignManagerNotAssignedPublishesNothing(): void
    {
        $property = PropertyMother::managedBy('Hotel', 'account-a', 'hotel', new UserId('ana'));

        $property->unassignManager(new UserId('luis'));

        $this->assertSame(['ana'], $this->managerIdsOf($property));
        $this->assertCount(0, $this->eventsOf(PropertyManagerUnassigned::class));
    }

    /** @dataProvider changedAccounts */
    public function testUpdateWithAnotherAccountUnassignsAllManagers(?AccountId $accountId): void
    {
        $property = PropertyMother::managedBy('Hotel', 'account-a', 'hotel', new UserId('ana'), new UserId('luis'));

        $property->update(name: 'Hotel', accountId: $accountId);

        $this->assertSame([], $property->managerIds());
        $this->assertCount(2, $this->eventsOf(PropertyManagerUnassigned::class));
        $this->assertInstanceOf(PropertyUpdated::class, $this->spySubscriber->lastEvent());
    }

    /** @return iterable<string, array{?AccountId}> */
    public static function changedAccounts(): iterable
    {
        yield 'another account' => [new AccountId('account-b')];
        yield 'no account' => [null];
    }

    public function testUpdateWithTheSameAccountKeepsManagers(): void
    {
        $property = PropertyMother::managedBy('Hotel', 'account-a', 'hotel', new UserId('ana'));

        $property->update(name: 'Hotel renamed', accountId: new AccountId('account-a'));

        $this->assertSame(['ana'], $this->managerIdsOf($property));
        $this->assertCount(0, $this->eventsOf(PropertyManagerUnassigned::class));
    }

    public function testReleaseAccountUnassignsAllManagers(): void
    {
        $property = PropertyMother::managedBy('Hotel', 'account-a', 'hotel', new UserId('ana'), new UserId('luis'));

        $property->releaseAccount();

        $this->assertSame([], $property->managerIds());
        $this->assertCount(2, $this->eventsOf(PropertyManagerUnassigned::class));
        $this->assertInstanceOf(PropertyAccountReleased::class, $this->spySubscriber->lastEvent());
    }

    public function testMatchKeepsManagers(): void
    {
        $property = PropertyMother::managedBy('Hotel', 'account-a', 'hotel', new UserId('ana'));

        $property->match(
            name: 'Hotel',
            info: new PropertyInfo(web: 'https://hotel.example'),
            externalId: new ExternalId(hotelbeds: 'HB-1'),
        );

        $this->assertSame(['ana'], $this->managerIdsOf($property));
        $this->assertCount(0, $this->eventsOf(PropertyManagerUnassigned::class));
    }

    /** @return list<string> */
    private function managerIdsOf(Property $property): array
    {
        return array_map(static fn(UserId $userId): string => (string) $userId, $property->managerIds());
    }

    /**
     * @param class-string $class
     *
     * @return list<DomainEvent>
     */
    private function eventsOf(string $class): array
    {
        return array_values(array_filter($this->spySubscriber->events(), static fn($event) => $event instanceof $class));
    }
}
