<?php

namespace Octfx\ScDataDumper\Services\Vehicle\CargoGridStrategies;

use Octfx\ScDataDumper\Helper\VehicleWrapper;
use Octfx\ScDataDumper\Services\ServiceFactory;
use Octfx\ScDataDumper\ValueObjects\CargoGridResult;

final class BaseClassCargoStrategy implements CargoGridStrategyInterface
{
    use DetectsSiblingVariantGrids;

    public function resolve(VehicleWrapper $vehicle, CargoGridResult $result): void
    {
        if ($this->shouldSkipFallback($result)) {
            return;
        }

        $inventoryContainerService = ServiceFactory::getInventoryContainerService();
        $vehicleComponent = $vehicle->entity->get('Components/VehicleComponentParams')
            ?? $vehicle->entity->getAttachDef();
        $vehicleClassName = $vehicle->entity->getClassName();

        $vehicleDefinition = (string) ($vehicleComponent?->get('@vehicleDefinition', '') ?? '');
        $baseClassName = $vehicleDefinition !== '' ? pathinfo($vehicleDefinition, PATHINFO_FILENAME) : null;
        $baseClassFromName = str_contains($vehicleClassName, '_')
            ? substr($vehicleClassName, 0, strrpos($vehicleClassName, '_'))
            : null;

        foreach (array_filter(array_unique([$baseClassName, $baseClassFromName])) as $baseCandidate) {
            if ($baseCandidate === $vehicleClassName) {
                continue;
            }

            $containers = $inventoryContainerService->findByClassPrefix($baseCandidate.'_CargoGrid_');
            usort($containers, static fn ($a, $b) => ($b->getSCU() ?? 0) <=> ($a->getSCU() ?? 0));

            foreach ($containers as $container) {
                if (! $result->shouldContinueSearching()) {
                    break 2;
                }

                if (! $container->isOpenContainer()) {
                    continue;
                }

                if (str_ends_with(strtolower($container->getClassName()), '_template')) {
                    continue;
                }

                if ($this->isSiblingVariantGrid($vehicleClassName, $container->getClassName())) {
                    continue;
                }

                if ($this->isUnmatchedVariantCapacityGrid($vehicleClassName, $container->getClassName(), $result)) {
                    continue;
                }

                $uuid = $container->getUuid();
                if (in_array($uuid, $result->existingGridUuids, true)) {
                    continue;
                }

                $scu = (float) ($container->getSCU() ?? 0);
                $result->addContainer($uuid, $container, $scu);
            }

            if (! $result->shouldContinueSearching()) {
                break;
            }
        }
    }
}
