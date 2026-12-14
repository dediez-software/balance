<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Integration;

use App\Security\Application\Integration\UserReported;
use App\Security\Application\User\Synchronize\SynchronizedRoleCatalog;
use App\Security\Application\User\Synchronize\SynchronizeUserOutcome;
use App\Security\Application\User\Synchronize\SynchronizeUserRequest;
use App\Security\Application\User\Synchronize\SynchronizeUserService;
use App\Security\Domain\Model\Account\Account;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\User;
use App\Security\Domain\Model\User\UserAlreadyLinkedException;
use App\Security\Domain\Model\User\UserId;
use App\Shared\Application\Integration\IntegrationEventHandler;
use App\Shared\Application\Integration\IntegrationEventPublisher;
use App\Shared\Application\Integration\ReceivedIntegrationEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;

class UserSynchronizedHandler implements IntegrationEventHandler
{
    public const string TYPE = 'erp.user.synchronized';

    public function __construct(
        private readonly SynchronizationGuard $guard,
        private readonly SynchronizeUserService $synchronizeUser,
        private readonly SynchronizedRoleCatalog $catalog,
        private readonly IntegrationEventPublisher $publisher,
        private readonly LoggerInterface $logger,
    ) {}

    public function supports(string $type, int $version): bool
    {
        return self::TYPE === $type && 1 === $version && $this->guard->isReplica();
    }

    public function handle(ReceivedIntegrationEvent $event, User $user): void
    {
        if (!$this->guard->acceptsSource($event)) {
            return;
        }

        $entry = $this->guard->entryFor($event);

        if (null === $entry) {
            $this->logger->debug('User synchronization without entry for this platform ignored', ['id' => $event->id]);

            return;
        }

        $userRef = $event->string('userRef');
        $username = $event->nullableString('username');
        $shouldBeActive = true === ($entry['granted'] ?? null) && !$event->bool('removed');

        if ($shouldBeActive && null === $username) {
            $this->logger->warning('User synchronization without username ignored', [
                'id' => $event->id,
                'userRef' => $userRef,
            ]);

            return;
        }

        $localAccountId = $this->uuidOrNull($entry['accountId'] ?? null);
        $localUserId = $this->uuidOrNull($entry['userId'] ?? null);

        try {
            $response = ($this->synchronizeUser)(new SynchronizeUserRequest(
                userRef: $userRef,
                accountRef: $event->string('accountRef'),
                localAccountId: null === $localAccountId ? null : new AccountId($localAccountId),
                localUserId: null === $localUserId ? null : new UserId($localUserId),
                username: $username,
                shouldBeActive: $shouldBeActive,
                roles: $this->catalogRoles($entry['roles'] ?? []),
            ), $user);
        } catch (UserAlreadyLinkedException $exception) {
            $this->logger->warning('User synchronization conflict', [
                'id' => $event->id,
                'userRef' => $userRef,
                'message' => $exception->getMessage(),
            ]);

            return;
        }

        if (SynchronizeUserOutcome::Conflict === $response->outcome) {
            $this->logger->warning('User synchronization conflict', [
                'id' => $event->id,
                'userRef' => $userRef,
                'reason' => $response->reason,
            ]);

            return;
        }

        if (SynchronizeUserOutcome::Ignored === $response->outcome) {
            $this->logger->debug('User synchronization ignored', ['id' => $event->id, 'userRef' => $userRef]);

            return;
        }

        if ($response->user instanceof User && $response->account instanceof Account) {
            $this->publisher->publish(UserReported::fromUser($response->user, $response->account, $this->catalog->roles()));
        }
    }

    /**
     * @return list<Role>
     */
    private function catalogRoles(mixed $values): array
    {
        if (!is_array($values)) {
            return [];
        }

        $catalog = $this->catalog->roles();
        $roles = [];

        foreach ($values as $value) {
            $role = is_string($value) ? Role::tryFrom($value) : null;

            if ($role instanceof Role && in_array($role, $catalog, true)) {
                $roles[] = $role;
            }
        }

        return $roles;
    }

    private function uuidOrNull(mixed $value): ?string
    {
        return is_string($value) && Uuid::isValid($value) ? $value : null;
    }
}
