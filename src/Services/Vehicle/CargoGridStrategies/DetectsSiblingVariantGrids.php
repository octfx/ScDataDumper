<?php

namespace Octfx\ScDataDumper\Services\Vehicle\CargoGridStrategies;

use Octfx\ScDataDumper\ValueObjects\CargoGridResult;

trait DetectsSiblingVariantGrids
{
    private function shouldSkipFallback(CargoGridResult $result): bool
    {
        return ! $result->shouldContinueSearching() || ! $result->hasCargoInfrastructure();
    }

    private const DESCRIPTIVE_SUFFIXES = [
        'Rear', 'Main', 'Small', 'Large', 'Wide', 'Hangar',
        'Left', 'Right', 'Front', 'Back', 'Top', 'Bottom',
        'Mid', 'Outer', 'Inner', 'Nose', 'Center', 'Side',
        'Walkway', 'Personal', 'Armory', 'DS',
    ];

    private function extractVariantSuffix(string $className): ?string
    {
        if (! str_contains($className, '_')) {
            return null;
        }

        $parts = explode('_', $className);

        if (count($parts) < 3) {
            return null;
        }

        return array_pop($parts);
    }

    private function isSiblingVariantGrid(string $vehicleClassName, string $gridClassName): bool
    {
        $vehicleVariant = $this->extractVariantSuffix($vehicleClassName);

        if ($vehicleVariant === null) {
            return false;
        }

        $suffix = $this->extractCargoGridSuffix($gridClassName);

        if ($suffix === null) {
            return true;
        }

        $parts = array_filter(explode('_', $suffix));

        foreach ($parts as $part) {
            if (in_array($part, self::DESCRIPTIVE_SUFFIXES, true)) {
                continue;
            }

            if (strtolower($part) !== strtolower($vehicleVariant)) {
                return true;
            }
        }

        return false;
    }

    private function isUnmatchedVariantCapacityGrid(
        string $vehicleClassName,
        string $gridClassName,
        CargoGridResult $result
    ): bool {
        if ($this->extractVariantSuffix($vehicleClassName) !== null) {
            return false;
        }

        if (! $result->loadoutFoundGrids()) {
            return false;
        }

        $suffix = $this->extractCargoGridSuffix($gridClassName);

        if ($suffix === null) {
            return false;
        }

        $parts = array_filter(explode('_', $suffix));

        $allDescriptive = true;
        foreach ($parts as $part) {
            if (! in_array($part, self::DESCRIPTIVE_SUFFIXES, true)) {
                $allDescriptive = false;
                break;
            }
        }

        if ($allDescriptive) {
            return false;
        }

        foreach ($parts as $part) {
            if (in_array($part, self::DESCRIPTIVE_SUFFIXES, true)) {
                continue;
            }

            if ($this->partMatchesLoadoutGrid($part, $result)) {
                return false;
            }
        }

        return true;
    }

    private function partMatchesLoadoutGrid(string $part, CargoGridResult $result): bool
    {
        $partLower = strtolower($part);

        foreach ($result->loadoutGridClassNames as $loadoutClass) {
            $loadoutSuffix = $this->extractCargoGridSuffix($loadoutClass);

            if ($loadoutSuffix === null) {
                continue;
            }

            $loadoutParts = array_filter(explode('_', $loadoutSuffix));

            if (array_any($loadoutParts, fn ($loadoutPart) => strtolower($loadoutPart) === $partLower)) {
                return true;
            }
        }

        return false;
    }

    private function extractCargoGridSuffix(string $className): ?string
    {
        $lower = strtolower($className);

        $pos = strpos($lower, '_cargogrid_');
        if ($pos !== false) {
            return substr($className, $pos + strlen('_cargogrid_'));
        }

        if (str_ends_with($lower, '_cargogrid')) {
            return '';
        }

        return null;
    }
}
