<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Domain\Model\Account;

use App\Security\Domain\Model\Account\AccountFeature;
use App\Security\Domain\Model\Account\AccountFeatures;
use App\Security\Domain\Model\Account\AccountFilter;
use App\Security\Domain\Model\Account\AccountRepository;
use App\Security\Domain\Model\Account\AccountType;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

abstract class AccountRepositoryTest extends KernelTestCase
{
    public function testAddAccountToRepository(): void
    {
        $repository = $this->createSUT();

        $account = AccountMother::registeredAccount();

        $this->assertNull($repository->find($account->id()));

        $repository->add($account);

        $recoverAccount = $repository->find($account->id());

        $this->assertNotNull($recoverAccount);
        $this->assertEquals($account->id(), $recoverAccount->id());
    }

    public function testRemoveAccountToRepository(): void
    {
        $repository = $this->createSUT();

        $account = AccountMother::registeredAccount();

        $repository->add($account);

        $recoverAccount = $repository->find($account->id());

        $this->assertNotNull($recoverAccount);
        $this->assertEquals($account->id(), $recoverAccount->id());

        $repository->remove($account);

        $this->assertNull($repository->find($account->id()));
    }

    public function testFindByName(): void
    {
        $repository = $this->createSUT();

        $account = AccountMother::registeredAccount();

        $this->assertNull($repository->findByName($account->name()));

        $repository->add($account);

        $recoverAccount = $repository->findByName($account->name());

        $this->assertNotNull($recoverAccount);
        $this->assertEquals($account->id(), $recoverAccount->id());
    }

    public function testFindByFilter(): void
    {
        $repository = $this->createSUT();

        $repository->add(AccountMother::random());
        $repository->add(AccountMother::random());
        $repository->add(AccountMother::random());
        $repository->add(AccountMother::random());
        $repository->add(AccountMother::random());
        $repository->add(AccountMother::fromName('Minotour'));

        $filter = new AccountFilter();

        $resultUnfiltered = $repository->findByFilter($filter);

        $this->assertCount(6, $resultUnfiltered);

        $filter = new AccountFilter(
            name: 'Minotour',
        );

        $result = $repository->findByFilter($filter);

        $this->assertCount(1, $result);
    }

    public function testFindByFilterWithLimitZeroReturnAllElements(): void
    {
        $repository = $this->createSUT();

        $repository->add(AccountMother::random());
        $repository->add(AccountMother::random());
        $repository->add(AccountMother::random());
        $repository->add(AccountMother::random());
        $repository->add(AccountMother::random());
        $repository->add(AccountMother::fromName('Minotour'));

        $filter = new AccountFilter();

        $resultUnfiltered = $repository->findByFilter($filter);

        $this->assertCount(6, $resultUnfiltered);

        $filter = new AccountFilter(
            limit: 0,
        );

        $result = $repository->findByFilter($filter);

        $this->assertCount(6, $result);
    }

    public function testFindNotRecoverDeletedUser(): void
    {
        $repository = $this->createSUT();

        $account = AccountMother::registeredAccount();

        $repository->add($account);

        $recoverAccount = $repository->find($account->id());

        $this->assertNotNull($recoverAccount);

        $recoverAccount->remove();

        $repository->add($account);

        $this->assertNull($repository->find($account->id()));
    }

    public function testTotalResultsByFilterIgnoresPagination(): void
    {
        $repository = $this->createSUT();

        $repository->add(AccountMother::random());
        $repository->add(AccountMother::random());
        $repository->add(AccountMother::random());
        $repository->add(AccountMother::random());
        $repository->add(AccountMother::random());
        $repository->add(AccountMother::random());

        $filter = new AccountFilter(
            limit: 2,
        );

        $this->assertCount(2, $repository->findByFilter($filter));

        $this->assertEquals(6, $repository->totalResultsByFilter($filter));
    }

    public function testFindByFilterByConsultantFlag(): void
    {
        $repository = $this->createSUT();

        $repository->add(AccountMother::random());
        $repository->add(AccountMother::random());
        $repository->add(AccountMother::consultantAccount());

        $this->assertCount(1, $repository->findByFilter(new AccountFilter(consultant: true, limit: 0)));
        $this->assertCount(2, $repository->findByFilter(new AccountFilter(consultant: false, limit: 0)));
    }

