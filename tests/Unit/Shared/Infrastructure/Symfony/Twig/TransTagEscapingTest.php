<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure\Symfony\Twig;

use Symfony\Bridge\Twig\Node\TransNode;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Finder\Finder;
use Twig\Environment;
use Twig\Node\Expression\ArrayExpression;
use Twig\Node\Expression\ConstantExpression;
use Twig\Node\Expression\FilterExpression;
use Twig\Node\Expression\Ternary\ConditionalTernary;
use Twig\Node\ModuleNode;
use Twig\Node\Node;
use Twig\Source;

class TransTagEscapingTest extends KernelTestCase
{
    private const array SAFE_FILTERS = ['e', 'escape', 'user_name', 'date', 'number_format', 'length'];
    private const string AUTOMATIC_FILTER = 'sanitize_trans_parameter';

    public function testEveryTransTagParameterEndsInASafeFilter(): void
    {
        $directory = (string) self::getContainer()->getParameter('kernel.project_dir') . '/templates';
        $violations = [];
        $tags = 0;

        foreach ((new Finder())->files()->in($directory)->name('*.twig')->sortByName() as $file) {
            $module = $this->parse($file->getContents(), $file->getRelativePathname());
            $tags += count($this->transNodes($module));
            $violations = [...$violations, ...$this->violations($module, $file->getRelativePathname())];
        }

        $this->assertGreaterThan(0, $tags);
        $this->assertSame([], $violations, implode("\n", $violations));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unsafeTemplates(): array
    {
        return [
            'a plain value' => ["{% trans with {'{x}': event.name} %}Nombre {x}{% endtrans %}"],
            'a raw value' => ["{% trans with {'{x}': event.name | raw} %}Nombre {x}{% endtrans %}"],
            'a translated value' => ["{% trans with {'{x}': event.name | trans} %}Nombre {x}{% endtrans %}"],
            'an unsafe branch' => ["{% trans with {'{x}': event.name ? event.name : 'sistema' | trans} %}Nombre {x}{% endtrans %}"],
            'a whole map' => ['{% trans with event.payload %}Nombre {x}{% endtrans %}'],
            'inside a component' => ["<twig:Card title=\"a\">{% trans with {'{x}': event.name} %}Nombre {x}{% endtrans %}</twig:Card>"],
        ];
    }

    /**
     * @dataProvider unsafeTemplates
     */
    public function testItDetectsAnUnsafeParameter(string $template): void
    {
        $this->assertCount(1, $this->violations($this->parse($template, 'unsafe.html.twig'), 'unsafe.html.twig'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function safeTemplates(): array
    {
        return [
            'an escaped value' => ["{% trans with {'{x}': event.name | e} %}Nombre {x}{% endtrans %}"],
            'a user name' => ["{% trans with {'{x}': event.userId | user_name} %}Nombre {x}{% endtrans %}"],
            'a literal' => ["{% trans with {'{x}': 'sistema' | trans} %}Nombre {x}{% endtrans %}"],
            'safe branches' => ["{% trans with {'{x}': event.userId ? (event.userId | user_name) : ('sistema' | trans)} %}Nombre {x}{% endtrans %}"],
        ];
    }

    /**
     * @dataProvider safeTemplates
     */
    public function testItAcceptsASafeParameter(string $template): void
    {
        $this->assertSame([], $this->violations($this->parse($template, 'safe.html.twig'), 'safe.html.twig'));
    }

    private function parse(string $template, string $name): ModuleNode
    {
        $twig = self::getContainer()->get('twig');

        $this->assertInstanceOf(Environment::class, $twig);

        return $twig->parse($twig->tokenize(new Source($template, $name)));
    }

    /**
     * @return list<string>
     */
    private function violations(ModuleNode $module, string $name): array
    {
        $violations = [];

        foreach ($this->transNodes($module) as $node) {
            $vars = $node->getNode('vars');

            if (!$vars instanceof ArrayExpression) {
                $violations[] = sprintf('%s:%d (*)', $name, $node->getTemplateLine());

                continue;
            }

            foreach ($vars->getKeyValuePairs() as $pair) {
                if ($this->isSafe($pair['value'])) {
                    continue;
                }

                $violations[] = sprintf(
                    '%s:%d %s',
                    $name,
                    $pair['value']->getTemplateLine(),
                    $pair['key'] instanceof ConstantExpression ? (string) $pair['key']->getAttribute('value') : '?',
                );
            }
        }

        return $violations;
    }

    private function isSafe(Node $value): bool
    {
        if ($value instanceof ConstantExpression) {
            return true;
        }

        if ($value instanceof ConditionalTernary) {
            return $this->isSafe($value->getNode('left')) && $this->isSafe($value->getNode('right'));
        }

        if (!$value instanceof FilterExpression) {
            return false;
        }

        $filter = $value->getAttribute('name');

        if (self::AUTOMATIC_FILTER === $filter) {
            return $this->isSafe($value->getNode('node'));
        }

        return in_array($filter, self::SAFE_FILTERS, true)
            || ('trans' === $filter && $value->getNode('node') instanceof ConstantExpression);
    }

    /**
     * @return list<TransNode>
     */
    private function transNodes(Node $node): array
    {
        $nodes = $node instanceof TransNode && $node->hasNode('vars') ? [$node] : [];

        foreach ($node as $child) {
            $nodes = [...$nodes, ...$this->transNodes($child)];
        }

        if ($node instanceof ModuleNode) {
            foreach ($node->getAttribute('embedded_templates') as $embedded) {
                $nodes = [...$nodes, ...$this->transNodes($embedded)];
            }
        }

        return $nodes;
    }
}
