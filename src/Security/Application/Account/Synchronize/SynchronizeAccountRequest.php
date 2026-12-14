<?php

declare(strict_types=1);

namespace App\Security\Application\Account\Synchronize;

use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\Account\AccountType;
use App\Shared\Application\CommandBus\Command;

class SynchronizeAccountRequest implements Command
{
    public function __construct(
        public string $accountRef,
        public ?AccountId $localAccountId,
        public bool $shouldBeActive,
        public ?string $name,
        public ?AccountType $type,
        public ?string $consultantAccountRef,
    ) {}
}
