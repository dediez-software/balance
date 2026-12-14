<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\Account\Synchronize;

use App\Security\Application\Account\ConsultantPolicy;
use App\Security\Application\Account\Register\RegisterAccountService;
use App\Security\Application\Account\Synchronize\SynchronizeAccountRequest;
use App\Security\Application\Account\Synchronize\SynchronizeAccountService;
use App\Security\Application\Synchronization\ReplicaManagementPolicy;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Domain\Model\Account\Account;
use App\Security\Domain\Model\Account\AccountAlreadyLinkedException;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\Account\AccountReferenceLinked;
use App\Security\Domain\Model\Account\AccountRegistered;
use App\Security\Domain\Model\Account\AccountType;
use App\Security\Infrastructure\Persistence\InMemory\Repository\InMemoryAccountRepository;
use App\Shared\Domain\Event\DomainEventPublisher;
use App\Tests\Unit\Security\Application\Account\AccountAuthorizerMother;
use App\Tests\Unit\Security\Application\Synchronization\ReplicaManagementPolicyMother;
use App\Tests\Unit\Security\Domain\Model\Account\AccountMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use App\Tests\Unit\Shared\Domain\Event\SpyDomainEventSubscriber;
use PHPUnit\Framework\TestCase;

class SynchronizeAccountServiceTest extends TestCase
{
    private SpyDomainEventSubscriber $spySubscriber;

    private InMemoryAccountRepository $repository;

    protected function setUp(): void
    {
        DomainEventPublisher::instance()->reset();

        $this->spySubscriber = new SpyDomainEventSubscriber();
        $this->repository = new InMemoryAccountRepository();
    }

    public function testCreatesTheAccountWhenThereIsNoEquivalent(): void
    {
        $response = $this->createSUT()($this->activate('erp-1', 'Minotour', AccountType::Consultant), UserMother::adminUser());

        $account = $response->account;

        $this->assertInstanceOf(Account::class, $account);
        $this->assertSame('Minotour', $account->name());
        $this->assertSame('erp-1', $account->accountRef());
        $this->assertTrue($account->isActive());
        $this->assertSame(AccountType::Consultant, $account->type());
        $this->assertNotNull($this->repository->find($account->id()));
        $this->assertSame([], $response->warnings);
        $this->assertContainsEventOf(AccountRegistered::class);
        $this->assertContainsEventOf(AccountReferenceLinked::class);
    }

    public function testCreatesTheAccountInReplicaWhileProcessingAnIncomingEvent(): void
    {
        $sut = $this->createSUT(ReplicaManagementPolicyMother::replica(processing: true));

        $response = $sut($this->activate('erp-1', 'Minotour'), UserMother::adminUser());

        $this->assertInstanceOf(Account::class, $response->account);
        $this->assertNotNull($this->repository->find($response->account->id()));
    }

    public function testLinksAnUnlinkedAccountWithExactlyTheSameName(): void
    {
        $existing = AccountMother::fromName('Minotour');
        $existing->changeStatus(false);
        $this->repository->add($existing);

        $response = $this->createSUT()($this->activate('erp-1', 'Minotour'), UserMother::adminUser());

        $this->assertSame($existing, $response->account);
        $this->assertSame('erp-1', $existing->accountRef());
        $this->assertTrue($existing->isActive());
    }

    public function testDoesNotLinkAccountsWithASimilarName(): void
    {
        $similar = AccountMother::fromName('Minotour Hotels');
        $this->repository->add($similar);

        $response = $this->createSUT()($this->activate('erp-1', 'Minotour'), UserMother::adminUser());

        $this->assertNotSame($similar, $response->account);
        $this->assertNull($similar->accountRef());
    }

    public function testDoesNotLinkAHomonymAlreadyLinked(): void
    {
        $homonym = AccountMother::linkedTo('Minotour', 'erp-other');
        $this->repository->add($homonym);

        $response = $this->createSUT()($this->activate('erp-1', 'Minotour'), UserMother::adminUser());

        $this->assertNotSame($homonym, $response->account);
        $this->assertSame('erp-other', $homonym->accountRef());
    }

