<?php

declare(strict_types=1);

namespace App\Security\Application\Synchronization;

use App\Security\Application\User\Synchronize\SynchronizedRoleCatalog;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\User;
use App\Shared\Application\Integration\AccountSynchronizationSettings;
use App\Shared\Application\Integration\IncomingIntegrationContext;

final class ReplicaManagementPolicy
{
    public function __construct(
        private readonly ?AccountSynchronizationSettings $settings = null,
        private readonly ?IncomingIntegrationContext $context = null,
        private readonly ?SynchronizedRoleCatalog $catalog = null,
    ) {}

    public function locksAccounts(): bool
    {
        if (!$this->settings instanceof AccountSynchronizationSettings || !$this->settings->mode()->isReplica()) {
            return false;
        }

        return true !== $this->context?->isProcessing();
    }

    public function locksUser(User $subject): bool
    {
        return $this->locksAccounts() && $subject->accountId() instanceof AccountId;
    }

    /** @return list<Role> */
    public function lockedRolesFor(User $subject): array
    {
        if (!$this->locksUser($subject)) {
            return [];
        }

        return $this->catalog?->roles() ?? [];
    }
}
