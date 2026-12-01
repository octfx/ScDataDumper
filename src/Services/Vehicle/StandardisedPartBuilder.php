<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Services\Vehicle;

use Octfx\ScDataDumper\Formats\ScUnpacked\Item as ScUnpackedItem;
use Octfx\ScDataDumper\Formats\ScUnpacked\ItemPort;
use Octfx\ScDataDumper\Helper\Element;
use Octfx\ScDataDumper\Services\ItemClassifierService;
use Octfx\ScDataDumper\Services\ItemService;
use Octfx\ScDataDumper\Services\PortClassifierService;

final class StandardisedPartBuilder
{
    use ItemResolutionTrait;

    /** @var array<string, Element> */
    private array $entityPortDefinitions;

    public function __construct(
        private readonly ItemService $itemService,
        private readonly ItemClassifierService $classifierService,
        private readonly PortClassifierService $portClassifier,
        ?Element $entityPorts = null,
    ) {
        $this->entityPortDefinitions = $this->collectEntityPortDefinitions($entityPorts);
    }

    public function buildPartList(iterable $parts, array $loadout, bool $injectVirtualPorts = true): array
    {
        $siblings = [];
        $portNames = [];

        foreach ($parts as $part) {
            if ((int) $part->get('@skipPart') === 1) {
                continue;
            }

            $siblings[] = $part;
            $itemPort = $part->get('./ItemPort');

            if ($itemPort !== null) {
                $portNames[] = $this->getPortName($part, $itemPort);
            }
        }

        $conflicts = $this->conflictingSiblingLoadoutNames($portNames, $loadout);
        $result = [];

        foreach ($siblings as $part) {
            $standardisedPart = $this->buildPart($part, $loadout, $conflicts);

            if ($standardisedPart !== null) {
                $result[] = $standardisedPart;
            }
        }

        if (! $injectVirtualPorts || $loadout === []) {
            return $result;
        }

        $virtualParts = $this->buildVirtualParts($result, $loadout);

        return array_merge($result, $virtualParts);
    }

    private function buildPart(Element $part, array $loadout, array $conflicts): ?array
    {
        $name = $part->get('@name') ?? $part->get('name');

        if ($name === null) {
            return null;
        }

        $mass = $this->normalizeMass($part->get('@mass') ?? $part->get('mass'));
        $damageMax = (float) ($part->get('@damageMax') ?? $part->get('damageMax') ?? $part->get('damagemax') ?? 0);

        $standardisedPart = [
            'Name' => $name,
            'DisplayName' => $part->get('@display_name')
                ?? $part->get('@DisplayName')
                ?? $part->get('display_name')
                ?? $part->get('DisplayName'),
            'Mass' => $mass,
            'MaximumDamage' => $damageMax > 0 ? $damageMax : null,
            'ShipDestructionDamage' => $this->calculateShipDestructionDamage($part, $damageMax),
            'PartDetachDamage' => $this->calculatePartDetachDamage($part, $damageMax),
            'Port' => null,
            'Parts' => [],
        ];

        $itemPort = $part->get('./ItemPort');
        if ($itemPort !== null) {
            $portName = $this->getPortName($part, $itemPort);
            $loadoutEntry = isset($conflicts[strtolower($portName ?? '')]) ? null : $this->findLoadoutEntry($portName, $loadout);
            $standardisedPart['Port'] = $this->buildPort($itemPort, $portName, $loadoutEntry);
        }

        $childParts = $part->get('./Parts');
        if ($childParts !== null) {
            $standardisedPart['Parts'] = $this->buildPartList($childParts->children(), $loadout, false);
        }

        return $standardisedPart;
    }

    private function collectEntityPortDefinitions(?Element $entityPorts): array
    {
        if ($entityPorts === null) {
            return [];
        }

        $definitions = [];
        foreach ($entityPorts->children() as $portDef) {
            $name = $portDef->get('@Name') ?? $portDef->get('Name');
            if ($name === null) {
                continue;
            }

            $definitions[strtolower($name)] = $portDef;
        }

        return $definitions;
    }

    private function buildVirtualParts(array $existingParts, array $loadout): array
    {
        $usedPorts = [];
        $this->collectUsedPortNames($existingParts, $usedPorts);

        $virtualParts = [];

        foreach ($loadout as $entry) {
            $portName = $entry['portName'] ?? null;
            if ($portName === null) {
                continue;
            }

            $lowerPortName = strtolower($portName);
            if (isset($usedPorts[$lowerPortName])) {
                continue;
            }

            $virtualParts[] = $this->buildVirtualPart($portName, $entry);
            $usedPorts[$lowerPortName] = true;
        }

        foreach ($this->entityPortDefinitions as $lowerName => $portDef) {
            if (isset($usedPorts[$lowerName])) {
                continue;
            }

            $flags = trim((string) ($portDef->get('@Flags') ?? ''));
            if (! str_contains($flags, '$editable')) {
                continue;
            }

            $portName = $portDef->get('@Name') ?? $portDef->get('Name');
            if ($portName === null) {
                continue;
            }

            $virtualParts[] = $this->buildVirtualPart($portName, null);
            $usedPorts[$lowerName] = true;
        }

        return $virtualParts;
    }

