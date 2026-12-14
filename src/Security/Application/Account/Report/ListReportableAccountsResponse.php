<?php

declare(strict_types=1);

namespace App\Security\Application\Account\Report;

use App\Security\Domain\Model\Account\Account;

class ListReportableAccountsResponse
{
    /**
     * @param list<Account> $accounts
     */
    public function __construct(public array $accounts = []) {}
}
