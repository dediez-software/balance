<?php

declare(strict_types=1);

namespace App\Notifications\Infrastructure\Sanitizer;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\HtmlSanitizer\Visitor\AttributeSanitizer\AttributeSanitizerInterface;

class LinkClassAttributeSanitizer implements AttributeSanitizerInterface
{
    /** @var string[] */
    private const array ALLOWED_CLASSES = [
        'btn',
        'btn-primary',
        'btn-secondary',
        'btn-link',
    ];

    public function getSupportedElements(): array
    {
        return ['a'];
    }

    public function getSupportedAttributes(): array
    {
        return ['class'];
    }

    public function sanitizeAttribute(string $element, string $attribute, string $value, HtmlSanitizerConfig $config): ?string
    {
        $classes = array_values(array_filter(
            preg_split('/\s+/', trim($value)) ?: [],
            static fn(string $class): bool => in_array($class, self::ALLOWED_CLASSES, true),
        ));

        return [] === $classes ? null : implode(' ', $classes);
    }
}
