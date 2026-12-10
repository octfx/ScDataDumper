<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Services\Vehicle;

use Octfx\ScDataDumper\DocumentTypes\EntityClassDefinition;
use Octfx\ScDataDumper\DocumentTypes\Loadout\LoadoutEntry;
use Octfx\ScDataDumper\DocumentTypes\RootDocument;
use Octfx\ScDataDumper\Formats\ScUnpacked\Item as ScUnpackedItem;
use Octfx\ScDataDumper\Helper\Element;
use Octfx\ScDataDumper\Services\ItemClassifierService;
use Octfx\ScDataDumper\Services\ItemService;
use WeakMap;

final class LoadoutBuilder
{
    use ItemResolutionTrait;

    private const int MAX_RECURSION_DEPTH = 50;

    private array $formattedCache = [];

    private WeakMap $formats;

    private WeakMap $rawItems;

    private WeakMap $loadouts;

    private ?bool $hydrationMode = null;

    public function __construct(
        private readonly ItemService $itemService,
        private readonly ItemClassifierService $classifierService
    ) {}

    public function build(Element|RootDocument $loadoutParams): array
    {
        $this->itemCache = [];
        $this->formattedCache = [];
        $mode = $this->itemService->isReferenceHydrationEnabled();

        if ($mode !== $this->hydrationMode) {
            $this->formats = new WeakMap;
            $this->rawItems = new WeakMap;
            $this->loadouts = new WeakMap;
            $this->hydrationMode = $mode;
        }

        $entries = [];
        $entriesNode = $loadoutParams->get('./entries');

        if ($entriesNode === null) {
            return $entries;
        }

        foreach ($entriesNode->children() as $cigEntryNode) {
            if ($cigEntryNode->nodeName !== 'SItemPortLoadoutEntryParams') {
                continue;
            }

            $cigEntry = LoadoutEntry::fromNode($cigEntryNode->getNode());

            if (! $cigEntry instanceof LoadoutEntry) {
                continue;
            }

            $entry = $this->expandEntry($cigEntry);

            if ($entry !== null) {
                $entries[] = $entry;
            }
        }

        return $entries;
    }

    private function expandEntry(LoadoutEntry|array $source, array $visited = [], int $depth = 0): ?array
    {
        if ($depth > self::MAX_RECURSION_DEPTH) {
            return null;
        }

        $isManualRoot = $source instanceof LoadoutEntry;
        $portName = $isManualRoot ? $source->getPortName() : ($source['portName'] ?? null);

        if ($portName === null) {
            return null;
        }

        $entry = [
            'portName' => $portName,
            'className' => $isManualRoot ? $source->getEntityClassName() : ($source['className'] ?? null),
            'classReference' => $isManualRoot ? $source->getEntityClassReference() : ($source['classReference'] ?? null),
            'entries' => [],
        ];

        $entity = $this->resolveItem($entry['classReference'], $entry['className']);

        if ($entity === null && ! $isManualRoot) {
            return $entry;
        }

        if ($entity !== null) {
            $itemKey = $entity->getUuid() ?: $entity->getClassName();
            $entry['ItemRaw'] = $this->rawItems[$entity] ??= $entity->toArray();
            $entry['Item'] = $this->formatItem($entity);

            if (isset($visited[$itemKey]) || str_starts_with($entry['Item']['type'] ?? '', 'NOITEM_Vehicle')) {
                return $entry;
            }

            $visited[$itemKey] = true;
        }

        $itemLoadoutEntries = $entity !== null ? $this->loadItemLoadout($entity) : [];
        $children = $isManualRoot ? $this->extractNestedEntries($source) : ($source['entries'] ?? []);

        if ($entity !== null) {
            $itemPorts = $entry['Item']['stdItem']['Ports'] ?? [];
            $children = $this->mergeLoadoutEntries($children, $itemLoadoutEntries, $itemPorts, $this->extractDefaultItemEntries($entity));
            $entry['Item']['stdItem']['Ports'] = $this->installLoadoutIntoPorts($itemPorts, $children, $visited, $depth + 1);
        }

        foreach ($children as $child) {
            $builtEntry = $this->expandEntry($child, $visited, $depth + 1);

            if ($builtEntry !== null) {
                $entry['entries'][] = $builtEntry;
            }
        }

        return $entry;
    }

