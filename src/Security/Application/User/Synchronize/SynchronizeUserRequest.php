<?php

declare(strict_types=1);

namespace App\Security\Application\User\Synchronize;

use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\UserId;
use App\Shared\Application\CommandBus\Command;

class SynchronizeUserRequest implements Command
{
    /**
     * @param list<Role> $roles
     */
    public function __construct(
        public string $userRef,
        public string $accountRef,
        public ?AccountId $localAccountId,
        public ?UserId $localUserId,
        public ?string $username,
        public bool $shouldBeActive,
        public array $roles = [],
    ) {}
}
