<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\User;

use App\Security\Application\Action;
use App\Security\Application\User\UserAuthorizer;
use App\Security\Application\User\UserImpersonationPolicy;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\Role;
use App\Tests\Unit\Security\Application\Synchronization\ReplicaManagementPolicyMother;
use App\Tests\Unit\Security\Domain\Model\Account\AccountMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Shared\Application\CurrentAccount\StubCurrentAccountIdProvider;
use App\Tests\Unit\Shared\Application\CurrentImpersonation\StubCurrentImpersonationProvider;
use App\Tests\Unit\Shared\Application\CurrentRoles\StubCurrentRolesProvider;
use PHPUnit\Framework\TestCase;

class UserAuthorizerTest extends TestCase
{
    public function testOwnerCanGrantRoleToNotAdminRoles(): void
    {
        $account = AccountMother::random();

        $user = UserMother::fromUsernameAndAccount('username', $account);
        $performer = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, $account->id());

        $sut = $this->createSUT();

        $result = $sut->canChangeRole($user, Role::Owner, $performer);

        $this->assertTrue($result);
    }

    public function testOwnerCannotGrantRoleToAdminRoles(): void
    {
        $account = AccountMother::random();

        $user = UserMother::fromUsernameAndAccount('username', $account);
        $performer = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, $account->id());

        $sut = $this->createSUT();

        $result = $sut->canChangeRole($user, Role::Admin, $performer);

        $this->assertFalse($result);
    }

    public function testOwnerCannotGrantRoleToUserFromOtherAccounts(): void
    {
        $account = AccountMother::random();

        $user = UserMother::fromUsernameAndAccount('username', $account);
        $performer = UserMother::ownerUser();

        $sut = $this->createSUT();

        $result = $sut->canChangeRole($user, Role::Owner, $performer);

        $this->assertFalse($result);
    }

    public function testSuperAdminCanImpersonateAnotherUser(): void
    {
        $sut = $this->createSUT();

        $result = $sut->canDoThat(UserMother::fromUsernameAndRole('user', Role::User), Action::Impersonate, UserMother::superAdminUser());

        $this->assertTrue($result);
    }

    public function testSuperAdminCanImpersonateAdmin(): void
    {
        $sut = $this->createSUT();

        $result = $sut->canDoThat(UserMother::adminUser(), Action::Impersonate, UserMother::superAdminUser());

        $this->assertTrue($result);
    }

    public function testSuperAdminCannotImpersonateItself(): void
    {
        $sut = $this->createSUT();

        $superAdmin = UserMother::superAdminUser();

        $result = $sut->canDoThat($superAdmin, Action::Impersonate, $superAdmin);

        $this->assertFalse($result);
    }

    public function testAdminCannotImpersonateWhenAdminRoleIsNotConfigured(): void
    {
        $sut = $this->createSUT();

        $result = $sut->canDoThat(UserMother::fromUsernameAndRole('user', Role::User), Action::Impersonate, UserMother::adminUser());

        $this->assertFalse($result);
    }

    public function testCannotImpersonateUserOfInactiveAccount(): void
    {
        $account = AccountMother::random();
        $account->changeStatus(false);

        $subject = UserMother::fromUsernameAndAccount('username', $account);

        $sut = $this->createSUT();

        $this->assertFalse($sut->canDoThat($subject, Action::Impersonate, UserMother::superAdminUser()));
    }

    public function testCannotImpersonateRemovedUser(): void
    {
        $subject = UserMother::fromUsernameAndRole('user', Role::User);
        $subject->remove();

        $sut = $this->createSUT();

        $this->assertFalse($sut->canDoThat($subject, Action::Impersonate, UserMother::superAdminUser()));
    }

    public function testOwnerCannotImpersonate(): void
    {
        $sut = UserAuthorizerMother::withImpersonatorRoles(['ROLE_SUPER_ADMIN', 'ROLE_ADMIN']);

        $result = $sut->canDoThat(UserMother::fromUsernameAndRole('user', Role::User), Action::Impersonate, UserMother::ownerUser());

        $this->assertFalse($result);
    }

    public function testConfiguredAdminCanImpersonateUser(): void
    {
        $sut = UserAuthorizerMother::withImpersonatorRoles(['ROLE_SUPER_ADMIN', 'ROLE_ADMIN']);

        $result = $sut->canDoThat(UserMother::fromUsernameAndRole('user', Role::User), Action::Impersonate, UserMother::adminUser());

        $this->assertTrue($result);
    }

    public function testConfiguredAdminCanImpersonateOwner(): void
    {
        $sut = UserAuthorizerMother::withImpersonatorRoles(['ROLE_SUPER_ADMIN', 'ROLE_ADMIN']);

        $result = $sut->canDoThat(UserMother::ownerUser(), Action::Impersonate, UserMother::adminUser());

        $this->assertTrue($result);
    }

    public function testConfiguredAdminCannotImpersonateAdmin(): void
    {
        $sut = UserAuthorizerMother::withImpersonatorRoles(['ROLE_SUPER_ADMIN', 'ROLE_ADMIN']);

        $result = $sut->canDoThat(UserMother::fromUsernameAndRole('another-admin', Role::Admin), Action::Impersonate, UserMother::adminUser());

        $this->assertFalse($result);
    }

    public function testConfiguredAdminCannotImpersonateSuperAdmin(): void
    {
        $sut = UserAuthorizerMother::withImpersonatorRoles(['ROLE_SUPER_ADMIN', 'ROLE_ADMIN']);

        $result = $sut->canDoThat(UserMother::superAdminUser(), Action::Impersonate, UserMother::adminUser());

        $this->assertFalse($result);
    }

    public function testAccountImpersonatingAdminCannotImpersonateUsers(): void
    {
        $sut = new UserAuthorizer(
            currentRolesProvider: new StubCurrentRolesProvider([Role::Owner, Role::User]),
            impersonationPolicy: new UserImpersonationPolicy(['ROLE_SUPER_ADMIN', 'ROLE_ADMIN']),
        );

        $result = $sut->canDoThat(UserMother::fromUsernameAndRole('user', Role::User), Action::Impersonate, UserMother::adminUser());

        $this->assertFalse($result);
    }

    public function testNobodyCanImpersonateWhenNoRoleIsConfigured(): void
    {
        $sut = UserAuthorizerMother::withImpersonatorRoles([]);

        $subject = UserMother::fromUsernameAndRole('user', Role::User);

        $this->assertFalse($sut->canDoThat($subject, Action::Impersonate, UserMother::superAdminUser()));
        $this->assertFalse($sut->canDoThat($subject, Action::Impersonate, UserMother::adminUser()));
    }

    public function testOwnerEditsTheUsersOfTheCurrentAccountWhenItIsSwitched(): void
    {
        $switchedAccount = AccountMother::random();

        $subject = UserMother::fromUsernameAndAccount('username', $switchedAccount);
        $performer = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, AccountId::generate());

        $sut = $this->createSUTWithCurrentAccount($switchedAccount->id());

        $this->assertTrue($sut->canDoThat($subject, Action::List, $performer));
        $this->assertTrue($sut->canDoThat($subject, Action::Edit, $performer));
    }

    public function testOwnerDoesNotEditTheUsersOfItsOwnAccountWhileAnotherOneIsCurrent(): void
    {
        $ownAccount = AccountMother::random();

        $subject = UserMother::fromUsernameAndAccount('username', $ownAccount);
        $performer = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, $ownAccount->id());

        $sut = $this->createSUTWithCurrentAccount(AccountId::generate());

        $this->assertFalse($sut->canDoThat($subject, Action::List, $performer));
        $this->assertFalse($sut->canDoThat($subject, Action::Edit, $performer));
    }

    public function testOwnerGrantsRolesWithinTheCurrentAccountWhenItIsSwitched(): void
    {
        $switchedAccount = AccountMother::random();

        $subject = UserMother::fromUsernameAndAccount('username', $switchedAccount);
        $performer = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, AccountId::generate());

        $sut = $this->createSUTWithCurrentAccount($switchedAccount->id());

        $this->assertTrue($sut->canChangeRole($subject, Role::Owner, $performer));
    }

    public function testTheAccountOfTheUserIsUsedWhenThereIsNoCurrentAccount(): void
    {
        $account = AccountMother::random();

        $subject = UserMother::fromUsernameAndAccount('username', $account);
        $performer = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, $account->id());

        $sut = $this->createSUTWithCurrentAccount(null);

        $this->assertTrue($sut->canDoThat($subject, Action::Edit, $performer));
    }

    public function testImpersonatingAdminActsAsOwnerOfTheImpersonatedAccount(): void
    {
        $impersonated = AccountMother::random();

        $subject = UserMother::fromUsernameAndAccount('username', $impersonated);
        $admin = UserMother::fromUsernameAndRoleAndAccount('admin', Role::Admin, AccountId::generate());

        $sut = $this->createSUTWithImpersonation($impersonated->id());

        $this->assertTrue($sut->canDoThat($subject, Action::Edit, $admin));
    }

    public function testImpersonatingAdminCannotEditUsersOfAnotherAccount(): void
    {
        $impersonated = AccountMother::random();

        $subject = UserMother::fromUsernameAndAccount('username', AccountMother::random());
        $admin = UserMother::fromUsernameAndRoleAndAccount('admin', Role::Admin, AccountId::generate());

        $sut = $this->createSUTWithImpersonation($impersonated->id());

        $this->assertFalse($sut->canDoThat($subject, Action::Edit, $admin));
    }

    public function testImpersonatingAdminCannotGrantAdminRoles(): void
    {
        $impersonated = AccountMother::random();

        $subject = UserMother::fromUsernameAndAccount('username', $impersonated);
        $admin = UserMother::fromUsernameAndRoleAndAccount('admin', Role::Admin, AccountId::generate());

        $sut = $this->createSUTWithImpersonation($impersonated->id());

        $this->assertFalse($sut->canChangeRole($subject, Role::Admin, $admin));
    }

    public function testImpersonatingConsultantListsAndViewsTheUsersOfTheImpersonatedAccount(): void
    {
        $impersonated = AccountMother::random();

        $subject = UserMother::fromUsernameAndAccount('username', $impersonated);
        $consultant = UserMother::fromUsernameAndRoleAndAccount('consultant', Role::Owner, AccountId::generate());

        $sut = $this->createSUTWithImpersonation($impersonated->id());

        $this->assertTrue($sut->canDoThat($subject, Action::List, $consultant));
        $this->assertTrue($sut->canDoThat($subject, Action::View, $consultant));
        $this->assertTrue($sut->canDoThat($subject, Action::Export, $consultant));
    }

    public function testImpersonatingConsultantCannotModifyTheUsersOfTheImpersonatedAccount(): void
    {
        $impersonated = AccountMother::random();

        $subject = UserMother::fromUsernameAndAccount('username', $impersonated);
        $consultant = UserMother::fromUsernameAndRoleAndAccount('consultant', Role::Owner, AccountId::generate());

        $sut = $this->createSUTWithImpersonation($impersonated->id());

        $this->assertFalse($sut->canDoThat($subject, Action::Register, $consultant));
        $this->assertFalse($sut->canDoThat($subject, Action::Edit, $consultant));
        $this->assertFalse($sut->canDoThat($subject, Action::Remove, $consultant));
    }

    public function testImpersonatingConsultantCannotChangeRolesOfTheImpersonatedAccount(): void
    {
        $impersonated = AccountMother::random();

        $subject = UserMother::fromUsernameAndAccount('username', $impersonated);
        $consultant = UserMother::fromUsernameAndRoleAndAccount('consultant', Role::Owner, AccountId::generate());

        $sut = $this->createSUTWithImpersonation($impersonated->id());

        $this->assertFalse($sut->canChangeRole($subject, Role::Owner, $consultant));
    }

    public function testImpersonatingConsultantStillEditsItsOwnUser(): void
    {
        $impersonated = AccountMother::random();

        $consultant = UserMother::fromUsernameAndRoleAndAccount('consultant', Role::Owner, AccountId::generate());

        $sut = $this->createSUTWithImpersonation($impersonated->id());

        $this->assertTrue($sut->canDoThat($consultant, Action::Edit, $consultant));
    }

    public function testImpersonatingAdminStillModifiesTheUsersOfTheImpersonatedAccount(): void
    {
        $impersonated = AccountMother::random();

        $subject = UserMother::fromUsernameAndAccount('username', $impersonated);
        $admin = UserMother::fromUsernameAndRoleAndAccount('admin', Role::Admin, AccountId::generate());

        $sut = $this->createSUTWithImpersonation($impersonated->id());

        $this->assertTrue($sut->canDoThat($subject, Action::Register, $admin));
        $this->assertTrue($sut->canDoThat($subject, Action::Edit, $admin));
        $this->assertTrue($sut->canDoThat($subject, Action::Remove, $admin));
        $this->assertTrue($sut->canChangeRole($subject, Role::Owner, $admin));
    }

    public function testAdminCannotChangeSuperAdminRole(): void
    {
        $sut = $this->createSUT();

        $result = $sut->canChangeRole(UserMother::random(), Role::SuperAdmin, UserMother::adminUser());

        $this->assertFalse($result);
    }

    public function testAdminCanChangeAdminRole(): void
    {
        $sut = $this->createSUT();

        $result = $sut->canChangeRole(UserMother::random(), Role::Admin, UserMother::adminUser());

        $this->assertTrue($result);
    }

    public function testSuperAdminCanChangeSuperAdminRole(): void
    {
        $sut = $this->createSUT();

        $result = $sut->canChangeRole(UserMother::random(), Role::SuperAdmin, UserMother::superAdminUser());

        $this->assertTrue($result);
    }

    public function testAdminCannotManageSuperAdmin(): void
    {
        $sut = $this->createSUT();

        $superAdmin = UserMother::superAdminUser();
        $admin = UserMother::adminUser();

        $this->assertFalse($sut->canDoThat($superAdmin, Action::View, $admin));
        $this->assertFalse($sut->canDoThat($superAdmin, Action::Edit, $admin));
        $this->assertFalse($sut->canDoThat($superAdmin, Action::Remove, $admin));
    }

    public function testAdminCanManageAnotherAdmin(): void
    {
        $sut = $this->createSUT();

        $subject = UserMother::fromUsernameAndRole('another-admin', Role::Admin);
        $admin = UserMother::adminUser();

        $this->assertTrue($sut->canDoThat($subject, Action::View, $admin));
        $this->assertTrue($sut->canDoThat($subject, Action::Edit, $admin));
        $this->assertTrue($sut->canDoThat($subject, Action::Remove, $admin));
    }

    public function testSuperAdminCanManageAnotherSuperAdmin(): void
    {
        $sut = $this->createSUT();

        $subject = UserMother::fromUsernameAndRole('another-super-admin', Role::SuperAdmin);
        $superAdmin = UserMother::superAdminUser();

        $this->assertTrue($sut->canDoThat($subject, Action::View, $superAdmin));
        $this->assertTrue($sut->canDoThat($subject, Action::Edit, $superAdmin));
        $this->assertTrue($sut->canDoThat($subject, Action::Remove, $superAdmin));
    }

    public function testOwnerCannotManageAnAdminOfItsAccount(): void
    {
        $accountId = AccountId::generate();

        $subject = UserMother::fromUsernameAndRoleAndAccount('admin', Role::Admin, $accountId);
        $owner = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, $accountId);

        $sut = $this->createSUT();

        $this->assertFalse($sut->canDoThat($subject, Action::View, $owner));
        $this->assertFalse($sut->canDoThat($subject, Action::Edit, $owner));
        $this->assertFalse($sut->canDoThat($subject, Action::Remove, $owner));
    }

    public function testOwnerCanManageAUserOfItsAccount(): void
    {
        $accountId = AccountId::generate();

        $subject = UserMother::fromUsernameAndRoleAndAccount('user', Role::User, $accountId);
        $owner = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, $accountId);

        $sut = $this->createSUT();

        $this->assertTrue($sut->canDoThat($subject, Action::View, $owner));
        $this->assertTrue($sut->canDoThat($subject, Action::Edit, $owner));
        $this->assertTrue($sut->canDoThat($subject, Action::Remove, $owner));
    }

    public function testEveryRoleManagesItself(): void
    {
        $sut = $this->createSUT();

        foreach (Role::cases() as $role) {
            $user = UserMother::fromUsernameAndRoleAndAccount('user-' . $role->value, $role, AccountId::generate());

            $this->assertTrue($sut->canDoThat($user, Action::View, $user), $role->value);
            $this->assertTrue($sut->canDoThat($user, Action::Edit, $user), $role->value);
            $this->assertTrue($sut->canDoThat($user, Action::Remove, $user), $role->value);
        }
    }

    public function testAdminCannotChangeRolesOfSuperAdmin(): void
    {
        $sut = $this->createSUT();

        $superAdmin = UserMother::superAdminUser();
        $admin = UserMother::adminUser();

        $this->assertFalse($sut->canChangeRole($superAdmin, Role::Owner, $admin));
        $this->assertFalse($sut->canChangeRole($superAdmin, Role::Admin, $admin));
    }

    public function testSuperAdminCanChangeRolesOfAnotherSuperAdmin(): void
    {
        $sut = $this->createSUT();

        $subject = UserMother::fromUsernameAndRole('another-super-admin', Role::SuperAdmin);

        $this->assertTrue($sut->canChangeRole($subject, Role::Admin, UserMother::superAdminUser()));
    }

    public function testOwnerCannotChangeRolesOfAnAdminOfItsAccount(): void
    {
        $accountId = AccountId::generate();

        $subject = UserMother::fromUsernameAndRoleAndAccount('admin', Role::Admin, $accountId);
        $owner = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, $accountId);

        $sut = $this->createSUT();

        $this->assertFalse($sut->canChangeRole($subject, Role::Owner, $owner));
    }

    public function testOwnerCannotChangeRolesOfASuperAdminOfItsAccount(): void
    {
        $accountId = AccountId::generate();

        $subject = UserMother::fromUsernameAndRoleAndAccount('super-admin', Role::SuperAdmin, $accountId);
        $owner = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, $accountId);

        $sut = $this->createSUT();

        $this->assertFalse($sut->canChangeRole($subject, Role::Owner, $owner));
    }

    public function testOwnerCannotManageAUserWithoutAccount(): void
    {
        $subject = UserMother::fromUsernameAndRole('no-account', Role::User);
        $owner = UserMother::fromUsernameAndRoleAndAccount('owner', Role::Owner, AccountId::generate());

        $sut = $this->createSUT();

        $this->assertNull($subject->accountId());
        $this->assertFalse($sut->canDoThat($subject, Action::View, $owner));
        $this->assertFalse($sut->canDoThat($subject, Action::Edit, $owner));
        $this->assertFalse($sut->canDoThat($subject, Action::Remove, $owner));
    }

    public function testImpersonatingAdminCannotManageAnAdminOfTheImpersonatedAccount(): void
    {
        $impersonated = AccountMother::random();

        $subject = UserMother::fromUsernameAndRoleAndAccount('another-admin', Role::Admin, $impersonated->id());
        $admin = UserMother::fromUsernameAndRoleAndAccount('admin', Role::Admin, AccountId::generate());

        $sut = $this->createSUTWithImpersonation($impersonated->id());

        $this->assertFalse($sut->canDoThat($subject, Action::Edit, $admin));
        $this->assertTrue($sut->canDoThat($admin, Action::Edit, $admin));
    }

    public function testInReplicaAdminCannotRegisterNorRemoveUsersWithAccount(): void
    {
        $sut = UserAuthorizerMother::create(ReplicaManagementPolicyMother::replica());
        $subject = UserMother::fromUsernameAndRoleAndAccount('user@dediez.software', Role::User, AccountId::generate());
        $admin = UserMother::adminUser();

        $this->assertFalse($sut->canDoThat($subject, Action::Register, $admin));
        $this->assertFalse($sut->canDoThat($subject, Action::Remove, $admin));
        $this->assertTrue($sut->canDoThat($subject, Action::Edit, $admin));
    }

    public function testInReplicaAdminCanRegisterAndRemoveUsersWithoutAccount(): void
    {
        $sut = UserAuthorizerMother::create(ReplicaManagementPolicyMother::replica());
        $subject = UserMother::fromUsernameAndRole('admin2@dediez.software', Role::Admin);
        $admin = UserMother::superAdminUser();

        $this->assertTrue($sut->canDoThat($subject, Action::Register, $admin));
        $this->assertTrue($sut->canDoThat($subject, Action::Remove, $admin));
    }

    public function testInReplicaCatalogRolesOfUsersWithAccountCannotBeChanged(): void
    {
        $sut = UserAuthorizerMother::create(ReplicaManagementPolicyMother::replica());
        $subject = UserMother::fromUsernameAndRoleAndAccount('user@dediez.software', Role::User, AccountId::generate());
        $admin = UserMother::superAdminUser();

        $this->assertFalse($sut->canChangeRole($subject, Role::Owner, $admin));
        $this->assertFalse($sut->canChangeRole($subject, Role::Admin, $admin));
        $this->assertTrue($sut->canChangeRole($subject, Role::SuperAdmin, $admin));
    }

    public function testInReplicaCatalogRolesOfUsersWithoutAccountCanBeChanged(): void
    {
        $sut = UserAuthorizerMother::create(ReplicaManagementPolicyMother::replica());
        $subject = UserMother::fromUsernameAndRole('admin2@dediez.software', Role::User);
        $admin = UserMother::superAdminUser();

        $this->assertTrue($sut->canChangeRole($subject, Role::Owner, $admin));
        $this->assertTrue($sut->canChangeRole($subject, Role::Admin, $admin));
    }

    private function createSUT(): UserAuthorizer
    {
        return new UserAuthorizer();
    }

    private function createSUTWithCurrentAccount(?AccountId $currentAccountId): UserAuthorizer
    {
        return new UserAuthorizer(new StubCurrentAccountIdProvider($currentAccountId));
    }

    private function createSUTWithImpersonation(AccountId $impersonatedAccountId): UserAuthorizer
    {
        return new UserAuthorizer(
            new StubCurrentAccountIdProvider($impersonatedAccountId),
            new StubCurrentRolesProvider([Role::Owner, Role::User]),
            new StubCurrentImpersonationProvider(true),
        );
    }
}
