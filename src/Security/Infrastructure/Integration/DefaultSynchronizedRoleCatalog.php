<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Integration;

use App\Security\Application\User\Synchronize\SynchronizedRoleCatalog;
use App\Security\Domain\Model\User\Role;

final class DefaultSynchronizedRoleCatalog implements SynchronizedRoleCatalog
{
    public function roles(): array
    {
        return [Role::Owner, Role::Admin];
    }
}
