<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Integration;

use App\Security\Application\Account\Synchronize\SynchronizeAccountRequest;
use App\Security\Application\Account\Synchronize\SynchronizeAccountService;
use App\Security\Application\Integration\AccountReported;
use App\Security\Domain\Model\Account\Account;
use App\Security\Domain\Model\Account\AccountAlreadyLinkedException;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\Account\AccountType;
use App\Security\Domain\Model\User\User;
use App\Shared\Application\Integration\IntegrationEventHandler;
use App\Shared\Application\Integration\IntegrationEventPublisher;
use App\Shared\Application\Integration\ReceivedIntegrationEvent;
use Psr\Log\LoggerInterface;
use Symfony\Component\Uid\Uuid;

class AccountSynchronizedHandler implements IntegrationEventHandler
{
    public const string TYPE = 'erp.account.synchronized';

    public function __construct(
        private readonly SynchronizationGuard $guard,
        private readonly SynchronizeAccountService $synchronizeAccount,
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
            $this->logger->debug('Account synchronization without entry for this platform ignored', ['id' => $event->id]);

            return;
        }

        $accountRef = $event->string('accountRef');
        $name = $event->nullableString('name');
        $typeValue = $event->nullableString('type');
        $type = null === $typeValue ? null : AccountType::tryFrom($typeValue);
        $shouldBeActive = true === ($entry['granted'] ?? null) && $event->bool('active') && !$event->bool('removed');

        if ($shouldBeActive && (null === $name || !$type instanceof AccountType)) {
            $this->logger->warning('Account synchronization without valid name or type ignored', [
                'id' => $event->id,
                'accountRef' => $accountRef,
            ]);

            return;
        }

        $localAccountId = $this->uuidOrNull($entry['accountId'] ?? null);

        try {
            $response = ($this->synchronizeAccount)(new SynchronizeAccountRequest(
                accountRef: $accountRef,
                localAccountId: null === $localAccountId ? null : new AccountId($localAccountId),
                shouldBeActive: $shouldBeActive,
                name: $name,
                type: $type,
                consultantAccountRef: $event->nullableString('consultantAccountRef'),
            ), $user);
        } catch (AccountAlreadyLinkedException $exception) {
            $this->logger->warning('Account synchronization conflict', [
                'id' => $event->id,
                'accountRef' => $accountRef,
                'message' => $exception->getMessage(),
            ]);

            return;
        }

        foreach ($response->warnings as $warning) {
            $this->logger->warning($warning, ['id' => $event->id, 'accountRef' => $accountRef]);
        }

        if ($response->account instanceof Account) {
            $this->publisher->publish(AccountReported::fromAccount($response->account));
        }
    }

    private function uuidOrNull(mixed $value): ?string
    {
        return is_string($value) && Uuid::isValid($value) ? $value : null;
    }
}
