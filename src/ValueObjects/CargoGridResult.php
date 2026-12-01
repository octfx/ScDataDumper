<?php

namespace Octfx\ScDataDumper\ValueObjects;

use Illuminate\Support\Collection;

final class CargoGridResult
{
    public float $totalCapacity = 0;

    public float $oreCapacity = 0;

    /** @var Collection<int, array> Standardised cargo grid data */
    public Collection $grids;

    /** @var array<string> UUIDs of cargo grids already found (prevents double-counting) */
    public array $existingGridUuids = [];

    /** @var array<string> Lowercased class names of cargo grids found by the loadout strategy */
    public array $loadoutGridClassNames = [];

    public int $remainingSlots = 0;

    /** @var array<int, mixed> Fallback cargo containers found via strategies */
    public array $fallbackContainers = [];

    private bool $hasExpectedSlots = false;

    private bool $loadoutFoundGrids = false;

    private bool $hasCargoInfra = false;

    public function __construct()
    {
        $this->grids = collect();
    }

    public function isSatisfied(): bool
    {
        if (! $this->hasExpectedSlots) {
            return false;
        }

        return $this->totalCapacity > 0 && $this->remainingSlots <= 0;
    }

    public function addContainer(string $uuid, mixed $container, float $scu): bool
    {
        if (in_array($uuid, $this->existingGridUuids, true)) {
            return false;
        }

        $this->existingGridUuids[] = $uuid;
        $this->fallbackContainers[] = $container;
        $this->totalCapacity += $scu;
        $this->remainingSlots = max(0, $this->remainingSlots - 1);

        return true;
    }

    public function addCapacity(float $capacity): void
    {
        $this->totalCapacity += $capacity;
    }

    public function addOreCapacity(float $capacity): void
    {
        $this->oreCapacity += $capacity;
    }

    public function setExpectedSlots(int $slots): void
    {
        $this->hasExpectedSlots = $slots > 0;
        $this->remainingSlots = max(0, $slots - count($this->existingGridUuids));
    }

    public function markLoadoutFoundGrids(): void
    {
        $this->loadoutFoundGrids = true;
    }

    public function loadoutFoundGrids(): bool
    {
        return $this->loadoutFoundGrids;
    }

    public function markHasCargoInfrastructure(): void
    {
        $this->hasCargoInfra = true;
    }

    public function hasCargoInfrastructure(): bool
    {
        return $this->hasCargoInfra || $this->loadoutFoundGrids;
    }

    public function shouldContinueSearching(): bool
    {
        if (! $this->hasExpectedSlots) {
            return true;
        }

        return $this->totalCapacity <= 0 || $this->remainingSlots > 0;
    }
}
