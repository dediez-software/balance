<?php

declare(strict_types=1);

namespace App\Security\Application\User\Synchronize;

enum SynchronizeUserOutcome: string
{
    case Applied = 'applied';

    case Ignored = 'ignored';

    case Conflict = 'conflict';
}
