<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureRequest;

class AcceptanceRequiredException extends \DomainException
{
    public function __construct()
    {
        parent::__construct('The content of the document must be accepted to sign it.');
    }
}
