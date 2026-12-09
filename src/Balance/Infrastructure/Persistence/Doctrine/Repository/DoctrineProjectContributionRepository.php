<?php

declare(strict_types=1);

namespace App\Balance\Infrastructure\Persistence\Doctrine\Repository;

use App\Balance\Domain\Model\CreditPurchase\CreditPurchaseId;
use App\Balance\Domain\Model\Project\ProjectId;
use App\Balance\Domain\Model\ProjectContribution\ProjectContribution;
use App\Balance\Domain\Model\ProjectContribution\ProjectContributionCreditAllocation;
use App\Balance\Domain\Model\ProjectContribution\ProjectContributionFilter;
use App\Balance\Domain\Model\ProjectContribution\ProjectContributionFunding;
use App\Balance\Domain\Model\ProjectContribution\ProjectContributionId;
use App\Balance\Domain\Model\ProjectContribution\ProjectContributionOrigin;
use App\Balance\Domain\Model\ProjectContribution\ProjectContributionRepository;
use App\Balance\Domain\Model\ProjectContribution\ProjectContributionScope;
use App\Balance\Domain\Model\ProjectContribution\ProjectContributionStatus;
use App\Payments\Domain\Model\Payment\PaymentId;
use App\Security\Domain\Model\Account\AccountId;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\When;

#[AsAlias(id: 'repository.project_contribution', public: true)]
#[When(env: 'dev')]
#[When(env: 'prod')]
class DoctrineProjectContributionRepository implements ProjectContributionRepository
{
    public function __construct(private EntityManagerInterface $manager) {}

    public function add(ProjectContribution $projectContribution): void
    {
        $this->manager->persist($projectContribution);
        $this->manager->flush();
    }

    public function find(ProjectContributionId $projectContributionId): ?ProjectContribution
    {
        $qb = $this->createQueryBuilderFromFilter(new ProjectContributionFilter());

        return $qb
            ->andWhere($qb->expr()->eq('pc.id', ':id'))
            ->setParameter('id', (string) $projectContributionId)
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }

    public function findOneByPaymentId(PaymentId $paymentId): ?ProjectContribution
    {
        $qb = $this->createQueryBuilderFromFilter(new ProjectContributionFilter());

        return $qb
            ->andWhere($qb->expr()->eq('pc.paymentId', ':paymentId'))
            ->setParameter('paymentId', (string) $paymentId)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }

    private function createQueryBuilderFromFilter(ProjectContributionFilter $filter): QueryBuilder
    {
        $qb = $this->manager->createQueryBuilder();

        $qb->select('pc')
            ->from(ProjectContribution::class, 'pc')
        ;

        if (null !== $filter->accountId) {
            $qb
                ->andWhere($qb->expr()->eq('pc.accountId', ':accountId'))
                ->setParameter('accountId', (string) $filter->accountId)
            ;
        }

        if (null !== $filter->creditAccountId) {
            $qb
                ->andWhere($qb->expr()->eq('pc.creditAccountId', ':creditAccountId'))
                ->setParameter('creditAccountId', (string) $filter->creditAccountId)
            ;
        }

        if (null !== $filter->projectId) {
            $qb
                ->andWhere($qb->expr()->eq('pc.projectId', ':projectId'))
                ->setParameter('projectId', (string) $filter->projectId)
            ;
        }

        if (null !== $filter->status) {
            $qb
                ->andWhere($qb->expr()->eq('pc.status', ':status'))
                ->setParameter('status', $filter->status->value)
            ;
        }

        if (null !== $filter->origin) {
            $qb
                ->andWhere($qb->expr()->eq('pc.origin', ':origin'))
                ->setParameter('origin', $filter->origin->value)
            ;
        }

        if (null !== $filter->funding) {
            $qb
                ->andWhere($qb->expr()->eq('pc.funding', ':funding'))
                ->setParameter('funding', $filter->funding->value)
            ;
        }

        if (null !== $filter->originId) {
            $qb
                ->andWhere($qb->expr()->eq('pc.originId', ':originId'))
                ->setParameter('originId', $filter->originId)
            ;
        }

        if (null !== $filter->originIds) {
            if ([] === $filter->originIds) {
                $qb->andWhere('1 = 0');
            } else {
                $qb
                    ->andWhere($qb->expr()->in('pc.originId', ':originIds'))
                    ->setParameter('originIds', $filter->originIds)
                ;
            }
        }

        if (null !== $filter->paymentId) {
            $qb
                ->andWhere($qb->expr()->eq('pc.paymentId', ':paymentId'))
                ->setParameter('paymentId', (string) $filter->paymentId)
            ;
        }

        if ($filter->scope instanceof ProjectContributionScope) {
            $this->applyScope($qb, $filter->scope);
        }

        if ($filter->from instanceof \DateTimeImmutable) {
            $qb
                ->andWhere($qb->expr()->gte('pc.registeredAt', ':from'))
                ->setParameter('from', $filter->from)
            ;
        }

        if ($filter->to instanceof \DateTimeImmutable) {
            $qb
                ->andWhere($qb->expr()->lte('pc.registeredAt', ':to'))
                ->setParameter('to', $filter->to)
            ;
        }

        if ($filter->expiresBefore instanceof \DateTimeImmutable) {
            $qb
                ->andWhere($qb->expr()->lte('pc.expiresAt', ':expiresBefore'))
                ->setParameter('expiresBefore', $filter->expiresBefore)
            ;
        }

        $way = 'ASC' === $filter->orderWay ? 'ASC' : 'DESC';

        match ($filter->orderBy) {
            'registeredAt' => $qb->orderBy('pc.registeredAt', $way),
            'totalAmount' => $qb->orderBy('pc.totalAmount', $way),
            'paidAt' => $qb->orderBy('pc.paidAt', $way),
            default => $qb->orderBy('pc.registeredAt', $way),
        };

        $qb->addOrderBy('pc.id', 'ASC');

        return $qb;
    }

