<?php

declare(strict_types=1);

namespace App\Tests\Unit\Assistant\Application\Usage;

use App\Assistant\Application\Usage\Record\RecordUsageRequest;
use App\Assistant\Domain\Model\AssistantUsage;
use App\Assistant\Domain\Model\UsageEntry\UsageSource;
use App\Security\Application\UnauthorizedActionException;
use App\Tests\Unit\Assistant\Application\AssistantServiceFixtures;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use PHPUnit\Framework\TestCase;

class RecordUsageServiceTest extends TestCase
{
    use AssistantServiceFixtures;

    protected function setUp(): void
    {
        $this->setUpAssistant();
    }

    public function testRecordsTheUsageOfTheUser(): void
    {
        $admin = UserMother::adminUser();
        $usage = new AssistantUsage('in-memory', 100, 20, 5, 6, '0.250000', 10);

        $response = $this->recordUsageService()(new RecordUsageRequest(UsageSource::Execution, 'source-id', $usage), $admin);

        $entries = $this->usageEntries->all();
        $this->assertCount(1, $entries);
        $this->assertSame($entries[0]->id(), $response->usageEntryId);
        $this->assertTrue($entries[0]->userId()->equals($admin->id()));
        $this->assertSame(UsageSource::Execution, $entries[0]->source());
        $this->assertSame('source-id', $entries[0]->sourceId());
        $this->assertSame($usage, $entries[0]->usage());
        $this->assertEquals($this->clock->now(), $entries[0]->occurredAt());
    }

    public function testIgnoresAnEmptyUsage(): void
    {
        $response = $this->recordUsageService()(new RecordUsageRequest(UsageSource::Answer, 'source-id', AssistantUsage::none()), UserMother::adminUser());

        $this->assertNull($response->usageEntryId);
        $this->assertSame([], $this->usageEntries->all());
    }

    public function testAnOwnerIsDenied(): void
    {
        $this->expectException(UnauthorizedActionException::class);

        $this->recordUsageService()(new RecordUsageRequest(UsageSource::Answer, 'source-id', AssistantUsage::none()), UserMother::ownerUser());
    }
}
