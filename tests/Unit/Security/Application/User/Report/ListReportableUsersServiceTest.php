<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\User\Report;

use App\Security\Application\UnauthorizedActionException;
use App\Security\Application\User\Report\ListReportableUsersRequest;
use App\Security\Application\User\Report\ListReportableUsersService;
use App\Security\Domain\Model\User\Role;
use App\Security\Infrastructure\Persistence\InMemory\Repository\InMemoryAccountRepository;
use App\Security\Infrastructure\Persistence\InMemory\Repository\InMemoryUserRepository;
use App\Tests\Unit\Security\Application\User\UserAuthorizerMother;
use App\Tests\Unit\Security\Domain\Model\Account\AccountMother;
use App\Tests\Unit\Security\Domain\Model\User\UserMother;
use PHPUnit\Framework\TestCase;

class ListReportableUsersServiceTest extends TestCase
{
    public function testListsNotRemovedUsersOfNotRemovedAccounts(): void
    {
        $accounts = new InMemoryAccountRepository();
        $users = new InMemoryUserRepository();
        $account = AccountMother::fromName('Minotour');
        $removedAccount = AccountMother::fromName('Removed');
        $removedAccount->remove();
        $accounts->add($account);
        $accounts->add($removedAccount);

        $user = UserMother::fromUsernameAndRoleAndAccount('user@dediez.software', Role::Owner, $account->id());
        $removedUser = UserMother::fromUsernameAndRoleAndAccount('removed@dediez.software', Role::User, $account->id());
        $removedUser->remove();
        $users->add($user);
        $users->add($removedUser);
        $users->add(UserMother::fromUsernameAndRoleAndAccount('other@dediez.software', Role::User, $removedAccount->id()));
        $users->add(UserMother::fromUsernameAndRole('admin@dediez.software', Role::Admin));

        $response = (new ListReportableUsersService($users, $accounts, UserAuthorizerMother::create()))(new ListReportableUsersRequest(), UserMother::adminUser());

        $this->assertSame([['user' => $user, 'account' => $account]], $response->users);
    }

    public function testUserIsUnauthorized(): void
    {
        $this->expectException(UnauthorizedActionException::class);

        (new ListReportableUsersService(new InMemoryUserRepository(), new InMemoryAccountRepository(), UserAuthorizerMother::create()))(new ListReportableUsersRequest(), UserMother::registeredUser());
    }
}
