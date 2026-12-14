<?php

declare(strict_types=1);

namespace App\Security\Application\User\Synchronize;

use App\Security\Application\Action;
use App\Security\Application\User\Register\RegisterUserRequest;
use App\Security\Application\User\Register\RegisterUserService;
use App\Security\Application\User\UserAuthorizer;
use App\Security\Domain\Model\Account\Account;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\Account\AccountRepository;
use App\Security\Domain\Model\User\DuplicatedUsernameException;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\User;
use App\Security\Domain\Model\User\UserId;
use App\Security\Domain\Model\User\UserRepository;
use App\Shared\Application\CommandBus\Command;
use App\Shared\Application\CommandBus\CommandHandler;
use App\Shared\Application\CommandBus\CommandInvokeHandlerTrait;
use App\Shared\Application\CommandBus\RegisterHandlerTrait;

class SynchronizeUserService implements CommandHandler
{
    use RegisterHandlerTrait;
    use CommandInvokeHandlerTrait;

    public const string REASON_INTEGRATION_USER = 'integration user';

    public const string REASON_OTHER_ACCOUNT = 'other account';

    public const string REASON_USERNAME_TAKEN = 'username taken';

    public const string REASON_REFERENCE_TAKEN = 'reference taken';

    public function __construct(
        private UserRepository $userRepository,
        private AccountRepository $accountRepository,
        private UserAuthorizer $authorizer,
        private RegisterUserService $registerUser,
        private SynchronizedRoleCatalog $catalog,
    ) {}

    public function __invoke(SynchronizeUserRequest $request, User $performBy): SynchronizeUserResponse
    {
        $this->authorizer->denyUnlessCanDoThat(new User(UserId::generate()), Action::Admin, $performBy);

        $account = $this->findAccount($request);

        if (!$account instanceof Account) {
            return new SynchronizeUserResponse(SynchronizeUserOutcome::Ignored);
        }

        $linked = $this->findLinked($request);

        try {
            return $request->shouldBeActive
                ? $this->activate($linked, $account, $request, $performBy)
                : $this->deactivate($linked, $account, $request, $performBy);
        } catch (DuplicatedUsernameException) {
            return new SynchronizeUserResponse(SynchronizeUserOutcome::Conflict, $linked, $account, self::REASON_USERNAME_TAKEN);
        }
    }

    private function findAccount(SynchronizeUserRequest $request): ?Account
    {
        $account = $request->localAccountId instanceof AccountId
            ? $this->accountRepository->find($request->localAccountId)
            : null;

        if ($account instanceof Account) {
            return $account;
        }

        $account = $this->accountRepository->findByReference($request->accountRef);

        return $account instanceof Account && !$account->isRemoved() ? $account : null;
    }

    private function findLinked(SynchronizeUserRequest $request): ?User
    {
        $user = $request->localUserId instanceof UserId
            ? $this->userRepository->findIncludingRemoved($request->localUserId)
            : null;

        return $user ?? $this->userRepository->findByReference($request->userRef);
    }

    private function activate(?User $linked, Account $account, SynchronizeUserRequest $request, User $performBy): SynchronizeUserResponse
    {
        $user = $linked ?? $this->findUnlinkedByUsername($request->username);

        if ($user instanceof User) {
            $conflict = $this->conflictOf($user, $account, $performBy) ?? $this->referenceConflictOf($user, $request->userRef);

            if (null !== $conflict) {
                return new SynchronizeUserResponse(SynchronizeUserOutcome::Conflict, $user, $account, $conflict);
            }
        }

        $user ??= $this->registerNew($request->username, $account, $performBy);

        if ($user->isRemoved() && $this->usernameTakenByAnother($user)) {
            return new SynchronizeUserResponse(SynchronizeUserOutcome::Conflict, $user, $account, self::REASON_USERNAME_TAKEN);
        }

        $eventsBefore = count($user->recordedEvents());

        $user->linkReference($request->userRef);
        $user->restore();
        $this->equalizeRoles($user, $request->roles);

        $this->saveIfChanged($user, $eventsBefore);

        return new SynchronizeUserResponse(SynchronizeUserOutcome::Applied, $user, $account);
    }

    private function deactivate(?User $linked, Account $account, SynchronizeUserRequest $request, User $performBy): SynchronizeUserResponse
    {
        if (!$linked instanceof User) {
            return new SynchronizeUserResponse(SynchronizeUserOutcome::Ignored);
        }

        $conflict = $this->conflictOf($linked, $account, $performBy) ?? $this->referenceConflictOf($linked, $request->userRef);

        if (null !== $conflict) {
            return new SynchronizeUserResponse(SynchronizeUserOutcome::Conflict, $linked, $account, $conflict);
        }

        $eventsBefore = count($linked->recordedEvents());

        $linked->linkReference($request->userRef);

        if (!$linked->isRemoved()) {
            $linked->remove();
        }

        $this->saveIfChanged($linked, $eventsBefore);

        return new SynchronizeUserResponse(SynchronizeUserOutcome::Applied, $linked, $account);
    }

    private function findUnlinkedByUsername(?string $username): ?User
    {
        if (null === $username) {
            return null;
        }

        $user = $this->userRepository->findByUsername($username);

        return $user instanceof User && null === $user->userRef() ? $user : null;
    }

    private function conflictOf(User $user, Account $account, User $performBy): ?string
    {
        if ($user->id()->equals($performBy->id())) {
            return self::REASON_INTEGRATION_USER;
        }

        $accountId = $user->accountId();

        if (!$accountId instanceof AccountId || !$accountId->equals($account->id())) {
            return self::REASON_OTHER_ACCOUNT;
        }

        return null;
    }

    private function referenceConflictOf(User $user, string $userRef): ?string
    {
        $holder = $this->userRepository->findByReference($userRef);

        return $holder instanceof User && !$holder->id()->equals($user->id()) ? self::REASON_REFERENCE_TAKEN : null;
    }

    private function registerNew(?string $username, Account $account, User $performBy): User
    {
        if (null === $username) {
            throw new \InvalidArgumentException('A user cannot be created without username');
        }

        $response = ($this->registerUser)(new RegisterUserRequest($username, bin2hex(random_bytes(32)), $account->id()), $performBy);

        $user = $this->userRepository->find($response->userId);

        if (!$user instanceof User) {
            throw new \RuntimeException(sprintf('Registered user %s not found', (string) $response->userId));
        }

        return $user;
    }

    private function usernameTakenByAnother(User $user): bool
    {
        $holder = $this->userRepository->findByUsername($user->username());

        return $holder instanceof User && !$holder->id()->equals($user->id());
    }

    /**
     * @param list<Role> $roles
     */
    private function equalizeRoles(User $user, array $roles): void
    {
        foreach ($this->catalog->roles() as $role) {
            $wanted = in_array($role, $roles, true);

            if ($wanted && !$user->hasRole($role)) {
                $user->grantRole($role);
            }

            if (!$wanted && $user->hasRole($role)) {
                $user->ungrantRole($role);
            }
        }
    }

    private function saveIfChanged(User $user, int $eventsBefore): void
    {
        if (count($user->recordedEvents()) === $eventsBefore) {
            return;
        }

        $this->userRepository->add($user);
    }

    public function isHandled(Command $command): bool
    {
        return $command instanceof SynchronizeUserRequest;
    }
}
