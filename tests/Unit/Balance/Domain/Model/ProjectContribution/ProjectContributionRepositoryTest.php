<?php

declare(strict_types=1);

namespace App\Tests\Unit\Balance\Domain\Model\ProjectContribution;

use App\Balance\Domain\Model\CreditPurchase\CreditPurchaseId;
use App\Balance\Domain\Model\Project\ProjectId;
use App\Balance\Domain\Model\ProjectContribution\AllocatedCreditLine;
use App\Balance\Domain\Model\ProjectContribution\ProjectContribution;
use App\Balance\Domain\Model\ProjectContribution\ProjectContributionFilter;
use App\Balance\Domain\Model\ProjectContribution\ProjectContributionId;
use App\Balance\Domain\Model\ProjectContribution\ProjectContributionOrigin;
use App\Balance\Domain\Model\ProjectContribution\ProjectContributionRepository;
use App\Balance\Domain\Model\ProjectContribution\ProjectContributionScope;
use App\Balance\Domain\Model\ProjectContribution\ProjectContributionStatus;
use App\Payments\Domain\Model\Payment\PaymentId;
use App\Security\Domain\Model\Account\AccountId;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

abstract class ProjectContributionRepositoryTest extends KernelTestCase
{
    public function testAddProjectContributionToRepository(): void
    {
        $repository = $this->createSUT();

        $projectContribution = ProjectContributionMother::random();

        $this->assertNull($repository->find($projectContribution->id()));

        $repository->add($projectContribution);

        $recovered = $repository->find($projectContribution->id());

        $this->assertNotNull($recovered);
        $this->assertTrue($projectContribution->id()->equals($recovered->id()));
    }

    public function testFindOneByPaymentId(): void
    {
        $repository = $this->createSUT();

        $paymentId = PaymentId::generate();

        $repository->add(ProjectContributionMother::pending(paymentId: $paymentId));
        $repository->add(ProjectContributionMother::random());

        $found = $repository->findOneByPaymentId($paymentId);

        $this->assertNotNull($found);
        $this->assertNotNull($found->paymentId());
        $this->assertTrue($paymentId->equals($found->paymentId()));

        $this->assertNull($repository->findOneByPaymentId(PaymentId::generate()));
    }

    public function testFindByFilterByAccountId(): void
    {
        $repository = $this->createSUT();

        $accountId = AccountId::generate();

        $repository->add(ProjectContributionMother::pending($accountId));
        $repository->add(ProjectContributionMother::paid($accountId));
        $repository->add(ProjectContributionMother::random());

        $result = $repository->findByFilter(new ProjectContributionFilter(accountId: $accountId, limit: 0));

        $this->assertCount(2, $result);
    }

    public function testFindByFilterByScope(): void
    {
        $repository = $this->createSUT();

        $ownAccountId = AccountId::generate();
        $hotelAccountId = AccountId::generate();
        $otherAccountId = AccountId::generate();

        $repository->add(ProjectContributionMother::pending($ownAccountId, origin: ProjectContributionOrigin::EventCarbonFootprint));
        $repository->add(ProjectContributionMother::pending($hotelAccountId));
        $repository->add(ProjectContributionMother::pending($hotelAccountId, origin: ProjectContributionOrigin::EventCarbonFootprint));
        $repository->add(ProjectContributionMother::pending($otherAccountId, originId: 'property', origin: ProjectContributionOrigin::Property));
        $repository->add(ProjectContributionMother::pending($otherAccountId, originId: 'calculation'));
        $repository->add(ProjectContributionMother::pending($otherAccountId));

        $scope = ProjectContributionScope::forAccount($ownAccountId)->merge(new ProjectContributionScope(
            propertyAccountIds: [$hotelAccountId],
            propertyIds: ['property'],
            propertyTripCalculationIds: ['calculation'],
        ));

        $this->assertCount(4, $repository->findByFilter(new ProjectContributionFilter(scope: $scope, limit: 0)));
        $this->assertCount(0, $repository->findByFilter(new ProjectContributionFilter(scope: new ProjectContributionScope(), limit: 0)));
    }

