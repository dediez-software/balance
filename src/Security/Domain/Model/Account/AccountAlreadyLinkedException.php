<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\Account;

class AccountAlreadyLinkedException extends \DomainException
{
    private function __construct(string $message)
    {
        parent::__construct($message, 409);
    }

    public static function toAnotherReference(AccountId $accountId, string $currentRef, string $requestedRef): self
    {
        return new self(sprintf(
            'La cuenta %s ya está vinculada a la referencia %s y no puede vincularse a %s.',
            (string) $accountId,
            $currentRef,
            $requestedRef,
        ));
    }

    public static function referenceTaken(AccountId $accountId, AccountId $holderId, string $accountRef): self
    {
        return new self(sprintf(
            'La cuenta %s no puede vincularse a la referencia %s porque ya la tiene la cuenta %s.',
            (string) $accountId,
            $accountRef,
            (string) $holderId,
        ));
    }
}
