<?php

declare(strict_types=1);

namespace App\Tests\Unit\Assistant\Domain\Model\UsageEntry;

use App\Assistant\Domain\Model\UsageEntry\UsageEntryRepository;
use App\Assistant\Infrastructure\Persistence\InMemory\Repository\InMemoryUsageEntryRepository;

class InMemoryUsageEntryRepositoryTest extends UsageEntryRepositoryTest
{
    protected function createSUT(): UsageEntryRepository
    {
        return new InMemoryUsageEntryRepository();
    }
}
