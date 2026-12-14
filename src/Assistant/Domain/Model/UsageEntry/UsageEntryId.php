<?php

declare(strict_types=1);

namespace App\Assistant\Domain\Model\UsageEntry;

use App\Shared\Domain\Model\AggregateRootId;
use App\Shared\Domain\Model\AggregateRootIdTrait;

class UsageEntryId implements AggregateRootId
{
    use AggregateRootIdTrait;
}
