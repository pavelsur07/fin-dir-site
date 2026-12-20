<?php

declare(strict_types=1);

namespace App\Shared\Adapter;

use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;
use League\CommonMark\Util\Xml;

final class MarkdownFigureRenderer implements NodeRendererInterface
{
    public function render(Node $node, ChildNodeRendererInterface $childRenderer): HtmlElement
    {
        MarkdownFigure::assertInstanceOf($node);
        \assert($node instanceof MarkdownFigure);

        $content = $childRenderer->renderNodes($node->children());
        if ('' !== $node->caption) {
            $content .= new HtmlElement('figcaption', ['class' => 'mt-2 type-t6 text-fg-secondary'], Xml::escape($node->caption));
        }

        return new HtmlElement('figure', ['class' => 'my-6'], $content);
    }
}
