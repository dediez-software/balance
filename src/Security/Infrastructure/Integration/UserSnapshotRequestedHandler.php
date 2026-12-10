<?php

declare(strict_types=1);

namespace App\Security\Infrastructure\Integration;

use App\Security\Application\Integration\UserReported;
use App\Security\Application\User\Report\ListReportableUsersRequest;
use App\Security\Application\User\Report\ListReportableUsersService;
use App\Security\Application\User\Synchronize\SynchronizedRoleCatalog;
use App\Security\Domain\Model\User\User;
use App\Shared\Application\Integration\IntegrationEventHandler;
use App\Shared\Application\Integration\IntegrationEventPublisher;
use App\Shared\Application\Integration\ReceivedIntegrationEvent;
use Psr\Log\LoggerInterface;

class UserSnapshotRequestedHandler implements IntegrationEventHandler
{
    public const string TYPE = 'erp.user-snapshot.requested';

    public function __construct(
        private readonly SynchronizationGuard $guard,
        private readonly ListReportableUsersService $listReportableUsers,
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

        if (!$this->guard->includesThisPlatform($event)) {
            $this->logger->debug('User snapshot for other platforms ignored', ['id' => $event->id]);

            return;
        }

        $response = ($this->listReportableUsers)(new ListReportableUsersRequest(), $user);

        foreach ($response->users as $item) {
            $this->publisher->publish(UserReported::fromUser($item['user'], $item['account'], $this->catalog->roles()));
        }
    }
}
