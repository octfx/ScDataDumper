<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\DocumentTypes\Mission;

use Octfx\ScDataDumper\DocumentTypes\RootDocument;
use Octfx\ScDataDumper\Services\ServiceFactory;

final class MissionLocality extends RootDocument
{
    /**
     * @return list<string>
     */
    public function getAvailableLocationReferences(): array
    {
        return $this->queryAttributeValues('availableLocations/Reference', 'value');
    }

    public function getAvailableLocations(): array
    {
        return array_map(
            static fn (string $uuid): array => [
                'uuid' => $uuid,
                'location' => ServiceFactory::isInitialized()
                    ? ServiceFactory::getFoundryLookupService()->getStarMapObjectByReference($uuid)
                    : null,
            ],
            $this->getAvailableLocationReferences(),
        );
    }
}
