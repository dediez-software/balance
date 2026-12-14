<?php

declare(strict_types=1);

namespace App\Security\Application\User\Synchronize;

use App\Security\Domain\Model\Account\Account;
use App\Security\Domain\Model\User\User;
use App\Shared\Application\CommandBus\CommandResponse;

class SynchronizeUserResponse implements CommandResponse
{
    public function __construct(
        public SynchronizeUserOutcome $outcome,
        public ?User $user = null,
        public ?Account $account = null,
        public ?string $reason = null,
    ) {}
}
