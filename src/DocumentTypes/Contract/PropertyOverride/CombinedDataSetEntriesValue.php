<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\DocumentTypes\Contract\PropertyOverride;

use DOMElement;
use Octfx\ScDataDumper\DocumentTypes\Contract\MissionPropertyOverride;
use Octfx\ScDataDumper\DocumentTypes\RootDocument;

class CombinedDataSetEntriesValue extends RootDocument
{
    /**
     * @return list<MissionPropertyOverride>
     */
    public function getProperties(?callable $resolve = null): array
    {
        $results = [];
        $properties = $this->getAll('dataSetEntryProperties/MissionProperty');

        foreach ($properties as $property) {
            $node = $property->getNode();
            $override = null;

            if ($resolve !== null && $node instanceof DOMElement && $node->childElementCount === 0 && $node->hasAttribute('value')) {
                $override = $resolve($node->getAttribute('value'));
            }

            $override ??= MissionPropertyOverride::fromNode($node, $this->isReferenceHydrationEnabled());

            if ($override instanceof MissionPropertyOverride) {
                $results[] = $override;
            }
        }

        return $results;
    }
}
