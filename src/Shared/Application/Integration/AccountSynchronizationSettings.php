<?php

declare(strict_types=1);

namespace App\Shared\Application\Integration;

interface AccountSynchronizationSettings
{
    public function mode(): AccountSynchronizationMode;

    public function source(): string;
}