    public function testFindByFilterByDistributorFlag(): void
    {
        $repository = $this->createSUT();

        $repository->add(AccountMother::random());
        $repository->add(AccountMother::consultantAccount());
        $repository->add(AccountMother::distributorAccount());

        $this->assertCount(1, $repository->findByFilter(new AccountFilter(distributor: true, limit: 0)));
        $this->assertCount(2, $repository->findByFilter(new AccountFilter(distributor: false, limit: 0)));
        $this->assertCount(1, $repository->findByFilter(new AccountFilter(type: AccountType::Distributor, limit: 0)));
        $this->assertCount(3, $repository->findByFilter(new AccountFilter(limit: 0)));
    }

    public function testFindByFilterByFeature(): void
    {
        $repository = $this->createSUT();

        $repository->add(AccountMother::random());
        $repository->add(AccountMother::distributorAccount());
        $repository->add(AccountMother::withFeatures('Sin compensación', '0199f0a4-6b38-7b5e-8f3a-1c2d3e4f5a6b', new AccountFeatures(compensation: false)));

        $this->assertCount(2, $repository->findByFilter(new AccountFilter(feature: AccountFeature::Compensation, limit: 0)));
        $this->assertCount(3, $repository->findByFilter(new AccountFilter(feature: AccountFeature::Events, limit: 0)));
        $this->assertCount(3, $repository->findByFilter(new AccountFilter(limit: 0)));
    }

    public function testFindByFilterByConsultantAccountId(): void
    {
        $repository = $this->createSUT();

        $consultant = AccountMother::consultantAccount();
        $otherConsultant = AccountMother::consultantAccount();

        $repository->add($consultant);
        $repository->add($otherConsultant);
        $repository->add(AccountMother::fromNameWithConsultant('Minotour', $consultant->id()));
        $repository->add(AccountMother::fromNameWithConsultant('Bioscore', $consultant->id()));
        $repository->add(AccountMother::fromNameWithConsultant('Dediez', $otherConsultant->id()));

        $result = $repository->findByFilter(new AccountFilter(consultantAccountId: $consultant->id(), limit: 0));

        $this->assertCount(2, $result);
    }

    public function testFindIncludingRemovedReturnsRemovedAccounts(): void
    {
        $repository = $this->createSUT();

        $account = AccountMother::registeredAccount();
        $repository->add($account);
        $account->remove();
        $repository->add($account);

        $this->assertNull($repository->find($account->id()));

        $recoverAccount = $repository->findIncludingRemoved($account->id());

        $this->assertNotNull($recoverAccount);
        $this->assertTrue($account->id()->equals($recoverAccount->id()));
    }

    public function testFindByReferenceReturnsTheLinkedAccount(): void
    {
        $repository = $this->createSUT();

        $repository->add(AccountMother::random());
        $account = AccountMother::linkedTo('Minotour', 'erp-account-1');
        $repository->add($account);

        $recoverAccount = $repository->findByReference('erp-account-1');

        $this->assertNotNull($recoverAccount);
        $this->assertTrue($account->id()->equals($recoverAccount->id()));
        $this->assertNull($repository->findByReference('erp-account-2'));
    }

    public function testFindByReferenceReturnsRemovedAccounts(): void
    {
        $repository = $this->createSUT();

        $account = AccountMother::linkedTo('Minotour', 'erp-account-1');
        $repository->add($account);
        $account->remove();
        $repository->add($account);

        $this->assertNull($repository->find($account->id()));
        $this->assertNotNull($repository->findByReference('erp-account-1'));
    }

    abstract protected function createSUT(): AccountRepository;

    public function testFindByFilterByType(): void
    {
        $repository = $this->createSUT();

        $repository->add(AccountMother::random());
        $repository->add(AccountMother::random());
        $repository->add(AccountMother::consultantAccount());

        $this->assertCount(1, $repository->findByFilter(new AccountFilter(type: AccountType::Consultant, limit: 0)));
        $this->assertCount(2, $repository->findByFilter(new AccountFilter(type: AccountType::Standard, limit: 0)));
    }
}
