<?php

namespace Octfx\ScDataDumper\Services\Vehicle;

use Illuminate\Support\Collection;
use Octfx\ScDataDumper\Helper\VehicleWrapper;
use Octfx\ScDataDumper\Services\ServiceFactory;
use Octfx\ScDataDumper\Services\Vehicle\CargoGridStrategies\BaseClassCargoStrategy;
use Octfx\ScDataDumper\Services\Vehicle\CargoGridStrategies\ConventionBasedCargoStrategy;
use Octfx\ScDataDumper\Services\Vehicle\CargoGridStrategies\FallbackCargoStrategy;
use Octfx\ScDataDumper\Services\Vehicle\CargoGridStrategies\LoadoutCargoGridStrategy;
use Octfx\ScDataDumper\Services\Vehicle\CargoGridStrategies\PrefixBasedCargoStrategy;
use Octfx\ScDataDumper\Services\Vehicle\CargoGridStrategies\ResourceContainerCargoStrategy;
use Octfx\ScDataDumper\Services\Vehicle\CargoGridStrategies\VehicleComponentCargoStrategy;
use Octfx\ScDataDumper\ValueObjects\CargoGridResult;
use Octfx\ScDataDumper\ValueObjects\ScuBox;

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

        $overrides = ServiceFactory::getDataOverrideService();
        $result->grids = $result->grids->map(static fn (array $grid): array => ScuBox::withGridLimits($grid, $overrides));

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

    public function calculateCargoGridSizeLimits(Collection $cargoGrids): array
    {
        $minSize = null;
        $minVolume = null;
        $minScuBox = null;
        $maxSize = null;
        $maxRank = null;
        $maxScuBox = null;

        foreach ($cargoGrids as $grid) {
            $min = ScuBox::dimensions($grid['MinSize'] ?? $grid['minsize'] ?? null);

            if ($min !== null) {
                $volume = array_product($min);

                if ($minVolume === null || $volume < $minVolume) {
                    $minSize = $min;
                    $minVolume = $volume;
                    $minScuBox = $grid['MinScuBox'] ?? null;
                }
            }

            $max = ScuBox::dimensions($grid['MaxSize'] ?? $grid['maxsize'] ?? null);

            if ($max !== null) {
                $box = $grid['MaxScuBox'] ?? null;
                $rank = [$box ?? 0, array_product($max)];

                if ($maxRank === null || $rank > $maxRank) {
                    $maxSize = $max;
                    $maxRank = $rank;
                    $maxScuBox = $box;
                }
            }
        }

        return [
            'MinSize' => $minSize,
            'MinScuBox' => $minScuBox,
            'MaxSize' => $maxSize,
            'MaxScuBox' => $maxScuBox,
        ];
    }
}
