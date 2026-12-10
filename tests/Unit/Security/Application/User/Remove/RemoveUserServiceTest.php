<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\User\Remove;

use App\Security\Application\Synchronization\ReplicaManagementPolicy;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Application\User\Remove\RemoveUserRequest;
use App\Security\Application\User\Remove\RemoveUserService;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\User\Role;
use App\Security\Domain\Model\User\UserRemoved;
use App\Security\Infrastructure\Persistence\InMemory\Repository\InMemoryUserRepository;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Security\Application\Synchronization\ReplicaManagementPolicyMother;
use App\Tests\Unit\Security\Application\User\UserAuthorizerMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;

class RemoveUserServiceTest extends TestCase
{
    private SpyDomainEventSubscriber $spySubscriber;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();

        $this->spySubscriber = new SpyDomainEventSubscriber();
    }

    public function testInvoke(): void
    {
        $repository = new InMemoryUserRepository();

        $sut = $this->createSUT($repository);

        $user = UserMother::registeredUser();

        $performBy = UserMother::adminUser();

        $repository->add($user);

        $request = new RemoveUserRequest(
            userId: $user->id(),
        );

        $result = $sut($request, $performBy);

        $this->assertTrue($user->id()->equals($result->userId));

        $userPersisted = $repository->find($result->userId);

        $this->assertNull($userPersisted);

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertNotNull($lastEvent);
        $this->assertTrue($lastEvent instanceof UserRemoved);
    }

    public function testUnauthorizedAccess(): void
    {
        $this->expectException(UnauthorizedActionException::class);

        $repository = new InMemoryUserRepository();

        $sut = $this->createSUT($repository);

        $user = UserMother::registeredUser();

        $performBy = UserMother::ownerUser();

        $repository->add($user);

        $request = new RemoveUserRequest(
            userId: $user->id(),
        );

        $sut($request, $performBy);
    }

    public function testAdminCannotRemoveSuperAdmin(): void
    {
        $repository = new InMemoryUserRepository();

        $superAdmin = UserMother::superAdminUser();
        $repository->add($superAdmin);

        try {
            $this->createSUT($repository)(new RemoveUserRequest(userId: $superAdmin->id()), UserMother::adminUser());
            $this->fail('UnauthorizedActionException was not thrown');
        } catch (UnauthorizedActionException) {
        }

        $this->assertNotNull($repository->find($superAdmin->id()));
        $this->assertFalse($superAdmin->isRemoved());
    }

    public function testIsHandle(): void
    {
        $repository = new InMemoryUserRepository();

        $sut = $this->createSUT($repository);

        $user = UserMother::random();

        $result = $sut->isHandled(new RemoveUserRequest(
            userId: $user->id(),
        ));

        $this->assertTrue($result);
    }

    public function testInReplicaRemovingAUserWithAccountIsUnauthorized(): void
    {
        $repository = new InMemoryUserRepository();
        $user = UserMother::fromUsernameAndRoleAndAccount('user@dediez.software', Role::User, AccountId::generate());
        $repository->add($user);

        $this->expectException(UnauthorizedActionException::class);

        $this->createSUT($repository, ReplicaManagementPolicyMother::replica())(new RemoveUserRequest(userId: $user->id()), UserMother::adminUser());
    }

    private function createSUT(InMemoryUserRepository $repository, ?ReplicaManagementPolicy $replicaPolicy = null): RemoveUserService
    {
        return new RemoveUserService($repository, UserAuthorizerMother::create($replicaPolicy));
    }
}
