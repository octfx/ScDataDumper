<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\DocumentTypes\Contract;

use Octfx\ScDataDumper\Helper\Element;

final class HaulingOrderReferences
{
    public static function resolveMissionItemVariable(Element $order, array $overrides): ?string
    {
        $itemRef = $order->get('item@value');
        $item = is_string($itemRef) ? self::parseObjectivePropertyReference($itemRef) : null;
        $properties = $order->getAll('ancestor::ObjectiveToken/properties/ObjectiveProperty_Referenced');

        if ($item === null || $properties === []) {
            return null;
        }

        $references = [];

        foreach ($order->getAll('ancestor::haulingOrders//*[@value]') as $field) {
            $value = $field->get('@value');
            $reference = is_string($value) ? self::parseObjectivePropertyReference($value) : null;

            if ($reference === null) {
                continue;
            }

            $isMissionItem = match ($field->nodeName) {
                'item' => true,
                'pickUpLocation', 'dropOffLocation', 'organization', 'haulingLimitProperty' => false,
                default => null,
            };
            $references[] = [$reference, $isMissionItem];
        }

        if ($references === []) {
            return null;
        }

        $propertyKinds = [];

        foreach ($overrides as $override) {
            $name = $override->getMissionVariableName();
            $type = $override->getValueTypeName();

            if ($name !== null && $type !== null) {
                $propertyKinds[$name][(int) ($type === 'MissionPropertyValue_MissionItem')] = true;
            }
        }

        $declaredTypes = self::getReferencedMissionPropertyTypes($order);
        $kindsByIndex = [];

        foreach ($properties as $index => $property) {
            $name = $property->get('@missionVariableName');
            $kinds = is_string($name) ? ($propertyKinds[$name] ?? []) : [];
            $value = $property->get('property@value');
            $reference = is_string($value) ? self::parseMissionPropertyReference($value) : null;

            if ($reference !== null && isset($declaredTypes[$reference])) {
                $kinds[(int) ($declaredTypes[$reference] === 'MissionPropertyValue_MissionItem')] = true;
            }

            $kindsByIndex[$index] = $kinds;
        }

        $indices = array_column($references, 0);
        $latestBase = min($indices);
        $earliestBase = max(0, max($indices) - count($properties) + 1);
        $base = null;

        for ($candidate = $earliestBase; $candidate <= $latestBase; $candidate++) {
            foreach ($references as [$reference, $isMissionItem]) {
                $kinds = $kindsByIndex[$reference - $candidate];

                if ($isMissionItem !== null && $kinds !== [] && ! isset($kinds[(int) $isMissionItem])) {
                    continue 2;
                }
            }

            if ($base !== null) {
                return null;
            }

            $base = $candidate;
        }

        if ($base === null) {
            return null;
        }

        $name = $properties[$item - $base]->get('@missionVariableName');

        return is_string($name) ? $name : null;
    }

    private static function getReferencedMissionPropertyTypes(Element $order): array
    {
        $properties = $order->getAll('ancestor::ObjectiveToken/../../contractProperties/MissionProperty');
        $references = [];

        foreach ($order->getAll('ancestor::ObjectiveToken/../ObjectiveToken/properties/ObjectiveProperty_Referenced/property@value') as $value) {
            $index = is_string($value) ? self::parseMissionPropertyReference($value) : null;

            if ($index !== null) {
                $references[] = $index;
            }
        }

        if ($references === [] || max($references) - min($references) + 1 !== count($properties)) {
            return [];
        }

        $base = min($references);
        $types = [];

        foreach ($properties as $index => $property) {
            $value = $property->get('value/*');

            if ($value instanceof Element) {
                $types[$index + $base] = $value->nodeName;
            }
        }

        return $types;
    }

    public static function parseObjectivePropertyReference(?string $ref): ?int
    {
        if ($ref === null || ! preg_match('/ObjectiveProperty_Referenced\[([0-9A-Fa-f]+)\]/', $ref, $m)) {
            return null;
        }

        return hexdec($m[1]);
    }

    public static function parseMissionPropertyReference(?string $reference): ?int
    {
        if ($reference === null || ! preg_match('/^MissionProperty\[([0-9A-Fa-f]+)\]$/', $reference, $matches)) {
            return null;
        }

        return hexdec($matches[1]);
    }
}
