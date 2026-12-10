<?php

declare(strict_types=1);

namespace App\Security\Application\User\Synchronize;

use App\Security\Domain\Model\User\Role;

interface SynchronizedRoleCatalog
{
    /** @return list<Role> */
    public function roles(): array;
}