    public function testFindByFilterByProjectIdAndStatus(): void
    {
        $repository = $this->createSUT();

        $projectId = ProjectId::generate();

        $repository->add(ProjectContributionMother::paid(projectId: $projectId));
        $repository->add(ProjectContributionMother::pending(projectId: $projectId));
        $repository->add(ProjectContributionMother::paid());

        $result = $repository->findByFilter(new ProjectContributionFilter(
            projectId: $projectId,
            status: ProjectContributionStatus::Paid,
            limit: 0,
        ));

        $this->assertCount(1, $result);
    }

    public function testFindByFilterByExpiresBeforeOnlyReturnsOverdueReservations(): void
    {
        $repository = $this->createSUT();

        $repository->add(ProjectContributionMother::overdue());
        $repository->add(ProjectContributionMother::pending());

        $result = $repository->findByFilter(new ProjectContributionFilter(
            status: ProjectContributionStatus::Pending,
            expiresBefore: new \DateTimeImmutable('NOW'),
            limit: 0,
        ));

        $this->assertCount(1, $result);
    }

    public function testTotalResultsIgnoresPagination(): void
    {
        $repository = $this->createSUT();

        $accountId = AccountId::generate();

        $repository->add(ProjectContributionMother::pending($accountId));
        $repository->add(ProjectContributionMother::pending($accountId));
        $repository->add(ProjectContributionMother::pending($accountId));

        $filter = new ProjectContributionFilter(accountId: $accountId, limit: 2);

        $this->assertCount(2, $repository->findByFilter($filter));
        $this->assertSame(3, $repository->totalResultsByFilter($filter));
    }

    public function testCommittedTonnesAddsPaidAndLiveReservations(): void
    {
        $repository = $this->createSUT();

        $accountId = AccountId::generate();
        $projectId = ProjectId::generate();
        $now = new \DateTimeImmutable('NOW');

        $repository->add(ProjectContributionMother::paid($accountId, $projectId, tonnes: 3.0));
        $repository->add(ProjectContributionMother::pending($accountId, $projectId, tonnes: 2.0));
        $repository->add(ProjectContributionMother::overdue($accountId, $projectId, tonnes: 4.0));
        $repository->add(ProjectContributionMother::expired($accountId, $projectId, tonnes: 5.0));

        $this->assertSame(5.0, $repository->committedTonnes($accountId, $projectId, $now));
        $this->assertSame(2.0, $repository->reservedTonnes($accountId, $projectId, $now));
    }

    public function testCommittedTonnesByAccountIsGroupedByProject(): void
    {
        $repository = $this->createSUT();

        $accountId = AccountId::generate();
        $firstProjectId = ProjectId::generate();
        $secondProjectId = ProjectId::generate();

        $repository->add(ProjectContributionMother::paid($accountId, $firstProjectId, tonnes: 1.5));
        $repository->add(ProjectContributionMother::paid($accountId, $firstProjectId, tonnes: 2.5));
        $repository->add(ProjectContributionMother::paid($accountId, $secondProjectId, tonnes: 1.0));
        $repository->add(ProjectContributionMother::paid(projectId: $firstProjectId, tonnes: 9.0));

        $committed = $repository->committedTonnesByAccount($accountId, new \DateTimeImmutable('NOW'));

        $this->assertCount(2, $committed);
        $this->assertSame(4.0, $committed[(string) $firstProjectId]);
        $this->assertSame(1.0, $committed[(string) $secondProjectId]);
    }

    public function testImportedContributionsAreNotCommitted(): void
    {
        $repository = $this->createSUT();

        $accountId = AccountId::generate();
        $projectId = ProjectId::generate();
        $now = new \DateTimeImmutable('NOW');

        $repository->add(ProjectContributionMother::paid($accountId, $projectId, tonnes: 3.0));
        $repository->add(ProjectContributionMother::imported($accountId, $projectId, tonnes: 4.0));

        $this->assertSame(3.0, $repository->committedTonnes($accountId, $projectId, $now));
        $this->assertSame([(string) $projectId => 3.0], $repository->committedTonnesByAccount($accountId, $now));
        $this->assertSame(3.0, $repository->committedTonnesForProject($projectId, $now));
    }

