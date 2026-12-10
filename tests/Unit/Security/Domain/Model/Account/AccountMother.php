<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Domain\Model\Account;

use App\Security\Domain\Model\Account\Account;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\Account\AccountType;

class AccountMother
{
    public static function registeredAccount(): Account
    {
        return self::fromName('name');
    }

    public static function fromName(string $name): Account
    {
        $accountId = AccountId::generate();

        $account = new Account($accountId);
        $account->register($name, true);

        return $account;
    }

    public static function fromNameAndId(string $name, string $id): Account
    {
        $account = new Account(
            id: new AccountId($id),
        );
        $account->register($name, true);

        return $account;
    }

    public static function consultantAccount(): Account
    {
        $account = new Account(AccountId::generate());
        $account->register('consultant-' . random_int(100, 999), true, AccountType::Consultant);

        return $account;
    }

    public static function fromNameWithConsultant(string $name, AccountId $consultantAccountId): Account
    {
        $account = self::fromName($name);
        $account->changeConsultant($consultantAccountId);

        return $account;
    }

    public static function withApiTokensEnabled(string $name, string $id): Account
    {
        $account = self::fromNameAndId($name, $id);
        $account->changeApiTokensPermission(true);

        return $account;
    }

    public static function linkedTo(string $name, string $accountRef): Account
    {
        $account = self::fromName($name);
        $account->linkReference($accountRef);

        return $account;
    }

    public static function removedLinkedTo(string $name, string $accountRef): Account
    {
        $account = self::linkedTo($name, $accountRef);
        $account->remove();

        return $account;
    }

    public static function random(): Account
    {
        return self::fromName('account-' . random_int(100, 999));
    }
}
