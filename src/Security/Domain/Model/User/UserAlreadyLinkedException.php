<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\User;

class UserAlreadyLinkedException extends \DomainException
{
    public function __construct(UserId $userId, string $currentRef, string $requestedRef)
    {
        parent::__construct(
            sprintf(
                'El usuario %s ya está vinculado a la referencia %s y no puede vincularse a %s.',
                (string) $userId,
                $currentRef,
                $requestedRef,
            ),
            409,
        );
    }
}