    public function testCommittedTonnesOfAnUnknownProjectIsZero(): void
    {
        $repository = $this->createSUT();

        $committed = $repository->committedTonnes(
            AccountId::generate(),
            ProjectId::generate(),
            new \DateTimeImmutable('NOW'),
        );

        $this->assertSame(0.0, $committed);
    }

    public function testCommittedAllocatedTonnesByPurchaseOnlyCountsLiveContributions(): void
    {
        $repository = $this->createSUT();

        $accountId = AccountId::generate();
        $projectId = ProjectId::generate();
        $creditPurchaseId = CreditPurchaseId::generate();

        $repository->add($this->allocated(
            ProjectContributionMother::paid($accountId, $projectId, tonnes: 3.0),
            $creditPurchaseId,
            3.0,
        ));
        $repository->add($this->allocated(
            ProjectContributionMother::pending($accountId, $projectId, tonnes: 2.0),
            $creditPurchaseId,
            2.0,
        ));
        $repository->add($this->allocated(
            ProjectContributionMother::expired($accountId, $projectId, tonnes: 5.0),
            $creditPurchaseId,
            5.0,
        ));

        $now = new \DateTimeImmutable('NOW');

        $allocated = $repository->committedAllocatedTonnesByPurchase($accountId, $projectId, $now);

        $this->assertSame(5.0, $allocated[(string) $creditPurchaseId]);
        $this->assertSame(10.0, $repository->allocatedTonnesByPurchase($accountId, $projectId)[(string) $creditPurchaseId]);
    }

    public function testCommittedAllocatedTonnesByPurchaseOfAnUnknownProjectIsEmpty(): void
    {
        $repository = $this->createSUT();

        $allocated = $repository->committedAllocatedTonnesByPurchase(
            AccountId::generate(),
            ProjectId::generate(),
            new \DateTimeImmutable('NOW'),
        );

        $this->assertSame([], $allocated);
    }

    public function testUnderallocatedContributionsOnlyReturnsPaidAndIncompleteOnes(): void
    {
        $repository = $this->createSUT();

        $accountId = AccountId::generate();
        $projectId = ProjectId::generate();

        $underallocated = ProjectContributionMother::paid($accountId, $projectId, 5.0);
        $repository->add($this->allocated($underallocated, CreditPurchaseId::generate(), 2.0));

        $fullyAllocated = ProjectContributionMother::paid($accountId, $projectId, 4.0);
        $repository->add($this->allocated($fullyAllocated, CreditPurchaseId::generate(), 4.0));

        $repository->add(ProjectContributionMother::pending($accountId, $projectId, 3.0));
        $repository->add(ProjectContributionMother::paid(AccountId::generate(), ProjectId::generate(), 7.0));

        $contributions = $repository->underallocatedContributions($accountId, $projectId);

        $this->assertCount(1, $contributions);
        $this->assertTrue($underallocated->id()->equals($contributions[0]->id()));

        $this->assertCount(2, $repository->underallocatedContributions(null, null));
        $this->assertCount(1, $repository->underallocatedContributions($accountId, null));
        $this->assertCount(1, $repository->underallocatedContributions(null, $projectId));
    }

    public function testUnderallocatedContributionsExcludeImportedOnes(): void
    {
        $repository = $this->createSUT();

        $accountId = AccountId::generate();
        $projectId = ProjectId::generate();

        $underallocated = ProjectContributionMother::paid($accountId, $projectId, 5.0);
        $repository->add($underallocated);
        $repository->add(ProjectContributionMother::imported($accountId, $projectId, 2.0));

        $contributions = $repository->underallocatedContributions($accountId, $projectId);

        $this->assertCount(1, $contributions);
        $this->assertTrue($underallocated->id()->equals($contributions[0]->id()));
    }

