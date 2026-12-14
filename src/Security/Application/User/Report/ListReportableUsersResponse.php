<?php

declare(strict_types=1);

namespace App\Security\Application\User\Report;

use App\Security\Domain\Model\Account\Account;
use App\Security\Domain\Model\User\User;

class ListReportableUsersResponse
{
    /**
     * @param list<array{user: User, account: Account}> $users
     */
    public function __construct(public array $users = []) {}
}
