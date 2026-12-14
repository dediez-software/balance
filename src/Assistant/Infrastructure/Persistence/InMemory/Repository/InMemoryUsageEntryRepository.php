<?php

declare(strict_types=1);

namespace App\Assistant\Infrastructure\Persistence\InMemory\Repository;

use App\Assistant\Domain\Model\AssistantUsage;
use App\Assistant\Domain\Model\AssistantUsageRowBuilder;
use App\Assistant\Domain\Model\UsageEntry\UsageEntry;
use App\Assistant\Domain\Model\UsageEntry\UsageEntryRepository;
use App\Security\Domain\Model\User\UserId;
use Symfony\Component\DependencyInjection\Attribute\When;

#[When(env: 'test')]
class InMemoryUsageEntryRepository implements UsageEntryRepository
{
    /** @param array<string, UsageEntry> $entries */
    public function __construct(private array $entries = []) {}

    public function add(UsageEntry $entry): void
    {
        $this->entries[(string) $entry->id()] = $entry;
    }

    public function costOfUserSince(UserId $userId, \DateTimeImmutable $since): string
    {
        $cost = 0.0;

        foreach ($this->entries as $entry) {
            if ($entry->userId()->equals($userId) && $entry->occurredAt() >= $since) {
                $cost += (float) $entry->usage()->costUsd();
            }
        }

        return AssistantUsage::formatCost($cost);
    }

    public function usageRowsBetween(?\DateTimeImmutable $from, ?\DateTimeImmutable $to): array
    {
        $builder = new AssistantUsageRowBuilder();

        foreach ($this->entries as $entry) {
            if (($from instanceof \DateTimeImmutable && $entry->occurredAt() < $from) || ($to instanceof \DateTimeImmutable && $entry->occurredAt() >= $to)) {
                continue;
            }

            $usage = $entry->usage();
            $builder->add($entry->sourceId(), $entry->occurredAt(), $entry->userId(), $usage->model(), $usage->inputTokens(), $usage->outputTokens(), $usage->costUsd());
        }

        return $builder->rows();
    }

    /** @return list<UsageEntry> */
    public function all(): array
    {
        return array_values($this->entries);
    }

    public function clear(): void
    {
        $this->entries = [];
    }
}
