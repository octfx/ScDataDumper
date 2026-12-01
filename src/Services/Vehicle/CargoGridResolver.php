<?php

namespace Octfx\ScDataDumper\Services\Vehicle;

use Illuminate\Support\Collection;
use Octfx\ScDataDumper\Helper\VehicleWrapper;
use Octfx\ScDataDumper\Services\Vehicle\CargoGridStrategies\BaseClassCargoStrategy;
use Octfx\ScDataDumper\Services\Vehicle\CargoGridStrategies\ConventionBasedCargoStrategy;
use Octfx\ScDataDumper\Services\Vehicle\CargoGridStrategies\FallbackCargoStrategy;
use Octfx\ScDataDumper\Services\Vehicle\CargoGridStrategies\LoadoutCargoGridStrategy;
use Octfx\ScDataDumper\Services\Vehicle\CargoGridStrategies\PrefixBasedCargoStrategy;
use Octfx\ScDataDumper\Services\Vehicle\CargoGridStrategies\ResourceContainerCargoStrategy;
use Octfx\ScDataDumper\Services\Vehicle\CargoGridStrategies\VehicleComponentCargoStrategy;
use Octfx\ScDataDumper\ValueObjects\CargoGridResult;

final class CargoGridResolver
{
    /** @var array<int, CargoGridStrategies\CargoGridStrategyInterface> */
    private array $strategies;

    public function __construct()
    {
        $this->strategies = [
            new LoadoutCargoGridStrategy,
            new ConventionBasedCargoStrategy,
            new PrefixBasedCargoStrategy,
            new BaseClassCargoStrategy,
            new VehicleComponentCargoStrategy,
            new FallbackCargoStrategy,
        ];
    }

    public function resolveCargoGrids(VehicleWrapper $vehicle): CargoGridResult
    {
        $result = new CargoGridResult;

        foreach ($this->strategies as $strategy) {
            $strategy->resolve($vehicle, $result);

            if ($result->isSatisfied()) {
                break;
            }
        }

        (new ResourceContainerCargoStrategy)->resolve($vehicle, $result);

        $this->finalizeCargo($result);

        return $result;
    }

    private function finalizeCargo(CargoGridResult $result): void
    {
        if (empty($result->fallbackContainers)) {
            return;
        }

        $fallbackGrids = collect($result->fallbackContainers)
            ->filter()
            ->map(static fn ($container) => $container->toArray())
            ->filter()
            ->reject(function ($grid) use ($result) {
                return $result->grids->contains(
                    fn ($existing) => ($existing['uuid'] ?? null) === ($grid['uuid'] ?? null)
                );
            });

        $result->grids = $result->grids->merge($fallbackGrids);
    }

    /**
     * Calculate cargo grid size limits from a collection of cargo grids
     *
     * Finds the minimum and maximum cargo box sizes across all grids.
     *
     * @param  Collection  $cargoGrids  Collection of cargo grid arrays
     * @return array{MinSize: array|null, MaxSize: array|null}
     */
    public function calculateCargoGridSizeLimits(Collection $cargoGrids): array
    {
        $size = static function (array $grid, string $key): ?array {
            foreach ([$key, strtolower($key)] as $k) {
                $value = $grid[$k] ?? null;
                if (is_array($value) && isset($value['x'], $value['y'], $value['z'])) {
                    return ['x' => $value['x'], 'y' => $value['y'], 'z' => $value['z']];
                }

                if (is_array($value) && isset($value['X'], $value['Y'], $value['Z'])) {
                    return ['x' => $value['X'], 'y' => $value['Y'], 'z' => $value['Z']];
                }
            }

            return null;
        };

        $minVolumeGrid = $cargoGrids
            ->map(fn ($grid) => ['grid' => $grid, 'size' => $size((array) $grid, 'MinSize')])
            ->filter(fn ($entry) => $entry['size'] !== null)
            ->sortBy(fn ($entry) => $entry['size']['x'] * $entry['size']['y'] * $entry['size']['z'])
            ->first()['size'] ?? null;

        $maxVolumeGrid = $cargoGrids
            ->map(fn ($grid) => ['grid' => $grid, 'size' => $size((array) $grid, 'MaxSize')])
            ->filter(fn ($entry) => $entry['size'] !== null)
            ->sortByDesc(fn ($entry) => $entry['size']['x'] * $entry['size']['y'] * $entry['size']['z'])
            ->first()['size'] ?? null;

        return [
            'MinSize' => $minVolumeGrid,
            'MaxSize' => $maxVolumeGrid,
        ];
    }
}
