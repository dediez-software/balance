<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\Account;

use App\Security\Application\Account\AccountAuthorizer;
use App\Security\Application\Synchronization\ReplicaManagementPolicy;

class AccountAuthorizerMother
{
    public static function create(?ReplicaManagementPolicy $replicaPolicy = null): AccountAuthorizer
    {
        return new AccountAuthorizer(replicaPolicy: $replicaPolicy);
    }
}
