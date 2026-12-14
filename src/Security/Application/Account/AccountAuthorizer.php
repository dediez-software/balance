<?php

declare(strict_types=1);

namespace App\Security\Application\Account;

use App\Security\Application\AbstractAuthorizer;
use App\Security\Application\Synchronization\ReplicaManagementPolicy;
use App\Security\Domain\Model\Account\Account;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\User;
use App\Shared\Application\CurrentAccount\CurrentAccountIdProvider;
use App\Shared\Application\CurrentRoles\CurrentRolesProvider;

final class AccountAuthorizer extends AbstractAuthorizer
{
    private readonly ReplicaManagementPolicy $replicaPolicy;

    public function __construct(
        ?CurrentAccountIdProvider $currentAccountIdProvider = null,
        ?CurrentRolesProvider $currentRolesProvider = null,
        private readonly ImpersonationPolicy $impersonationPolicy = new ImpersonationPolicy(),
        ?ReplicaManagementPolicy $replicaPolicy = null,
    ) {
        parent::__construct($currentAccountIdProvider, $currentRolesProvider);

        $this->replicaPolicy = $replicaPolicy ?? new ReplicaManagementPolicy();
    }

    protected function canRegister(mixed $subject, User $user): bool
    {
        if ($this->replicaPolicy->locksAccounts()) {
            return false;
        }

        return $this->canList($subject, $user);
    }

    protected function canView(mixed $subject, User $user): bool
    {
        return $this->canEdit($subject, $user);
    }

    protected function canList(mixed $subject, User $user): bool
    {
        if ($this->userHasRole($user, Role::SuperAdmin)) {
            return true;
        }

        return $this->userHasRole($user, Role::Admin);
    }

    protected function canEdit(mixed $subject, User $user): bool
    {
        if ($this->userHasRole($user, Role::Admin)) {
            return true;
        }
        if ($this->userHasRole($user, Role::SuperAdmin)) {
            return true;
        }

        $currentAccountId = $this->currentAccountId($user);

        return $this->userHasRole($user, Role::Owner) && ($currentAccountId instanceof AccountId && $subject->id()->equals($currentAccountId));
    }

    protected function canRemove(mixed $subject, User $user): bool
    {
        if ($this->replicaPolicy->locksAccounts()) {
            return false;
        }

        return $this->canEdit($subject, $user);
    }

    protected function canImpersonate(mixed $subject, User $user): bool
    {
        return $this->impersonationPolicy->canImpersonate($subject, $user);
    }

    protected function canAutocomplete(mixed $subject, User $user): bool
    {
        return $this->impersonationPolicy->canImpersonateAccounts($user);
    }

    public function canImpersonateAccounts(User $user): bool
    {
        return $this->impersonationPolicy->canImpersonateAccounts($user);
    }

    public function supports(mixed $subject): bool
    {
        return $subject instanceof Account;
    }
}
