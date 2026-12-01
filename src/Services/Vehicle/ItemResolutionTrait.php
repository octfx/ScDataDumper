<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Services\Vehicle;

use Octfx\ScDataDumper\DocumentTypes\EntityClassDefinition;
use Octfx\ScDataDumper\Services\ItemService;

/**
 * Shared item resolution logic for loadout builders
 *
 * Classes using this trait must have an $itemService property of type ItemService.
 */
trait ItemResolutionTrait
{
    private const string NULL_UUID = '00000000-0000-0000-0000-000000000000';

    private array $itemCache = [];

    private function resolveItem(?string $classReference, ?string $className): ?EntityClassDefinition
    {
        $cacheKey = serialize([$this->itemService->isReferenceHydrationEnabled(), $classReference, $className]);

        if (isset($this->itemCache[$cacheKey])) {
            return $this->itemCache[$cacheKey];
        }

        $entity = null;

        if (! empty($classReference) && $classReference !== self::NULL_UUID) {
            $entity = $this->itemService->getByReference($classReference);
        }

        if ($entity === null && ! empty($className)) {
            $entity = $this->itemService->getByClassName($className);
        } elseif ($entity === null && ! empty($classReference) && $classReference !== self::NULL_UUID) {
            $entity = $this->itemService->getByClassName($classReference);
        }

        if ($entity !== null && $entity->getAttachDef() === null) {
            return null;
        }

        if ($entity !== null) {
            $this->itemCache[$cacheKey] = $entity;
        }

        return $entity;
    }

    private function findLoadoutEntry(?string $portName, array $loadoutEntries): ?array
    {
        if ($portName === null) {
            return null;
        }

        $portNameLower = strtolower($portName);

        return array_find($loadoutEntries, fn ($entry) => strtolower($entry['portName'] ?? '') === $portNameLower);
    }
}
