<?php

declare(strict_types=1);

namespace App\Security\Domain\Model\SignatureRequest;

use App\Shared\Domain\Model\Locale\Locale;

final readonly class AcceptanceText
{
    public function __construct(
        private string $text,
        private Locale $locale,
    ) {
        if ('' === trim($text)) {
            throw new \InvalidArgumentException('The acceptance text cannot be empty.');
        }
    }

    public function text(): string
    {
        return $this->text;
    }

    public function locale(): Locale
    {
        return $this->locale;
    }

    public function sha256(): string
    {
        return hash('sha256', $this->text);
    }
}
