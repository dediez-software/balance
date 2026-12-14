<?php

declare(strict_types=1);

namespace App\Security\Application\SignatureEnvelope\Sign;

use App\Security\Domain\Model\SignatureEnvelope\SigningContext;

class SignSignatureEnvelopeRequest
{
    public function __construct(
        public string $tokenPlainValue,
        public bool $accepted = false,
        public SigningContext $context = new SigningContext(),
    ) {}
}
