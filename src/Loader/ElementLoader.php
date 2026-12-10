<?php

namespace Octfx\ScDataDumper\Loader;

use DOMElement;
use DOMNode;
use Octfx\ScDataDumper\DocumentTypes\RootDocument;
use Octfx\ScDataDumper\ElementDefinitionFactory;

/**
 * @deprecated Eager hydration is deprecated
 */
class ElementLoader
{
    public static function load(RootDocument $entity): void
    {
        $root = $entity->documentElement;

        if ($root === null) {
            return;
        }

        $factory = ElementDefinitionFactory::getInstance();

        if ($entity->doctype !== null) {
            self::hydrateNodeTree($root, $entity, $factory);

            return;
        }

        $factory->getElementDefinition($root)?->initialize($entity);
        self::hydrateChildren($root, $entity, $factory);
    }

    private static function hydrateNodeTree(DOMNode $node, RootDocument $entity, ElementDefinitionFactory $factory): void
    {
        if ($node instanceof DOMElement) {
            $factory->getElementDefinition($node)?->initialize($entity);
        }

        foreach ($node->childNodes as $child) {
            self::hydrateNodeTree($child, $entity, $factory);
        }
    }

    private static function hydrateChildren(DOMElement $element, RootDocument $entity, ElementDefinitionFactory $factory): void
    {
        for ($child = $element->firstElementChild; $child !== null; $child = $child->nextElementSibling) {
            $factory->getNamedDefinition($child)?->initialize($entity);
            self::hydrateChildren($child, $entity, $factory);
        }
    }
}
