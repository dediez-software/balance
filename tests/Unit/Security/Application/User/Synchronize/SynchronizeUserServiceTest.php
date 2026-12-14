<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\User\Synchronize;

use App\Security\Application\Synchronization\ReplicaManagementPolicy;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Application\User\Register\RegisterUserService;
use App\Security\Application\User\Synchronize\SynchronizeUserOutcome;
use App\Security\Application\User\Synchronize\SynchronizeUserRequest;
use App\Security\Application\User\Synchronize\SynchronizeUserService;
use App\Security\Domain\Model\Account\Account;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\User;
use App\Security\Domain\Model\User\UserAlreadyLinkedException;
use App\Security\Domain\Model\User\UserId;
use App\Security\Infrastructure\Integration\DefaultSynchronizedRoleCatalog;
use App\Security\Infrastructure\Persistence\InMemory\Repository\InMemoryAccountRepository;
use App\Security\Infrastructure\Persistence\InMemory\Repository\InMemoryUserRepository;
use App\Security\Infrastructure\Symfony\Security\Md5PasswordHasher;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Security\Application\Synchronization\ReplicaManagementPolicyMother;
use App\Tests\Unit\Security\Application\User\UserAuthorizerMother;
use App\Tests\Unit\Security\Domain\Model\Account\AccountMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use PHPUnit\Framework\TestCase;

class SynchronizeUserServiceTest extends TestCase
{
    private InMemoryUserRepository $users;

    private InMemoryAccountRepository $accounts;

    private Account $account;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();

