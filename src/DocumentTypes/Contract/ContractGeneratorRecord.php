<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\DocumentTypes\Contract;

use DOMElement;
use Octfx\ScDataDumper\DocumentTypes\RootDocument;

class ContractGeneratorRecord extends RootDocument
{
    /**
     * @return list<ContractHandler>
     */
    public function getHandlers(): array
    {
        $generators = $this->get('generators');
        if ($generators === null) {
            return [];
        }

        $handlers = [];

        foreach ($generators->children() as $child) {
            $doc = ContractHandler::fromNode($child->getNode(), $this->isReferenceHydrationEnabled());
            if ($doc instanceof ContractHandler) {
                $handlers[] = $doc;
            }
        }

        return $handlers;
    }

    public function resolveDataSetEntryProperty(string $path): ?MissionPropertyOverride
    {
        $root = $this->documentElement;

        if ($root === null) {
            return null;
        }

        $prefix = $root->tagName.'.';

        if (
            ! str_starts_with($path, $prefix)
            || preg_match('/\Agenerators\[([0-9]+)\]\.contracts\[([0-9]+)\]\.paramOverrides\.propertyOverrides\[([0-9]+)\]\z/', substr($path, strlen($prefix)), $slots) !== 1
        ) {
            return null;
        }

        $handler = $this->childAtSlot($root, 'generators', $slots[1]);

        if ($handler === null || ! str_starts_with($handler->tagName, 'ContractGeneratorHandler_')) {
            return null;
        }

        $contract = $this->childAtSlot($handler, 'contracts', $slots[2]);

        if ($contract === null || ! in_array($contract->tagName, ['Contract', 'CareerContract'], true)) {
            return null;
        }

        $params = $this->uniqueChild($contract, 'paramOverrides');
        $property = $this->childAtSlot($params, 'propertyOverrides', $slots[3]);

        if ($property?->tagName !== 'MissionProperty' || $this->uniqueChild($property, 'value')?->childElementCount !== 1) {
            return null;
        }

        $override = MissionPropertyOverride::fromNode($property, $this->isReferenceHydrationEnabled());

        return $override instanceof MissionPropertyOverride && $override->getValue() !== null ? $override : null;
    }

    private function childAtSlot(?DOMElement $parent, string $container, string $slot): ?DOMElement
    {
        return $this->uniqueChild($this->uniqueChild($parent, $container), slot: $slot);
    }

    private function uniqueChild(?DOMElement $parent, ?string $tag = null, ?string $slot = null): ?DOMElement
    {
        $match = null;

        for ($child = $parent?->firstElementChild; $child !== null; $child = $child->nextElementSibling) {
            if (($tag !== null && $child->tagName !== $tag) || ($slot !== null && $child->getAttribute('__slot') !== $slot)) {
                continue;
            }

            if ($match !== null) {
                return null;
            }

            $match = $child;
        }

        return $match;
    }
}
