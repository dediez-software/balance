<?php

declare(strict_types=1);

namespace App\Notifications\Infrastructure\Sanitizer;

use App\Notifications\Application\Notification\NotificationBodySanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class HtmlNotificationBodySanitizer implements NotificationBodySanitizer
{
    private readonly HtmlSanitizer $sanitizer;

    public function __construct()
    {
        $this->sanitizer = new HtmlSanitizer(
            (new HtmlSanitizerConfig())
                ->allowElement('p')->allowElement('br')->allowElement('strong')->allowElement('b')
                ->allowElement('em')->allowElement('i')->allowElement('u')
                ->allowElement('ul')->allowElement('ol')->allowElement('li')
                ->allowElement('h3')->allowElement('h4')->allowElement('small')->allowElement('code')
                ->allowElement('table')->allowElement('thead')->allowElement('tbody')
                ->allowElement('tr')->allowElement('th')->allowElement('td')
                ->allowElement('a', ['href', 'class'])
                ->withAttributeSanitizer(new LinkClassAttributeSanitizer())
                ->allowLinkSchemes(['http', 'https', 'mailto'])
                ->allowRelativeLinks()
                ->withMaxInputLength(65535),
        );
    }

    public function sanitize(string $body): string
    {
        return $this->sanitizer->sanitize($body);
    }
}
