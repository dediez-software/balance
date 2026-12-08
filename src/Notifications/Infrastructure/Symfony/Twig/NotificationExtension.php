<?php

declare(strict_types=1);

namespace App\Notifications\Infrastructure\Symfony\Twig;

use App\Notifications\Application\Notification\Link\NotificationLinkExtractor;
use App\Notifications\Application\Notification\NotificationBodySanitizer;
use App\Notifications\Domain\Model\Notification\Notification;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;

class NotificationExtension extends AbstractExtension
{
    public function __construct(
        private readonly NotificationLinkExtractor $linkExtractor,
        private readonly RequestStack $requestStack,
        private readonly NotificationBodySanitizer $bodySanitizer,
    ) {}

    /**
     * @return TwigFilter[]
     */
    public function getFilters(): array
    {
        return [
            new TwigFilter('notification_link', $this->link(...)),
            new TwigFilter('notification_body', $this->body(...), ['is_safe' => ['html']]),
        ];
    }

    public function link(Notification $notification): ?string
    {
        return $this->linkExtractor->extract(
            $notification->body(),
            $this->requestStack->getCurrentRequest()?->getHost() ?? '',
        );
    }

    public function body(string $body): string
    {
        return $this->bodySanitizer->sanitize($body);
    }
}
