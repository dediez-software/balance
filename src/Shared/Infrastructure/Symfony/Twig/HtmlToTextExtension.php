<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Symfony\Twig;

use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

final class HtmlToTextExtension extends AbstractExtension
{
    public function getFilters(): array
    {
        return [
            new TwigFilter('html_to_text', $this->htmlToText(...)),
        ];
    }

    public function htmlToText(?string $html): string
    {
        return html_entity_decode(strip_tags($html ?? ''), \ENT_QUOTES | \ENT_HTML5, 'UTF-8');
    }
}
