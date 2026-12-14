<?php

declare(strict_types=1);

namespace App\Tests\Unit\Property\Application\Property;

use App\Property\Application\Property\PropertyAuthorizer;
use App\Property\Domain\Model\Property\Property;
use App\Property\Domain\Model\Property\PropertyId;
use App\Security\Application\Action;
use App\Security\Domain\Model\Account\Account;
use App\Security\Domain\Model\Account\AccountFeatures;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\User;
use App\Security\Domain\Model\User\UserId;
use App\Tests\Unit\Property\Application\DistributorAssignment\DistributedPropertiesPolicyMother;
use App\Tests\Unit\Property\Domain\Model\DistributorAssignment\DistributorAssignmentMother;
use App\Tests\Unit\Property\Domain\Model\Property\PropertyMother;
use App\Tests\Unit\Security\Application\Account\AccountFeaturesPolicyMother;
use App\Tests\Unit\Security\Application\Account\DistributorPolicyMother;
use App\Tests\Unit\Security\Domain\Model\Account\AccountMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Shared\Application\CurrentAccount\StubCurrentAccountIdProvider;
use App\Tests\Unit\Shared\Application\CurrentRoles\StubCurrentRolesProvider;
use PHPUnit\Framework\TestCase;

class PropertyAuthorizerTest extends TestCase
{
    private const ACTIONS = [
        Action::Register,
        Action::View,
        Action::List,
        Action::Edit,
        Action::Remove,
        Action::Export,
        Action::AssignManagers,
    ];

    public function testOwnerCanManagePropertiesOfTheirAccount(): void
    {
        $user = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, new AccountId('account-id-test'));
        $subject = PropertyMother::fromNameAndAccountAndId('Hotel', 'account-id-test', (string) PropertyId::generate());

