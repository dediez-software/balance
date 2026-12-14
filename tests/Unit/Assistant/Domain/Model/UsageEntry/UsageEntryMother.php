<?php

declare(strict_types=1);

namespace App\Tests\Unit\Assistant\Domain\Model\UsageEntry;

use App\Assistant\Domain\Model\AssistantUsage;
use App\Assistant\Domain\Model\Conversation\MessageId;
use App\Assistant\Domain\Model\UsageEntry\UsageEntry;
use App\Assistant\Domain\Model\UsageEntry\UsageEntryId;
use App\Assistant\Domain\Model\UsageEntry\UsageSource;
use App\Security\Domain\Model\User\UserId;

class UsageEntryMother
{
    public static function answer(UserId $userId, string $cost = '0.000200', ?\DateTimeImmutable $occurredAt = null, ?string $sourceId = null, string $model = 'in-memory'): UsageEntry
    {
        return self::ofSource(UsageSource::Answer, $userId, new AssistantUsage($model, 100, 20, 0, 0, $cost, 10), $occurredAt, $sourceId);
    }

    public static function execution(UserId $userId, AssistantUsage $usage, ?\DateTimeImmutable $occurredAt = null, ?string $sourceId = null): UsageEntry
    {
        return self::ofSource(UsageSource::Execution, $userId, $usage, $occurredAt, $sourceId);
    }

    private static function ofSource(UsageSource $source, UserId $userId, AssistantUsage $usage, ?\DateTimeImmutable $occurredAt, ?string $sourceId): UsageEntry
    {
        return new UsageEntry(
            UsageEntryId::generate(),
            $userId,
            $source,
            $sourceId ?? (string) MessageId::generate(),
            $usage,
            $occurredAt ?? new \DateTimeImmutable('2026-11-11 10:00:00'),
        );
    }
}
