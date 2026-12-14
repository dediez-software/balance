<?php

declare(strict_types=1);

namespace App\Tests\Unit\Assistant\Infrastructure\Persistence\Doctrine\Repository;

use App\Assistant\Domain\Model\Conversation\Conversation;
use App\Assistant\Domain\Model\UsageEntry\UsageEntry;
use App\Assistant\Domain\Model\UsageEntry\UsageEntryRepository;
use App\Assistant\Domain\Model\UsageEntry\UsageSource;
use App\Assistant\Infrastructure\Persistence\Doctrine\Repository\DoctrineUsageEntryRepository;
use App\Tests\Unit\Assistant\Domain\Model\Conversation\ConversationMother;
use App\Tests\Unit\Assistant\Domain\Model\UsageEntry\UsageEntryMother;
use App\Tests\Unit\Assistant\Domain\Model\UsageEntry\UsageEntryRepositoryTest;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use Doctrine\ORM\EntityManagerInterface;

class DoctrineUsageEntryRepositoryTest extends UsageEntryRepositoryTest
{
    public function testTheStoredEntryMatchesTheMapping(): void
    {
        $entry = UsageEntryMother::answer(UserMother::adminUser()->id(), '1.250000');
        $this->createSUT()->add($entry);

        $stored = $this->manager()->find(UsageEntry::class, $entry->id());

        $this->assertNotNull($stored);
        $this->assertNotSame($entry, $stored);
        $this->assertSame((string) $entry->userId(), (string) $stored->userId());
        $this->assertSame(UsageSource::Answer, $stored->source());
        $this->assertSame($entry->sourceId(), $stored->sourceId());
        $this->assertEquals($entry->occurredAt(), $stored->occurredAt());
        $this->assertSame($entry->usage()->toPayload(), $stored->usage()->toPayload());
    }

    public function testAddingAnEntryDoesNotFlushTheRestOfTheUnitOfWork(): void
    {
        $userId = UserMother::adminUser()->id();
        $conversation = ConversationMother::startedBy($userId);
        $this->manager()->persist($conversation);

        $this->createSUT()->add(UsageEntryMother::answer($userId));
        $this->manager()->clear();

        $this->assertNull($this->manager()->find(Conversation::class, $conversation->id()));
    }

    protected function createSUT(): UsageEntryRepository
    {
        return new DoctrineUsageEntryRepository($this->manager());
    }

    private function manager(): EntityManagerInterface
    {
        return $this->getContainer()->get(EntityManagerInterface::class);
    }
}