    private function applyScope(QueryBuilder $qb, ProjectContributionScope $scope): void
    {
        if ($scope->isEmpty()) {
            $qb->andWhere('1 = 0');

            return;
        }

        $expr = $qb->expr()->orX();

        if ([] !== $scope->accountIds) {
            $expr->add($qb->expr()->in('pc.accountId', ':scopeAccountIds'));
            $qb->setParameter('scopeAccountIds', array_map(static fn(AccountId $accountId): string => (string) $accountId, $scope->accountIds));
        }

        if ([] !== $scope->propertyAccountIds) {
            $expr->add($qb->expr()->andX(
                $qb->expr()->in('pc.accountId', ':scopePropertyAccountIds'),
                $qb->expr()->in('pc.origin', ':scopePropertyOrigins'),
            ));
            $qb
                ->setParameter('scopePropertyAccountIds', array_map(static fn(AccountId $accountId): string => (string) $accountId, $scope->propertyAccountIds))
                ->setParameter('scopePropertyOrigins', array_map(static fn(ProjectContributionOrigin $origin): string => $origin->value, ProjectContributionScope::PROPERTY_ORIGINS))
            ;
        }

        if ([] !== $scope->propertyIds) {
            $expr->add($qb->expr()->andX(
                $qb->expr()->eq('pc.origin', ':scopePropertyOrigin'),
                $qb->expr()->in('pc.originId', ':scopePropertyIds'),
            ));
            $qb
                ->setParameter('scopePropertyOrigin', ProjectContributionOrigin::Property->value)
                ->setParameter('scopePropertyIds', $scope->propertyIds)
            ;
        }

        if ([] !== $scope->propertyTripCalculationIds) {
            $expr->add($qb->expr()->andX(
                $qb->expr()->eq('pc.origin', ':scopePropertyTripCalculationOrigin'),
                $qb->expr()->in('pc.originId', ':scopePropertyTripCalculationIds'),
            ));
            $qb
                ->setParameter('scopePropertyTripCalculationOrigin', ProjectContributionOrigin::PropertyTripCalculation->value)
                ->setParameter('scopePropertyTripCalculationIds', $scope->propertyTripCalculationIds)
            ;
        }

        $qb->andWhere($expr);
    }

    /** @return array<ProjectContribution> */
    public function findByFilter(ProjectContributionFilter $filter): array
    {
        $query = $this->createQueryBuilderFromFilter($filter)->getQuery();

        if ($filter->limit > 0) {
            $query
                ->setMaxResults($filter->limit)
                ->setFirstResult($filter->page * $filter->limit)
            ;
        }

        return $query->getResult();
    }

