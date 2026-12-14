<?php

declare(strict_types=1);

namespace App\Tests\Unit\Property\Application\Property;

use App\Property\Application\Property\PropertyAuthorizer;
use App\Property\Domain\Model\Property\Property;
use App\Property\Domain\Model\Property\PropertyId;
use App\Security\Application\Action;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\User;
use App\Security\Domain\Model\User\UserId;
use App\Tests\Unit\Property\Domain\Model\Property\PropertyMother;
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