    public function testUnderallocatedContributionsAreOrderedByPaymentDate(): void
    {
        $repository = $this->createSUT();

        $accountId = AccountId::generate();
        $projectId = ProjectId::generate();

        $first = ProjectContributionMother::paidAt(new \DateTimeImmutable('-3 days'), $accountId, $projectId, 2.0);
        $second = ProjectContributionMother::paidAt(new \DateTimeImmutable('-1 day'), $accountId, $projectId, 3.0);

        $repository->add($second);
        $repository->add($first);

        $contributions = $repository->underallocatedContributions($accountId, $projectId);

        $this->assertCount(2, $contributions);
        $this->assertTrue($first->id()->equals($contributions[0]->id()));
        $this->assertTrue($second->id()->equals($contributions[1]->id()));
    }

    public function testFindByFilterByCreditAccountId(): void
    {
        $repository = $this->createSUT();

        $hotelAccountId = AccountId::generate();
        $distributorAccountId = AccountId::generate();

        $repository->add(ProjectContributionMother::paidWithSharedCredit($hotelAccountId, $distributorAccountId));
        $repository->add(ProjectContributionMother::paid($distributorAccountId));
        $repository->add(ProjectContributionMother::paid($hotelAccountId));

        $this->assertCount(2, $repository->findByFilter(new ProjectContributionFilter(creditAccountId: $distributorAccountId, limit: 0)));
        $this->assertCount(1, $repository->findByFilter(new ProjectContributionFilter(creditAccountId: $hotelAccountId, limit: 0)));
        $this->assertCount(2, $repository->findByFilter(new ProjectContributionFilter(accountId: $hotelAccountId, limit: 0)));
    }

    public function testCreditConsumptionIsGroupedByCreditAccount(): void
    {
        $repository = $this->createSUT();

        $hotelAccountId = AccountId::generate();
        $distributorAccountId = AccountId::generate();
        $projectId = ProjectId::generate();
        $creditPurchaseId = CreditPurchaseId::generate();
        $now = new \DateTimeImmutable('NOW');

        $repository->add($this->allocated(
            ProjectContributionMother::paidWithSharedCredit($hotelAccountId, $distributorAccountId, $projectId, 3.0),
            $creditPurchaseId,
            1.0,
        ));
        $repository->add(ProjectContributionMother::pendingWithSharedCredit($hotelAccountId, $distributorAccountId, $projectId, 2.0));

        $this->assertSame(5.0, $repository->committedTonnes($distributorAccountId, $projectId, $now));
        $this->assertSame([(string) $projectId => 5.0], $repository->committedTonnesByAccount($distributorAccountId, $now));
        $this->assertSame(2.0, $repository->reservedTonnes($distributorAccountId, $projectId, $now));
        $this->assertSame([(string) $creditPurchaseId => 1.0], $repository->allocatedTonnesByPurchase($distributorAccountId, $projectId));
        $this->assertSame([(string) $creditPurchaseId => 1.0], $repository->committedAllocatedTonnesByPurchase($distributorAccountId, $projectId, $now));
        $this->assertCount(1, $repository->underallocatedContributions($distributorAccountId, $projectId));
        $this->assertCount(1, $repository->findAllocationsByAccount($distributorAccountId)[(string) $creditPurchaseId]);

        $this->assertSame(0.0, $repository->committedTonnes($hotelAccountId, $projectId, $now));
        $this->assertSame([], $repository->committedTonnesByAccount($hotelAccountId, $now));
        $this->assertSame(0.0, $repository->reservedTonnes($hotelAccountId, $projectId, $now));
        $this->assertSame([], $repository->allocatedTonnesByPurchase($hotelAccountId, $projectId));
        $this->assertSame([], $repository->committedAllocatedTonnesByPurchase($hotelAccountId, $projectId, $now));
        $this->assertSame([], $repository->underallocatedContributions($hotelAccountId, $projectId));
        $this->assertSame([], $repository->findAllocationsByAccount($hotelAccountId));
    }

