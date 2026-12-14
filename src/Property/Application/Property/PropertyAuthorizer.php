<?php

declare(strict_types=1);

namespace App\Property\Application\Property;

use App\Property\Domain\Model\Property\Property;
use App\Security\Application\AbstractAuthorizer;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\User;
use App\Security\Domain\Model\User\UserId;

final class PropertyAuthorizer extends AbstractAuthorizer
{
    protected function canRegister(mixed $subject, User $user): bool
    {
        if ($this->userHasRole($user, Role::Owner) && $this->belongsToCurrentAccount($subject, $user)) {
            return true;
        }

        return $this->userHasRole($user, Role::Admin);
    }

    protected function canView(mixed $subject, User $user): bool
    {
        return $this->canRegister($subject, $user) || $this->isManager($subject, $user);
    }

    protected function canList(mixed $subject, User $user): bool
    {
        return $this->canRegister($subject, $user) || $this->belongsToCurrentAccount($subject, $user);
    }

    protected function canEdit(mixed $subject, User $user): bool
    {
        return $this->canRegister($subject, $user) || $this->isManager($subject, $user);
    }

    protected function canRemove(mixed $subject, User $user): bool
    {
        return $this->canRegister($subject, $user);
    }

    protected function canExport(mixed $subject, User $user): bool
    {
        return $this->canRegister($subject, $user);
    }

    protected function canAssignManagers(mixed $subject, User $user): bool
    {
        return $this->userHasRole($user, Role::Owner) && $this->belongsToCurrentAccount($subject, $user);
    }

    public function restrictedManagerId(User $user): ?UserId
    {
        if ($this->userHasRole($user, Role::Owner) || $this->canAdmin(null, $user)) {
            return null;
        }

        return $user->id();
    }

    public function supports(mixed $subject): bool
    {
        return $subject instanceof Property;
    }

    private function isManager(Property $property, User $user): bool
    {
        return $this->belongsToCurrentAccount($property, $user) && $property->isManagedBy($user->id());
    }

    private function belongsToCurrentAccount(Property $property, User $user): bool
    {
        $accountId = $property->accountId();
        $currentAccountId = $this->currentAccountId($user);

        return $accountId instanceof AccountId
            && $currentAccountId instanceof AccountId
            && $currentAccountId->equals($accountId);
    }
}