    public function totalResultsByFilter(ProjectContributionFilter $filter): int
    {
        $qb = $this->createQueryBuilderFromFilter($filter);

        return (int) $qb->select('COUNT(DISTINCT pc)')
            ->getQuery()
            ->getSingleScalarResult()
        ;
    }

    public function hasLivePendingForOrigin(ProjectContributionOrigin $origin, string $originId, \DateTimeImmutable $now): bool
    {
        $qb = $this->manager->createQueryBuilder();

        $count = $qb
            ->select('COUNT(pc.id)')
            ->from(ProjectContribution::class, 'pc')
            ->andWhere($qb->expr()->eq('pc.origin', ':origin'))
            ->andWhere($qb->expr()->eq('pc.originId', ':originId'))
            ->andWhere($qb->expr()->eq('pc.status', ':pending'))
            ->andWhere($qb->expr()->gt('pc.expiresAt', ':now'))
            ->setParameter('origin', $origin->value)
            ->setParameter('originId', $originId)
            ->setParameter('pending', ProjectContributionStatus::Pending->value)
            ->setParameter('now', $now)
            ->getQuery()
            ->getSingleScalarResult()
        ;

        return (int) $count > 0;
    }

    public function committedTonnes(AccountId $creditAccountId, ProjectId $projectId, \DateTimeImmutable $now): float
    {
        return $this->committedTonnesByAccount($creditAccountId, $now)[(string) $projectId] ?? 0.0;
    }

    /** @return array<string, float> */
    public function committedTonnesByAccount(AccountId $creditAccountId, \DateTimeImmutable $now): array
    {
        $qb = $this->manager->createQueryBuilder();

        $rows = $qb
            ->select('pc.projectId as projectId, SUM(pc.tonnes) as tonnes')
            ->from(ProjectContribution::class, 'pc')
            ->andWhere($qb->expr()->eq('pc.creditAccountId', ':creditAccountId'))
            ->andWhere($qb->expr()->neq('pc.funding', ':imported'))
            ->andWhere(
                $qb->expr()->orX(
                    $qb->expr()->eq('pc.status', ':paid'),
                    $qb->expr()->andX(
                        $qb->expr()->eq('pc.status', ':pending'),
                        $qb->expr()->gt('pc.expiresAt', ':now'),
                    ),
                ),
            )
            ->groupBy('pc.projectId')
            ->setParameter('creditAccountId', (string) $creditAccountId)
            ->setParameter('imported', ProjectContributionFunding::Imported->value)
            ->setParameter('paid', ProjectContributionStatus::Paid->value)
            ->setParameter('pending', ProjectContributionStatus::Pending->value)
            ->setParameter('now', $now)
            ->getQuery()
            ->getResult()
        ;

        $committed = [];

        foreach ($rows as $row) {
            $committed[(string) $row['projectId']] = (float) $row['tonnes'];
        }

        return $committed;
    }

    /** @return array<string, float> */
    public function allocatedTonnesByPurchase(AccountId $creditAccountId, ProjectId $projectId): array
    {
        $qb = $this->manager->createQueryBuilder();

        $rows = $qb
            ->select('a.creditPurchaseId as creditPurchaseId, SUM(a.tonnes) as tonnes')
            ->from(ProjectContributionCreditAllocation::class, 'a')
            ->innerJoin('a.projectContribution', 'pc')
            ->andWhere($qb->expr()->eq('pc.creditAccountId', ':creditAccountId'))
            ->andWhere($qb->expr()->eq('pc.projectId', ':projectId'))
            ->groupBy('a.creditPurchaseId')
            ->setParameter('creditAccountId', (string) $creditAccountId)
            ->setParameter('projectId', (string) $projectId)
            ->getQuery()
            ->getResult()
        ;

        $allocated = [];

        foreach ($rows as $row) {
            $allocated[(string) $row['creditPurchaseId']] = (float) $row['tonnes'];
        }

        return $allocated;
    }

