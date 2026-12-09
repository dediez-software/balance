<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Symfony\Twig;

use App\Shared\Infrastructure\Symfony\Twig\TransParameterSanitizerExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Bridge\Twig\Extension\TranslationExtension;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;
use Symfony\Component\Translation\IdentityTranslator;
use Symfony\Component\Translation\TranslatableMessage;
use Twig\Environment;
use Twig\Extension\AbstractExtension;
use Twig\Loader\ArrayLoader;
use Twig\TwigFilter;

class EscapeTransParametersNodeVisitorTest extends TestCase
{
    private const string TEMPLATE = "{% trans with {'{v}': v} %}Value: {v}{% endtrans %}";

    public function testSafeHtmlIsKept(): void
    {
        $this->assertSame('Value: <b>x</b>', $this->render(self::TEMPLATE, ['v' => '<b>x</b>']));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function dangerousValues(): iterable
    {
        yield 'script' => ['<script>alert(1)</script>hola', '<script'];
        yield 'event handler' => ['<img src=x onerror=alert(1)>', 'onerror'];
        yield 'javascript link' => ['<a href="javascript:alert(1)">x</a>', 'javascript:'];
        yield 'attribute breakout' => ['" onmouseover="alert(1)', '"'];
        yield 'image' => ['<img src="/x?_token=a">', '<img'];
        yield 'relative link' => ['<a href="/es/documents/remove/1">Revisar</a>', 'href'];
        yield 'external link' => ['<a href="https://e.com">x</a>', 'https://e.com'];
    }

    /**
     * @dataProvider dangerousValues
     */
    public function testDangerousHtmlIsRemoved(string $value, string $forbidden): void
    {
        $this->assertStringNotContainsString($forbidden, $this->render(self::TEMPLATE, ['v' => $value]));
    }

    public function testLinkTextIsKept(): void
    {
        $this->assertSame('Value: Revisar', $this->render(self::TEMPLATE, ['v' => '<a href="/x">Revisar</a>']));
    }

    public function testInlineFormattingLosesAttributes(): void
    {
        $this->assertSame('Value: <b>n</b>', $this->render(self::TEMPLATE, ['v' => '<b class="x" title="y">n</b>']));
    }

    public function testSmallAndBreakAreKept(): void
    {
        $output = $this->render(self::TEMPLATE, ['v' => '<small>a</small><br>']);

        $this->assertStringContainsString('<small>a</small>', $output);
        $this->assertStringContainsString('<br', $output);
    }

    public function testPlainTextIsEncoded(): void
    {
        $this->assertSame('Value: Tom &amp; Jerry', $this->render(self::TEMPLATE, ['v' => 'Tom & Jerry']));
    }

    public function testPlainTextKeepsAtSign(): void
    {
        $this->assertSame('Value: a@b', $this->render(self::TEMPLATE, ['v' => 'a@b']));
    }

    public function testNullIsRenderedEmpty(): void
    {
        $this->assertSame('Value: ', $this->render(self::TEMPLATE, ['v' => null]));
    }

    public function testIntegerIsRendered(): void
    {
        $this->assertSame('Value: 42', $this->render(self::TEMPLATE, ['v' => 42]));
    }

    public function testStringableIsSanitized(): void
    {
        $value = new class implements \Stringable {
            public function __toString(): string
            {
                return '<i>A</i><script>x</script>';
            }
        };

        $output = $this->render(self::TEMPLATE, ['v' => $value]);

        $this->assertStringContainsString('<i>A</i>', $output);
        $this->assertStringNotContainsString('<script', $output);
    }

    public function testTranslatableIsTranslatedAndSanitized(): void
    {
        $value = new TranslatableMessage('<b>{name}</b><script>x</script>', ['{name}' => 'Ana']);

        $output = $this->render(self::TEMPLATE, ['v' => $value]);

        $this->assertSame('Value: <b>Ana</b>', $output);
    }

    public function testValueWithHtmlSafeFilterIsNotWrapped(): void
    {
        $output = $this->render("{% trans with {'{v}': v | safe_marker} %}Value: {v}{% endtrans %}", ['v' => 'x']);

        $this->assertSame('Value: <s onclick="x">v</s>', $output);
    }

    public function testEscapedValueIsEscapedOnlyOnce(): void
    {
        $output = $this->render("{% trans with {'{v}': v | e} %}Value: {v}{% endtrans %}", ['v' => '<b>x</b>']);

        $this->assertSame('Value: &lt;b&gt;x&lt;/b&gt;', $output);
    }

    public function testTernaryBranchesAreTreatedSeparately(): void
    {
        $template = "{% trans with {'{a}': c ? (v | safe_marker) : w, '{b}': d ? (v | safe_marker) : w} %}{a}|{b}{% endtrans %}";

        $output = $this->render($template, ['c' => true, 'd' => false, 'v' => 'x', 'w' => '<script>x</script>y']);

        $this->assertSame('<s onclick="x">v</s>|y', $output);
    }

    public function testTextTemplatesAreNotTouched(): void
    {
        $output = $this->render(self::TEMPLATE, ['v' => '<b>x</b><script>'], 'x.txt.twig');

        $this->assertSame('Value: <b>x</b><script>', $output);
    }

    public function testTransWithoutParametersIsNotChanged(): void
    {
        $this->assertSame('Hello <b>world</b>', $this->render('{% trans %}Hello <b>world</b>{% endtrans %}', []));
    }

    /**
     * @param array<string, mixed> $context
     */
    private function render(string $template, array $context, string $name = 'x.html.twig'): string
    {
        $translator = new IdentityTranslator();
        $sanitizer = new HtmlSanitizer(
            (new HtmlSanitizerConfig())
                ->allowElement('b')
                ->allowElement('strong')
                ->allowElement('i')
                ->allowElement('em')
                ->allowElement('u')
                ->allowElement('small')
                ->allowElement('br')
                ->blockElement('a'),
        );

        $twig = new Environment(new ArrayLoader([$name => $template]), ['strict_variables' => true, 'autoescape' => 'name']);
        $twig->addExtension(new TranslationExtension($translator));
        $twig->addExtension(new TransParameterSanitizerExtension($sanitizer, $translator));
        $twig->addExtension(new class extends AbstractExtension {
            public function getFilters(): array
            {
                return [new TwigFilter('safe_marker', static fn(mixed $value): string => '<s onclick="x">v</s>', ['is_safe' => ['html']])];
            }
        });

        return $twig->render($name, $context);
    }
}
