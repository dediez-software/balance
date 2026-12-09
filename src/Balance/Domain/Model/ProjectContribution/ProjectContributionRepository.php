<?php

declare(strict_types=1);

namespace App\Balance\Domain\Model\ProjectContribution;

use App\Balance\Domain\Model\CreditPurchase\CreditPurchaseId;
use App\Balance\Domain\Model\Project\ProjectId;
use App\Payments\Domain\Model\Payment\PaymentId;
use App\Security\Domain\Model\Account\AccountId;

interface ProjectContributionRepository
{
    public function add(ProjectContribution $projectContribution): void;

    public function find(ProjectContributionId $projectContributionId): ?ProjectContribution;

    public function findOneByPaymentId(PaymentId $paymentId): ?ProjectContribution;

    /** @return array<ProjectContribution> */
    public function findByFilter(ProjectContributionFilter $filter): array;

    public function totalResultsByFilter(ProjectContributionFilter $filter): int;

    public function committedTonnes(AccountId $creditAccountId, ProjectId $projectId, \DateTimeImmutable $now): float;

    /** @return array<string, float> */
    public function committedTonnesByAccount(AccountId $creditAccountId, \DateTimeImmutable $now): array;

    public function reservedTonnes(AccountId $creditAccountId, ProjectId $projectId, \DateTimeImmutable $now): float;

    public function unallocatedSharedTonnes(AccountId $creditAccountId, ProjectId $projectId, \DateTimeImmutable $now): float;

    public function committedTonnesForProject(ProjectId $projectId, \DateTimeImmutable $now): float;

    /** @return array<string, float> */
    public function allocatedTonnesByPurchase(AccountId $creditAccountId, ProjectId $projectId): array;

    /** @return array<string, float> */
    public function committedAllocatedTonnesByPurchase(
        AccountId $creditAccountId,
        ProjectId $projectId,
        \DateTimeImmutable $now,
    ): array;

    /** @return list<ProjectContribution> */
    public function underallocatedContributions(?AccountId $creditAccountId, ?ProjectId $projectId): array;

    /** @return list<ProjectContributionCreditAllocation> */
    public function findAllocationsByCreditPurchase(CreditPurchaseId $creditPurchaseId): array;

    /** @return array<string, list<ProjectContributionCreditAllocation>> */
    public function findAllocationsByAccount(AccountId $creditAccountId): array;

    public function hasLivePendingForOrigin(ProjectContributionOrigin $origin, string $originId, \DateTimeImmutable $now): bool;
}
