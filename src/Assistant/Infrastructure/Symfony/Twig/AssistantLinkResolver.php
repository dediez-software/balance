<?php

declare(strict_types=1);

namespace App\Assistant\Infrastructure\Symfony\Twig;

use App\Shared\Application\Assistant\ToolLink;
use Symfony\Component\Routing\Exception\ExceptionInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

class AssistantLinkResolver
{
    private const string UNSAFE_CHARACTERS_PATTERN = '/[\\\\\s\x00-\x1F\x7F]/';
    private const string WEB_SCHEME_PATTERN = '#^https?://#i';
    private const string HOST_PATTERN = '/^[a-z0-9.-]+$/iD';

    /** @param list<string> $documentRoutes */
    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
        private readonly array $documentRoutes = [],
    ) {}

    public function isReference(string $href): bool
    {
        return str_starts_with($href, ToolLink::SCHEME);
    }

    public function isDocument(string $href): bool
    {
        if (!$this->isReference($href)) {
            return false;
        }

        $reference = substr($href, strlen(ToolLink::SCHEME));
        $separator = strpos($reference, '?');
        $name = false === $separator ? $reference : substr($reference, 0, $separator);

        return in_array($name, $this->documentRoutes, true);
    }

    public function isExternal(string $url): bool
    {
        if (1 === preg_match(self::UNSAFE_CHARACTERS_PATTERN, $url) || 1 !== preg_match(self::WEB_SCHEME_PATTERN, $url)) {
            return false;
        }

        $host = parse_url($url, PHP_URL_HOST);

        if (!is_string($host) || null !== parse_url($url, PHP_URL_USER) || 1 !== preg_match(self::HOST_PATTERN, $host)) {
            return false;
        }

        return 0 !== strcasecmp(rtrim($host, '.'), rtrim($this->urlGenerator->getContext()->getHost(), '.'));
    }

    public function resolve(string $href, bool $absolute = false): ?string
    {
        if (!$this->isReference($href)) {
            return null;
        }

        $reference = substr($href, strlen(ToolLink::SCHEME));
        $separator = strpos($reference, '?');
        $name = false === $separator ? $reference : substr($reference, 0, $separator);
        $query = false === $separator ? '' : substr($reference, $separator + 1);

        if ('' === $name || str_starts_with($name, '_')) {
            return null;
        }

        parse_str($query, $raw);
        $parameters = [];

        foreach ($raw as $key => $value) {
            if (!is_string($value)) {
                return null;
            }

            $parameters[(string) $key] = $value;
        }

        try {
            $url = $this->urlGenerator->generate(
                $name,
                $parameters,
                $absolute ? UrlGeneratorInterface::ABSOLUTE_URL : UrlGeneratorInterface::ABSOLUTE_PATH,
            );
        } catch (ExceptionInterface) {
            return null;
        }

        return explode('?', $url, 2)[0];
    }
}