    public function testUnallocatedSharedTonnesOnlyCountsLiveSharedContributionsWithoutLot(): void
    {
        $repository = $this->createSUT();

        $hotelAccountId = AccountId::generate();
        $distributorAccountId = AccountId::generate();
        $projectId = ProjectId::generate();
        $now = new \DateTimeImmutable('NOW');

        $repository->add($this->allocated(
            ProjectContributionMother::paidWithSharedCredit($hotelAccountId, $distributorAccountId, $projectId, 3.0),
            CreditPurchaseId::generate(),
            1.0,
        ));
        $repository->add(ProjectContributionMother::pendingWithSharedCredit($hotelAccountId, $distributorAccountId, $projectId, 2.0));
        $repository->add(ProjectContributionMother::pending(
            $hotelAccountId,
            $projectId,
            tonnes: 4.0,
            expiresAt: new \DateTimeImmutable('-1 hour'),
            creditAccountId: $distributorAccountId,
        ));
        $repository->add(ProjectContributionMother::paid($distributorAccountId, $projectId, tonnes: 5.0));
        $repository->add(ProjectContributionMother::paidWithSharedCredit($hotelAccountId, $distributorAccountId, ProjectId::generate(), 6.0));

        $this->assertSame(4.0, $repository->unallocatedSharedTonnes($distributorAccountId, $projectId, $now));
        $this->assertSame(0.0, $repository->unallocatedSharedTonnes($hotelAccountId, $projectId, $now));
    }

    public function testHasLivePendingForOriginWithALiveReservation(): void
    {
        $repository = $this->createSUT();

        $originId = (string) ProjectContributionId::generate();
        $repository->add(ProjectContributionMother::pending(originId: $originId, origin: ProjectContributionOrigin::AttendeeSurveyResponse));

        $this->assertTrue($repository->hasLivePendingForOrigin(ProjectContributionOrigin::AttendeeSurveyResponse, $originId, new \DateTimeImmutable('NOW')));
    }

    public function testHasLivePendingForOriginIgnoresOverdueReservations(): void
    {
        $repository = $this->createSUT();

        $originId = (string) ProjectContributionId::generate();
        $repository->add(ProjectContributionMother::pending(expiresAt: new \DateTimeImmutable('-1 hour'), originId: $originId, origin: ProjectContributionOrigin::AttendeeSurveyResponse));

        $this->assertFalse($repository->hasLivePendingForOrigin(ProjectContributionOrigin::AttendeeSurveyResponse, $originId, new \DateTimeImmutable('NOW')));
    }

    public function testHasLivePendingForOriginIgnoresPaidContributions(): void
    {
        $repository = $this->createSUT();

        $originId = (string) ProjectContributionId::generate();
        $repository->add(ProjectContributionMother::paid(originId: $originId, origin: ProjectContributionOrigin::AttendeeSurveyResponse));

        $this->assertFalse($repository->hasLivePendingForOrigin(ProjectContributionOrigin::AttendeeSurveyResponse, $originId, new \DateTimeImmutable('NOW')));
    }

    public function testHasLivePendingForOriginIgnoresOtherOriginIds(): void
    {
        $repository = $this->createSUT();

        $repository->add(ProjectContributionMother::pending(originId: (string) ProjectContributionId::generate(), origin: ProjectContributionOrigin::AttendeeSurveyResponse));

        $this->assertFalse($repository->hasLivePendingForOrigin(ProjectContributionOrigin::AttendeeSurveyResponse, (string) ProjectContributionId::generate(), new \DateTimeImmutable('NOW')));
    }

    public function testHasLivePendingForOriginIgnoresOtherOrigins(): void
    {
        $repository = $this->createSUT();

        $originId = (string) ProjectContributionId::generate();
        $repository->add(ProjectContributionMother::pending(originId: $originId, origin: ProjectContributionOrigin::PropertyTripCalculation));

        $this->assertFalse($repository->hasLivePendingForOrigin(ProjectContributionOrigin::AttendeeSurveyResponse, $originId, new \DateTimeImmutable('NOW')));
    }

    private function allocated(
        ProjectContribution $projectContribution,
        CreditPurchaseId $creditPurchaseId,
        float $tonnes,
    ): ProjectContribution {
        $projectContribution->allocateCredits([
            new AllocatedCreditLine(
                position: 0,
                creditPurchaseId: $creditPurchaseId,
                purchaseReference: 'ref-' . $creditPurchaseId,
                tonnes: $tonnes,
                startTonnes: 0.0,
            ),
        ]);

        return $projectContribution;
    }

    abstract protected function createSUT(): ProjectContributionRepository;
}
