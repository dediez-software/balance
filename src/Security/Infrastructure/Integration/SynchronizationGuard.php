<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Integration;

use App\Shared\Application\Integration\AccountSynchronizationSettings;
use App\Shared\Application\Integration\ReceivedIntegrationEvent;
use App\Shared\Infrastructure\Integration\IntegrationSettings;
use Psr\Log\LoggerInterface;

class SynchronizationGuard
{
    public function __construct(
        private readonly AccountSynchronizationSettings $synchronizationSettings,
        private readonly IntegrationSettings $integrationSettings,
        private readonly LoggerInterface $logger,
    ) {}

    public function isReplica(): bool
    {
        return $this->synchronizationSettings->mode()->isReplica();
    }

    public function acceptsSource(ReceivedIntegrationEvent $event): bool
    {
        if ($event->source === $this->synchronizationSettings->source()) {
            return true;
        }

        $this->logger->warning('Synchronization event from an unexpected source ignored', [
            'id' => $event->id,
            'type' => $event->type,
            'source' => $event->source,
            'expectedSource' => $this->synchronizationSettings->source(),
        ]);

        return false;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function entryFor(ReceivedIntegrationEvent $event): ?array
    {
        foreach ($event->array('platforms') as $entry) {
            if (is_array($entry) && ($entry['platform'] ?? null) === $this->integrationSettings->platform) {
                return $entry;
            }
        }

        return null;
    }

    public function includesThisPlatform(ReceivedIntegrationEvent $event): bool
    {
        $platforms = $event->array('platforms');

        return [] === $platforms || in_array($this->integrationSettings->platform, $platforms, true);
    }
}
