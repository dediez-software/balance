<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Integration;

use App\Shared\Application\Integration\IncomingIntegrationContext;
use App\Shared\Application\Integration\ReceivedIntegrationEvent;
use Symfony\Contracts\Service\ResetInterface;

class IntegrationContext implements IncomingIntegrationContext, ResetInterface
{
    private ?ReceivedIntegrationEvent $current = null;

    public function enter(ReceivedIntegrationEvent $event): void
    {
        $this->current = $event;
    }

    public function leave(): void
    {
        $this->current = null;
    }

    public function current(): ?ReceivedIntegrationEvent
    {
        return $this->current;
    }

    public function isProcessing(): bool
    {
        return null !== $this->current;
    }

    public function reset(): void
    {
        $this->leave();
    }
}
