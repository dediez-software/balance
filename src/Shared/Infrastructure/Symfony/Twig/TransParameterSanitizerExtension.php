<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Symfony\Twig;

use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;
use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

final class TransParameterSanitizerExtension extends AbstractExtension
{
    public function __construct(
        private readonly HtmlSanitizerInterface $transParameter,
        private readonly TranslatorInterface $translator,
    ) {}

    public function getFilters(): array
    {
        return [
            new TwigFilter('sanitize_trans_parameter', $this->sanitize(...), ['is_safe' => ['html']]),
        ];
    }

    public function getNodeVisitors(): array
    {
        return [new EscapeTransParametersNodeVisitor()];
    }

    public function sanitize(mixed $value): string
    {
        $text = match (true) {
            null === $value => '',
            $value instanceof TranslatableInterface => $value->trans($this->translator),
            \is_scalar($value), $value instanceof \Stringable => (string) $value,
            default => '',
        };

        if (!str_contains($text, '<')) {
            return htmlspecialchars($text, \ENT_QUOTES | \ENT_SUBSTITUTE, 'UTF-8');
        }

        return $this->transParameter->sanitize($text);
    }
}