    private function installLoadoutIntoPorts(array $ports, array $loadoutEntries, array $visited = [], int $depth = 0): array
    {
        if ($depth > self::MAX_RECURSION_DEPTH) {
            return $ports;
        }

        foreach ($ports as &$port) {
            $portName = $port['PortName'] ?? $port['Name'] ?? null;

            if ($portName === null) {
                continue;
            }

            $loadoutEntry = $this->findLoadoutEntry($portName, $loadoutEntries);

            if ($loadoutEntry === null) {
                continue;
            }

            $className = $loadoutEntry['className'] ?? null;
            $classReference = $loadoutEntry['classReference'] ?? null;

            if (empty($className) && empty($classReference)) {
                continue;
            }

            $port['Loadout'] = $className;

            $entity = $this->resolveItem($classReference, $className);

            if ($entity === null) {
                continue;
            }

            $itemKey = $entity->getUuid() ?: $entity->getClassName();
            if (isset($visited[$itemKey])) {
                $installedItem = $this->formatItem($entity);
                $port['InstalledItem'] = $installedItem;

                continue;
            }

            $visited[$itemKey] = true;

            $installedItem = $this->formatItem($entity);

            if (! str_starts_with($installedItem['type'] ?? '', 'NOITEM_Vehicle')) {
                $itemLoadoutEntries = $this->loadItemLoadout($entity);
                $nestedEntries = $loadoutEntry['entries'] ?? [];
                $itemPorts = $installedItem['stdItem']['Ports'] ?? [];
                $mergedEntries = $this->mergeLoadoutEntries($nestedEntries, $itemLoadoutEntries, $itemPorts);
                $installedItem['stdItem']['Ports'] = $this->installLoadoutIntoPorts($itemPorts, $mergedEntries, $visited, $depth + 1);
            }

            $port['InstalledItem'] = $installedItem;
        }

        return $ports;
    }

    private function loadItemLoadout(EntityClassDefinition $entity): array
    {
        return $this->loadouts[$entity] ??= array_map(
            static fn (LoadoutEntry $entry): array => $entry->toDefinitionArray(),
            $entity->getDefaultLoadoutEntries()
        );
    }

    /**
     * Extract defaultItem UUIDs from an entity's port definitions as synthetic loadout entries.
     *
     * These are <defaultItem entityClass="..."> elements on SItemPortDef ports.
     * They serve as implicit loadout when no explicit loadout or nested entries are provided.
     *
     * @return array<string, array{portName: string, className: ?string, classReference: ?string, entries: list<array>}>
     */
    private function extractDefaultItemEntries(EntityClassDefinition $entity): array
    {
        $entries = [];

        $portsNode = $entity->get('Components/SItemPortContainerComponentParams/Ports');

        if ($portsNode === null) {
            return $entries;
        }

        foreach ($portsNode->children() as $portDef) {
            $portName = $portDef->get('@Name');

            if ($portName === null || $portName === '') {
                continue;
            }

            $defaultItemUuid = $portDef->get('./defaultItem/@entityClass');

            if (empty($defaultItemUuid) || $defaultItemUuid === self::NULL_UUID) {
                continue;
            }

            $defaultEntity = $this->resolveItem($defaultItemUuid, null);
            $className = $defaultEntity?->getClassName();

            $entries[strtolower($portName)] = [
                'portName' => $portName,
                'className' => $className,
                'classReference' => $defaultItemUuid,
                'entries' => [],
            ];
        }

        return $entries;
    }

    private function extractNestedEntries(LoadoutEntry $cigEntry): array
    {
        return array_map(
            static fn (LoadoutEntry $entry): array => $entry->toDefinitionArray(),
            $cigEntry->getNestedEntries()
        );
    }

    private function mergeLoadoutEntries(array $primary, array $secondary, array $ports, array $portDefaults = []): array
    {
        $merged = $primary;
        $candidates = $primary;
        $primaryPorts = array_fill_keys(array_map(static fn (array $entry): string => strtolower($entry['portName'] ?? ''), $primary), true);
        $usedPorts = $primaryPorts;

        foreach ($secondary as $entry) {
            $portName = strtolower($entry['portName'] ?? '');

            if (isset($primaryPorts[$portName])) {
                continue;
            }

            $candidates[] = $entry;

            if (! isset($usedPorts[$portName])) {
                $merged[] = $entry;
                $usedPorts[$portName] = true;
            }
        }

        foreach ($portDefaults as $portName => $entry) {
            if (! isset($usedPorts[$portName])) {
                $merged[] = $entry;
            }
        }

        $portNames = array_map(static fn (array $port): ?string => $port['PortName'] ?? $port['Name'] ?? null, $ports);
        $conflicts = $this->conflictingSiblingLoadoutNames($portNames, $candidates);

        if ($conflicts === []) {
            return $merged;
        }

        return array_values(array_filter($merged, static fn (array $entry): bool => ! isset($conflicts[strtolower($entry['portName'] ?? '')])));
    }

    private function formatItem(EntityClassDefinition $entity): array
    {
        $cacheKey = $entity->getUuid() ?: $entity->getClassName();

        if (isset($this->formattedCache[$cacheKey])) {
            return $this->formattedCache[$cacheKey];
        }

        if (! isset($this->formats[$entity])) {
            $formatted = new ScUnpackedItem($entity)->toArray();

            $this->applyCanonicalClassification($formatted);

            $this->formats[$entity] = $formatted;
        }

        return $this->formattedCache[$cacheKey] = $this->formats[$entity];
    }

    private function applyCanonicalClassification(array &$item): void
    {
        unset($item['Classification']);

        $classification = $this->classifierService->classify($item);

        if (! is_string($classification) || trim($classification) === '') {
            unset($item['classification']);

            return;
        }

        $item['classification'] = strtolower($classification);
    }
}
