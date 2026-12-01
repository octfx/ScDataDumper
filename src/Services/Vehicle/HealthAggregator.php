<?php

namespace Octfx\ScDataDumper\Services\Vehicle;

use Illuminate\Support\Collection;

final class HealthAggregator implements VehicleDataCalculator
{
    private const EXCLUDED_PORT_FLAGS = ['uneditable', '$uneditable', 'invisible'];

    public function __construct(private readonly StandardisedPartWalker $walker) {}

    public function aggregateHealth(Collection $parts): array
    {
        $health = 0.0;
        $destructionParts = [];
        $detachParts = [];

        foreach ($this->walker->walkParts($parts) as $entry) {
            $part = $entry['part'];

            if ($this->shouldIncludeInHealth($part)) {
                $health += $part['MaximumDamage'] ?? 0;
            }

            if (($part['ShipDestructionDamage'] ?? 0) > 0) {
                $destructionParts[] = [
                    'Name' => $part['Name'],
                    'HP' => $part['MaximumDamage'] ?? 0,
                    'DestructionDamage' => $part['ShipDestructionDamage'],
                ];
            }

            if (($part['PartDetachDamage'] ?? 0) > 0 && $part['ShipDestructionDamage'] === null) {
                $detachParts[] = [
                    'Name' => $part['Name'],
                    'HP' => $part['MaximumDamage'] ?? 0,
                    'DetachDamage' => $part['PartDetachDamage'],
                ];
            }
        }

        return [
            'Health' => $health,
            'DamageBeforeDestruction' => $destructionParts,
            'DamageBeforeDetach' => $detachParts,
        ];
    }

    private function shouldIncludeInHealth(array $part): bool
    {
        $damage = $part['MaximumDamage'] ?? 0;
        if ($damage <= 0) {
            return false;
        }

        $port = $part['Port'] ?? null;
        if (! $port || ! is_array($port)) {
            return true;
        }

        $flags = array_map('strtolower', $port['Flags'] ?? []);
        $isItemPort = ! empty($port['PortName']) || ! empty($port['Types']);

        $hasExcludedFlag = ! empty(array_intersect($flags, self::EXCLUDED_PORT_FLAGS));

        return ! ($isItemPort && $hasExcludedFlag);
    }

    public function canCalculate(VehicleDataContext $context): bool
    {
        return true;
    }

    public function calculate(VehicleDataContext $context): array
    {
        return $this->aggregateHealth(collect($context->standardisedParts));
    }

    public function getPriority(): int
    {
        return 40;
    }
}
