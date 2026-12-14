<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Domain\Model\Account;

use App\Security\Domain\Model\Account\Account;
use App\Security\Domain\Model\Account\AccountAlreadyLinkedException;
use App\Security\Domain\Model\Account\AccountConsultantChanged;
use App\Security\Domain\Model\Account\AccountConsultantStatusChanged;
use App\Security\Domain\Model\Account\AccountDistributorStatusChanged;
use App\Security\Domain\Model\Account\AccountFeatures;
use App\Security\Domain\Model\Account\AccountFeaturesChanged;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\Account\AccountReferenceLinked;
use App\Security\Domain\Model\Account\AccountRegistered;
use App\Security\Domain\Model\Account\AccountReportPermissions;
use App\Security\Domain\Model\Account\AccountReportPermissionsChanged;
use App\Security\Domain\Model\Account\AccountRestored;
use App\Security\Domain\Model\Account\AccountType;
use App\Security\Domain\Model\Account\ConsultantCannotHaveConsultantException;
use App\Security\Domain\Model\Account\MultipleAccountTypesException;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;

class AccountTest extends TestCase
{
    private SpyDomainEventSubscriber $spySubscriber;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();

        $this->spySubscriber = new SpyDomainEventSubscriber();
    }

    public function testChangeConsultantPublishesEvent(): void
    {
        $account = AccountMother::fromName('MyAccount');
        $consultantAccountId = AccountId::generate();

        $account->changeConsultant($consultantAccountId);

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertTrue($lastEvent instanceof AccountConsultantChanged);
        $this->assertNotNull($account->consultantAccountId());
        $this->assertTrue($consultantAccountId->equals($account->consultantAccountId()));
    }

    public function testChangeConsultantToNullReleasesTheConsultant(): void
    {
        $account = AccountMother::fromNameWithConsultant('MyAccount', AccountId::generate());

        $account->changeConsultant(null);

        $this->assertNull($account->consultantAccountId());
    }

    public function testChangeConsultantStatusPublishesEvent(): void
    {
        $account = AccountMother::fromName('MyAccount');

        $account->changeConsultantStatus(true);

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertTrue($lastEvent instanceof AccountConsultantStatusChanged);
        $this->assertTrue($account->isConsultant());
    }

    public function testChangeDistributorStatusPublishesEvent(): void
    {
        $account = AccountMother::fromName('MyAccount');

        $account->changeDistributorStatus(true);

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertInstanceOf(AccountDistributorStatusChanged::class, $lastEvent);
        $this->assertTrue($lastEvent->distributor());
        $this->assertTrue($account->isDistributor());

        $account->changeDistributorStatus(false);

        $this->assertFalse($account->isDistributor());
    }

    public function testRegisterWithDistributorFlag(): void
    {
        $account = AccountMother::distributorAccount();

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertInstanceOf(AccountRegistered::class, $lastEvent);
        $this->assertTrue($lastEvent->distributor());
        $this->assertTrue($account->isDistributor());
        $this->assertFalse($account->isConsultant());
        $this->assertFalse(AccountMother::fromName('Other')->isDistributor());
    }

    public function testAccountWithConsultantCannotBeMarkedAsConsultant(): void
    {
        $this->expectException(ConsultantCannotHaveConsultantException::class);

        $account = AccountMother::fromNameWithConsultant('MyAccount', AccountId::generate());

        $account->changeConsultantStatus(true);
    }

    public function testConsultantCannotBeAssignedAConsultant(): void
    {
        $this->expectException(ConsultantCannotHaveConsultantException::class);

        $account = AccountMother::consultantAccount();

        $account->changeConsultant(AccountId::generate());
    }

    public function testReportPermissionsDefaultToNoEditionAndAutoReview(): void
    {
        $account = AccountMother::fromName('MyAccount');

        $this->assertFalse($account->reportPermissions()->canEditTexts());
        $this->assertTrue($account->reportPermissions()->autoReview());
    }

    public function testChangeReportPermissionsPublishesEventAndUpdatesThem(): void
    {
        $account = AccountMother::fromName('MyAccount');

        $account->changeReportPermissions(new AccountReportPermissions(true, false));

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertInstanceOf(AccountReportPermissionsChanged::class, $lastEvent);
        $this->assertTrue($lastEvent->canEditTexts());
        $this->assertFalse($lastEvent->autoReview());
        $this->assertTrue($account->reportPermissions()->canEditTexts());
        $this->assertFalse($account->reportPermissions()->autoReview());
    }

    public function testChangeReportPermissionsWithoutChangesDoesNotPublish(): void
    {
        $account = AccountMother::fromName('MyAccount');
        $eventsBefore = count($this->spySubscriber->events());

        $account->changeReportPermissions(new AccountReportPermissions(false, true));

        $this->assertCount($eventsBefore, $this->spySubscriber->events());
    }

    public function testFeaturesDefaultToAllEnabled(): void
    {
        $account = AccountMother::fromName('MyAccount');

        $this->assertTrue($account->features()->accountTripCalculator());
        $this->assertTrue($account->features()->propertyTripCalculators());
        $this->assertTrue($account->features()->events());
        $this->assertTrue($account->features()->compensation());
        $this->assertTrue($account->features()->organizationalCarbonFootprint());
    }

    public function testChangeFeaturesPublishesEventAndUpdatesThem(): void
    {
        $account = AccountMother::fromName('MyAccount');

        $account->changeFeatures(new AccountFeatures(
            accountTripCalculator: false,
            propertyTripCalculators: true,
            events: false,
            compensation: true,
            organizationalCarbonFootprint: false,
            contests: true,
        ));

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertInstanceOf(AccountFeaturesChanged::class, $lastEvent);
        $this->assertSame('accountFeaturesChanged', $lastEvent::eventName());
        $this->assertSame([
            'accountId' => (string) $account->id(),
            'accountTripCalculator' => false,
            'propertyTripCalculators' => true,
            'events' => false,
            'compensation' => true,
            'organizationalCarbonFootprint' => false,
            'contests' => true,
        ], $lastEvent->payload());
        $this->assertFalse($account->features()->accountTripCalculator());
        $this->assertTrue($account->features()->propertyTripCalculators());
        $this->assertFalse($account->features()->events());
        $this->assertTrue($account->features()->compensation());
        $this->assertFalse($account->features()->organizationalCarbonFootprint());
        $this->assertTrue($account->features()->contests());
    }

    public function testChangeFeaturesWithoutChangesDoesNotPublish(): void
    {
        $account = AccountMother::fromName('MyAccount');
        $eventsBefore = count($this->spySubscriber->events());

        $account->changeFeatures(new AccountFeatures());

        $this->assertCount($eventsBefore, $this->spySubscriber->events());
    }

    public function testRegisterWithoutTypeIsStandard(): void
    {
        $account = new Account(AccountId::generate());

        $account->register('MyAccount', true);

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertSame(AccountType::Standard, $account->type());
        $this->assertFalse($account->isConsultant());
        $this->assertInstanceOf(AccountRegistered::class, $lastEvent);
        $this->assertFalse($lastEvent->consultant());
        $this->assertSame(AccountType::Standard, $lastEvent->type());
    }

    public function testRegisterAsConsultant(): void
    {
        $account = new Account(AccountId::generate());

        $account->register('MyAccount', true, type: AccountType::Consultant);

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertSame(AccountType::Consultant, $account->type());
        $this->assertTrue($account->isConsultant());
        $this->assertInstanceOf(AccountRegistered::class, $lastEvent);
        $this->assertTrue($lastEvent->consultant());
        $this->assertSame(AccountType::Consultant, $lastEvent->type());
    }

    public function testChangeTypeToConsultantPublishesOneConsultantStatusChanged(): void
    {
        $account = AccountMother::fromName('MyAccount');
        $eventsBefore = count($this->spySubscriber->events());

        $account->changeType(AccountType::Consultant);

        $events = array_slice($this->spySubscriber->events(), $eventsBefore);

        $this->assertCount(1, $events);
        $this->assertInstanceOf(AccountConsultantStatusChanged::class, $events[0]);
        $this->assertTrue($events[0]->consultant());
        $this->assertSame(AccountType::Consultant, $events[0]->type());
        $this->assertSame(AccountType::Consultant, $account->type());
    }

    public function testChangeTypeToStandardFromConsultantPublishesOneConsultantStatusChanged(): void
    {
        $account = AccountMother::consultantAccount();
        $eventsBefore = count($this->spySubscriber->events());

        $account->changeType(AccountType::Standard);

        $events = array_slice($this->spySubscriber->events(), $eventsBefore);

        $this->assertCount(1, $events);
        $this->assertInstanceOf(AccountConsultantStatusChanged::class, $events[0]);
        $this->assertFalse($events[0]->consultant());
        $this->assertSame(AccountType::Standard, $events[0]->type());
        $this->assertSame(AccountType::Standard, $account->type());
    }

    public function testChangeTypeToSameTypePublishesNothing(): void
    {
        $account = AccountMother::consultantAccount();
        $eventsBefore = count($this->spySubscriber->events());

        $account->changeType(AccountType::Consultant);

        $this->assertCount($eventsBefore, $this->spySubscriber->events());
    }

    public function testChangeTypeToConsultantWithAssignedConsultantThrowsWithoutPublishing(): void
    {
        $account = AccountMother::fromNameWithConsultant('MyAccount', AccountId::generate());
        $eventsBefore = count($this->spySubscriber->events());

        try {
            $account->changeType(AccountType::Consultant);
            $this->fail('ConsultantCannotHaveConsultantException expected');
        } catch (ConsultantCannotHaveConsultantException) {
        }

        $this->assertCount($eventsBefore, $this->spySubscriber->events());
        $this->assertSame(AccountType::Standard, $account->type());
    }

    public function testChangeConsultantStatusWithSameValuePublishesNothing(): void
    {
        $account = AccountMother::fromName('MyAccount');
        $eventsBefore = count($this->spySubscriber->events());

        $account->changeConsultantStatus(false);

        $this->assertCount($eventsBefore, $this->spySubscriber->events());
    }

    public function testRegisterAsDistributor(): void
    {
        $account = new Account(AccountId::generate());

        $account->register('MyAccount', true, type: AccountType::Distributor);

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertSame(AccountType::Distributor, $account->type());
        $this->assertTrue($account->isDistributor());
        $this->assertInstanceOf(AccountRegistered::class, $lastEvent);
        $this->assertFalse($lastEvent->consultant());
        $this->assertTrue($lastEvent->distributor());
        $this->assertSame(AccountType::Distributor, $lastEvent->type());
    }

    public function testChangeDistributorStatusOnConsultantThrowsWithoutPublishing(): void
    {
        $account = AccountMother::consultantAccount();
        $eventsBefore = count($this->spySubscriber->events());

        try {
            $account->changeDistributorStatus(true);
            $this->fail('MultipleAccountTypesException expected');
        } catch (MultipleAccountTypesException) {
        }

        $this->assertCount($eventsBefore, $this->spySubscriber->events());
        $this->assertSame(AccountType::Consultant, $account->type());
    }

    public function testChangeConsultantStatusOnDistributorThrowsWithoutPublishing(): void
    {
        $account = AccountMother::distributorAccount();
        $eventsBefore = count($this->spySubscriber->events());

        try {
            $account->changeConsultantStatus(true);
            $this->fail('MultipleAccountTypesException expected');
        } catch (MultipleAccountTypesException) {
        }

        $this->assertCount($eventsBefore, $this->spySubscriber->events());
        $this->assertSame(AccountType::Distributor, $account->type());
    }

    public function testChangeTypeToConsultantFromDistributorUnmarksDistributorFirst(): void
    {
        $account = AccountMother::distributorAccount();
        $eventsBefore = count($this->spySubscriber->events());

        $account->changeType(AccountType::Consultant);

        $events = array_slice($this->spySubscriber->events(), $eventsBefore);

        $this->assertCount(2, $events);
        $this->assertInstanceOf(AccountDistributorStatusChanged::class, $events[0]);
        $this->assertFalse($events[0]->distributor());
        $this->assertSame(AccountType::Standard, $events[0]->type());
        $this->assertInstanceOf(AccountConsultantStatusChanged::class, $events[1]);
        $this->assertTrue($events[1]->consultant());
        $this->assertSame(AccountType::Consultant, $events[1]->type());
        $this->assertSame(AccountType::Consultant, $account->type());
        $this->assertFalse($account->isDistributor());
    }

    public function testChangeTypeToDistributorFromConsultantUnmarksConsultantFirst(): void
    {
        $account = AccountMother::consultantAccount();
        $eventsBefore = count($this->spySubscriber->events());

        $account->changeType(AccountType::Distributor);

        $events = array_slice($this->spySubscriber->events(), $eventsBefore);

        $this->assertCount(2, $events);
        $this->assertInstanceOf(AccountConsultantStatusChanged::class, $events[0]);
        $this->assertFalse($events[0]->consultant());
        $this->assertSame(AccountType::Standard, $events[0]->type());
        $this->assertInstanceOf(AccountDistributorStatusChanged::class, $events[1]);
        $this->assertTrue($events[1]->distributor());
        $this->assertSame(AccountType::Distributor, $events[1]->type());
        $this->assertSame(AccountType::Distributor, $account->type());
        $this->assertFalse($account->isConsultant());
    }

    public function testChangeTypeToDistributorWithAssignedConsultantKeepsConsultant(): void
    {
        $consultantAccountId = AccountId::generate();
        $account = AccountMother::fromNameWithConsultant('MyAccount', $consultantAccountId);

        $account->changeType(AccountType::Distributor);

        $this->assertSame(AccountType::Distributor, $account->type());
        $this->assertNotNull($account->consultantAccountId());
        $this->assertTrue($consultantAccountId->equals($account->consultantAccountId()));
    }

    public function testDistributorCanBeAssignedAConsultant(): void
    {
        $account = AccountMother::distributorAccount();
        $consultant = AccountMother::consultantAccount();

        $account->changeConsultant($consultant->id());

        $this->assertNotNull($account->consultantAccountId());
        $this->assertTrue($consultant->id()->equals($account->consultantAccountId()));
        $this->assertTrue($account->isDistributor());
    }

    public function testLinkReferencePublishesEvent(): void
    {
        $account = AccountMother::fromName('MyAccount');

        $account->linkReference('erp-account-1');

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertInstanceOf(AccountReferenceLinked::class, $lastEvent);
        $this->assertSame('erp-account-1', $lastEvent->accountRef());
        $this->assertSame('erp-account-1', $account->accountRef());
    }

    public function testLinkReferenceWithTheSameReferencePublishesNothing(): void
    {
        $account = AccountMother::linkedTo('MyAccount', 'erp-account-1');
        $eventsBefore = count($this->spySubscriber->events());

        $account->linkReference('erp-account-1');

        $this->assertCount($eventsBefore, $this->spySubscriber->events());
    }

    public function testLinkReferenceWithAnotherReferenceThrows(): void
    {
        $account = AccountMother::linkedTo('MyAccount', 'erp-account-1');

        $this->expectException(AccountAlreadyLinkedException::class);

        $account->linkReference('erp-account-2');
    }

    public function testLinkReferenceWithAnEmptyReferenceThrows(): void
    {
        $account = AccountMother::fromName('MyAccount');

        $this->expectException(\InvalidArgumentException::class);

        $account->linkReference('  ');
    }

    public function testRestoreRemovedAccountPublishesEvent(): void
    {
        $account = AccountMother::removedLinkedTo('MyAccount', 'erp-account-1');

        $account->restore();

        $this->assertInstanceOf(AccountRestored::class, $this->spySubscriber->lastEvent());
        $this->assertFalse($account->isRemoved());
        $this->assertNull($account->removedAt());
    }

    public function testRestoreNotRemovedAccountPublishesNothing(): void
    {
        $account = AccountMother::fromName('MyAccount');
        $eventsBefore = count($this->spySubscriber->events());

        $account->restore();

        $this->assertCount($eventsBefore, $this->spySubscriber->events());
    }
}
