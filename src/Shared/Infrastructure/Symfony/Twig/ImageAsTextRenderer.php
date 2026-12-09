<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Symfony\Twig;

use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\Xml;

final class ImageAsTextRenderer implements NodeRendererInterface
{
    public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
    {
        if (!$node instanceof Image) {
            return '';
        }

        $alt = $childRenderer->renderNodes($node->children());

        return '' === trim($alt) ? Xml::escape($node->getUrl()) : $alt;
    }
}
