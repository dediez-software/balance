<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Symfony\Twig;

use App\Shared\Infrastructure\Symfony\Twig\HtmlToTextExtension;
use PHPUnit\Framework\TestCase;
use Twig\Environment;
use Twig\Loader\ArrayLoader;

class HtmlToTextExtensionTest extends TestCase
{
    public function testItDecodesNumericEntities(): void
    {
        $sut = new HtmlToTextExtension();

        $this->assertSame('ana@x', $sut->htmlToText('ana&#64;x'));
    }

    public function testItDecodesNamedEntities(): void
    {
        $sut = new HtmlToTextExtension();

        $this->assertSame('Tom & Jerry', $sut->htmlToText('Tom &amp; Jerry'));
    }

    public function testItRemovesTags(): void
    {
        $sut = new HtmlToTextExtension();

        $this->assertSame('Hola Ana', $sut->htmlToText('<p>Hola <strong>Ana</strong></p>'));
    }

    public function testNullIsEmpty(): void
    {
        $sut = new HtmlToTextExtension();

        $this->assertSame('', $sut->htmlToText(null));
    }

    public function testOutputIsEscapedOnceByTwig(): void
    {
        $twig = new Environment(new ArrayLoader(['x.html.twig' => '{{ body | html_to_text }}']), ['autoescape' => 'name']);
        $twig->addExtension(new HtmlToTextExtension());

        $this->assertSame('ana@x &amp; &lt;b&gt;', $twig->render('x.html.twig', ['body' => '<p>ana&#64;x &amp; &lt;b&gt;</p>']));
    }
}
