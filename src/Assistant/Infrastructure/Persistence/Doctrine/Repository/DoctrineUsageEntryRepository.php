<?php

declare(strict_types=1);

namespace App\Assistant\Infrastructure\Persistence\Doctrine\Repository;

use App\Assistant\Domain\Model\AssistantUsage;
use App\Assistant\Domain\Model\AssistantUsageRowBuilder;
use App\Assistant\Domain\Model\UsageEntry\UsageEntry;
use App\Assistant\Domain\Model\UsageEntry\UsageEntryRepository;
use App\Security\Domain\Model\User\UserId;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\When;

#[AsAlias(id: 'repository.assistant_usage_entry', public: true)]
#[When(env: 'dev')]
#[When(env: 'prod')]
class DoctrineUsageEntryRepository implements UsageEntryRepository
{
    public function __construct(private readonly EntityManagerInterface $manager) {}

    public function add(UsageEntry $entry): void
    {
        $usage = $entry->usage();

        $this->manager->getConnection()->insert('assistant_usage_entry', [
            'id' => (string) $entry->id(),
            'user_id' => (string) $entry->userId(),
            'source' => $entry->source()->value,
            'source_id' => $entry->sourceId(),
            'occurred_at' => $entry->occurredAt(),
            'model' => $usage->model(),
            'input_tokens' => $usage->inputTokens(),
            'output_tokens' => $usage->outputTokens(),
            'cache_read_tokens' => $usage->cacheReadTokens(),
            'cache_creation_tokens' => $usage->cacheCreationTokens(),
            'cost_usd' => $usage->costUsd(),
            'duration_ms' => $usage->durationMs(),
        ], ['occurred_at' => Types::DATETIME_IMMUTABLE]);
    }

    public function costOfUserSince(UserId $userId, \DateTimeImmutable $since): string
    {
        $cost = $this->manager->createQueryBuilder()
            ->select('COALESCE(SUM(e.usage.costUsd), 0)')
            ->from(UsageEntry::class, 'e')
            ->andWhere('e.userId = :userId')
            ->andWhere('e.occurredAt >= :since')
            ->setParameter('userId', $userId)
            ->setParameter('since', $since)
            ->getQuery()
            ->getSingleScalarResult()
        ;

        return AssistantUsage::formatCost(is_numeric($cost) ? (float) $cost : 0.0);
    }

    public function usageRowsBetween(?\DateTimeImmutable $from, ?\DateTimeImmutable $to): array
    {
        $qb = $this->manager->createQueryBuilder()
            ->select('e.sourceId AS sourceId', 'e.occurredAt AS occurredAt', 'e.userId AS userId', 'e.usage.model AS model', 'e.usage.inputTokens AS inputTokens', 'e.usage.outputTokens AS outputTokens', 'e.usage.costUsd AS costUsd')
            ->from(UsageEntry::class, 'e')
        ;

        if ($from instanceof \DateTimeImmutable) {
            $qb->andWhere('e.occurredAt >= :from')->setParameter('from', $from);
        }

        if ($to instanceof \DateTimeImmutable) {
            $qb->andWhere('e.occurredAt < :to')->setParameter('to', $to);
        }

        /** @var list<array{sourceId: string, occurredAt: \DateTimeImmutable, userId: UserId, model: ?string, inputTokens: int, outputTokens: int, costUsd: numeric-string}> $rows */
        $rows = $qb->getQuery()->getResult(AbstractQuery::HYDRATE_ARRAY);

        $builder = new AssistantUsageRowBuilder();

        foreach ($rows as $row) {
            $builder->add($row['sourceId'], $row['occurredAt'], $row['userId'], $row['model'], (int) $row['inputTokens'], (int) $row['outputTokens'], (string) $row['costUsd']);
        }

        return $builder->rows();
    }
}