        $this->users = new InMemoryUserRepository();
        $this->accounts = new InMemoryAccountRepository();
        $this->account = AccountMother::linkedTo('Minotour', 'erp-account-1');
        $this->accounts->add($this->account);
    }

    public function testCreatesTheUserInTheAccountWithItsRoles(): void
    {
        $response = $this->createSUT()($this->grant('user@dediez.software', [Role::Owner]), UserMother::adminUser());

        $this->assertSame(SynchronizeUserOutcome::Applied, $response->outcome);
        $this->assertInstanceOf(User::class, $response->user);
        $this->assertSame($this->account, $response->account);
        $this->assertSame('erp-user-1', $response->user->userRef());
        $this->assertNotNull($response->user->accountId());
        $this->assertTrue($this->account->id()->equals($response->user->accountId()));
        $this->assertTrue($response->user->hasRole(Role::Owner));
        $this->assertNotNull($this->users->findByReference('erp-user-1'));
    }

    public function testCreatesTheUserInReplicaWhileProcessingAnIncomingEvent(): void
    {
        $sut = $this->createSUT(ReplicaManagementPolicyMother::replica(processing: true));

        $response = $sut($this->grant('user@dediez.software', [Role::Owner]), UserMother::adminUser());

        $this->assertSame(SynchronizeUserOutcome::Applied, $response->outcome);
        $this->assertNotNull($this->users->findByUsername('user@dediez.software'));
    }

    public function testResolvesTheAccountByLocalId(): void
    {
        $account = AccountMother::fromName('Unlinked');
        $this->accounts->add($account);

        $response = $this->createSUT()($this->grant('user@dediez.software', [], localAccountId: $account->id(), accountRef: 'erp-unknown'), UserMother::adminUser());

        $this->assertSame(SynchronizeUserOutcome::Applied, $response->outcome);
        $this->assertSame($account, $response->account);
    }

    public function testLinksAnUnlinkedUserWithTheSameUsername(): void
    {
        $existing = UserMother::fromUsernameAndRoleAndAccount('user@dediez.software', Role::User, $this->account->id());
        $this->users->add($existing);

        $response = $this->createSUT()($this->grant('user@dediez.software', [Role::Owner]), UserMother::adminUser());

        $this->assertSame($existing, $response->user);
        $this->assertSame('erp-user-1', $existing->userRef());
        $this->assertTrue($existing->hasRole(Role::Owner));
    }

    public function testAUserOfAnotherAccountIsAConflict(): void
    {
        $existing = UserMother::fromUsernameAndRoleAndAccount('user@dediez.software', Role::User, AccountId::generate());
        $this->users->add($existing);

        $response = $this->createSUT()($this->grant('user@dediez.software', [Role::Owner]), UserMother::adminUser());

        $this->assertSame(SynchronizeUserOutcome::Conflict, $response->outcome);
        $this->assertSame(SynchronizeUserService::REASON_OTHER_ACCOUNT, $response->reason);
        $this->assertNull($existing->userRef());
        $this->assertFalse($existing->hasRole(Role::Owner));
    }

    public function testAUserWithoutAccountIsAConflict(): void
    {
        $existing = UserMother::fromUsernameAndRole('user@dediez.software', Role::Admin);
        $this->users->add($existing);

        $response = $this->createSUT()($this->grant('user@dediez.software', [Role::Owner]), UserMother::adminUser());

        $this->assertSame(SynchronizeUserOutcome::Conflict, $response->outcome);
        $this->assertSame(SynchronizeUserService::REASON_OTHER_ACCOUNT, $response->reason);
        $this->assertNull($existing->userRef());
    }

    public function testTheIntegrationUserIsAConflict(): void
    {
        $performBy = UserMother::fromUsernameAndRoleAndAccount('integration@dediez.software', Role::Admin, $this->account->id());
        $performBy->linkReference('erp-user-1');
        $this->users->add($performBy);

        $response = $this->createSUT()($this->grant('integration@dediez.software', []), $performBy);

        $this->assertSame(SynchronizeUserOutcome::Conflict, $response->outcome);
        $this->assertSame(SynchronizeUserService::REASON_INTEGRATION_USER, $response->reason);
        $this->assertTrue($performBy->hasRole(Role::Admin));
    }

    public function testRestoresARemovedLinkedUser(): void
    {
        $user = UserMother::linkedTo('user@dediez.software', $this->account->id(), 'erp-user-1', Role::Owner);
        $this->users->add($user);
        $user->remove();

        $response = $this->createSUT()($this->grant('user@dediez.software', [Role::Owner]), UserMother::adminUser());

        $this->assertSame(SynchronizeUserOutcome::Applied, $response->outcome);
        $this->assertFalse($user->isRemoved());
        $this->assertNotNull($this->users->find($user->id()));
    }

    public function testRestoringWhenTheUsernameIsTakenIsAConflict(): void
    {
        $user = UserMother::linkedTo('user@dediez.software', $this->account->id(), 'erp-user-1');
        $this->users->add($user);
        $user->remove();
        $this->users->add(UserMother::fromUsernameAndRoleAndAccount('user@dediez.software', Role::User, $this->account->id()));

        $response = $this->createSUT()($this->grant('user@dediez.software', []), UserMother::adminUser());

        $this->assertSame(SynchronizeUserOutcome::Conflict, $response->outcome);
        $this->assertSame(SynchronizeUserService::REASON_USERNAME_TAKEN, $response->reason);
        $this->assertTrue($user->isRemoved());
    }

    public function testCreatingWithAUsernameTakenByALinkedUserIsAConflict(): void
    {
        $this->users->add(UserMother::linkedTo('user@dediez.software', $this->account->id(), 'erp-other'));

        $response = $this->createSUT()($this->grant('user@dediez.software', [Role::Owner]), UserMother::adminUser());

        $this->assertSame(SynchronizeUserOutcome::Conflict, $response->outcome);
        $this->assertSame(SynchronizeUserService::REASON_USERNAME_TAKEN, $response->reason);
        $this->assertNull($this->users->findByReference('erp-user-1'));
        $this->assertCount(1, $this->users->findByAccountId($this->account->id()));
    }

    public function testLinkingAReferenceTakenByAnotherUserIsAConflict(): void
    {
        $holder = UserMother::linkedTo('holder@dediez.software', $this->account->id(), 'erp-user-1');
        $this->users->add($holder);
        $user = UserMother::fromUsernameAndRoleAndAccount('user@dediez.software', Role::User, $this->account->id());
        $this->users->add($user);

        $response = $this->createSUT()($this->grant('user@dediez.software', [Role::Owner], localUserId: $user->id()), UserMother::adminUser());

        $this->assertSame(SynchronizeUserOutcome::Conflict, $response->outcome);
        $this->assertSame(SynchronizeUserService::REASON_REFERENCE_TAKEN, $response->reason);
        $this->assertNull($user->userRef());
        $this->assertFalse($user->hasRole(Role::Owner));
        $this->assertSame($holder, $this->users->findByReference('erp-user-1'));
    }

    public function testRevokingWithAReferenceTakenByAnotherUserIsAConflict(): void
    {
        $this->users->add(UserMother::linkedTo('holder@dediez.software', $this->account->id(), 'erp-user-1'));
        $user = UserMother::fromUsernameAndRoleAndAccount('user@dediez.software', Role::User, $this->account->id());
        $this->users->add($user);

        $response = $this->createSUT()($this->revoke($user->id()), UserMother::adminUser());

        $this->assertSame(SynchronizeUserOutcome::Conflict, $response->outcome);
        $this->assertSame(SynchronizeUserService::REASON_REFERENCE_TAKEN, $response->reason);
        $this->assertNull($user->userRef());
        $this->assertFalse($user->isRemoved());
    }

    /**
     * @return iterable<string, array{0: list<Role>, 1: list<Role>, 2: list<Role>}>
     */
    public static function rolesTable(): iterable
    {
        yield 'grants owner' => [[], [Role::Owner], [Role::Owner]];
        yield 'removes admin' => [[Role::Admin], [], []];
        yield 'keeps roles outside the catalog' => [[Role::SuperAdmin, Role::Admin], [Role::Owner], [Role::SuperAdmin, Role::Owner]];
        yield 'keeps owner' => [[Role::Owner], [Role::Owner], [Role::Owner]];
    }

    /**
     * @param list<Role> $before
     * @param list<Role> $received
     * @param list<Role> $after
     *
     * @dataProvider rolesTable
     */
    public function testEqualizesTheCatalogRoles(array $before, array $received, array $after): void
    {
        $user = UserMother::linkedTo('user@dediez.software', $this->account->id(), 'erp-user-1', ...$before);
        $this->users->add($user);

        $this->createSUT()($this->grant('user@dediez.software', $received), UserMother::adminUser());

        $this->assertSame($after, array_values(array_filter($user->roles(), fn(Role $role): bool => Role::User !== $role)));
    }

    public function testRevokingRemovesTheLinkedUser(): void
    {
        $user = UserMother::linkedTo('user@dediez.software', $this->account->id(), 'erp-user-1', Role::Owner);
        $this->users->add($user);

        $response = $this->createSUT()($this->revoke(), UserMother::adminUser());

        $this->assertSame(SynchronizeUserOutcome::Applied, $response->outcome);
        $this->assertTrue($user->isRemoved());
        $this->assertNull($this->users->find($user->id()));
    }

    public function testRevokingLinksAndRemovesTheUserFoundByLocalId(): void
    {
        $user = UserMother::fromUsernameAndRoleAndAccount('user@dediez.software', Role::User, $this->account->id());
        $this->users->add($user);

        $response = $this->createSUT()($this->revoke($user->id()), UserMother::adminUser());

        $this->assertSame(SynchronizeUserOutcome::Applied, $response->outcome);
        $this->assertSame('erp-user-1', $user->userRef());
        $this->assertTrue($user->isRemoved());
    }

    public function testRevokingWithoutLinkedUserIsIgnored(): void
    {
        $unlinked = UserMother::fromUsernameAndRoleAndAccount('user@dediez.software', Role::User, $this->account->id());
        $this->users->add($unlinked);

        $response = $this->createSUT()($this->revoke(), UserMother::adminUser());

        $this->assertSame(SynchronizeUserOutcome::Ignored, $response->outcome);
        $this->assertFalse($unlinked->isRemoved());
    }

    public function testRevokingAnAlreadyRemovedLinkedUserIsApplied(): void
    {
        $user = UserMother::linkedTo('user@dediez.software', $this->account->id(), 'erp-user-1');
        $user->remove();
        $this->users->add($user);

        $response = $this->createSUT()($this->revoke(), UserMother::adminUser());

        $this->assertSame(SynchronizeUserOutcome::Applied, $response->outcome);
        $this->assertTrue($user->isRemoved());
    }

    public function testAnUnresolvedAccountIsIgnored(): void
    {
        $response = $this->createSUT()($this->grant('user@dediez.software', [], accountRef: 'erp-unknown'), UserMother::adminUser());

        $this->assertSame(SynchronizeUserOutcome::Ignored, $response->outcome);
        $this->assertNull($this->users->findByUsername('user@dediez.software'));
    }

    public function testARemovedAccountIsIgnored(): void
    {
        $this->account->remove();

        $response = $this->createSUT()($this->grant('user@dediez.software', []), UserMother::adminUser());

        $this->assertSame(SynchronizeUserOutcome::Ignored, $response->outcome);
    }

    public function testLinkingToAnotherReferenceThrows(): void
    {
        $user = UserMother::linkedTo('user@dediez.software', $this->account->id(), 'erp-other');
        $this->users->add($user);

        $this->expectException(UserAlreadyLinkedException::class);

        $this->createSUT()($this->grant('user@dediez.software', [], localUserId: $user->id()), UserMother::adminUser());
    }

    public function testOwnerIsUnauthorized(): void
    {
        $this->expectException(UnauthorizedActionException::class);

        $this->createSUT()($this->grant('user@dediez.software', []), UserMother::ownerUser());
    }

    /**
     * @param list<Role> $roles
     */
    private function grant(
        string $username,
        array $roles,
        string $accountRef = 'erp-account-1',
        ?AccountId $localAccountId = null,
        ?UserId $localUserId = null,
    ): SynchronizeUserRequest {
        return new SynchronizeUserRequest('erp-user-1', $accountRef, $localAccountId, $localUserId, $username, true, $roles);
    }

    private function revoke(?UserId $localUserId = null): SynchronizeUserRequest
    {
        return new SynchronizeUserRequest('erp-user-1', 'erp-account-1', null, $localUserId, null, false);
    }

    private function createSUT(?ReplicaManagementPolicy $replicaPolicy = null): SynchronizeUserService
    {
        $authorizer = UserAuthorizerMother::create($replicaPolicy);

        return new SynchronizeUserService(
            $this->users,
            $this->accounts,
            $authorizer,
            new RegisterUserService($this->users, new Md5PasswordHasher(), $authorizer),
            new DefaultSynchronizedRoleCatalog(),
        );
    }
}
