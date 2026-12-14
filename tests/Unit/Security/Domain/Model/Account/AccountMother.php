<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Domain\Model\Account;

use App\CarbonFootprint\Domain\Model\EmissionFactorGroup\EmissionFactorGroupId;
use App\Security\Domain\Model\Account\Account;
use App\Security\Domain\Model\Account\AccountFeatures;
use App\Security\Domain\Model\Account\AccountId;
use App\Security\Domain\Model\Account\AccountReportPermissions;
use App\Security\Domain\Model\Account\AccountType;
use App\Tests\Unit\CarbonFootprint\Domain\Model\EmissionFactorGroup\EmissionFactorGroupMother;

class AccountMother
{
    public static function registeredAccount(): Account
    {
        return self::fromName('name');
    }

    public static function fromName(string $name, ?EmissionFactorGroupId $emissionFactorGroupId = null): Account
    {
        $accountId = AccountId::generate();

        $account = new Account($accountId);
        $account->register($name, true, $emissionFactorGroupId ?? EmissionFactorGroupMother::default()->id());

        return $account;
    }

    public static function fromNameAndId(string $name, string $id, ?EmissionFactorGroupId $emissionFactorGroupId = null): Account
    {
        $account = new Account(
            id: new AccountId($id),
        );
        $account->register($name, true, $emissionFactorGroupId ?? EmissionFactorGroupMother::default()->id());

        return $account;
    }

    public static function consultantAccount(): Account
    {
        $account = new Account(AccountId::generate());
        $account->register('consultant-' . random_int(100, 999), true, EmissionFactorGroupMother::default()->id(), AccountType::Consultant);

        return $account;
    }

    public static function consultantAccountFromNameAndId(string $name, string $id): Account
    {
        $account = new Account(new AccountId($id));
        $account->register($name, true, EmissionFactorGroupMother::default()->id(), AccountType::Consultant);

        return $account;
    }

    public static function distributorAccount(): Account
    {
        $account = new Account(AccountId::generate());
        $account->register('distributor-' . random_int(100, 999), true, EmissionFactorGroupMother::default()->id(), AccountType::Distributor);

        return $account;
    }

    public static function distributorAccountFromNameAndId(string $name, string $id): Account
    {
        $account = new Account(new AccountId($id));
        $account->register($name, true, EmissionFactorGroupMother::default()->id(), AccountType::Distributor);

        return $account;
    }

    public static function inactiveDistributorAccountFromNameAndId(string $name, string $id): Account
    {
        $account = new Account(new AccountId($id));
        $account->register($name, false, EmissionFactorGroupMother::default()->id(), AccountType::Distributor);

        return $account;
    }

    public static function fromNameWithConsultant(string $name, AccountId $consultantAccountId): Account
    {
        $account = self::fromName($name);
        $account->changeConsultant($consultantAccountId);

        return $account;
    }

    public static function withReportPermissions(string $name, string $id, bool $canEditTexts, bool $autoReview): Account
    {
        $account = self::fromNameAndId($name, $id);
        $account->changeReportPermissions(new AccountReportPermissions($canEditTexts, $autoReview));

        return $account;
    }

    public static function withFeatures(string $name, string $id, AccountFeatures $features): Account
    {
        $account = self::fromNameAndId($name, $id);
        $account->changeFeatures($features);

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
