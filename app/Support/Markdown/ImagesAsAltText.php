<?php

namespace App\Support\Markdown;

use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\ExtensionInterface;
use League\CommonMark\Node\Node;
use League\CommonMark\Node\StringContainerInterface;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\Xml;

/**
 * Markdown extension: an image is never shown, only its alternative text as
 * plain text. An image would load content from a third party without a
 * click of the visitor; photos are uploaded on their own.
 */
final class ImagesAsAltText implements ExtensionInterface, NodeRendererInterface
{
    public function register(EnvironmentBuilderInterface $environment): void
    {
        // Above the default image renderer (priority 0).
        $environment->addRenderer(Image::class, $this, 10);
    }

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
    {
        $altText = '';

        foreach ($node->iterator() as $child) {
            if ($child instanceof StringContainerInterface) {
                $altText .= $child->getLiteral();
            }
        }

        return Xml::escape($altText);
    }
}
