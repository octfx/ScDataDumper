<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Services\Vehicle;

/**
 * Recursively annotates every Loadout entry with identity metadata:
 *
 *   PortId       - "loadout.<idx>[.loadout.<idx>...]"
 *   ParentPortId - parent's PortId (null for top-level)
 *   RootPortId   - top-level ancestor's PortId (== PortId for top-level)
 *   Path         - HardpointName values from root to this port
 */
final class LoadoutPortIdentityAnnotator
{
    public const string UNEXPORTED_SOURCE_PORT = '_sourcePort';

    public function annotate(array $loadout, ?array &$sourcePortsById = null): array
    {
        $sourcePortsById = [];

        return $this->annotatePorts($loadout, $sourcePortsById);
    }

    private function annotatePorts(
        array $ports,
        array &$sourcePortsById,
        string $portIdPrefix = 'loadout',
        ?string $parentPortId = null,
        ?string $rootPortId = null,
        array $hardpointPath = [],
    ): array {
        $result = [];

        foreach ($ports as $index => $port) {
            $portId = $portIdPrefix === 'loadout'
                ? "loadout.{$index}"
                : "{$portIdPrefix}.loadout.{$index}";

            $currentRootId = $rootPortId ?? $portId;
            $currentPath = array_merge($hardpointPath, [$port['HardpointName'] ?? null]);

            $annotated = $port;

            if (isset($annotated[self::UNEXPORTED_SOURCE_PORT])) {
                $sourcePortsById[$portId] = $annotated[self::UNEXPORTED_SOURCE_PORT];

                unset($annotated[self::UNEXPORTED_SOURCE_PORT]);
            }

            $annotated['PortId'] = $portId;
            $annotated['ParentPortId'] = $parentPortId;
            $annotated['RootPortId'] = $currentRootId;
            $annotated['Path'] = $currentPath;

            if (isset($annotated['Loadout']) && is_array($annotated['Loadout']) && $annotated['Loadout'] !== []) {
                $annotated['Loadout'] = $this->annotatePorts(
                    $annotated['Loadout'],
                    $sourcePortsById,
                    $portId,
                    $portId,
                    $currentRootId,
                    $currentPath,
                );
            }

            $result[] = $annotated;
        }

        return $result;
    }
}
