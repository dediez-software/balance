<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security\Application\Signature;

use App\Security\Application\Signature\AcceptanceTextProvider;
use App\Security\Domain\Model\SignatureRequest\AcceptanceText;
use App\Shared\Domain\Model\Locale\Locale;

final readonly class StubAcceptanceTextProvider implements AcceptanceTextProvider
{
    public const string TEXT = 'He leído y acepto el contenido del documento.';

    public function current(): AcceptanceText
    {
        return new AcceptanceText(self::TEXT, Locale::Spanish);
    }
}
