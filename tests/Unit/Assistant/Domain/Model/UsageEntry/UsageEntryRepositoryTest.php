<?php

declare(strict_types=1);

namespace App\Tests\Unit\Assistant\Domain\Model\UsageEntry;

use App\Assistant\Domain\Model\AssistantUsage;
use App\Assistant\Domain\Model\Conversation\MessageId;
use App\Assistant\Domain\Model\UsageEntry\UsageEntryRepository;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

abstract class UsageEntryRepositoryTest extends KernelTestCase
{
    public function testSumsTheCostOfAUserSinceADate(): void
    {
        $repository = $this->createSUT();
        $userId = UserMother::adminUser()->id();
        $repository->add(UsageEntryMother::answer($userId, '1.250000', new \DateTimeImmutable('2026-11-11 00:00:00')));
        $repository->add(UsageEntryMother::execution($userId, new AssistantUsage('in-memory', 10, 10, 0, 0, '0.500000', 10), new \DateTimeImmutable('2026-11-11 08:00:00')));
        $repository->add(UsageEntryMother::answer($userId, '3.000000', new \DateTimeImmutable('2026-11-10 23:59:59')));
        $repository->add(UsageEntryMother::answer(UserMother::superAdminUser()->id(), '2.000000', new \DateTimeImmutable('2026-11-11 08:00:00')));

        $this->assertSame('1.750000', $repository->costOfUserSince($userId, new \DateTimeImmutable('2026-11-11 00:00:00')));
        $this->assertSame('0.000000', $repository->costOfUserSince($userId, new \DateTimeImmutable('2026-11-12 00:00:00')));
    }

    public function testTheRoundsOfTheSameSourceCountAsOneMessage(): void
    {
        $repository = $this->createSUT();
        $userId = UserMother::adminUser()->id();
        $sourceId = (string) MessageId::generate();
        $repository->add(UsageEntryMother::answer($userId, '1.000000', new \DateTimeImmutable('2026-11-11 08:00:00'), $sourceId));
        $repository->add(UsageEntryMother::answer($userId, '0.500000', new \DateTimeImmutable('2026-11-11 08:01:00'), $sourceId));

        $rows = $repository->usageRowsBetween(null, null);

        $this->assertCount(1, $rows);
        $this->assertSame(1, $rows[0]->messages);
        $this->assertSame(200, $rows[0]->inputTokens);
        $this->assertSame(40, $rows[0]->outputTokens);
        $this->assertSame('1.500000', $rows[0]->costUsd);
    }

    public function testGroupsTheUsageByDayUserAndModel(): void
    {
        $repository = $this->createSUT();
        $userId = UserMother::adminUser()->id();
        $repository->add(UsageEntryMother::answer($userId, '1.000000', new \DateTimeImmutable('2026-11-11 08:00:00')));
        $repository->add(UsageEntryMother::answer($userId, '0.500000', new \DateTimeImmutable('2026-11-11 18:00:00')));
        $repository->add(UsageEntryMother::answer($userId, '0.250000', new \DateTimeImmutable('2026-11-11 18:00:00'), model: 'other-model'));
        $repository->add(UsageEntryMother::answer(UserMother::superAdminUser()->id(), '4.000000', new \DateTimeImmutable('2026-11-11 09:00:00')));
        $repository->add(UsageEntryMother::answer($userId, '2.000000', new \DateTimeImmutable('2026-11-10 09:00:00')));
        $repository->add(UsageEntryMother::answer($userId, '8.000000', new \DateTimeImmutable('2026-11-12 00:00:00')));

        $rows = $repository->usageRowsBetween(new \DateTimeImmutable('2026-11-11 00:00:00'), new \DateTimeImmutable('2026-11-12 00:00:00'));

        $this->assertCount(3, $rows);

        $row = array_values(array_filter($rows, static fn($row): bool => 'in-memory' === $row->model && (string) $row->userId === (string) $userId))[0];
        $this->assertSame('2026-11-11', $row->day->format('Y-m-d'));
        $this->assertSame(2, $row->messages);
        $this->assertSame('1.500000', $row->costUsd);
        $this->assertCount(5, $repository->usageRowsBetween(null, null));
    }

    abstract protected function createSUT(): UsageEntryRepository;
}
