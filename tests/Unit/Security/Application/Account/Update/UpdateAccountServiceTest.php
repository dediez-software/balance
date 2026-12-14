<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\Account\Update;

use App\Security\Application\Account\ConsultantPolicy;
use App\Security\Application\Account\Update\UpdateAccountRequest;
use App\Security\Application\Account\Update\UpdateAccountService;
use App\Security\Application\Synchronization\ReplicaManagementPolicy;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Domain\Model\Account\AccountApiTokensPermissionChanged;
use App\Security\Domain\Model\Account\AccountConsultantChanged;
use App\Security\Domain\Model\Account\AccountConsultantStatusChanged;
use App\Security\Domain\Model\Account\AccountDistributorStatusChanged;
use App\Security\Domain\Model\Account\AccountEmissionFactorGroupChanged;
use App\Security\Domain\Model\Account\AccountFeaturesChanged;
use App\Security\Domain\Model\Account\AccountNameChanged;
use App\Security\Domain\Model\Account\AccountReportPermissionsChanged;
use App\Security\Domain\Model\Account\AccountStatusChanged;
use App\Security\Domain\Model\Account\AccountType;
use App\Security\Domain\Model\Account\ConsultantCannotHaveConsultantException;
use App\Security\Domain\Model\Account\ConsultantHasAssignedAccountsException;
use App\Security\Domain\Model\User\Role;
use App\Security\Infrastructure\Persistence\InMemory\Repository\InMemoryAccountRepository;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\CarbonFootprint\Domain\Model\EmissionFactorGroup\EmissionFactorGroupMother;
use App\Tests\Unit\Security\Application\Account\AccountAuthorizerMother;
use App\Tests\Unit\Security\Application\Synchronization\ReplicaManagementPolicyMother;
use App\Tests\Unit\Security\Domain\Model\Account\AccountMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;

class UpdateAccountServiceTest extends TestCase
{
    private SpyDomainEventSubscriber $spySubscriber;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();