    /** @return array<string, float> */
    public function committedAllocatedTonnesByPurchase(
        AccountId $creditAccountId,
        ProjectId $projectId,
        \DateTimeImmutable $now,
    ): array {
        $qb = $this->manager->createQueryBuilder();

        $rows = $qb
            ->select('a.creditPurchaseId as creditPurchaseId, SUM(a.tonnes) as tonnes')
            ->from(ProjectContributionCreditAllocation::class, 'a')
            ->innerJoin('a.projectContribution', 'pc')
            ->andWhere($qb->expr()->eq('pc.creditAccountId', ':creditAccountId'))
            ->andWhere($qb->expr()->eq('pc.projectId', ':projectId'))
            ->andWhere(
                $qb->expr()->orX(
                    $qb->expr()->eq('pc.status', ':paid'),
                    $qb->expr()->andX(
                        $qb->expr()->eq('pc.status', ':pending'),
                        $qb->expr()->gt('pc.expiresAt', ':now'),
                    ),
                ),
            )
            ->groupBy('a.creditPurchaseId')
            ->setParameter('creditAccountId', (string) $creditAccountId)
            ->setParameter('projectId', (string) $projectId)
            ->setParameter('paid', ProjectContributionStatus::Paid->value)
            ->setParameter('pending', ProjectContributionStatus::Pending->value)
            ->setParameter('now', $now)
            ->getQuery()
            ->getResult()
        ;

        $allocated = [];

        foreach ($rows as $row) {
            $allocated[(string) $row['creditPurchaseId']] = (float) $row['tonnes'];
        }

        return $allocated;
    }

    /** @return list<ProjectContribution> */
    public function underallocatedContributions(?AccountId $creditAccountId, ?ProjectId $projectId): array
    {
        $qb = $this->manager->createQueryBuilder();

        $qb
            ->select('pc')
            ->from(ProjectContribution::class, 'pc')
            ->leftJoin('pc.creditAllocations', 'a')
            ->andWhere($qb->expr()->eq('pc.status', ':status'))
            ->andWhere($qb->expr()->neq('pc.funding', ':imported'))
            ->groupBy('pc.id')
            ->having($qb->expr()->lt('COALESCE(SUM(a.tonnes), 0)', 'pc.tonnes - :tolerance'))
            ->orderBy('pc.paidAt', 'ASC')
            ->addOrderBy('pc.id', 'ASC')
            ->setParameter('status', ProjectContributionStatus::Paid->value)
            ->setParameter('imported', ProjectContributionFunding::Imported->value)
            ->setParameter('tolerance', ProjectContribution::TONNE_TOLERANCE)
        ;

        if ($creditAccountId instanceof AccountId) {
            $qb
                ->andWhere($qb->expr()->eq('pc.creditAccountId', ':creditAccountId'))
                ->setParameter('creditAccountId', (string) $creditAccountId)
            ;
        }

        if ($projectId instanceof ProjectId) {
            $qb
                ->andWhere($qb->expr()->eq('pc.projectId', ':projectId'))
                ->setParameter('projectId', (string) $projectId)
            ;
        }

        /** @var list<ProjectContribution> $contributions */
        $contributions = $qb->getQuery()->getResult();

        return $contributions;
    }

    /** @return list<ProjectContributionCreditAllocation> */
    public function findAllocationsByCreditPurchase(CreditPurchaseId $creditPurchaseId): array
    {
        $qb = $this->manager->createQueryBuilder();

        /** @var list<ProjectContributionCreditAllocation> $allocations */
        $allocations = $qb
            ->select('a', 'pc')
            ->from(ProjectContributionCreditAllocation::class, 'a')
            ->innerJoin('a.projectContribution', 'pc')
            ->andWhere($qb->expr()->eq('a.creditPurchaseId', ':creditPurchaseId'))
            ->orderBy('a.startTonnes', 'ASC')
            ->setParameter('creditPurchaseId', (string) $creditPurchaseId)
            ->getQuery()
            ->getResult()
        ;

        return $allocations;
    }

    /** @return array<string, list<ProjectContributionCreditAllocation>> */
    public function findAllocationsByAccount(AccountId $creditAccountId): array
    {
        $qb = $this->manager->createQueryBuilder();

        /** @var list<ProjectContributionCreditAllocation> $rows */
        $rows = $qb
            ->select('a', 'pc')
            ->from(ProjectContributionCreditAllocation::class, 'a')
            ->innerJoin('a.projectContribution', 'pc')
            ->andWhere($qb->expr()->eq('pc.creditAccountId', ':creditAccountId'))
            ->orderBy('a.startTonnes', 'ASC')
            ->setParameter('creditAccountId', (string) $creditAccountId)
            ->getQuery()
            ->getResult()
        ;

        $allocations = [];

        foreach ($rows as $allocation) {
            $allocations[(string) $allocation->creditPurchaseId()][] = $allocation;
        }

        return $allocations;
    }

