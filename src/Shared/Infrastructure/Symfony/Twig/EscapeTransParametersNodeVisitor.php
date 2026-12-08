<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Symfony\Twig;

use Symfony\Bridge\Twig\Node\TransNode;
use Twig\Environment;
use Twig\Extension\EscaperExtension;
use Twig\Node\Expression\AbstractExpression;
use Twig\Node\Expression\ArrayExpression;
use Twig\Node\Expression\FilterExpression;
use Twig\Node\Expression\OperatorEscapeInterface;
use Twig\Node\Node;
use Twig\Node\Nodes;
use Twig\NodeVisitor\NodeVisitorInterface;
use Twig\TwigFilter;

final class EscapeTransParametersNodeVisitor implements NodeVisitorInterface
{
    private const string FILTER = 'sanitize_trans_parameter';

    public function enterNode(Node $node, Environment $env): Node
    {
        return $node;
    }

    public function leaveNode(Node $node, Environment $env): Node
    {
        if (!$node instanceof TransNode || !$node->hasNode('vars')) {
            return $node;
        }

        $vars = $node->getNode('vars');
        if (!$vars instanceof ArrayExpression || 'html' !== $this->defaultStrategy($node, $env)) {
            return $node;
        }

        $sanitized = new ArrayExpression([], $vars->getTemplateLine());
        foreach ($vars->getKeyValuePairs() as $pair) {
            $sanitized->addElement($this->wrap($pair['value'], $env), $pair['key']);
        }
        $node->setNode('vars', $sanitized);

        return $node;
    }

    public function getPriority(): int
    {
        return 0;
    }

    private function defaultStrategy(Node $node, Environment $env): string|false
    {
        if (!$env->hasExtension(EscaperExtension::class)) {
            return false;
        }

        $strategy = $env->getExtension(EscaperExtension::class)->getDefaultStrategy($node->getTemplateName() ?? '');

        return \is_string($strategy) ? $strategy : false;
    }

    private function wrap(AbstractExpression $value, Environment $env): AbstractExpression
    {
        if ($value instanceof OperatorEscapeInterface) {
            foreach ($value->getOperandNamesToEscape() as $name) {
                /** @var AbstractExpression $operand */
                $operand = $value->getNode($name);
                $value->setNode($name, $this->wrap($operand, $env));
            }

            return $value;
        }

        if ($this->isHtmlSafe($value, $env)) {
            return $value;
        }

        $filter = $env->getFilter(self::FILTER);
        if (!$filter instanceof TwigFilter) {
            return $value;
        }

        $class = $filter->getNodeClass();
        $sanitized = new $class($value, $filter, new Nodes([]), $value->getTemplateLine());

        return $sanitized instanceof AbstractExpression ? $sanitized : $value;
    }

    private function isHtmlSafe(AbstractExpression $value, Environment $env): bool
    {
        if (!$value instanceof FilterExpression) {
            return false;
        }

        $filter = $value->hasAttribute('twig_callable')
            ? $value->getAttribute('twig_callable')
            : $env->getFilter($value->getAttribute('name'));
        if (!$filter instanceof TwigFilter) {
            return false;
        }

        $safe = $filter->getSafe($value->getNode('arguments')) ?? [];

        return \in_array('html', $safe, true) || \in_array('all', $safe, true);
    }
}