    private function collectUsedPortNames(array $parts, array &$names): void
    {
        foreach ($parts as $part) {
            $portName = $part['Port']['PortName'] ?? null;
            if ($portName !== null) {
                $names[strtolower((string) $portName)] = true;
            }

            if (! empty($part['Parts'])) {
                $this->collectUsedPortNames($part['Parts'], $names);
            }
        }
    }

    private function buildVirtualPart(string $portName, ?array $loadoutEntry): array
    {
        $portDef = $this->entityPortDefinitions[strtolower($portName)] ?? null;

        return [
            'Name' => $portName,
            'DisplayName' => $portDef?->get('@display_name')
                ?? $portDef?->get('@DisplayName')
                ?? $portDef?->get('display_name')
                ?? $portDef?->get('DisplayName'),
            'Mass' => null,
            'MaximumDamage' => null,
            'ShipDestructionDamage' => null,
            'PartDetachDamage' => null,
            'Port' => $this->buildVirtualPort($portName, $loadoutEntry, $portDef),
            'Parts' => [],
        ];
    }

    private function buildVirtualPort(string $portName, ?array $loadoutEntry, ?Element $portDef): array
    {
        $portData = [];
        if ($portDef !== null) {
            $portData = new ItemPort($portDef)->toArray() ?? [];
        }

        $flags = $portData['Flags'] ?? [];
        $types = $portData['Types'] ?? [];

        $port = [
            'PortName' => $portName,
            'DisplayName' => $portData['DisplayName'] ?? null,
            'Size' => (int) ($portData['MaxSize'] ?? $portData['Size'] ?? 0),
            'MinSize' => (int) ($portData['MinSize'] ?? $portData['Size'] ?? 0),
            'MaxSize' => (int) ($portData['MaxSize'] ?? $portData['Size'] ?? 0),
            'Types' => $types,
            'Flags' => $flags,
            'RequiredTags' => $portData['RequiredTags'] ?? [],
            'PortTags' => $portData['Tags'] ?? [],
            'Category' => null,
            'Loadout' => $loadoutEntry['className'] ?? null,
            'InstalledItem' => $loadoutEntry !== null ? $this->buildInstalledItem($loadoutEntry) : null,
        ];

        $port['Uneditable'] = in_array('$uneditable', $port['Flags'], true)
            || in_array('uneditable', $port['Flags'], true)
            || in_array('invisible', $port['Flags'], true);

        $port['Category'] = $this->portClassifier->classifyPort($port, $port['InstalledItem'] ?? null);
        $port['Category'] = $port['Category'][1] ?? null;

        return $port;
    }

    private function buildPort(Element $itemPort, ?string $portName, ?array $loadoutEntry): array
    {
        $port = [
            'PortName' => $portName,
            'DisplayName' => $itemPort->get('@display_name') ?? $itemPort->get('@DisplayName'),
            'Size' => (int) ($itemPort->get('@maxSize') ?? $itemPort->get('@MaxSize') ?? 0),
            'HasTurretArticulation' => $itemPort->get('./Pitch') !== null && $itemPort->get('./Yaw') !== null,
            'MinSize' => (int) ($itemPort->get('@minSize') ?? $itemPort->get('@MinSize') ?? $itemPort->get('@minsize') ?? 0),
            'MaxSize' => (int) ($itemPort->get('@maxSize') ?? $itemPort->get('@MaxSize') ?? $itemPort->get('@maxsize') ?? 0),
            'Types' => $this->extractTypes($itemPort),
            'Flags' => $this->extractFlags($itemPort),
            'RequiredTags' => $this->extractRequiredTags($itemPort),
            'PortTags' => $this->extractPortTags($itemPort),
            'Category' => null,
            'Loadout' => $loadoutEntry['className'] ?? null,
            'InstalledItem' => null,
        ];

        $port['Uneditable'] = in_array('$uneditable', $port['Flags'], true)
            || in_array('uneditable', $port['Flags'], true);

        if ($loadoutEntry !== null) {
            $port['InstalledItem'] = $this->buildInstalledItem($loadoutEntry);
        }

        $port['Category'] = $this->portClassifier->classifyPort($port, $port['InstalledItem'] ?? null);
        $port['Category'] = $port['Category'][1] ?? null;

        return $port;
    }

    private function buildInstalledItem(array $loadoutEntry): ?array
    {
        if (! empty($loadoutEntry['Item'])) {
            $item = $loadoutEntry['Item'];
            $this->applyCanonicalClassification($item);

            if (! empty($loadoutEntry['entries']) && ! empty($item['stdItem']['Ports'])) {
                $item['stdItem']['Ports'] = $this->installLoadoutIntoPorts(
                    $item['stdItem']['Ports'],
                    $loadoutEntry['entries']
                );
            }

            return $item;
        }

        $entity = $this->resolveItem(
            $loadoutEntry['classReference'] ?? null,
            $loadoutEntry['className'] ?? null
        );

        if ($entity === null) {
            return null;
        }

        $item = new ScUnpackedItem($entity)->toArray();
        $this->applyCanonicalClassification($item);

        if (! empty($loadoutEntry['entries']) && ! empty($item['stdItem']['Ports'])) {
            $item['stdItem']['Ports'] = $this->installLoadoutIntoPorts(
                $item['stdItem']['Ports'],
                $loadoutEntry['entries']
            );
        }

        return $item;
    }

