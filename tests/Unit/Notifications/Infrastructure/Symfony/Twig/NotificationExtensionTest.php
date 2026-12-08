<?php

declare(strict_types=1);

namespace App\Tests\Unit\Notifications\Infrastructure\Symfony\Twig;

use App\Notifications\Application\Notification\Link\NotificationLinkExtractor;
use App\Notifications\Infrastructure\Sanitizer\HtmlNotificationBodySanitizer;
use App\Notifications\Infrastructure\Symfony\Twig\NotificationExtension;
use App\Security\Domain\Model\User\UserId;
use App\Tests\Unit\Notifications\Domain\Model\Notification\NotificationMother;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

class NotificationExtensionTest extends TestCase
{
    public function testAbsoluteLinkWithTheCurrentHost(): void
    {
        $sut = new NotificationExtension(new NotificationLinkExtractor(), $this->requestStack(), new HtmlNotificationBodySanitizer());
        $notification = NotificationMother::from(UserId::generate(), body: '<a href="https://app.test/es/x">Ver</a>');

        $this->assertSame('https://app.test/es/x', $sut->link($notification));
    }

    public function testAbsoluteLinkWithoutRequest(): void
    {
        $sut = new NotificationExtension(new NotificationLinkExtractor(), new RequestStack(), new HtmlNotificationBodySanitizer());
        $notification = NotificationMother::from(UserId::generate(), body: '<a href="https://app.test/es/x">Ver</a>');

        $this->assertNull($sut->link($notification));
    }

    public function testRelativeLinkWithoutRequest(): void
    {
        $sut = new NotificationExtension(new NotificationLinkExtractor(), new RequestStack(), new HtmlNotificationBodySanitizer());
        $notification = NotificationMother::from(UserId::generate(), body: '<a href="/es/x">Ver</a>');

        $this->assertSame('/es/x', $sut->link($notification));
    }

    public function testBodyWithoutLink(): void
    {
        $sut = new NotificationExtension(new NotificationLinkExtractor(), $this->requestStack(), new HtmlNotificationBodySanitizer());
        $notification = NotificationMother::from(UserId::generate(), body: 'Cuerpo');

        $this->assertNull($sut->link($notification));
    }

    private function requestStack(): RequestStack
    {
        $requestStack = new RequestStack();
        $requestStack->push(Request::create('https://app.test/es/notifications'));

        return $requestStack;
    }
}
