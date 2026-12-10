<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Integration;

use App\Security\Application\Account\Report\ListReportableAccountsRequest;
use App\Security\Application\Account\Report\ListReportableAccountsService;
use App\Security\Application\Integration\AccountReported;
use App\Security\Domain\Model\User\User;
use App\Shared\Application\Integration\IntegrationEventHandler;
use App\Shared\Application\Integration\IntegrationEventPublisher;
use App\Shared\Application\Integration\ReceivedIntegrationEvent;
use Psr\Log\LoggerInterface;

class AccountSnapshotRequestedHandler implements IntegrationEventHandler
{
    public const string TYPE = 'erp.account-snapshot.requested';

    public function __construct(
        private readonly SynchronizationGuard $guard,
        private readonly ListReportableAccountsService $listReportableAccounts,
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

        if (!$this->guard->includesThisPlatform($event)) {
            $this->logger->debug('Account snapshot for other platforms ignored', ['id' => $event->id]);

            return;
        }

        $response = ($this->listReportableAccounts)(new ListReportableAccountsRequest(), $user);

        foreach ($response->accounts as $account) {
            $this->publisher->publish(AccountReported::fromAccount($account));
        }
    }
}
