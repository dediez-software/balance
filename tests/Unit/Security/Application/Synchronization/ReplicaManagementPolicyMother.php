<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\Synchronization;

use App\Security\Application\Synchronization\ReplicaManagementPolicy;
use App\Security\Application\User\Synchronize\SynchronizedRoleCatalog;
use App\Security\Domain\Model\User\Role;
use App\Security\Infrastructure\Integration\DefaultSynchronizedRoleCatalog;
use App\Shared\Application\Integration\AccountSynchronizationMode;
use App\Shared\Infrastructure\Integration\InMemoryAccountSynchronizationSettings;
use App\Shared\Infrastructure\Integration\IntegrationContext;
use App\Tests\Unit\Shared\Infrastructure\Integration\ReceivedIntegrationEventMother;

class ReplicaManagementPolicyMother
{
    public static function permissive(): ReplicaManagementPolicy
    {
        return new ReplicaManagementPolicy();
    }

    /**
     * @param list<Role> $catalog
     */
    public static function replica(bool $processing = false, array $catalog = [Role::Owner, Role::Admin]): ReplicaManagementPolicy
    {
        $context = new IntegrationContext();

        if ($processing) {
            $context->enter(ReceivedIntegrationEventMother::platformPinged());
        }

        return new ReplicaManagementPolicy(
            new InMemoryAccountSynchronizationSettings(AccountSynchronizationMode::Replica),
            $context,
            self::catalog($catalog),
        );
    }

    public static function withMode(AccountSynchronizationMode $mode): ReplicaManagementPolicy
    {
        return new ReplicaManagementPolicy(
            new InMemoryAccountSynchronizationSettings($mode),
            new IntegrationContext(),
            new DefaultSynchronizedRoleCatalog(),
        );
    }

    /**
     * @param list<Role> $roles
     */
    private static function catalog(array $roles): SynchronizedRoleCatalog
    {
        if ($roles === (new DefaultSynchronizedRoleCatalog())->roles()) {
            return new DefaultSynchronizedRoleCatalog();
        }

        return new class ($roles) implements SynchronizedRoleCatalog {
            /** @param list<Role> $roles */
            public function __construct(private readonly array $roles) {}

            public function roles(): array
            {
                return $this->roles;
            }
        };
    }
}
