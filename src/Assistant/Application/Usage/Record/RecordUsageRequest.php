<?php

declare(strict_types=1);

namespace App\Assistant\Application\Usage\Record;

use App\Assistant\Domain\Model\AssistantUsage;
use App\Assistant\Domain\Model\UsageEntry\UsageSource;
use App\Shared\Application\CommandBus\Command;

class RecordUsageRequest implements Command
{
    public function __construct(
        public UsageSource $source,
        public string $sourceId,
        public AssistantUsage $usage,
    ) {}
}
