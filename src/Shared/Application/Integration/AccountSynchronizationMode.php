<?php

declare(strict_types=1);

namespace App\Shared\Application\Integration;

enum AccountSynchronizationMode: string
{
    case Disabled = 'disabled';

    case Source = 'source';

    case Replica = 'replica';

    public function isReplica(): bool
    {
        return self::Replica === $this;
    }
}
