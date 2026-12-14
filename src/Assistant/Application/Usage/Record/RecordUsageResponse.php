<?php

declare(strict_types=1);

namespace App\Assistant\Application\Usage\Record;

use App\Assistant\Domain\Model\UsageEntry\UsageEntryId;
use App\Shared\Application\CommandBus\CommandResponse;

class RecordUsageResponse implements CommandResponse
{
    public function __construct(public ?UsageEntryId $usageEntryId) {}
}
