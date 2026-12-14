<?php

declare(strict_types=1);

namespace App\Security\Application\Account\Update;

use App\Security\Application\Account\AccountAuthorizer;
use App\Security\Application\Account\ConsultantPolicy;
use App\Security\Application\Action;
use App\Security\Application\Synchronization\ReplicaManagementPolicy;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Domain\Model\Account\Account;
use App\Security\Domain\Model\Account\AccountFeatures;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\Account\AccountReportPermissions;
use App\Security\Domain\Model\Account\AccountRepository;
use App\Security\Domain\Model\User\User;
use App\Shared\Application\CommandBus\Command;
use App\Shared\Application\CommandBus\CommandHandler;
use App\Shared\Application\CommandBus\CommandInvokeHandlerTrait;
use App\Shared\Application\CommandBus\RegisterHandlerTrait;

class UpdateAccountService implements CommandHandler
{
    use RegisterHandlerTrait;
    use CommandInvokeHandlerTrait;

    public function __construct(
        private AccountRepository $repository,
        private AccountAuthorizer $authorizer,
        private ConsultantPolicy $consultantPolicy,
        private ReplicaManagementPolicy $replicaPolicy = new ReplicaManagementPolicy(),
    ) {}

    public function __invoke(UpdateAccountRequest $request, User $user): UpdateAccountResponse
    {
        $account = $this->repository->find($request->accountId);

        if (null == $account) {
            throw new \InvalidArgumentException('Account not found');
        }

        $this->authorizer->denyUnlessCanDoThat($account, Action::Edit, $user);

        if ($this->replicaPolicy->locksAccounts() && $this->changesSynchronizedData($account, $request)) {
            throw new UnauthorizedActionException($account, Action::Edit);
        }

        $apiTokensChanged = $request->apiTokensEnabled !== $account->allowsApiTokens();

        if ($apiTokensChanged) {
            $this->authorizer->denyUnlessCanDoThat($account, Action::Admin, $user);
        }

        if ($request->name !== $account->name()) {
            $account->changeName($request->name);
        }

        if ($request->active !== $account->isActive()) {
            $account->changeStatus($request->active);
        }

        if (null !== $request->emissionFactorGroupId
            && (null === $account->emissionFactorGroupId() || !$request->emissionFactorGroupId->equals($account->emissionFactorGroupId()))
        ) {
            $account->changeEmissionFactorGroup($request->emissionFactorGroupId);
        }

        if ($request->consultantAccountId instanceof AccountId) {
            $this->updateType($account, $request, $user);
            $this->updateConsultant($account, $request, $user);
        } else {
            $this->updateConsultant($account, $request, $user);
            $this->updateType($account, $request, $user);
        }

        $this->updateReportPermissions($account, $request, $user);
        $this->updateFeatures($account, $request, $user);

        if ($apiTokensChanged) {
            $account->changeApiTokensPermission($request->apiTokensEnabled);
        }

        $this->repository->add($account);

        return new UpdateAccountResponse(
            accountId: $account->id(),
            name: $account->name(),
            active: $account->isActive(),
            apiTokensEnabled: $account->allowsApiTokens(),
        );
    }

    private function updateType(Account $account, UpdateAccountRequest $request, User $user): void
    {
        if ($request->type === $account->type()) {
            return;
        }

        $this->authorizer->denyUnlessCanDoThat($account, Action::Admin, $user);

        if ($account->isConsultant()) {
            $this->consultantPolicy->denyUnlessCanBeUnmarked($account);
        }

        $account->changeType($request->type);
    }

    private function updateConsultant(Account $account, UpdateAccountRequest $request, User $user): void
    {
        if ($this->sameConsultant($request->consultantAccountId, $account->consultantAccountId())) {
            return;
        }

        $this->authorizer->denyUnlessCanDoThat($account, Action::Admin, $user);
        $this->consultantPolicy->denyUnlessAssignable($request->consultantAccountId);

        $account->changeConsultant($request->consultantAccountId);
    }

    private function updateReportPermissions(Account $account, UpdateAccountRequest $request, User $user): void
    {
        $permissions = new AccountReportPermissions($request->reportCanEditTexts, $request->reportAutoReview);

        if ($permissions->equals($account->reportPermissions())) {
            return;
        }

        $this->authorizer->denyUnlessCanDoThat($account, Action::Admin, $user);

        $account->changeReportPermissions($permissions);
    }

    private function updateFeatures(Account $account, UpdateAccountRequest $request, User $user): void
    {
        $features = new AccountFeatures(
            accountTripCalculator: $request->featureAccountTripCalculator,
            propertyTripCalculators: $request->featurePropertyTripCalculators,
            events: $request->featureEvents,
            compensation: $request->featureCompensation,
            organizationalCarbonFootprint: $request->featureOrganizationalCarbonFootprint,
            contests: $request->featureContests,
        );

        if ($features->equals($account->features())) {
            return;
        }

        $this->authorizer->denyUnlessCanDoThat($account, Action::Admin, $user);

        $account->changeFeatures($features);
    }

    private function changesSynchronizedData(Account $account, UpdateAccountRequest $request): bool
    {
        return $request->name !== $account->name()
            || $request->active !== $account->isActive()
            || $request->type !== $account->type()
            || !$this->sameConsultant($request->consultantAccountId, $account->consultantAccountId());
    }

    private function sameConsultant(?AccountId $requested, ?AccountId $current): bool
    {
        if (!$requested instanceof AccountId || !$current instanceof AccountId) {
            return !$requested instanceof AccountId && !$current instanceof AccountId;
        }

        return $requested->equals($current);
    }

    public function isHandled(Command $command): bool
    {
        return $command instanceof UpdateAccountRequest;
    }
}
