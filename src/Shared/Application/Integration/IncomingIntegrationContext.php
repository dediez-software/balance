<?php

declare(strict_types=1);

namespace App\Shared\Application\Integration;

interface IncomingIntegrationContext
{
    public function isProcessing(): bool;
}