    public function unallocatedSharedTonnes(AccountId $creditAccountId, ProjectId $projectId, \DateTimeImmutable $now): float
    {
        $contributionsQb = $this->sharedReservingQueryBuilder($creditAccountId, $projectId, $now);

        $committed = (float) $contributionsQb
            ->select('COALESCE(SUM(pc.tonnes), 0)')
            ->getQuery()
            ->getSingleScalarResult()
        ;

        $allocationsQb = $this->sharedReservingQueryBuilder($creditAccountId, $projectId, $now);

        $allocated = (float) $allocationsQb
            ->select('COALESCE(SUM(a.tonnes), 0)')
            ->innerJoin('pc.creditAllocations', 'a')
            ->getQuery()
            ->getSingleScalarResult()
        ;

        return max(0.0, $committed - $allocated);
    }

    private function sharedReservingQueryBuilder(AccountId $creditAccountId, ProjectId $projectId, \DateTimeImmutable $now): QueryBuilder
    {
        $qb = $this->manager->createQueryBuilder();

        return $qb
            ->from(ProjectContribution::class, 'pc')
            ->andWhere($qb->expr()->eq('pc.creditAccountId', ':creditAccountId'))
            ->andWhere($qb->expr()->neq('pc.accountId', ':creditAccountId'))
            ->andWhere($qb->expr()->eq('pc.projectId', ':projectId'))
            ->andWhere($qb->expr()->neq('pc.funding', ':imported'))
            ->andWhere(
                $qb->expr()->orX(
                    $qb->expr()->eq('pc.status', ':paid'),
                    $qb->expr()->andX(
                        $qb->expr()->eq('pc.status', ':pending'),
                        $qb->expr()->gt('pc.expiresAt', ':now'),
                    ),
                ),
            )
            ->setParameter('creditAccountId', (string) $creditAccountId)
            ->setParameter('projectId', (string) $projectId)
            ->setParameter('imported', ProjectContributionFunding::Imported->value)
            ->setParameter('paid', ProjectContributionStatus::Paid->value)
            ->setParameter('pending', ProjectContributionStatus::Pending->value)
            ->setParameter('now', $now)
        ;
    }

    public function committedTonnesForProject(ProjectId $projectId, \DateTimeImmutable $now): float
    {
        $qb = $this->manager->createQueryBuilder();

        return (float) $qb
            ->select('COALESCE(SUM(pc.tonnes), 0)')
            ->from(ProjectContribution::class, 'pc')
            ->andWhere($qb->expr()->eq('pc.projectId', ':projectId'))
            ->andWhere($qb->expr()->neq('pc.funding', ':imported'))
            ->andWhere(
                $qb->expr()->orX(
                    $qb->expr()->eq('pc.status', ':paid'),
                    $qb->expr()->andX(
                        $qb->expr()->eq('pc.status', ':pending'),
                        $qb->expr()->gt('pc.expiresAt', ':now'),
                    ),
                ),
            )
            ->setParameter('projectId', (string) $projectId)
            ->setParameter('imported', ProjectContributionFunding::Imported->value)
            ->setParameter('paid', ProjectContributionStatus::Paid->value)
            ->setParameter('pending', ProjectContributionStatus::Pending->value)
            ->setParameter('now', $now)
            ->getQuery()
            ->getSingleScalarResult()
        ;
    }

    public function reservedTonnes(AccountId $creditAccountId, ProjectId $projectId, \DateTimeImmutable $now): float
    {
        $qb = $this->manager->createQueryBuilder();

        return (float) $qb
            ->select('COALESCE(SUM(pc.tonnes), 0)')
            ->from(ProjectContribution::class, 'pc')
            ->andWhere($qb->expr()->eq('pc.creditAccountId', ':creditAccountId'))
            ->andWhere($qb->expr()->eq('pc.projectId', ':projectId'))
            ->andWhere($qb->expr()->eq('pc.status', ':pending'))
            ->andWhere($qb->expr()->gt('pc.expiresAt', ':now'))
            ->setParameter('creditAccountId', (string) $creditAccountId)
            ->setParameter('projectId', (string) $projectId)
            ->setParameter('pending', ProjectContributionStatus::Pending->value)
            ->setParameter('now', $now)
            ->getQuery()
            ->getSingleScalarResult()
        ;
    }
}
