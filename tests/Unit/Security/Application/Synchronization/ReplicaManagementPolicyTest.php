<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\Synchronization;

use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\Role;
use App\Shared\Application\Integration\AccountSynchronizationMode;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use PHPUnit\Framework\TestCase;

class ReplicaManagementPolicyTest extends TestCase
{
    public function testPermissivePolicyLocksNothing(): void
    {
        $sut = ReplicaManagementPolicyMother::permissive();
        $user = UserMother::fromUsernameAndRoleAndAccount('user@dediez.software', Role::Owner, AccountId::generate());

        $this->assertFalse($sut->locksAccounts());
        $this->assertFalse($sut->locksUser($user));
        $this->assertSame([], $sut->lockedRolesFor($user));
    }

    public function testLocksAccountsOnlyInReplicaMode(): void
    {
        $this->assertTrue(ReplicaManagementPolicyMother::replica()->locksAccounts());
        $this->assertFalse(ReplicaManagementPolicyMother::withMode(AccountSynchronizationMode::Disabled)->locksAccounts());
        $this->assertFalse(ReplicaManagementPolicyMother::withMode(AccountSynchronizationMode::Source)->locksAccounts());
    }

    public function testDoesNotLockAccountsWhileProcessingAnIncomingEvent(): void
    {
        $this->assertFalse(ReplicaManagementPolicyMother::replica(processing: true)->locksAccounts());
    }

    public function testLocksUsersWithAccount(): void
    {
        $user = UserMother::fromUsernameAndRoleAndAccount('user@dediez.software', Role::Owner, AccountId::generate());

        $this->assertTrue(ReplicaManagementPolicyMother::replica()->locksUser($user));
    }

    public function testDoesNotLockUsersWithoutAccount(): void
    {
        $user = UserMother::adminUser();

        $this->assertFalse(ReplicaManagementPolicyMother::replica()->locksUser($user));
        $this->assertSame([], ReplicaManagementPolicyMother::replica()->lockedRolesFor($user));
    }

    public function testLockedRolesAreTheCatalogOnlyWhenTheUserIsLocked(): void
    {
        $user = UserMother::fromUsernameAndRoleAndAccount('user@dediez.software', Role::User, AccountId::generate());

        $this->assertSame([Role::Owner, Role::Admin], ReplicaManagementPolicyMother::replica()->lockedRolesFor($user));
        $this->assertSame([Role::Owner], ReplicaManagementPolicyMother::replica(catalog: [Role::Owner])->lockedRolesFor($user));
        $this->assertSame([], ReplicaManagementPolicyMother::replica(processing: true)->lockedRolesFor($user));
        $this->assertSame([], ReplicaManagementPolicyMother::withMode(AccountSynchronizationMode::Disabled)->lockedRolesFor($user));
    }
}