    private function applyCanonicalClassification(array &$item): void
    {
        $classification = $this->classifierService->classify($item);

        if (! is_string($classification) || trim($classification) === '') {
            $classification = $item['classification'] ?? $item['Classification'] ?? null;
        }

        unset($item['Classification']);

        if (! is_string($classification) || trim($classification) === '') {
            unset($item['classification']);

            return;
        }

        $item['classification'] = strtolower(trim($classification));
    }

    private function installLoadoutIntoPorts(array $ports, array $loadoutEntries): array
    {
        foreach ($ports as &$port) {
            $portName = $port['PortName'] ?? $port['Name'] ?? null;

            if ($portName === null) {
                continue;
            }

            $loadoutEntry = $this->findLoadoutEntry($portName, $loadoutEntries);

            if ($loadoutEntry === null) {
                continue;
            }

            $port['Loadout'] = $loadoutEntry['className'] ?? null;
            $port['InstalledItem'] = $this->buildInstalledItem($loadoutEntry);

            $category = $this->portClassifier->classifyPort($port, $port['InstalledItem'] ?? null, isTopLevelPort: false);
            $port['Category'] = $category[1] ?? null;
        }

        return $ports;
    }

    private function extractTypes(Element $itemPort): array
    {
        $types = [];

        foreach ($itemPort->get('./Types')?->children() ?? [] as $portType) {
            $major = $portType->get('@type') ?? $portType->get('@Type');

            if (empty($major)) {
                continue;
            }

            $subtypeKey = $portType->get('@subtypes') ?? $portType->get('@SubTypes');
            $subTypesElement = $portType->get('./SubTypes');

            $hasSubTypes = $subTypesElement !== null && $subTypesElement->getNode()->childNodes->count() > 0;
            $hasSubTypeAttr = ! empty($subtypeKey);

            if (! $hasSubTypes && ! $hasSubTypeAttr) {
                $types[] = $major;
            } else {
                if ($hasSubTypes) {
                    foreach ($subTypesElement->children() as $subType) {
                        $minor = $subType->get('@value');
                        if (! empty($minor)) {
                            $types[] = "{$major}.{$minor}";
                        }
                    }
                }

                if ($hasSubTypeAttr) {
                    foreach (explode(',', $subtypeKey) as $subType) {
                        $trimmed = trim($subType);
                        if (! empty($trimmed)) {
                            $types[] = "{$major}.{$trimmed}";
                        }
                    }
                }
            }
        }

        return $types;
    }

    private function extractFlags(Element $itemPort): array
    {
        $rawFlags = trim((string) ($itemPort->get('@Flags') ?? $itemPort->get('@flags') ?? ''));

        return $rawFlags === '' ? [] : array_filter(explode(' ', $rawFlags));
    }

    private function extractRequiredTags(Element $itemPort): array
    {
        $rawTags = trim((string) ($itemPort->get('@RequiredPortTags') ?? $itemPort->get('@requiredTags') ?? ''));

        return $rawTags === '' ? [] : array_map(static fn (string $tag): string => ltrim($tag, '$'), array_filter(explode(' ', $rawTags)));
    }

    /**
     * Extract per-port PortTags from an ItemPort SItemPortDef element.
     *
     * @return list<string>
     */
    private function extractPortTags(Element $itemPort): array
    {
        $rawTags = trim((string) ($itemPort->get('@PortTags') ?? $itemPort->get('@portTags') ?? ''));

        return $rawTags === '' ? [] : array_values(array_filter(explode(' ', $rawTags)));
    }

    private function getPortName(Element $part, Element $itemPort): ?string
    {
        return $part->get('@name') ?? $part->get('name');
    }

    private function calculateShipDestructionDamage(Element $part, float $damageMax): ?float
    {
        foreach ($part->get('./DamageBehaviors')?->children() ?? [] as $behavior) {
            if ($behavior->get('./Group@name') !== 'Destroy') {
                continue;
            }

            $ratio = (float) ($behavior->get('@damageRatioMin') ?? 1.0);

            return $ratio * $damageMax;
        }

        return null;
    }

    private function calculatePartDetachDamage(Element $part, float $damageMax): ?float
    {
        $detachRatio = (float) ($part->get('@detachRatio') ?? 0);

        if ($damageMax === 0.0 || $detachRatio === 0.0) {
            return null;
        }

        return $damageMax * $detachRatio;
    }

    private function normalizeMass(mixed $raw): ?float
    {
        if ($raw === null || $raw === '') {
            return null;
        }

        if (is_numeric($raw)) {
            return (float) $raw;
        }

        if (is_string($raw)) {
            $clean = preg_replace('/[^0-9+\-eE.]/u', '', $raw);

            if (is_numeric($clean)) {
                return (float) $clean;
            }
        }

        return null;
    }
}
