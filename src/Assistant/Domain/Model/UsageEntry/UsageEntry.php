<?php

declare(strict_types=1);

namespace App\Assistant\Domain\Model\UsageEntry;

use App\Assistant\Domain\Model\AssistantUsage;
use App\Security\Domain\Model\User\UserId;

class UsageEntry
{
    public function __construct(
        private UsageEntryId $id,
        private UserId $userId,
        private UsageSource $source,
        private string $sourceId,
        private AssistantUsage $usage,
        private \DateTimeImmutable $occurredAt,
    ) {}

    public function id(): UsageEntryId
    {
        return $this->id;
    }

    public function userId(): UserId
    {
        return $this->userId;
    }

    public function source(): UsageSource
    {
        return $this->source;
    }

    public function sourceId(): string
    {
        return $this->sourceId;
    }

    public function usage(): AssistantUsage
    {
        return $this->usage;
    }

    public function occurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
