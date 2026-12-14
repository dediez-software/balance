<?php

declare(strict_types=1);

namespace App\Property\Application\Property\AssignManagers;

use App\Property\Domain\Model\Property\PropertyId;
use App\Security\Domain\Model\User\UserId;
use App\Shared\Application\CommandBus\CommandResponse;

class AssignPropertyManagersResponse implements CommandResponse
{
    /** @param UserId[] $managerIds */
    public function __construct(
        public PropertyId $propertyId,
        public array $managerIds,
    ) {}
}
