<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\User;

use App\Security\Application\Synchronization\ReplicaManagementPolicy;
use App\Security\Application\User\UserAuthorizer;
use App\Security\Application\User\UserImpersonationPolicy;
use App\Security\Domain\Model\Account\AccountId;
use App\Tests\Unit\Shared\Application\CurrentAccount\StubCurrentAccountIdProvider;

class UserAuthorizerMother
{
    public static function create(?ReplicaManagementPolicy $replicaPolicy = null): UserAuthorizer
    {
        return new UserAuthorizer(replicaPolicy: $replicaPolicy);
    }

    public static function withCurrentAccount(AccountId $currentAccountId): UserAuthorizer
    {
        return new UserAuthorizer(new StubCurrentAccountIdProvider($currentAccountId));
    }

    /**
     * @param list<string> $roles
     */
    public static function withImpersonatorRoles(array $roles): UserAuthorizer
    {
        return new UserAuthorizer(impersonationPolicy: new UserImpersonationPolicy($roles));
    }
}