    public function testAppliesChangesToTheAccountFoundByLocalId(): void
    {
        $account = AccountMother::fromName('Old name');
        $this->repository->add($account);

        $request = $this->activate('erp-1', 'New name', AccountType::Consultant, localAccountId: $account->id());

        $response = $this->createSUT()($request, UserMother::adminUser());

        $this->assertSame($account, $response->account);
        $this->assertSame('New name', $account->name());
        $this->assertSame('erp-1', $account->accountRef());
        $this->assertSame(AccountType::Consultant, $account->type());
    }

    public function testRestoresARemovedLinkedAccount(): void
    {
        $account = AccountMother::removedLinkedTo('Minotour', 'erp-1');
        $this->repository->add($account);

        $response = $this->createSUT()($this->activate('erp-1', 'Minotour'), UserMother::adminUser());

        $this->assertSame($account, $response->account);
        $this->assertFalse($account->isRemoved());
        $this->assertNotNull($this->repository->find($account->id()));
    }

    public function testDeactivatesTheLinkedAccount(): void
    {
        $account = AccountMother::linkedTo('Minotour', 'erp-1');
        $this->repository->add($account);

        $response = $this->createSUT()($this->deactivate('erp-1', 'Minotour'), UserMother::adminUser());

        $this->assertSame($account, $response->account);
        $this->assertFalse($account->isActive());
    }

    public function testDeactivatesAndLinksTheAccountFoundByLocalId(): void
    {
        $account = AccountMother::fromName('Minotour');
        $this->repository->add($account);

        $response = $this->createSUT()($this->deactivate('erp-1', 'Minotour', $account->id()), UserMother::adminUser());

        $this->assertSame($account, $response->account);
        $this->assertSame('erp-1', $account->accountRef());
        $this->assertFalse($account->isActive());
    }

    public function testDeactivationWithoutLinkedAccountDoesNothing(): void
    {
        $unlinked = AccountMother::fromName('Minotour');
        $this->repository->add($unlinked);

        $response = $this->createSUT()($this->deactivate('erp-1', 'Minotour'), UserMother::adminUser());

        $this->assertNull($response->account);
        $this->assertTrue($unlinked->isActive());
        $this->assertNull($unlinked->accountRef());
    }

    public function testDeactivationWithoutNameDoesNotRename(): void
    {
        $account = AccountMother::linkedTo('Minotour', 'erp-1');
        $this->repository->add($account);

        $this->createSUT()($this->deactivate('erp-1', null), UserMother::adminUser());

        $this->assertSame('Minotour', $account->name());
        $this->assertFalse($account->isActive());
    }

    public function testAssignsTheLinkedConsultant(): void
    {
        $consultant = AccountMother::consultantAccount();
        $consultant->linkReference('erp-consultant');
        $this->repository->add($consultant);

        $response = $this->createSUT()($this->activate('erp-1', 'Minotour', consultantAccountRef: 'erp-consultant'), UserMother::adminUser());

        $this->assertNotNull($response->account?->consultantAccountId());
        $this->assertTrue($consultant->id()->equals($response->account->consultantAccountId()));
    }

    public function testLeavesTheAccountWithoutConsultantWhenTheConsultantIsNotLinked(): void
    {
        $account = AccountMother::linkedTo('Minotour', 'erp-1');
        $account->changeConsultant(AccountId::generate());
        $this->repository->add($account);

        $this->createSUT()($this->activate('erp-1', 'Minotour', consultantAccountRef: 'erp-unknown'), UserMother::adminUser());

        $this->assertNull($account->consultantAccountId());
    }

    public function testLeavesTheAccountWithoutConsultantWhenTheLinkedAccountIsNotAConsultant(): void
    {
        $this->repository->add(AccountMother::linkedTo('Standard', 'erp-standard'));

        $response = $this->createSUT()($this->activate('erp-1', 'Minotour', consultantAccountRef: 'erp-standard'), UserMother::adminUser());

        $this->assertNull($response->account?->consultantAccountId());
    }

