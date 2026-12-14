<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Infrastructure\Integration;

use App\Security\Application\Account\Report\ListReportableAccountsService;
use App\Security\Infrastructure\Integration\AccountSnapshotRequestedHandler;
use App\Shared\Application\Integration\AccountSynchronizationMode;
use App\Shared\Application\Integration\ReceivedIntegrationEvent;
use App\Tests\Unit\Security\Domain\Model\Account\AccountMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Shared\Infrastructure\Integration\ReceivedIntegrationEventMother;

class AccountSnapshotRequestedHandlerTest extends SynchronizationHandlerTestCase
{
    public function testSupportsTheEventOnlyInReplicaMode(): void
    {
        $sut = $this->createSUT();

        $this->assertTrue($sut->supports('erp.account-snapshot.requested', 1));
        $this->assertFalse($sut->supports('erp.user-snapshot.requested', 1));

        $this->synchronizationSettings->changeMode(AccountSynchronizationMode::Disabled);
        $this->assertFalse($sut->supports('erp.account-snapshot.requested', 1));
    }

    public function testAnEmptyListReportsEveryAccountWithConsultantsFirst(): void
    {
        $standard = AccountMother::fromName('Standard');
        $consultant = AccountMother::consultantAccount();
        $this->accounts->add($standard);
        $this->accounts->add($consultant);

        $this->createSUT()->handle($this->event([]), UserMother::adminUser());

        $published = $this->published();

        $this->assertCount(2, $published);
        $this->assertSame((string) $consultant->id(), $published[0]->aggregateId());
        $this->assertSame((string) $standard->id(), $published[1]->aggregateId());
    }

    public function testAListWithThisPlatformReportsTheAccounts(): void
    {
        $this->accounts->add(AccountMother::fromName('Standard'));

        $this->createSUT()->handle($this->event(['balance', self::PLATFORM]), UserMother::adminUser());

        $this->assertCount(1, $this->published());
    }

    public function testAListWithoutThisPlatformReportsNothing(): void
    {
        $this->accounts->add(AccountMother::fromName('Standard'));

        $this->createSUT()->handle($this->event(['balance']), UserMother::adminUser());

        $this->assertSame([], $this->published());
    }

    public function testIgnoresEventsFromAnUnexpectedSource(): void
    {
        $this->accounts->add(AccountMother::fromName('Standard'));

        $this->createSUT()->handle($this->event([], 'balance'), UserMother::adminUser());

        $this->assertSame([], $this->published());
        $this->assertSame(['warning'], $this->logger->levels());
    }

    /**
     * @param list<string> $platforms
     */
    private function event(array $platforms, string $source = self::SOURCE): ReceivedIntegrationEvent
    {
        return ReceivedIntegrationEventMother::from(
            type: 'erp.account-snapshot.requested',
            source: $source,
            payload: ['platforms' => $platforms],
        );
    }

    private function createSUT(): AccountSnapshotRequestedHandler
    {
        return new AccountSnapshotRequestedHandler(
            $this->guard(),
            new ListReportableAccountsService($this->accounts, $this->accountAuthorizer()),
            $this->publisher,
            $this->logger,
        );
    }
}
