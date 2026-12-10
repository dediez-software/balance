<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Infrastructure\Integration;

use App\Security\Application\Account\ConsultantPolicy;
use App\Security\Application\Account\Register\RegisterAccountService;
use App\Security\Application\Account\Synchronize\SynchronizeAccountService;
use App\Security\Domain\Model\Account\AccountFilter;
use App\Security\Infrastructure\Integration\AccountSynchronizedHandler;
use App\Shared\Application\Integration\AccountSynchronizationMode;
use App\Shared\Application\Integration\ReceivedIntegrationEvent;
use App\Tests\Unit\Security\Domain\Model\Account\AccountMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Shared\Infrastructure\Integration\ReceivedIntegrationEventMother;

class AccountSynchronizedHandlerTest extends SynchronizationHandlerTestCase
{
    public function testSupportsTheEventOnlyInReplicaMode(): void
    {
        $sut = $this->createSUT();

        $this->assertTrue($sut->supports('erp.account.synchronized', 1));
        $this->assertFalse($sut->supports('erp.account.synchronized', 2));
        $this->assertFalse($sut->supports('erp.user.synchronized', 1));

        $this->synchronizationSettings->changeMode(AccountSynchronizationMode::Source);
        $this->assertFalse($sut->supports('erp.account.synchronized', 1));

        $this->synchronizationSettings->changeMode(AccountSynchronizationMode::Disabled);
        $this->assertFalse($sut->supports('erp.account.synchronized', 1));
    }

    public function testIgnoresEventsFromAnUnexpectedSource(): void
    {
        $this->createSUT()->handle($this->event(source: 'waste'), UserMother::adminUser());

        $this->assertSame([], $this->accounts->findByFilter(new AccountFilter(limit: 0)));
        $this->assertSame([], $this->published());
        $this->assertSame(['warning'], $this->logger->levels());
    }

    public function testIgnoresEventsWithoutEntryForThisPlatform(): void
    {
        $this->createSUT()->handle($this->event(platform: 'balance'), UserMother::adminUser());

        $this->assertNull($this->accounts->findByReference('erp-account-1'));
        $this->assertSame([], $this->published());
    }

    public function testGrantingCreatesTheAccountAndReportsIt(): void
    {
        $this->createSUT()->handle($this->event(), UserMother::adminUser());

        $account = $this->accounts->findByReference('erp-account-1');
        $published = $this->published();

        $this->assertNotNull($account);
        $this->assertSame('Hoteles Ejemplo', $account->name());
        $this->assertCount(1, $published);
        $this->assertSame('platform.account.reported', $published[0]->type());
        $this->assertSame((string) $account->id(), $published[0]->aggregateId());
        $this->assertSame('erp-account-1', $published[0]->accountRef());
        $this->assertSame('erp-account-1', $this->payloadOf($published[0])['accountRef']);
        $this->assertTrue($this->payloadOf($published[0])['active']);
    }

    public function testRevokingWithoutLinkedAccountPublishesNothing(): void
    {
        $this->createSUT()->handle($this->event(granted: false), UserMother::adminUser());

        $this->assertNull($this->accounts->findByReference('erp-account-1'));
        $this->assertSame([], $this->published());
    }

    public function testRevokingDeactivatesTheLinkedAccountAndReportsIt(): void
    {
        $account = AccountMother::linkedTo('Hoteles Ejemplo', 'erp-account-1');
        $this->accounts->add($account);

        $this->createSUT()->handle($this->event(granted: false), UserMother::adminUser());

        $published = $this->published();

        $this->assertFalse($account->isActive());
        $this->assertCount(1, $published);
        $this->assertFalse($this->payloadOf($published[0])['active']);
    }

    public function testALinkConflictIsLoggedAndNotPropagated(): void
    {
        $account = AccountMother::linkedTo('Hoteles Ejemplo', 'erp-other');
        $this->accounts->add($account);

        $this->createSUT()->handle($this->event(localAccountId: (string) $account->id()), UserMother::adminUser());

        $this->assertSame([], $this->published());
        $this->assertContains('warning', $this->logger->levels());
        $this->assertSame('erp-other', $account->accountRef());
    }

    public function testAReferenceTakenByAnotherAccountIsLoggedAndNotPropagated(): void
    {
        $this->accounts->add(AccountMother::linkedTo('Holder', 'erp-account-1'));
        $account = AccountMother::fromName('Hoteles Ejemplo');
        $this->accounts->add($account);

        $this->createSUT()->handle($this->event(localAccountId: (string) $account->id()), UserMother::adminUser());

        $this->assertSame([], $this->published());
        $this->assertContains('warning', $this->logger->levels());
        $this->assertNull($account->accountRef());
    }

    private function event(
        string $source = self::SOURCE,
        string $platform = self::PLATFORM,
        bool $granted = true,
        ?string $localAccountId = null,
    ): ReceivedIntegrationEvent {
        return ReceivedIntegrationEventMother::from(
            type: 'erp.account.synchronized',
            source: $source,
            aggregateId: 'erp-account-1',
            accountRef: 'erp-account-1',
            payload: [
                'accountRef' => 'erp-account-1',
                'name' => 'Hoteles Ejemplo',
                'active' => true,
                'removed' => false,
                'type' => 'Standard',
                'consultantAccountRef' => null,
                'platforms' => [
                    ['platform' => 'data-platform', 'granted' => true, 'accountId' => '1532'],
                    ['platform' => $platform, 'granted' => $granted, 'accountId' => $localAccountId],
                ],
            ],
        );
    }

    private function createSUT(): AccountSynchronizedHandler
    {
        $authorizer = $this->accountAuthorizer();

        return new AccountSynchronizedHandler(
            $this->guard(),
            new SynchronizeAccountService($this->accounts, $authorizer, new ConsultantPolicy($this->accounts), new RegisterAccountService($this->accounts, $authorizer)),
            $this->publisher,
            $this->logger,
        );
    }
}
