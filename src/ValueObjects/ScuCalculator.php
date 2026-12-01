<?php

namespace Octfx\ScDataDumper\ValueObjects;

use Illuminate\Support\Arr;
use Octfx\ScDataDumper\Services\ServiceFactory;

final class ScuCalculator
{
    public const float M_TO_SCU_UNIT = 1.953125;

    public static function fromItem(array $item): ?float
    {
        $ref = Arr::get($item, '__ref');
        if ($ref) {
            $container = ServiceFactory::getInventoryContainerService()->getByReference($ref);
            if ($container) {
                return $container->getSCU();
            }
        }

        $capacity = Arr::get($item, 'Components.SCItemInventoryContainerComponentParams.inventoryContainer.capacity');
        if ($capacity) {
            $scu = self::fromCapacity($capacity);
            if ($scu !== null) {
                return $scu;
            }
        }

        $inventoryContainer = self::fromDimensions($item);

        return $inventoryContainer ?? self::fromDimensions($item, 'Components.SAttachableComponentParams.AttachDef.inventoryOccupancyDimensions');
    }

    public static function fromCapacity(array $capacity): ?float
    {
        $standard = Arr::get($capacity, 'SStandardCargoUnit.standardCargoUnits');
        if ($standard !== null) {
            return (float) $standard;
        }

        $centi = Arr::get($capacity, 'SCentiCargoUnit.centiSCU');
        if ($centi !== null) {
            return (float) $centi / 100;
        }

        $micro = Arr::get($capacity, 'SMicroCargoUnit.microSCU');
        if ($micro !== null) {
            return (float) $micro / 1_000_000;
        }

        return null;
    }

    public static function fromDimensions(array $item, ?string $baseKey = 'Components.SCItemInventoryContainerComponentParams.inventoryContainer.interiorDimensions'): ?float
    {
        $dimX = Arr::get($item, $baseKey.'.x', Arr::get($item, 'x'));
        $dimY = Arr::get($item, $baseKey.'.y', Arr::get($item, 'y'));
        $dimZ = Arr::get($item, $baseKey.'.z', Arr::get($item, 'z'));

        if ($dimX !== null && $dimY !== null && $dimZ !== null) {
            return ($dimX * $dimY * $dimZ) / self::M_TO_SCU_UNIT;
        }

        return null;
    }
}
