<?php

declare(strict_types=1);

namespace App\Assistant\Domain\Model\UsageEntry;

use App\Assistant\Domain\Model\AssistantUsageRow;
use App\Security\Domain\Model\User\UserId;

interface UsageEntryRepository
{
    public function add(UsageEntry $entry): void;

    public function costOfUserSince(UserId $userId, \DateTimeImmutable $since): string;

    /** @return list<AssistantUsageRow> */
    public function usageRowsBetween(?\DateTimeImmutable $from, ?\DateTimeImmutable $to): array;
}
