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
    /** @internal Projection field removed when assigning PortId. */
    public const string SOURCE_PORT = '_sourcePort';

    /**
     * @param-out array<string, array<string, mixed>> $sourcePortsById
     *
     * @return list<array<string, mixed>>
     */
    public function annotate(array $loadout, ?array &$sourcePortsById = null): array
    {
        $sourcePortsById = [];

        return $this->annotatePorts($loadout, $sourcePortsById);
    }

    /**
     * @param  list<array<string, mixed>>  $ports
     * @param  array<string, array<string, mixed>>  $sourcePortsById
     * @param  string  $base  Current PortId prefix (e.g. "loadout" or "loadout.0")
     * @param  string|null  $parentId  Parent's PortId, or null for top-level
     * @param  string|null  $rootId  Root ancestor's PortId, or null for top-level
     * @param  list<string|null>  $path  Hardpoint name ancestry from root
     * @return list<array<string, mixed>>
     */
    private function annotatePorts(
        array $ports,
        array &$sourcePortsById,
        string $base = 'loadout',
        ?string $parentId = null,
        ?string $rootId = null,
        array $path = [],
    ): array {
        $result = [];

        foreach ($ports as $index => $port) {
            $portId = $base === 'loadout'
                ? "loadout.{$index}"
                : "{$base}.loadout.{$index}";

            $currentRootId = $rootId ?? $portId;
            $currentPath = array_merge($path, [$port['HardpointName'] ?? null]);

            $annotated = $port;

            if (isset($annotated[self::SOURCE_PORT])) {
                $sourcePortsById[$portId] = $annotated[self::SOURCE_PORT];
                unset($annotated[self::SOURCE_PORT]);
            }

            $annotated['PortId'] = $portId;
            $annotated['ParentPortId'] = $parentId;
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
