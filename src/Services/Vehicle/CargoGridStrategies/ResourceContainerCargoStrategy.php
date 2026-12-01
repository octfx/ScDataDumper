<?php

namespace Octfx\ScDataDumper\Services\Vehicle\CargoGridStrategies;

use Illuminate\Support\Arr;
use Octfx\ScDataDumper\Helper\VehicleWrapper;
use Octfx\ScDataDumper\Services\ItemClassifierService;
use Octfx\ScDataDumper\ValueObjects\CargoGridResult;

final class ResourceContainerCargoStrategy implements CargoGridStrategyInterface
{
    public function resolve(VehicleWrapper $vehicle, CargoGridResult $result): void
    {
        $classifier = new ItemClassifierService;

        $resourceContainerCapacity = collect($vehicle->loadout)
            ->filter(fn ($x) => (
                isset($x['ItemRaw']['Components']['ResourceContainer']) &&
                $classifier->classify($x['ItemRaw'] ?? null) === 'Ship.Container.Cargo'
            ))
            ->sum(fn ($x) => Arr::get($x, 'ItemRaw.Components.ResourceContainer.capacity.SStandardCargoUnit.standardCargoUnits', 0));

        if ($resourceContainerCapacity > 0) {
            $result->addOreCapacity($resourceContainerCapacity);
        }
    }
}
