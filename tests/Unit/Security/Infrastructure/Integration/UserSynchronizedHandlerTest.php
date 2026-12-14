<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Infrastructure\Integration;

use App\Security\Application\User\Register\RegisterUserService;
use App\Security\Application\User\Synchronize\SynchronizeUserService;
use App\Security\Domain\Model\Account\Account;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\Role;
use App\Security\Infrastructure\Integration\UserSynchronizedHandler;
use App\Security\Infrastructure\Symfony\Security\Md5PasswordHasher;
use App\Shared\Application\Integration\AccountSynchronizationMode;
use App\Shared\Application\Integration\ReceivedIntegrationEvent;
use App\Tests\Unit\Security\Domain\Model\Account\AccountMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Shared\Infrastructure\Integration\ReceivedIntegrationEventMother;

class UserSynchronizedHandlerTest extends SynchronizationHandlerTestCase
{
    private Account $account;

    protected function setUp(): void
    {
        parent::setUp();

        $this->account = AccountMother::linkedTo('Hoteles Ejemplo', 'erp-account-1');
        $this->accounts->add($this->account);
    }

    public function testSupportsTheEventOnlyInReplicaMode(): void
    {
        $sut = $this->createSUT();

        $this->assertTrue($sut->supports('erp.user.synchronized', 1));
        $this->assertFalse($sut->supports('erp.user.synchronized', 2));

        $this->synchronizationSettings->changeMode(AccountSynchronizationMode::Source);
        $this->assertFalse($sut->supports('erp.user.synchronized', 1));
    }

    public function testGrantingCreatesTheUserAndReportsItWithItsCatalogRoles(): void
    {
        $this->createSUT()->handle($this->event(['ROLE_OWNER', 'ROLE_AUDITOR', 'ROLE_SUPER_ADMIN']), UserMother::adminUser());

        $user = $this->users->findByReference('erp-user-1');
        $published = $this->published();

        $this->assertNotNull($user);
        $this->assertTrue($user->hasRole(Role::Owner));
        $this->assertFalse($user->hasRole(Role::SuperAdmin));
        $this->assertCount(1, $published);
        $this->assertSame('platform.user.reported', $published[0]->type());
        $this->assertSame((string) $user->id(), $published[0]->aggregateId());
        $this->assertSame('erp-account-1', $published[0]->accountRef());
        $this->assertSame(['ROLE_OWNER'], $this->payloadOf($published[0])['roles']);
        $this->assertSame('erp-user-1', $this->payloadOf($published[0])['userRef']);
        $this->assertArrayNotHasKey('accountRef', $this->payloadOf($published[0]));
    }

    public function testAConflictIsLoggedWithoutResponse(): void
    {
        $this->users->add(UserMother::fromUsernameAndRoleAndAccount('ana@hotelesejemplo.com', Role::User, AccountId::generate()));

        $this->createSUT()->handle($this->event(['ROLE_OWNER']), UserMother::adminUser());

        $this->assertSame([], $this->published());
        $this->assertContains('warning', $this->logger->levels());
    }

    public function testALinkConflictIsLoggedAndNotPropagated(): void
    {
        $user = UserMother::linkedTo('ana@hotelesejemplo.com', $this->account->id(), 'erp-other');
        $this->users->add($user);

        $this->createSUT()->handle($this->event(['ROLE_OWNER'], userId: (string) $user->id()), UserMother::adminUser());

        $this->assertSame([], $this->published());
        $this->assertContains('warning', $this->logger->levels());
        $this->assertSame('erp-other', $user->userRef());
    }

    public function testAReferenceTakenByAnotherUserIsLoggedWithoutResponse(): void
    {
        $this->users->add(UserMother::linkedTo('holder@hotelesejemplo.com', $this->account->id(), 'erp-user-1'));
        $user = UserMother::fromUsernameAndRoleAndAccount('ana@hotelesejemplo.com', Role::User, $this->account->id());
        $this->users->add($user);

        $this->createSUT()->handle($this->event(['ROLE_OWNER'], userId: (string) $user->id()), UserMother::adminUser());

        $this->assertSame([], $this->published());
        $this->assertContains('warning', $this->logger->levels());
        $this->assertNull($user->userRef());
    }

    public function testIgnoresEventsWithoutEntryForThisPlatform(): void
    {
        $this->createSUT()->handle($this->event(['ROLE_OWNER'], platform: 'balance'), UserMother::adminUser());

        $this->assertNull($this->users->findByReference('erp-user-1'));
        $this->assertSame([], $this->published());
    }

    public function testIgnoresEventsFromAnUnexpectedSource(): void
    {
        $this->createSUT()->handle($this->event(['ROLE_OWNER'], source: 'balance'), UserMother::adminUser());

        $this->assertNull($this->users->findByReference('erp-user-1'));
        $this->assertSame(['warning'], $this->logger->levels());
    }

    public function testRevokingWithoutLinkedUserPublishesNothing(): void
    {
        $this->createSUT()->handle($this->event([], granted: false), UserMother::adminUser());

        $this->assertSame([], $this->published());
    }

    /**
     * @param list<string> $roles
     */
    private function event(array $roles, string $source = self::SOURCE, string $platform = self::PLATFORM, bool $granted = true, ?string $userId = null): ReceivedIntegrationEvent
    {
        return ReceivedIntegrationEventMother::from(
            type: 'erp.user.synchronized',
            source: $source,
            aggregateId: 'erp-user-1',
            accountRef: 'erp-account-1',
            payload: [
                'userRef' => 'erp-user-1',
                'accountRef' => 'erp-account-1',
                'username' => 'ana@hotelesejemplo.com',
                'removed' => false,
                'platforms' => [
                    ['platform' => $platform, 'granted' => $granted, 'roles' => $roles, 'accountId' => null, 'userId' => $userId],
                ],
            ],
        );
    }

    private function createSUT(): UserSynchronizedHandler
    {
        $authorizer = $this->userAuthorizer();

        return new UserSynchronizedHandler(
            $this->guard(),
            new SynchronizeUserService($this->users, $this->accounts, $authorizer, new RegisterUserService($this->users, new Md5PasswordHasher(), $authorizer), $this->catalog),
            $this->catalog,
            $this->publisher,
            $this->logger,
        );
    }
}
