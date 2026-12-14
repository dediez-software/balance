<?php

declare(strict_types=1);

namespace App\Tests\Unit\Property\Application\Property;

use App\Property\Application\Property\PropertyManagerCandidates;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\User;
use App\Security\Domain\Model\User\UserId;
use App\Tests\Unit\Property\Domain\Model\Property\PropertyMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Security\Domain\Model\User\UserRepositoryMother;
use PHPUnit\Framework\TestCase;

class PropertyManagerCandidatesTest extends TestCase
{
    public function testForAccountExcludesPrivilegedRolesAndOtherAccounts(): void
    {
        $result = $this->createSUT()->forAccount(new AccountId('account-a'));

        $this->assertSame(['ana', 'Luis'], $this->usernames($result));
    }

    public function testForPropertyIncludesCurrentManagerPromotedToOwner(): void
    {
        $property = PropertyMother::managedBy('Hotel', 'account-a', 'hotel', new UserId('owner'));

        $result = $this->createSUT()->forProperty($property);

        $this->assertSame(['ana', 'Luis', 'owner'], $this->usernames($result));
    }

    public function testForPropertyExcludesManagersOfOtherAccounts(): void
    {
        $property = PropertyMother::managedBy('Hotel', 'account-a', 'hotel', new UserId('eva'));

        $result = $this->createSUT()->forProperty($property);

        $this->assertSame(['ana', 'Luis'], $this->usernames($result));
    }

    public function testForPropertyWithoutAccountReturnsNothing(): void
    {
        $this->assertSame([], $this->createSUT()->forProperty(PropertyMother::fromName('Hotel')));
    }

    /**
     * @param list<User> $users
     *
     * @return list<string>
     */
    private function usernames(array $users): array
    {
        return array_map(static fn(User $user): string => $user->username(), $users);
    }

    private function createSUT(): PropertyManagerCandidates
    {
        $repository = UserRepositoryMother::inMemory();

        foreach ([
            ['owner', Role::Owner, 'account-a'],
            ['Luis', Role::User, 'account-a'],
            ['ana', Role::User, 'account-a'],
            ['admin', Role::Admin, 'account-a'],
            ['super', Role::SuperAdmin, 'account-a'],
            ['eva', Role::User, 'account-b'],
        ] as [$name, $role, $accountId]) {
            $repository->add(UserMother::from(new UserId($name), $name, $role, new AccountId($accountId)));
        }

        return new PropertyManagerCandidates($repository);
    }
}
