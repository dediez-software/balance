<?php

declare(strict_types=1);

namespace App\Security\Application\Account\Synchronize;

use App\Security\Domain\Model\Account\Account;
use App\Shared\Application\CommandBus\CommandResponse;

class SynchronizeAccountResponse implements CommandResponse
{
    /**
     * @param list<string> $warnings
     */
    public function __construct(
        public ?Account $account,
        public array $warnings = [],
    ) {}
}