        $this->spySubscriber = new SpyDomainEventSubscriber();
    }

    public function testUseCaseChangeNameAndState(): void
    {
        $repository = new InMemoryAccountRepository();

        $account = AccountMother::fromName('MyAccount');

        $user = UserMother::adminUser();

        $repository->add($account);

        $sut = $this->createSUT($repository);

        $request = new UpdateAccountRequest(
            accountId: $account->id(),
            name: 'Company ABC',
            active: false,
        );

        $result = $sut($request, $user);

        $accountPersisted = $repository->find($result->accountId);

        $this->assertNotNull($accountPersisted);

        $events = $this->spySubscriber->events();

        $this->assertGreaterThanOrEqual(2, count($events));

        $eventFirst = $events[count($events) - 2];
        $eventLast = $events[count($events) - 1];

        $this->assertTrue($eventFirst instanceof AccountNameChanged);
        $this->assertTrue($eventLast instanceof AccountStatusChanged);
    }

    public function testUseWhenOnlyChangeName(): void
    {
        $repository = new InMemoryAccountRepository();

        $account = AccountMother::fromName('MyAccount');

        $user = UserMother::adminUser();

        $repository->add($account);

        $sut = $this->createSUT($repository);

        $request = new UpdateAccountRequest(
            accountId: $account->id(),
            name: 'Company ABC',
            active: true,
        );

        $result = $sut($request, $user);

        $accountPersisted = $repository->find($result->accountId);

        $this->assertNotNull($accountPersisted);

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertNotNull($lastEvent);
        $this->assertTrue($lastEvent instanceof AccountNameChanged);
        $this->assertEquals('Company ABC', $lastEvent->name());
        $this->assertTrue($accountPersisted->id()->equals($lastEvent->accountId()));
    }

    public function testUseWhenNothingChange(): void
    {
        $repository = new InMemoryAccountRepository();

        $account = AccountMother::fromName('MyAccount');

        $user = UserMother::adminUser();

        $repository->add($account);

        $sut = $this->createSUT($repository);

        $request = new UpdateAccountRequest(
            accountId: $account->id(),
            name: 'MyAccount',
            active: true,
        );

        $result = $sut($request, $user);

        $accountPersisted = $repository->find($result->accountId);

        $this->assertNotNull($accountPersisted);

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertNotNull($lastEvent);
        $this->assertFalse($lastEvent instanceof AccountNameChanged);
        $this->assertFalse($lastEvent instanceof AccountStatusChanged);
    }

    public function testUseCaseChangeEmissionFactorGroup(): void
    {
        $repository = new InMemoryAccountRepository();

        $account = AccountMother::fromName('MyAccount');

        $user = UserMother::adminUser();

        $repository->add($account);

        $sut = $this->createSUT($repository);

        $newEmissionFactorGroupId = EmissionFactorGroupMother::random()->id();

        $request = new UpdateAccountRequest(
            accountId: $account->id(),
            name: $account->name(),
            active: $account->isActive(),
            emissionFactorGroupId: $newEmissionFactorGroupId,
        );

        $result = $sut($request, $user);

        $accountPersisted = $repository->find($result->accountId);

        $this->assertNotNull($accountPersisted);
        $this->assertNotNull($accountPersisted->emissionFactorGroupId());
        $this->assertTrue($newEmissionFactorGroupId->equals($accountPersisted->emissionFactorGroupId()));

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertTrue($lastEvent instanceof AccountEmissionFactorGroupChanged);
        $this->assertTrue($newEmissionFactorGroupId->equals($lastEvent->emissionFactorGroupId()));
    }

    public function testUseCaseAssignsConsultant(): void
    {
        $repository = new InMemoryAccountRepository();

        $account = AccountMother::fromName('MyAccount');
        $consultant = AccountMother::consultantAccount();

        $user = UserMother::adminUser();

        $repository->add($account);
        $repository->add($consultant);

        $sut = $this->createSUT($repository);

        $request = new UpdateAccountRequest(
            accountId: $account->id(),
            name: $account->name(),
            active: $account->isActive(),
            consultantAccountId: $consultant->id(),
        );

        $result = $sut($request, $user);

        $accountPersisted = $repository->find($result->accountId);

        $this->assertNotNull($accountPersisted);
        $this->assertNotNull($accountPersisted->consultantAccountId());
        $this->assertTrue($consultant->id()->equals($accountPersisted->consultantAccountId()));

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertTrue($lastEvent instanceof AccountConsultantChanged);
    }

    public function testUseCaseUnassignsConsultant(): void
    {
        $repository = new InMemoryAccountRepository();

        $consultant = AccountMother::consultantAccount();
        $account = AccountMother::fromNameWithConsultant('MyAccount', $consultant->id());

        $user = UserMother::adminUser();

        $repository->add($account);
        $repository->add($consultant);

        $sut = $this->createSUT($repository);

        $request = new UpdateAccountRequest(
            accountId: $account->id(),
            name: $account->name(),
            active: $account->isActive(),
        );

        $result = $sut($request, $user);

        $accountPersisted = $repository->find($result->accountId);

        $this->assertNotNull($accountPersisted);
        $this->assertNull($accountPersisted->consultantAccountId());

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertTrue($lastEvent instanceof AccountConsultantChanged);
        $this->assertNull($lastEvent->consultantAccountId());
    }

    public function testUseCaseMarksAccountAsConsultant(): void
    {
        $repository = new InMemoryAccountRepository();

        $account = AccountMother::fromName('MyAccount');

        $user = UserMother::adminUser();

        $repository->add($account);

        $sut = $this->createSUT($repository);

        $request = new UpdateAccountRequest(
            accountId: $account->id(),
            name: $account->name(),
            active: $account->isActive(),
            type: AccountType::Consultant,
        );

        $result = $sut($request, $user);

        $accountPersisted = $repository->find($result->accountId);

        $this->assertNotNull($accountPersisted);
        $this->assertTrue($accountPersisted->isConsultant());

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertTrue($lastEvent instanceof AccountConsultantStatusChanged);
        $this->assertTrue($lastEvent->consultant());
    }

    public function testUseCaseMarksAsConsultantWhileReleasingItsOwnConsultant(): void
    {
        $repository = new InMemoryAccountRepository();

        $consultant = AccountMother::consultantAccount();
        $account = AccountMother::fromNameWithConsultant('MyAccount', $consultant->id());

        $repository->add($consultant);
        $repository->add($account);

        $user = UserMother::adminUser();

        $sut = $this->createSUT($repository);

        $request = new UpdateAccountRequest(
            accountId: $account->id(),
            name: $account->name(),
            active: $account->isActive(),
            type: AccountType::Consultant,
        );

        $result = $sut($request, $user);

        $accountPersisted = $repository->find($result->accountId);

        $this->assertNotNull($accountPersisted);
        $this->assertTrue($accountPersisted->isConsultant());
        $this->assertNull($accountPersisted->consultantAccountId());
    }

    public function testUseCaseCannotMarkAsConsultantAnAccountThatKeepsItsConsultant(): void
    {
        $this->expectException(ConsultantCannotHaveConsultantException::class);

        $repository = new InMemoryAccountRepository();

        $consultant = AccountMother::consultantAccount();
        $account = AccountMother::fromNameWithConsultant('MyAccount', $consultant->id());

        $repository->add($consultant);
        $repository->add($account);

        $user = UserMother::adminUser();

        $sut = $this->createSUT($repository);

        $request = new UpdateAccountRequest(
            accountId: $account->id(),
            name: $account->name(),
            active: $account->isActive(),
            type: AccountType::Consultant,
            consultantAccountId: $consultant->id(),
        );

        $sut($request, $user);
    }

    public function testUseCaseCannotUnmarkConsultantWithAssignedAccounts(): void
    {
        $this->expectException(ConsultantHasAssignedAccountsException::class);

        $repository = new InMemoryAccountRepository();

        $consultant = AccountMother::consultantAccount();

        $repository->add($consultant);
        $repository->add(AccountMother::fromNameWithConsultant('MyAccount', $consultant->id()));

        $user = UserMother::adminUser();

        $sut = $this->createSUT($repository);

        $request = new UpdateAccountRequest(
            accountId: $consultant->id(),
            name: $consultant->name(),
            active: $consultant->isActive(),
        );

        $sut($request, $user);
    }

    public function testUseCaseUnmarksConsultantWithoutAssignedAccounts(): void
    {
        $repository = new InMemoryAccountRepository();

        $consultant = AccountMother::consultantAccount();

        $repository->add($consultant);

        $sut = $this->createSUT($repository);

        $request = new UpdateAccountRequest(
            accountId: $consultant->id(),
            name: $consultant->name(),
            active: $consultant->isActive(),
            type: AccountType::Standard,
        );

        $result = $sut($request, UserMother::adminUser());

        $accountPersisted = $repository->find($result->accountId);

        $this->assertNotNull($accountPersisted);
        $this->assertSame(AccountType::Standard, $accountPersisted->type());
        $this->assertFalse($accountPersisted->isConsultant());

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertInstanceOf(AccountConsultantStatusChanged::class, $lastEvent);
        $this->assertFalse($lastEvent->consultant());
        $this->assertSame(AccountType::Standard, $lastEvent->type());
    }

    public function testOwnerCannotChangeType(): void
    {
        $repository = new InMemoryAccountRepository();

        $account = AccountMother::fromName('MyAccount');

        $repository->add($account);

        $owner = UserMother::fromUsernameAndRoleAndAccount('owner@example.com', Role::Owner, $account->id(), $account);

        $sut = $this->createSUT($repository);

        $request = new UpdateAccountRequest(
            accountId: $account->id(),
            name: 'MyAccount',
            active: true,
            type: AccountType::Consultant,
        );

        try {
            $sut($request, $owner);
            $this->fail('UnauthorizedActionException was expected');
        } catch (UnauthorizedActionException) {
        }

        $accountPersisted = $repository->find($account->id());

        $this->assertNotNull($accountPersisted);
        $this->assertSame(AccountType::Standard, $accountPersisted->type());
    }

    public function testUnauthorizedAccess(): void
    {
        $this->expectException(UnauthorizedActionException::class);

        $repository = new InMemoryAccountRepository();

        $account = AccountMother::fromName('MyAccount');

        $user = UserMother::ownerUser();

        $repository->add($account);

        $sut = $this->createSUT($repository);

        $request = new UpdateAccountRequest(
            accountId: $account->id(),
            name: 'MyAccount',
            active: true,
        );

        $sut($request, $user);
    }

    public function testAdminChangesTheReportPermissions(): void
    {
        $repository = new InMemoryAccountRepository();

        $account = AccountMother::fromName('MyAccount');

        $repository->add($account);

        $sut = $this->createSUT($repository);

        $request = new UpdateAccountRequest(
            accountId: $account->id(),
            name: $account->name(),
            active: $account->isActive(),
            reportCanEditTexts: true,
            reportAutoReview: false,
        );

        $sut($request, UserMother::adminUser());

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertInstanceOf(AccountReportPermissionsChanged::class, $lastEvent);
        $this->assertTrue($account->reportPermissions()->canEditTexts());
        $this->assertFalse($account->reportPermissions()->autoReview());
    }

    public function testOwnerCannotChangeTheReportPermissionsOfItsOwnAccount(): void
    {
        $this->expectException(UnauthorizedActionException::class);

        $repository = new InMemoryAccountRepository();

        $account = AccountMother::fromName('MyAccount');

        $repository->add($account);

        $sut = $this->createSUT($repository);

        $request = new UpdateAccountRequest(
            accountId: $account->id(),
            name: $account->name(),
            active: $account->isActive(),
            reportCanEditTexts: true,
            reportAutoReview: true,
        );

        $sut($request, UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, $account->id()));
    }

    public function testOwnerCanRenameItsOwnAccountWithoutChangingTheReportPermissions(): void
    {
        $repository = new InMemoryAccountRepository();

        $account = AccountMother::fromName('MyAccount');

        $repository->add($account);

        $sut = $this->createSUT($repository);

        $request = new UpdateAccountRequest(
            accountId: $account->id(),
            name: 'Renamed',
            active: $account->isActive(),
        );

        $sut($request, UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, $account->id()));

        $this->assertSame('Renamed', $account->name());
    }

    public function testAdminChangesTheFeatures(): void
    {
        $repository = new InMemoryAccountRepository();

        $account = AccountMother::fromName('MyAccount');

        $repository->add($account);

        $sut = $this->createSUT($repository);

        $request = new UpdateAccountRequest(
            accountId: $account->id(),
            name: $account->name(),
            active: $account->isActive(),
            featureEvents: false,
            featureCompensation: false,
        );

        $sut($request, UserMother::adminUser());

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertInstanceOf(AccountFeaturesChanged::class, $lastEvent);
        $this->assertFalse($account->features()->events());
        $this->assertFalse($account->features()->compensation());
        $this->assertTrue($account->features()->accountTripCalculator());
        $this->assertTrue($account->features()->propertyTripCalculators());
        $this->assertTrue($account->features()->organizationalCarbonFootprint());
    }

    public function testOwnerCannotChangeTheFeaturesOfItsOwnAccount(): void
    {
        $this->expectException(UnauthorizedActionException::class);

        $repository = new InMemoryAccountRepository();

        $account = AccountMother::fromName('MyAccount');

        $repository->add($account);

        $sut = $this->createSUT($repository);

        $request = new UpdateAccountRequest(
            accountId: $account->id(),
            name: $account->name(),
            active: $account->isActive(),
            featureEvents: false,
        );

        $sut($request, UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, $account->id()));
    }

    public function testOwnerCanRenameItsOwnAccountWithoutChangingTheFeatures(): void
    {
        $repository = new InMemoryAccountRepository();

        $account = AccountMother::fromName('MyAccount');

        $repository->add($account);

        $sut = $this->createSUT($repository);

        $request = new UpdateAccountRequest(
            accountId: $account->id(),
            name: 'Renamed',
            active: $account->isActive(),
        );

        $sut($request, UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, $account->id()));

        $this->assertSame('Renamed', $account->name());
        $this->assertTrue($account->features()->events());
    }

    public function testSavingTheSameFeaturesDoesNotPublish(): void
    {
        $repository = new InMemoryAccountRepository();

        $account = AccountMother::fromName('MyAccount');

        $repository->add($account);

        $sut = $this->createSUT($repository);

        $eventsBefore = count($this->spySubscriber->events());

        $request = new UpdateAccountRequest(
            accountId: $account->id(),
            name: $account->name(),
            active: $account->isActive(),
            emissionFactorGroupId: $account->emissionFactorGroupId(),
        );

        $sut($request, UserMother::adminUser());

        $this->assertCount($eventsBefore, $this->spySubscriber->events());
    }

    public function testOwnerCannotChangeDistributorStatus(): void
    {
        $this->expectException(UnauthorizedActionException::class);

        $repository = new InMemoryAccountRepository();

        $account = AccountMother::fromName('MyAccount');

        $repository->add($account);

        $sut = $this->createSUT($repository);

        $request = new UpdateAccountRequest(
            accountId: $account->id(),
            name: $account->name(),
            active: $account->isActive(),
            type: AccountType::Distributor,
        );

        $sut($request, UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, $account->id()));
    }

    public function testAdminChangesDistributorStatus(): void
    {
        $repository = new InMemoryAccountRepository();

        $account = AccountMother::fromName('MyAccount');

        $repository->add($account);

        $sut = $this->createSUT($repository);

        $request = new UpdateAccountRequest(
            accountId: $account->id(),
            name: $account->name(),
            active: $account->isActive(),
            type: AccountType::Distributor,
        );

        $sut($request, UserMother::adminUser());

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertInstanceOf(AccountDistributorStatusChanged::class, $lastEvent);
        $this->assertTrue($account->isDistributor());
    }

    public function testOwnerKeepingDistributorStatusDoesNotNeedAdmin(): void
    {
        $repository = new InMemoryAccountRepository();

        $account = AccountMother::distributorAccount();

        $repository->add($account);

        $sut = $this->createSUT($repository);

        $request = new UpdateAccountRequest(
            accountId: $account->id(),
            name: 'Renamed',
            active: $account->isActive(),
            type: AccountType::Distributor,
        );

        $sut($request, UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, $account->id()));

        $this->assertSame('Renamed', $account->name());
        $this->assertTrue($account->isDistributor());
    }

    public function testAdminChangesApiTokensPermission(): void
    {
        $repository = new InMemoryAccountRepository();

        $account = AccountMother::fromName('MyAccount');

        $repository->add($account);

        $sut = $this->createSUT($repository);

        $request = new UpdateAccountRequest(
            accountId: $account->id(),
            name: 'MyAccount',
            active: true,
            apiTokensEnabled: true,
        );

        $result = $sut($request, UserMother::adminUser());

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertInstanceOf(AccountApiTokensPermissionChanged::class, $lastEvent);
        $this->assertTrue($lastEvent->enabled());
        $this->assertTrue($result->apiTokensEnabled);
        $this->assertTrue($account->allowsApiTokens());
    }

    public function testOwnerCannotChangeApiTokensPermission(): void
    {
        $repository = new InMemoryAccountRepository();

        $account = AccountMother::fromName('MyAccount');

        $repository->add($account);

        $owner = UserMother::fromUsernameAndRoleAndAccount('owner@example.com', Role::Owner, $account->id(), $account);

        $sut = $this->createSUT($repository);

        $request = new UpdateAccountRequest(
            accountId: $account->id(),
            name: 'Company ABC',
            active: true,
            apiTokensEnabled: true,
        );

        try {
            $sut($request, $owner);
            $this->fail('UnauthorizedActionException was expected');
        } catch (UnauthorizedActionException) {
        }

        $accountPersisted = $repository->find($account->id());

        $this->assertNotNull($accountPersisted);
        $this->assertSame('MyAccount', $accountPersisted->name());
        $this->assertFalse($accountPersisted->allowsApiTokens());

        foreach ($this->spySubscriber->events() as $event) {
            $this->assertNotInstanceOf(AccountNameChanged::class, $event);
        }
    }

    public function testOwnerCanStillChangeOnlyTheName(): void
    {
        $repository = new InMemoryAccountRepository();

        $account = AccountMother::fromName('MyAccount');

        $repository->add($account);

        $owner = UserMother::fromUsernameAndRoleAndAccount('owner@example.com', Role::Owner, $account->id(), $account);

        $sut = $this->createSUT($repository);

        $request = new UpdateAccountRequest(
            accountId: $account->id(),
            name: 'Company ABC',
            active: true,
            apiTokensEnabled: false,
        );

        $result = $sut($request, $owner);

        $this->assertSame('Company ABC', $result->name);
        $this->assertFalse($result->apiTokensEnabled);
        $this->assertInstanceOf(AccountNameChanged::class, $this->spySubscriber->lastEvent());
    }

    public function testIsHandle(): void
    {
        $repository = new InMemoryAccountRepository();

        $sut = $this->createSUT($repository);

        $account = AccountMother::fromName('MyAccount');

        $result = $sut->isHandled(new UpdateAccountRequest(
            accountId: $account->id(),
            name: 'MyAccount',
            active: true,
        ));

        $this->assertTrue($result);
    }

    /**
     * @return iterable<string, array{0: string, 1: bool, 2: AccountType, 3: bool}>
     */
    public static function synchronizedChanges(): iterable
    {
        yield 'name' => ['Other name', true, AccountType::Standard, false];
        yield 'status' => ['MyAccount', false, AccountType::Standard, false];
        yield 'type' => ['MyAccount', true, AccountType::Consultant, false];
        yield 'consultant' => ['MyAccount', true, AccountType::Standard, true];
    }

    /**
     * @dataProvider synchronizedChanges
     */
    public function testInReplicaChangingSynchronizedDataIsUnauthorized(string $name, bool $active, AccountType $type, bool $withConsultant): void
    {
        $repository = new InMemoryAccountRepository();
        $account = AccountMother::fromName('MyAccount');
        $consultant = AccountMother::consultantAccount();
        $repository->add($account);
        $repository->add($consultant);

        $sut = $this->createSUT($repository, ReplicaManagementPolicyMother::replica());

        $this->expectException(UnauthorizedActionException::class);

        $sut(new UpdateAccountRequest(
            accountId: $account->id(),
            name: $name,
            active: $active,
            type: $type,
            consultantAccountId: $withConsultant ? $consultant->id() : null,
        ), UserMother::adminUser());
    }

    public function testInReplicaChangingOnlyTheApiTokensPermissionIsAllowed(): void
    {
        $repository = new InMemoryAccountRepository();
        $account = AccountMother::fromName('MyAccount');
        $repository->add($account);

        $sut = $this->createSUT($repository, ReplicaManagementPolicyMother::replica());

        $result = $sut(new UpdateAccountRequest(
            accountId: $account->id(),
            name: 'MyAccount',
            active: true,
            apiTokensEnabled: true,
        ), UserMother::adminUser());

        $this->assertTrue($result->apiTokensEnabled);
        $this->assertInstanceOf(AccountApiTokensPermissionChanged::class, $this->spySubscriber->lastEvent());
    }

    private function createSUT(InMemoryAccountRepository $repository, ?ReplicaManagementPolicy $replicaPolicy = null): UpdateAccountService
    {
        $replicaPolicy ??= ReplicaManagementPolicyMother::permissive();
        $authorizer = AccountAuthorizerMother::create($replicaPolicy);

        return new UpdateAccountService($repository, $authorizer, new ConsultantPolicy($repository), $replicaPolicy);
    }
}
