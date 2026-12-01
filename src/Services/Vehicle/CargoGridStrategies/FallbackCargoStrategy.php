<?php

namespace Octfx\ScDataDumper\Services\Vehicle\CargoGridStrategies;

use Octfx\ScDataDumper\Helper\VehicleWrapper;
use Octfx\ScDataDumper\ValueObjects\CargoGridResult;

final class FallbackCargoStrategy implements CargoGridStrategyInterface
{
    public function resolve(VehicleWrapper $vehicle, CargoGridResult $result): void
    {
        if ($result->totalCapacity > 0) {
            return;
        }

        $cargoFallback = $vehicle->vehicle?->get('Cargo')
            ?? $vehicle->entity->get('Components/VehicleComponentParams@cargo');

        if ($cargoFallback !== null && is_numeric($cargoFallback)) {
            $result->totalCapacity = (float) $cargoFallback;
        }
    }
}
