<?php

declare(strict_types=1);

namespace App\Security\Application\Account\Synchronize;

use App\Security\Application\Account\AccountAuthorizer;
use App\Security\Application\Account\ConsultantPolicy;
use App\Security\Application\Account\Register\RegisterAccountRequest;
use App\Security\Application\Account\Register\RegisterAccountService;
use App\Security\Application\Action;
use App\Security\Domain\Model\Account\Account;
use App\Security\Domain\Model\Account\AccountAlreadyLinkedException;
use App\Security\Domain\Model\Account\AccountFilter;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\Account\AccountIsNotConsultantException;
use App\Security\Domain\Model\Account\AccountRepository;
use App\Security\Domain\Model\Account\AccountType;
use App\Security\Domain\Model\Account\ConsultantCannotHaveConsultantException;
use App\Security\Domain\Model\Account\ConsultantHasAssignedAccountsException;
use App\Security\Domain\Model\User\User;
use App\Shared\Application\CommandBus\Command;
use App\Shared\Application\CommandBus\CommandHandler;
use App\Shared\Application\CommandBus\CommandInvokeHandlerTrait;
use App\Shared\Application\CommandBus\RegisterHandlerTrait;

class SynchronizeAccountService implements CommandHandler
{
    use RegisterHandlerTrait;
    use CommandInvokeHandlerTrait;

    public function __construct(
        private AccountRepository $repository,
        private AccountAuthorizer $authorizer,
        private ConsultantPolicy $consultantPolicy,
        private RegisterAccountService $registerAccount,
    ) {}

    public function __invoke(SynchronizeAccountRequest $request, User $user): SynchronizeAccountResponse
    {
        $this->authorizer->denyUnlessCanDoThat(new Account(AccountId::generate()), Action::Admin, $user);

        $linked = $this->findLinked($request);

        if (!$request->shouldBeActive) {
            return $this->deactivate($linked, $request);
        }

        return $this->activate($linked, $request, $user);
    }

    private function findLinked(SynchronizeAccountRequest $request): ?Account
    {
        $account = $request->localAccountId instanceof AccountId
            ? $this->repository->findIncludingRemoved($request->localAccountId)
            : null;

        return $account ?? $this->repository->findByReference($request->accountRef);
    }

    private function activate(?Account $linked, SynchronizeAccountRequest $request, User $user): SynchronizeAccountResponse
    {
        if (null === $request->name || !$request->type instanceof AccountType) {
            throw new \InvalidArgumentException('An account cannot be activated without name and type');
        }

        $account = $linked ?? $this->findUnlinkedByName($request->name) ?? $this->registerNew($request->name, $request->type, $user);

        $this->denyUnlessReferenceAvailable($account, $request->accountRef);

        $account->linkReference($request->accountRef);
        $account->restore();

        if ($account->name() !== $request->name) {
            $account->changeName($request->name);
        }

        if (!$account->isActive()) {
            $account->changeStatus(true);
        }

        $consultantAccountId = $this->desiredConsultant($request->consultantAccountRef);

        $warnings = $consultantAccountId instanceof AccountId
            ? [$this->updateType($account, $request->type), $this->updateConsultant($account, $consultantAccountId)]
            : [$this->updateConsultant($account, null), $this->updateType($account, $request->type)];

        $this->repository->add($account);

        return new SynchronizeAccountResponse($account, array_values(array_filter($warnings, 'is_string')));
    }

    private function deactivate(?Account $linked, SynchronizeAccountRequest $request): SynchronizeAccountResponse
    {
        if (!$linked instanceof Account) {
            return new SynchronizeAccountResponse(null);
        }

        $this->denyUnlessReferenceAvailable($linked, $request->accountRef);

        $linked->linkReference($request->accountRef);

        if ($linked->isActive()) {
            $linked->changeStatus(false);
        }

        if (null !== $request->name && $request->name !== $linked->name()) {
            $linked->changeName($request->name);
        }

        $this->repository->add($linked);

        return new SynchronizeAccountResponse($linked);
    }

    private function denyUnlessReferenceAvailable(Account $account, string $accountRef): void
    {
        $holder = $this->repository->findByReference($accountRef);

        if ($holder instanceof Account && !$holder->id()->equals($account->id())) {
            throw AccountAlreadyLinkedException::referenceTaken($account->id(), $holder->id(), $accountRef);
        }
    }

    private function findUnlinkedByName(string $name): ?Account
    {
        foreach ($this->repository->findByFilter(new AccountFilter(name: $name, limit: 0)) as $account) {
            if ($account->name() === $name && null === $account->accountRef()) {
                return $account;
            }
        }

        return null;
    }

    private function registerNew(string $name, AccountType $type, User $user): Account
    {
        $response = ($this->registerAccount)(new RegisterAccountRequest($name, true, type: $type), $user);

        $account = $this->repository->find($response->accountId);

        if (!$account instanceof Account) {
            throw new \RuntimeException(sprintf('Registered account %s not found', (string) $response->accountId));
        }

        return $account;
    }

    private function desiredConsultant(?string $consultantAccountRef): ?AccountId
    {
        if (null === $consultantAccountRef) {
            return null;
        }

        $consultant = $this->repository->findByReference($consultantAccountRef);

        if (!$consultant instanceof Account || $consultant->isRemoved() || !$consultant->isConsultant()) {
            return null;
        }

        return $consultant->id();
    }

    private function updateType(Account $account, AccountType $type): ?string
    {
        if ($type === $account->type()) {
            return null;
        }

        try {
            if ($account->isConsultant()) {
                $this->consultantPolicy->denyUnlessCanBeUnmarked($account);
            }

            $account->changeType($type);
        } catch (ConsultantHasAssignedAccountsException|ConsultantCannotHaveConsultantException $exception) {
            return sprintf('Type of account %s kept: %s', (string) $account->id(), $exception->getMessage());
        }

        return null;
    }

    private function updateConsultant(Account $account, ?AccountId $consultantAccountId): ?string
    {
        if ($this->sameConsultant($consultantAccountId, $account->consultantAccountId())) {
            return null;
        }

        try {
            $this->consultantPolicy->denyUnlessAssignable($consultantAccountId);

            $account->changeConsultant($consultantAccountId);
        } catch (AccountIsNotConsultantException|ConsultantCannotHaveConsultantException $exception) {
            return sprintf('Consultant of account %s kept: %s', (string) $account->id(), $exception->getMessage());
        }

        return null;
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
        return $command instanceof SynchronizeAccountRequest;
    }
}
