<?php

namespace Octfx\ScDataDumper\Formats\ScUnpacked;

use Octfx\ScDataDumper\DocumentTypes\EntityClassDefinition;
use Octfx\ScDataDumper\Formats\BaseFormat;
use Octfx\ScDataDumper\Helper\Element;

final class InventoryOccupancy extends BaseFormat
{
    protected ?string $elementKey = 'Components/SAttachableComponentParams/AttachDef';

    public function toArray(): ?array
    {
        if (! $this->canTransform()) {
            return null;
        }

        /** @var Element $attach */
        $attach = $this->get();

        $cargoGrid = $this->buildCargoGrid($attach);

        $dimensions = $this->buildDimensionsFromBounds($attach);

        $ui = new Vec3(
            $attach->get('inventoryOccupancyDimensionsUIOverride/Vec3'),
            ['x' => 'Width', 'y' => 'Length', 'z' => 'Height']
        );

        $volume = $this->buildVolume($attach->get('inventoryOccupancyVolume'));

        return $this->removeNull(
            [
                'Dimensions' => $dimensions,
                'CargoGrid' => $cargoGrid,
                'UIDimensions' => $ui->toArray(),
                'Volume' => $volume,
            ]
        );
    }

    private function buildDimensionsFromBounds(Element $attach): ?array
    {
        $minX = $attach->get('inventoryOccupancyLocalBoundsMin@x');
        $minY = $attach->get('inventoryOccupancyLocalBoundsMin@y');
        $minZ = $attach->get('inventoryOccupancyLocalBoundsMin@z');
        $maxX = $attach->get('inventoryOccupancyLocalBoundsMax@x');
        $maxY = $attach->get('inventoryOccupancyLocalBoundsMax@y');
        $maxZ = $attach->get('inventoryOccupancyLocalBoundsMax@z');

        if (($minX == 0 && $minY == 0 && $minZ == 0 && $maxX == 0 && $maxY == 0 && $maxZ == 0)) {
            return null;
        }

        return [
            'Width' => round(abs((float) $maxX - (float) $minX), 4),
            'Length' => round(abs((float) $maxY - (float) $minY), 4),
            'Height' => round(abs((float) $maxZ - (float) $minZ), 4),
        ];
    }

    private function buildCargoGrid(Element $attach): ?array
    {
        $x = round($attach->get('inventoryOccupancyDimensions@x', 0), 2);
        $y = round($attach->get('inventoryOccupancyDimensions@y', 0), 2);
        $z = round($attach->get('inventoryOccupancyDimensions@z', 0), 2);

        if (abs($x - 0.15) < 0.001 && abs($y - 0.15) < 0.001 && abs($z - 0.15) < 0.001) {
            return null;
        }

        return [
            'Width' => $x,
            'Length' => $y,
            'Height' => $z,
        ];
    }

    private function buildVolume(Element|EntityClassDefinition|null $node): ?array
    {
        $conversion = Item::cargoUnitConversion($node);

        if ($conversion === null) {
            return null;
        }

        $scu = $conversion['exponent'] === 6 && abs($conversion['value']) < 100
            ? $conversion['value'] / 1_000_000
            : round($conversion['value'] * (10 ** -$conversion['exponent']), 4);

        return [
            'SCU' => $scu,
            'SCUConverted' => $conversion['value'],
            'Unit' => match ($conversion['exponent']) {
                0 => 'SCU',
                2 => 'cSCU',
                6 => 'µSCU',
            },
        ];
    }

    private function removeNull(array $value): ?array
    {
        $filtered = array_filter($value, static fn ($v) => $v !== null);

        return empty($filtered) ? null : $filtered;
    }
}
