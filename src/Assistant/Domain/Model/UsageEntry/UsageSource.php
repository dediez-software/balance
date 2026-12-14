<?php

declare(strict_types=1);

namespace App\Assistant\Domain\Model\UsageEntry;

enum UsageSource: string
{
    case Answer = 'answer';
    case Execution = 'execution';
}
