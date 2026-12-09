<?php

declare(strict_types=1);

namespace App\Balance\Application\ProjectContribution\Register;

use App\Balance\Application\CreditPurchase\Balance\CreditReservationLock;
use App\Balance\Application\ProjectContribution\Expire\ExpireProjectContributionRequest;
use App\Balance\Application\ProjectContribution\Quote\QuoteContributionRequest;
use App\Balance\Application\ProjectContribution\Quote\QuoteContributionResponse;
use App\Balance\Application\ProjectContribution\Quote\QuoteContributionService;
use App\Balance\Domain\Model\ProjectContribution\ContributionAlreadyInProgressException;
use App\Balance\Domain\Model\ProjectContribution\ContributionAmountTooLowException;
use App\Balance\Domain\Model\ProjectContribution\ContributionCalculator;
use App\Balance\Domain\Model\ProjectContribution\InsufficientProjectCreditException;
use App\Balance\Domain\Model\ProjectContribution\ProjectContribution;
use App\Balance\Domain\Model\ProjectContribution\ProjectContributionRepository;
use App\Payments\Application\Payment\Start\StartPaymentRequest;
use App\Payments\Application\Payment\Start\StartPaymentService;
use App\Security\Application\User\SystemActor\SystemActorResolver;
use App\Security\Domain\Model\Account\AccountId;
use App\Shared\Application\CommandBus\CommandBusDispatcher;
use App\Shared\Application\CommandBus\DeferredCommand;
use App\Shared\Application\CommandBus\Priority;
use App\Shared\Domain\Model\Locale\LocaleGetter;

final class RegisterProjectContributionService
{
    public const SUBJECT_TYPE = 'balance.project_contribution';

    public const PAYMENT_START_FAILED = 'No se pudo abrir el pago de la aportación.';

    public function __construct(
        private QuoteContributionService $quoteContribution,
        private ProjectContributionRepository $projectContributionRepository,
        private StartPaymentService $startPayment,
        private SystemActorResolver $systemActor,
        private CreditReservationLock $creditReservationLock,
        private int $reservationHours = 12,
    ) {}

    public function __invoke(RegisterProjectContributionRequest $request): RegisterProjectContributionResponse
    {
        $now = $request->now ?? new \DateTimeImmutable('NOW');
        $id = $request->projectContributionId;
        $expiresAt = $now->modify(sprintf('+%d hours', $request->reservationHours ?? $this->reservationHours));

        $creditAccountId = $this->quote($request, $now)->creditAccountId ?? $request->accountId;

        [$projectContribution, $quote] = $this->creditReservationLock->withLock(
            $creditAccountId,
            $request->projectId,
            fn(): array => $this->reserve($request, $creditAccountId, $now, $expiresAt),
        );

        $amounts = $quote->amounts;

        try {
            $payment = $this->startPayment->__invoke(new StartPaymentRequest(
                subjectType: self::SUBJECT_TYPE,
                subjectId: (string) $id,
                description: $quote->project->name(),
                amount: $amounts->totalAmount,
                customerEmail: $request->contributorEmail,
                customerName: $request->contributorName,
                successUrl: $request->successUrl,
                cancelUrl: $request->cancelUrl,
                currency: $amounts->currency,
                expiresAt: $expiresAt,
            ));
        } catch (\Throwable $exception) {
            $projectContribution->fail(self::PAYMENT_START_FAILED);
            $this->projectContributionRepository->add($projectContribution);

            throw $exception;
        }

        $projectContribution->linkPayment($payment->paymentId);
        $this->projectContributionRepository->add($projectContribution);

        CommandBusDispatcher::instance()->dispatch(
            new DeferredCommand(
                command: new ExpireProjectContributionRequest($id),
                priority: Priority::LOW,
                executeAt: $expiresAt,
            ),
            ($this->systemActor)(),
        );

        return new RegisterProjectContributionResponse(
            projectContributionId: $id,
            paymentId: $payment->paymentId,
            redirectUrl: $payment->redirectUrl,
            amounts: $amounts,
        );
    }

    /**
     * @return array{ProjectContribution, QuoteContributionResponse}
     */
    private function reserve(
        RegisterProjectContributionRequest $request,
        AccountId $creditAccountId,
        \DateTimeImmutable $now,
        \DateTimeImmutable $expiresAt,
    ): array {
        $quote = $this->quote($request, $now);

        if ($request->onePendingPerOrigin && null !== $request->originId && $this->projectContributionRepository->hasLivePendingForOrigin($request->origin, $request->originId, $now)) {
            throw new ContributionAlreadyInProgressException();
        }

        $amounts = $quote->amounts;

        if ($amounts->totalAmount < ContributionCalculator::MIN_TOTAL_AMOUNT) {
            throw new ContributionAmountTooLowException($amounts->totalAmount, ContributionCalculator::MIN_TOTAL_AMOUNT);
        }

        $quotedCreditAccountId = $quote->creditAccountId ?? $request->accountId;

        if ($quote->limitedByCredit && (!$quotedCreditAccountId->equals($creditAccountId) || $amounts->tonnes > $quote->availableTonnes)) {
            throw new InsufficientProjectCreditException($request->projectId, $amounts->tonnes, $quote->availableTonnes);
        }

        $projectContribution = new ProjectContribution(id: $request->projectContributionId);
        $projectContribution->register(
            accountId: $request->accountId,
            projectId: $request->projectId,
            origin: $request->origin,
            originId: $request->originId,
            originName: $request->originName,
            co2eqKg: $amounts->co2eqKg,
            tonnes: $amounts->tonnes,
            pricePerTonne: $amounts->pricePerTonne,
            costPerTonne: $amounts->costPerTonne,
            freeAmount: $amounts->freeAmount,
            contributionAmount: $amounts->contributionAmount,
            managementFeeAmount: $amounts->managementFeeAmount,
            taxableAmount: $amounts->taxableAmount,
            vatRate: $amounts->vatRate,
            vatAmount: $amounts->vatAmount,
            totalAmount: $amounts->totalAmount,
            vatReason: $amounts->vatReason,
            currency: $amounts->currency,
            contributorName: $request->contributorName,
            contributorEmail: $request->contributorEmail,
            contributorCountry: strtoupper($request->contributorCountry),
            contributorIsCompany: $request->contributorIsCompany,
            contributorCompanyName: $request->contributorCompanyName,
            contributorVatNumber: $request->contributorVatNumber,
            locale: $request->locale ?? LocaleGetter::locale(),
            expiresAt: $expiresAt,
            creditAccountId: $creditAccountId,
        );

        $this->projectContributionRepository->add($projectContribution);

        return [$projectContribution, $quote];
    }

    private function quote(RegisterProjectContributionRequest $request, \DateTimeImmutable $now): QuoteContributionResponse
    {
        return $this->quoteContribution->__invoke(new QuoteContributionRequest(
            accountId: $request->accountId,
            projectId: $request->projectId,
            co2eqKg: $request->co2eqKg,
            freeAmount: $request->freeAmount,
            contributorCountry: $request->contributorCountry,
            contributorIsCompany: $request->contributorIsCompany,
            contributorVatNumber: $request->contributorVatNumber,
            now: $now,
            allowSharedCredit: $request->allowSharedCredit,
            propertyId: $request->propertyId,
        ));
    }
}
