<?php

declare(strict_types=1);

namespace App\Tests\Unit\Notifications\Infrastructure\Sanitizer;

use App\Notifications\Application\Notification\Link\NotificationLinkExtractor;
use App\Notifications\Infrastructure\Sanitizer\HtmlNotificationBodySanitizer;
use PHPUnit\Framework\TestCase;

class HtmlNotificationBodySanitizerTest extends TestCase
{
    public function testItRemovesScripts(): void
    {
        $result = (new HtmlNotificationBodySanitizer())->sanitize('<p>Hola</p><script>alert(1)</script>');

        $this->assertStringNotContainsString('<script', $result);
        $this->assertStringNotContainsString('alert(1)', $result);
        $this->assertStringContainsString('<p>Hola</p>', $result);
    }

    public function testItRemovesEventHandlers(): void
    {
        $result = (new HtmlNotificationBodySanitizer())->sanitize('<p onclick="alert(1)">Hola</p><img src=x onerror=alert(2)><svg onload=alert(3)></svg>');

        $this->assertStringNotContainsString('onclick', $result);
        $this->assertStringNotContainsString('onerror', $result);
        $this->assertStringNotContainsString('onload', $result);
        $this->assertStringNotContainsString('<img', $result);
        $this->assertStringNotContainsString('<svg', $result);
    }

    public function testItRemovesJavascriptLinks(): void
    {
        $result = (new HtmlNotificationBodySanitizer())->sanitize('<a href="javascript:alert(1)">Ver</a>');

        $this->assertStringNotContainsString('javascript:', $result);
    }

    public function testItKeepsTheAllowedFormat(): void
    {
        $body = '<h3>Título</h3><p><strong>Hola</strong> <a href="/es/x">Ver</a> <a href="https://example.com/y" class="btn btn-primary">Abrir</a></p><ul><li>Uno</li></ul><small>Pie</small>';

        $result = (new HtmlNotificationBodySanitizer())->sanitize($body);

        $this->assertStringContainsString('<h3>Título</h3>', $result);
        $this->assertStringContainsString('<strong>Hola</strong>', $result);
        $this->assertStringContainsString('<a href="/es/x">Ver</a>', $result);
        $this->assertStringContainsString('<a href="https://example.com/y" class="btn btn-primary">Abrir</a>', $result);
        $this->assertStringContainsString('<ul><li>Uno</li></ul>', $result);
        $this->assertStringContainsString('<small>Pie</small>', $result);
    }

    public function testItKeepsTheTables(): void
    {
        $body = '<h4>Datos</h4><table><thead><tr><th>Concepto</th></tr></thead><tbody><tr><td><code>Total</code></td></tr></tbody></table>';

        $result = (new HtmlNotificationBodySanitizer())->sanitize($body);

        $this->assertStringContainsString('<h4>Datos</h4>', $result);
        $this->assertStringContainsString('<table><thead><tr><th>Concepto</th></tr></thead><tbody><tr><td><code>Total</code></td></tr></tbody></table>', $result);
    }

    public function testItRemovesTheLinkClassesThatAreNotButtons(): void
    {
        $body = '<a href="https://example.com" class="position-fixed top-0 start-0 w-100 h-100 z-3"></a><a href="/es/x" class="stretched-link">Ver</a><a href="/es/y" class="btn btn-secondary stretched-link">Abrir</a>';

        $result = (new HtmlNotificationBodySanitizer())->sanitize($body);

        $this->assertStringNotContainsString('position-fixed', $result);
        $this->assertStringNotContainsString('stretched-link', $result);
        $this->assertStringContainsString('<a href="https://example.com"></a>', $result);
        $this->assertStringContainsString('<a href="/es/x">Ver</a>', $result);
        $this->assertStringContainsString('<a href="/es/y" class="btn btn-secondary">Abrir</a>', $result);
    }

    public function testPlainTextIsKept(): void
    {
        $this->assertSame('Mensaje sencillo', (new HtmlNotificationBodySanitizer())->sanitize('Mensaje sencillo'));
    }

    public function testSanitizingTwiceGivesTheSameResult(): void
    {
        $sut = new HtmlNotificationBodySanitizer();
        $once = $sut->sanitize('<p>Hola <a href="/es/x?a=1&b=2">Ver</a> l\'aire</p><img src=x onerror=alert(1)>');

        $this->assertSame($once, $sut->sanitize($once));
    }

    public function testALongBodyIsNotTruncated(): void
    {
        $body = '<p>' . str_repeat('a', 30000) . '</p>';

        $this->assertSame($body, (new HtmlNotificationBodySanitizer())->sanitize($body));
    }

    public function testTheLinkIsStillExtractable(): void
    {
        $result = (new HtmlNotificationBodySanitizer())->sanitize('<p><a href="/es/x?a=1&b=2">Ver</a></p>');

        $this->assertSame('/es/x?a=1&b=2', (new NotificationLinkExtractor())->extract($result, 'localhost'));
    }
}
