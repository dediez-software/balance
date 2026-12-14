<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\Account\Report;

use App\Security\Application\Account\Report\ListReportableAccountsRequest;
use App\Security\Application\Account\Report\ListReportableAccountsService;
use App\Security\Application\UnauthorizedActionException;
use App\Security\Infrastructure\Persistence\InMemory\Repository\InMemoryAccountRepository;
use App\Tests\Unit\Security\Application\Account\AccountAuthorizerMother;
use App\Tests\Unit\Security\Domain\Model\Account\AccountMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use PHPUnit\Framework\TestCase;

class ListReportableAccountsServiceTest extends TestCase
{
    public function testListsNotRemovedAccountsWithConsultantsFirst(): void
    {
        $repository = new InMemoryAccountRepository();
        $standard = AccountMother::fromName('Standard');
        $consultant = AccountMother::consultantAccount();
        $removed = AccountMother::fromName('Removed');
        $removed->remove();
        $repository->add($standard);
        $repository->add($consultant);
        $repository->add($removed);

        $response = (new ListReportableAccountsService($repository, AccountAuthorizerMother::create()))(new ListReportableAccountsRequest(), UserMother::adminUser());

        $this->assertSame([$consultant, $standard], $response->accounts);
    }

    public function testOwnerIsUnauthorized(): void
    {
        $this->expectException(UnauthorizedActionException::class);

        (new ListReportableAccountsService(new InMemoryAccountRepository(), AccountAuthorizerMother::create()))(new ListReportableAccountsRequest(), UserMother::ownerUser());
    }
}
