<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Infrastructure\Integration;

use App\Security\Application\User\Report\ListReportableUsersService;
use App\Security\Domain\Model\User\Role;
use App\Security\Infrastructure\Integration\UserSnapshotRequestedHandler;
use App\Shared\Application\Integration\AccountSynchronizationMode;
use App\Shared\Application\Integration\ReceivedIntegrationEvent;
use App\Tests\Unit\Security\Domain\Model\Account\AccountMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Shared\Infrastructure\Integration\ReceivedIntegrationEventMother;

class UserSnapshotRequestedHandlerTest extends SynchronizationHandlerTestCase
{
    public function testSupportsTheEventOnlyInReplicaMode(): void
    {
        $sut = $this->createSUT();

        $this->assertTrue($sut->supports('erp.user-snapshot.requested', 1));

        $this->synchronizationSettings->changeMode(AccountSynchronizationMode::Disabled);
        $this->assertFalse($sut->supports('erp.user-snapshot.requested', 1));
    }

    public function testReportsEveryUserWithAccount(): void
    {
        $account = AccountMother::linkedTo('Hoteles Ejemplo', 'erp-account-1');
        $this->accounts->add($account);
        $user = UserMother::fromUsernameAndRoleAndAccount('ana@hotelesejemplo.com', Role::Owner, $account->id());
        $this->users->add($user);
        $this->users->add(UserMother::fromUsernameAndRole('admin@dediez.software', Role::Admin));

        $this->createSUT()->handle($this->event([self::PLATFORM]), UserMother::adminUser());

        $published = $this->published();

        $this->assertCount(1, $published);
        $this->assertSame((string) $user->id(), $published[0]->aggregateId());
        $this->assertSame('erp-account-1', $published[0]->accountRef());
        $this->assertSame(['ROLE_OWNER'], $this->payloadOf($published[0])['roles']);
    }

    public function testAListWithoutThisPlatformReportsNothing(): void
    {
        $account = AccountMother::fromName('Hoteles Ejemplo');
        $this->accounts->add($account);
        $this->users->add(UserMother::fromUsernameAndRoleAndAccount('ana@hotelesejemplo.com', Role::Owner, $account->id()));

        $this->createSUT()->handle($this->event(['balance']), UserMother::adminUser());

        $this->assertSame([], $this->published());
    }

    /**
     * @param list<string> $platforms
     */
    private function event(array $platforms): ReceivedIntegrationEvent
    {
        return ReceivedIntegrationEventMother::from(
            type: 'erp.user-snapshot.requested',
            source: self::SOURCE,
            payload: ['platforms' => $platforms],
        );
    }

    private function createSUT(): UserSnapshotRequestedHandler
    {
        return new UserSnapshotRequestedHandler(
            $this->guard(),
            new ListReportableUsersService($this->users, $this->accounts, $this->userAuthorizer()),
            $this->catalog,
            $this->publisher,
            $this->logger,
        );
    }
}
