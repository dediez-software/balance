<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Infrastructure\Integration;

use App\Security\Application\Account\AccountAuthorizer;
use App\Security\Application\User\UserAuthorizer;
use App\Security\Infrastructure\Integration\DefaultSynchronizedRoleCatalog;
use App\Security\Infrastructure\Integration\SynchronizationGuard;
use App\Security\Infrastructure\Persistence\InMemory\Repository\InMemoryAccountRepository;
use App\Security\Infrastructure\Persistence\InMemory\Repository\InMemoryUserRepository;
use App\Shared\Application\Integration\AccountSynchronizationMode;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Shared\Domain\Model\Integration\IntegrationOutboxMessage;
use App\Shared\Infrastructure\Integration\BufferedIntegrationEventPublisher;
use App\Shared\Infrastructure\Integration\InMemoryAccountSynchronizationSettings;
use App\Shared\Infrastructure\Integration\IntegrationContext;
use App\Shared\Infrastructure\Persistence\InMemory\Repository\InMemoryIntegrationOutboxRepository;
use App\Tests\Unit\Security\Application\Account\AccountAuthorizerMother;
use App\Tests\Unit\Security\Application\Synchronization\ReplicaManagementPolicyMother;
use App\Tests\Unit\Security\Application\User\UserAuthorizerMother;
use App\Tests\Unit\Shared\Infrastructure\ErrorReport\SpyLogger;
use App\Tests\Unit\Shared\Infrastructure\Integration\IntegrationSettingsMother;
use PHPUnit\Framework\TestCase;

abstract class SynchronizationHandlerTestCase extends TestCase
{
    protected const string PLATFORM = 'waste';

    protected const string SOURCE = 'bioscore-erp';

    protected InMemoryAccountSynchronizationSettings $synchronizationSettings;

    protected SpyLogger $logger;

    protected InMemoryAccountRepository $accounts;

    protected InMemoryUserRepository $users;

    protected InMemoryIntegrationOutboxRepository $outbox;

    protected BufferedIntegrationEventPublisher $publisher;

    protected DefaultSynchronizedRoleCatalog $catalog;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();

        $this->synchronizationSettings = new InMemoryAccountSynchronizationSettings(AccountSynchronizationMode::Replica, self::SOURCE);
        $this->logger = new SpyLogger();
        $this->accounts = new InMemoryAccountRepository();
        $this->users = new InMemoryUserRepository();
        $this->outbox = new InMemoryIntegrationOutboxRepository();
        $this->catalog = new DefaultSynchronizedRoleCatalog();
        $this->publisher = new BufferedIntegrationEventPublisher(
            IntegrationSettingsMother::enabled(platform: self::PLATFORM),
            new IntegrationContext(),
            $this->outbox,
            $this->logger,
        );
    }

    protected function guard(): SynchronizationGuard
    {
        return new SynchronizationGuard($this->synchronizationSettings, IntegrationSettingsMother::enabled(platform: self::PLATFORM), $this->logger);
    }

    protected function accountAuthorizer(): AccountAuthorizer
    {
        return AccountAuthorizerMother::create(ReplicaManagementPolicyMother::replica(processing: true));
    }

    protected function userAuthorizer(): UserAuthorizer
    {
        return UserAuthorizerMother::create(ReplicaManagementPolicyMother::replica(processing: true));
    }

    /**
     * @return list<IntegrationOutboxMessage>
     */
    protected function published(): array
    {
        $this->publisher->flush();

        return $this->outbox->pending(1000);
    }

    /**
     * @return array<string, mixed>
     */
    protected function payloadOf(IntegrationOutboxMessage $message): array
    {
        return json_decode($message->payload(), true, 512, JSON_THROW_ON_ERROR);
    }
}
