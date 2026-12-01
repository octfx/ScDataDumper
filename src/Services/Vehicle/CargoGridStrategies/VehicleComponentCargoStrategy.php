<?php

namespace Octfx\ScDataDumper\Services\Vehicle\CargoGridStrategies;

use Octfx\ScDataDumper\Helper\VehicleWrapper;
use Octfx\ScDataDumper\ValueObjects\CargoGridResult;

final class VehicleComponentCargoStrategy implements CargoGridStrategyInterface
{
    public function resolve(VehicleWrapper $vehicle, CargoGridResult $result): void
    {
        if ($result->totalCapacity > 0) {
            return;
        }

        $container = $vehicle->entity->getInventoryContainer();
        if (! $container) {
            return;
        }

        if (! $container->isOpenContainer()) {
            return;
        }

        $className = strtolower($container->getClassName() ?? '');
        if ($className !== '' && str_ends_with($className, '_template')) {
            return;
        }

        $uuid = $container->getUuid();
        if (in_array($uuid, $result->existingGridUuids, true)) {
            return;
        }

        $scu = (float) ($container->getSCU() ?? 0);
        $result->addContainer($uuid, $container, $scu);
    }
}