    public function testKeepsTheConsultantTypeWithAWarningWhenItHasAssignedAccounts(): void
    {
        $consultant = AccountMother::consultantAccount();
        $consultant->linkReference('erp-consultant');
        $this->repository->add($consultant);
        $this->repository->add(AccountMother::fromNameWithConsultant('Assigned', $consultant->id()));

        $response = $this->createSUT()($this->activate('erp-consultant', $consultant->name(), AccountType::Standard), UserMother::adminUser());

        $this->assertSame(AccountType::Consultant, $consultant->type());
        $this->assertCount(1, $response->warnings);
    }

    public function testLinkingToAnotherReferenceThrows(): void
    {
        $account = AccountMother::linkedTo('Minotour', 'erp-other');
        $this->repository->add($account);

        $this->expectException(AccountAlreadyLinkedException::class);

        $this->createSUT()($this->activate('erp-1', 'Minotour', localAccountId: $account->id()), UserMother::adminUser());
    }

    public function testLinkingAReferenceTakenByAnotherAccountThrowsAndChangesNothing(): void
    {
        $holder = AccountMother::linkedTo('Holder', 'erp-1');
        $this->repository->add($holder);
        $account = AccountMother::fromName('Minotour');
        $account->changeStatus(false);
        $this->repository->add($account);

        try {
            $this->createSUT()($this->activate('erp-1', 'Minotour', localAccountId: $account->id()), UserMother::adminUser());
            $this->fail('A reference taken by another account was linked');
        } catch (AccountAlreadyLinkedException) {
        }

        $this->assertNull($account->accountRef());
        $this->assertFalse($account->isActive());
        $this->assertSame('erp-1', $holder->accountRef());
        $this->assertSame($holder, $this->repository->findByReference('erp-1'));
    }

    public function testDeactivatingWithAReferenceTakenByAnotherAccountThrowsAndChangesNothing(): void
    {
        $this->repository->add(AccountMother::linkedTo('Holder', 'erp-1'));
        $account = AccountMother::fromName('Minotour');
        $this->repository->add($account);

        try {
            $this->createSUT()($this->deactivate('erp-1', 'Minotour', $account->id()), UserMother::adminUser());
            $this->fail('A reference taken by another account was linked');
        } catch (AccountAlreadyLinkedException) {
        }

        $this->assertNull($account->accountRef());
        $this->assertTrue($account->isActive());
    }

    public function testOwnerIsUnauthorized(): void
    {
        $this->expectException(UnauthorizedActionException::class);

        $this->createSUT()($this->activate('erp-1', 'Minotour'), UserMother::ownerUser());
    }

    private function activate(
        string $accountRef,
        string $name,
        AccountType $type = AccountType::Standard,
        ?string $consultantAccountRef = null,
        ?AccountId $localAccountId = null,
    ): SynchronizeAccountRequest {
        return new SynchronizeAccountRequest($accountRef, $localAccountId, true, $name, $type, $consultantAccountRef);
    }

    private function deactivate(string $accountRef, ?string $name, ?AccountId $localAccountId = null): SynchronizeAccountRequest
    {
        return new SynchronizeAccountRequest($accountRef, $localAccountId, false, $name, null, null);
    }

    /**
     * @param class-string $class
     */
    private function assertContainsEventOf(string $class): void
    {
        foreach ($this->spySubscriber->events() as $event) {
            if ($event instanceof $class) {
                $this->addToAssertionCount(1);

                return;
            }
        }

        $this->fail(sprintf('No event of %s was published', $class));
    }

    private function createSUT(?ReplicaManagementPolicy $replicaPolicy = null): SynchronizeAccountService
    {
        $authorizer = AccountAuthorizerMother::create($replicaPolicy);

        return new SynchronizeAccountService(
            $this->repository,
            $authorizer,
            new ConsultantPolicy($this->repository),
            new RegisterAccountService($this->repository, $authorizer),
        );
    }
}