        $this->assertTrue((new PropertyAuthorizer())->canDoThat($subject, Action::List, $user));
        $this->assertTrue((new PropertyAuthorizer())->canDoThat($subject, Action::Edit, $user));
    }

    public function testAdminCanManageProperties(): void
    {
        $subject = PropertyMother::fromNameAndAccountAndId('Hotel', 'account-id-test', (string) PropertyId::generate());

        $this->assertTrue((new PropertyAuthorizer())->canDoThat($subject, Action::Edit, UserMother::adminUser()));
    }

    public function testOwnerCanManageWithOnlyEventsFeature(): void
    {
        $user = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, new AccountId('account-id-test'));
        $subject = PropertyMother::fromNameAndAccountAndId('Hotel', 'account-id-test', (string) PropertyId::generate());
        $sut = $this->createSUTWithFeatures(new AccountFeatures(propertyTripCalculators: false, organizationalCarbonFootprint: false));

        $this->assertTrue($sut->canDoThat($subject, Action::List, $user));
        $this->assertTrue($sut->canDoThat($subject, Action::Edit, $user));
    }

    public function testOwnerCanManageWithOnlyOrganizationalCarbonFootprintFeature(): void
    {
        $user = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, new AccountId('account-id-test'));
        $subject = PropertyMother::fromNameAndAccountAndId('Hotel', 'account-id-test', (string) PropertyId::generate());
        $sut = $this->createSUTWithFeatures(new AccountFeatures(propertyTripCalculators: false, events: false));

        $this->assertTrue($sut->canDoThat($subject, Action::List, $user));
        $this->assertTrue($sut->canDoThat($subject, Action::Edit, $user));
    }

    public function testOwnerCanManageWithOnlyPropertyTripCalculatorsFeature(): void
    {
        $user = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, new AccountId('account-id-test'));
        $subject = PropertyMother::fromNameAndAccountAndId('Hotel', 'account-id-test', (string) PropertyId::generate());
        $sut = $this->createSUTWithFeatures(new AccountFeatures(events: false, organizationalCarbonFootprint: false));

        $this->assertTrue($sut->canDoThat($subject, Action::List, $user));
        $this->assertTrue($sut->canDoThat($subject, Action::Edit, $user));
    }

    public function testOwnerCannotManageWithoutEventsNorOrganizationalCarbonFootprintNorPropertyTripCalculators(): void
    {
        $user = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, new AccountId('account-id-test'));
        $subject = PropertyMother::fromNameAndAccountAndId('Hotel', 'account-id-test', (string) PropertyId::generate());
        $sut = $this->createSUTWithFeatures($this->withoutPropertyFeatures());

        foreach ([Action::List, Action::Register, Action::View, Action::Edit, Action::Remove] as $action) {
            $this->assertFalse($sut->canDoThat($subject, $action, $user));
        }
    }

    public function testManagerNeedsAnyPropertyFeature(): void
    {
        $manager = self::user('manager', Role::User, 'account-id-test');
        $subject = PropertyMother::managedBy('Hotel', 'account-id-test', 'hotel', new UserId('manager'));

        $this->assertSame(
            [Action::View, Action::List, Action::Edit],
            $this->allowedTo($this->createSUTWithFeatures(new AccountFeatures()), $subject, $manager),
        );
        $this->assertSame([], $this->allowedTo($this->createSUTWithFeatures($this->withoutPropertyFeatures()), $subject, $manager));
    }

    public function testAdminCanManageWithoutEventsNorOrganizationalCarbonFootprintNorPropertyTripCalculators(): void
    {
        $subject = PropertyMother::fromNameAndAccountAndId('Hotel', 'account-id-test', (string) PropertyId::generate());
        $sut = $this->createSUTWithFeatures($this->withoutPropertyFeatures());

        $this->assertTrue($sut->canDoThat($subject, Action::List, UserMother::adminUser()));
        $this->assertTrue($sut->canDoThat($subject, Action::Edit, UserMother::adminUser()));
    }

    public function testDistributorCanViewButNotManageDistributedProperty(): void
    {
        [$sut, $distributorOwner, $property] = $this->givenADistributedProperty();

        $this->assertTrue($sut->canDoThat($property, Action::View, $distributorOwner));

        foreach ([Action::Edit, Action::Remove, Action::Export, Action::Register] as $action) {
            $this->assertFalse($sut->canDoThat($property, $action, $distributorOwner));
        }
    }

    public function testDistributorCannotViewNotDistributedProperty(): void
    {
        [$sut, $distributorOwner] = $this->givenADistributedProperty();

        $other = PropertyMother::fromNameAndAccountAndId('Other', 'other', (string) PropertyId::generate());

        $this->assertFalse($sut->canDoThat($other, Action::View, $distributorOwner));
    }

    public function testWithoutPolicyDistributedPropertyIsNotVisible(): void
    {
        [, $distributorOwner, $property] = $this->givenADistributedProperty();

        $this->assertFalse((new PropertyAuthorizer(new StubCurrentAccountIdProvider(new AccountId('distributor'))))->canDoThat($property, Action::View, $distributorOwner));
    }

    public function testActiveDistributorWithoutPropertyFeaturesCanList(): void
    {
        $distributor = AccountMother::distributorAccountFromNameAndId('Greenhost', 'distributor');
        $distributor->changeFeatures($this->withoutPropertyFeatures());
        $owner = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, $distributor->id());
        $subject = PropertyMother::fromNameAndAccountAndId('Probe', 'distributor', (string) PropertyId::generate());

        $sut = new PropertyAuthorizer(
            currentAccountIdProvider: new StubCurrentAccountIdProvider($distributor->id()),
            accountFeaturesPolicy: AccountFeaturesPolicyMother::create([$distributor]),
            distributorPolicy: DistributorPolicyMother::create([$distributor]),
        );

        $this->assertTrue($sut->canDoThat($subject, Action::List, $owner));
        $this->assertFalse($sut->canDoThat($subject, Action::Register, $owner));
        $this->assertFalse($sut->canDoThat($subject, Action::Edit, $owner));
        $this->assertFalse($sut->canDoThat($subject, Action::Export, $owner));
    }

    /**
     * @return array{PropertyAuthorizer, User, Property}
     */
    private function givenADistributedProperty(): array
    {
        $distributor = AccountMother::distributorAccountFromNameAndId('Greenhost', 'distributor');
        $hotel = AccountMother::fromNameAndId('Hotel', 'hotel');
        $property = PropertyMother::fromNameAndAccountAndId('Hotel 1', 'hotel', (string) PropertyId::generate());

        /** @var list<Account> $accounts */
        $accounts = [$distributor, $hotel];

        $sut = new PropertyAuthorizer(
            currentAccountIdProvider: new StubCurrentAccountIdProvider($distributor->id()),
            accountFeaturesPolicy: AccountFeaturesPolicyMother::create($accounts),
            distributedPropertiesPolicy: DistributedPropertiesPolicyMother::create(
                $accounts,
                [$property],
                [DistributorAssignmentMother::forAccount($distributor->id(), $hotel->id())],
            ),
            distributorPolicy: DistributorPolicyMother::create($accounts),
        );

        return [$sut, UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, $distributor->id()), $property];
    }

    private function withoutPropertyFeatures(): AccountFeatures
    {
        return new AccountFeatures(propertyTripCalculators: false, events: false, organizationalCarbonFootprint: false);
    }

    private function createSUTWithFeatures(AccountFeatures $features): PropertyAuthorizer
    {
        return new PropertyAuthorizer(
            currentAccountIdProvider: new StubCurrentAccountIdProvider(new AccountId('account-id-test')),
            accountFeaturesPolicy: AccountFeaturesPolicyMother::forAccount(new AccountId('account-id-test'), $features),
        );
    }

    /**
     * @dataProvider allowedActions
     *
     * @param list<Action> $allowed
     */
    public function testAllowedActions(User $user, array $allowed): void
    {
        $property = PropertyMother::managedBy('Hotel', 'account-a', 'hotel', new UserId('manager'));

        $this->assertSame($allowed, $this->allowedTo($this->createSUT(), $property, $user));
    }

    /** @return iterable<string, array{User, list<Action>}> */
    public static function allowedActions(): iterable
    {
        $everythingButAssign = [Action::Register, Action::View, Action::List, Action::Edit, Action::Remove, Action::Export];

        yield 'owner of the account' => [self::user('owner', Role::Owner, 'account-a'), self::ACTIONS];
        yield 'owner of another account' => [self::user('other', Role::Owner, 'account-b'), []];
        yield 'admin without impersonation' => [self::user('admin', Role::Admin, null), $everythingButAssign];
        yield 'manager' => [self::user('manager', Role::User, 'account-a'), [Action::View, Action::List, Action::Edit]];
        yield 'user without assignments' => [self::user('user', Role::User, 'account-a'), [Action::List]];
        yield 'manager now in another account' => [self::user('manager', Role::User, 'account-b'), []];
        yield 'manager without account' => [self::user('manager', Role::User, null), []];
    }

    public function testUserWithoutAccountCannotListPropertiesWithoutAccount(): void
    {
        $property = new Property(PropertyId::generate());

        $this->assertSame([], $this->allowedTo($this->createSUT(), $property, self::user('user', Role::User, null)));
    }

    /** @dataProvider impersonators */
    public function testImpersonatorActsAsOwnerOfTheImpersonatedAccountOnly(User $user): void
    {
        $sut = new PropertyAuthorizer(
            currentAccountIdProvider: new StubCurrentAccountIdProvider(new AccountId('account-a')),
            currentRolesProvider: new StubCurrentRolesProvider([Role::Owner, Role::User]),
        );

        $own = PropertyMother::managedBy('Hotel', 'account-a', 'hotel');
        $foreign = PropertyMother::managedBy('Hotel', 'account-b', 'other-hotel');

        $this->assertSame(self::ACTIONS, $this->allowedTo($sut, $own, $user));
        $this->assertSame([], $this->allowedTo($sut, $foreign, $user));
        $this->assertNull($sut->restrictedManagerId($user));
    }

    /** @return iterable<string, array{User}> */
    public static function impersonators(): iterable
    {
        yield 'admin' => [self::user('admin', Role::Admin, null)];
        yield 'consultant' => [self::user('consultant', Role::Owner, 'consultant-account')];
    }

    public function testOnlyUsersAreRestrictedToTheirManagedProperties(): void
    {
        $sut = $this->createSUT();

        $this->assertNull($sut->restrictedManagerId(self::user('owner', Role::Owner, 'account-a')));
        $this->assertNull($sut->restrictedManagerId(self::user('admin', Role::Admin, null)));
        $this->assertNull($sut->restrictedManagerId(self::user('super', Role::SuperAdmin, null)));
        $this->assertEquals(new UserId('manager'), $sut->restrictedManagerId(self::user('manager', Role::User, 'account-a')));
    }

    /** @return list<Action> */
    private function allowedTo(PropertyAuthorizer $sut, Property $property, User $user): array
    {
        return array_values(array_filter(
            self::ACTIONS,
            static fn(Action $action): bool => $sut->canDoThat($property, $action, $user),
        ));
    }

    private static function user(string $id, Role $role, ?string $accountId): User
    {
        return UserMother::from(
            userId: new UserId($id),
            username: $id,
            role: $role,
            accountId: null === $accountId ? null : new AccountId($accountId),
        );
    }

    private function createSUT(): PropertyAuthorizer
    {
        return new PropertyAuthorizer();
    }
}
