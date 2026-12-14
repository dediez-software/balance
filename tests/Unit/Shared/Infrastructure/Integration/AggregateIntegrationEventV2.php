<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Integration;

use App\Shared\Application\Integration\IntegrationEvent;

final readonly class AggregateIntegrationEventV2 implements IntegrationEvent
{
    /** @param array<string, mixed> $payload */
    public function __construct(
        public string $aggregateId,
        public array $payload,
        public ?string $accountRef = null,
    ) {}

    public static function type(): string
    {
        return 'test.aggregate.changed';
    }

    public static function version(): int
    {
        return 2;
    }

    public function aggregateId(): string
    {
        return $this->aggregateId;
    }

    public function accountRef(): ?string
    {
        return $this->accountRef;
    }

    public function payload(): array
    {
        return $this->payload;
    }
}
