<?php

declare(strict_types=1);

namespace App\Security\Application\Signature;

use App\Security\Domain\Model\SignatureRequest\AcceptanceText;

interface AcceptanceTextProvider
{
    public function current(): AcceptanceText;
}
