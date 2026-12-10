<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\Account\Register;

use App\Security\Application\Account\Register\RegisterAccountRequest;
use App\Security\Application\Account\Register\RegisterAccountService;
use App\Security\Application\Synchronization\ReplicaManagementPolicy;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Domain\Model\Account\AccountRegistered;
use App\Security\Domain\Model\Account\AccountType;
use App\Security\Infrastructure\Persistence\InMemory\Repository\InMemoryAccountRepository;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Security\Application\Account\AccountAuthorizerMother;
use App\Tests\Unit\Security\Application\Synchronization\ReplicaManagementPolicyMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;

class RegisterAccountServiceTest extends TestCase
{
    private SpyDomainEventSubscriber $spySubscriber;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();

        $this->spySubscriber = new SpyDomainEventSubscriber();
    }

    public function testUseCase(): void
    {
        $repository = new InMemoryAccountRepository();

        $user = UserMother::adminUser();

        $sut = $this->createSUT($repository);

        $request = new RegisterAccountRequest(
            name: 'Company ABC',
            active: true,
        );

        $result = $sut($request, $user);

        $this->assertNotEmpty((string) $result->accountId);
        $this->assertEquals(36, strlen((string) $result->accountId));

        $accountPersisted = $repository->find($result->accountId);

        $this->assertNotNull($accountPersisted);

        $lastEvent = $this->spySubscriber->lastEvent();

        $this->assertNotNull($lastEvent);
        $this->assertTrue($lastEvent instanceof AccountRegistered);
        $this->assertEquals('Company ABC', $lastEvent->name());
        $this->assertTrue($accountPersisted->id()->equals($lastEvent->accountId()));
    }

    public function testUseCaseRegistersConsultant(): void
    {
        $repository = new InMemoryAccountRepository();

        $sut = $this->createSUT($repository);

        $request = new RegisterAccountRequest(
            name: 'Company ABC',
            active: true,
            type: AccountType::Consultant,
        );

        $result = $sut($request, UserMother::adminUser());

        $accountPersisted = $repository->find($result->accountId);

        $this->assertSame(AccountType::Consultant, $result->type);
        $this->assertNotNull($accountPersisted);
        $this->assertTrue($accountPersisted->isConsultant());
    }

    public function testUnauthorizedAccess(): void
    {
        $this->expectException(UnauthorizedActionException::class);

        $repository = new InMemoryAccountRepository();

        $user = UserMother::ownerUser();

        $sut = $this->createSUT($repository);

        $request = new RegisterAccountRequest(
            name: 'Company ABC',
            active: true,
        );

        $sut($request, $user);
    }

    public function testIsHandle(): void
    {
        $repository = new InMemoryAccountRepository();

        $sut = $this->createSUT($repository);

        $result = $sut->isHandled(new RegisterAccountRequest(
            name: 'Company ABCDE',
            active: true,
        ));

        $this->assertTrue($result);
    }

    public function testInReplicaRegisteringAnAccountIsUnauthorized(): void
    {
        $sut = $this->createSUT(new InMemoryAccountRepository(), ReplicaManagementPolicyMother::replica());

        $this->expectException(UnauthorizedActionException::class);

        $sut(new RegisterAccountRequest('MyAccount', true), UserMother::adminUser());
    }

    private function createSUT(InMemoryAccountRepository $repository, ?ReplicaManagementPolicy $replicaPolicy = null): RegisterAccountService
    {
        $replicaPolicy ??= ReplicaManagementPolicyMother::permissive();
        $authorizer = AccountAuthorizerMother::create($replicaPolicy);

        return new RegisterAccountService($repository, $authorizer);
    }
}
