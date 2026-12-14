<?php

declare(strict_types=1);

namespace App\Security\Application\User;

use App\Security\Application\AbstractAuthorizer;
use App\Security\Application\Account\ConsultantSupervisionPolicy;
use App\Security\Application\Synchronization\ReplicaManagementPolicy;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\User;
use App\Shared\Application\CurrentAccount\CurrentAccountIdProvider;
use App\Shared\Application\CurrentImpersonation\CurrentImpersonationProvider;
use App\Shared\Application\CurrentRoles\CurrentRolesProvider;

final class UserAuthorizer extends AbstractAuthorizer
{
    private readonly ReplicaManagementPolicy $replicaPolicy;

    public function __construct(
        ?CurrentAccountIdProvider $currentAccountIdProvider = null,
        ?CurrentRolesProvider $currentRolesProvider = null,
        ?CurrentImpersonationProvider $currentImpersonationProvider = null,
        ?ConsultantSupervisionPolicy $consultantSupervisionPolicy = null,
        private readonly UserImpersonationPolicy $impersonationPolicy = new UserImpersonationPolicy(),
        ?ReplicaManagementPolicy $replicaPolicy = null,
    ) {
        parent::__construct($currentAccountIdProvider, $currentRolesProvider, $currentImpersonationProvider, $consultantSupervisionPolicy);

        $this->replicaPolicy = $replicaPolicy ?? new ReplicaManagementPolicy();
    }

    protected function canRegister(mixed $subject, User $user): bool
    {
        if ($this->replicaPolicy->locksUser($subject)) {
            return false;
        }

        return !$this->isImpersonatingAsConsultant($user) && $this->canList($subject, $user);
    }

    protected function canView(mixed $subject, User $user): bool
    {
        return $this->canManage($subject, $user);
    }

    protected function canList(mixed $subject, User $user): bool
    {
        $currentAccountId = $this->currentAccountId($user);
        $isFromSameAccount = null !== $subject->accountId() && $currentAccountId instanceof AccountId && $currentAccountId->equals($subject->accountId());
        if ($this->userHasRole($user, Role::SuperAdmin)) {
            return true;
        }
        if ($this->userHasRole($user, Role::Admin)) {
            return true;
        }

        return $this->userHasRole($user, Role::Owner) && $isFromSameAccount;
    }

    protected function canEdit(mixed $subject, User $user): bool
    {
        if ($this->isImpersonatingAsConsultant($user) && !$subject->id()->equals($user->id())) {
            return false;
        }

        return $this->canManage($subject, $user);
    }

    protected function canRemove(mixed $subject, User $user): bool
    {
        if ($this->replicaPolicy->locksUser($subject)) {
            return false;
        }

        return $this->canEdit($subject, $user);
    }

    protected function canImpersonate(mixed $subject, User $user): bool
    {
        if (!$subject->isActive() || $subject->isRemoved() || $subject->id()->equals($user->id())) {
            return false;
        }
        if ($this->userHasRole($user, Role::SuperAdmin) && $this->impersonationPolicy->allowsImpersonatorRole(Role::SuperAdmin)) {
            return true;
        }

        return $this->userHasRole($user, Role::Admin)
            && $this->impersonationPolicy->allowsImpersonatorRole(Role::Admin)
            && !$subject->hasRole(Role::Admin)
            && !$subject->hasRole(Role::SuperAdmin);
    }

    protected function canExport(mixed $subject, User $user): bool
    {
        return $this->canList($subject, $user);
    }

    protected function canAutocomplete(mixed $subject, User $user): bool
    {
        if ($this->userHasRole($user, Role::Admin)) {
            return true;
        }

        return $this->userHasRole($user, Role::SuperAdmin);
    }

    public function canChangeRole(User $subject, Role $role, User $user): bool
    {
        if (in_array($role, $this->replicaPolicy->lockedRolesFor($subject), true)) {
            return false;
        }

        if ($this->isImpersonatingAsConsultant($user)) {
            return false;
        }
        if ($this->userHasRole($user, Role::SuperAdmin)) {
            return true;
        }
        if ($this->userHasRole($user, Role::Admin)) {
            return in_array($role, Role::casesForAdmins(), true)
                && !$subject->hasRole(Role::SuperAdmin);
        }

        $currentAccountId = $this->currentAccountId($user);

        return $this->userHasRole($user, Role::Owner)
        && $currentAccountId instanceof AccountId
        && $subject->accountId() instanceof AccountId
        && $currentAccountId->equals($subject->accountId())
        && !$subject->hasRole(Role::Admin)
        && !$subject->hasRole(Role::SuperAdmin)
        && (
            in_array($role, Role::casesForOwners())
            || Role::Provider === $role
        );
    }

    public function supports(mixed $subject): bool
    {
        return $subject instanceof User;
    }

    private function canManage(mixed $subject, User $user): bool
    {
        if ($subject->id()->equals($user->id())) {
            return true;
        }
        if ($this->userHasRole($user, Role::Admin) || $this->userHasRole($user, Role::SuperAdmin)) {
            return $this->canManageRolesOf($subject, $user);
        }

        $currentAccountId = $this->currentAccountId($user);

        return $this->userHasRole($user, Role::Owner)
            && $currentAccountId instanceof AccountId
            && $subject->accountId() instanceof AccountId
            && $currentAccountId->equals($subject->accountId())
            && !$subject->hasRole(Role::Admin)
            && !$subject->hasRole(Role::SuperAdmin)
        ;
    }

    private function canManageRolesOf(User $subject, User $user): bool
    {
        if ($this->userHasRole($user, Role::SuperAdmin)) {
            return true;
        }
        if ($this->userHasRole($user, Role::Admin)) {
            return !$subject->hasRole(Role::SuperAdmin);
        }

        return false;
    }

    private function isImpersonatingAsConsultant(User $user): bool
    {
        return $this->isImpersonating($user)
            && !$user->hasRole(Role::Admin)
            && !$user->hasRole(Role::SuperAdmin)
        ;
    }
}
