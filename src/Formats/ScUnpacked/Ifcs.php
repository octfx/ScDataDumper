<?php

namespace Octfx\ScDataDumper\Formats\ScUnpacked;

use Illuminate\Support\Arr;
use Octfx\ScDataDumper\DocumentTypes\EntityClassDefinition;
use Octfx\ScDataDumper\DocumentTypes\FoundryRecord;
use Octfx\ScDataDumper\Formats\BaseFormat;

final class Ifcs extends BaseFormat
{
    protected ?string $elementKey = 'Components/IFCSParams';

    public function toArray(): ?array
    {
        if (! $this->canTransform()) {
            return null;
        }

        $ifcs = $this->get();
        $attributes = $ifcs->attributesToArray(
            [
                'pitchYawLimiterType',
                'linearLimiterType',
                'thrusterImbalanceMessage',
                'intoxicationModifierRef',
            ],
            pascalCase: true
        );

        $afterburner = new Afterburner($this->item)->toArray();
        $angularRates = [
            'Pitch' => $ifcs->get('maxAngularVelocity@x'),
            'Yaw' => $ifcs->get('maxAngularVelocity@z'),
            'Roll' => $ifcs->get('maxAngularVelocity@y'),
        ];

        $stats = $attributes + $angularRates;

        foreach ($angularRates as $name => $base) {
            $stats[$name.'Boosted'] = $base === null ? null : $base * Arr::get($afterburner, 'AngularMultiplier.'.$name, 1);
        }

        if ($this->item instanceof EntityClassDefinition && ($modifiers = $this->item->getIfcsModifiersLegacy()) !== null) {
            $stats = $this->applyBladeModifiers($stats, $modifiers);
        }

        foreach (array_keys($angularRates) as $name) {
            $key = $name.'Boosted';
            $stats[$key] = round($stats[$key] ?? 0.0);
        }

        $noFuel = $ifcs->get('noFuelParams');
        $noFuelLegacy = $ifcs->get('noFuelParamsLegacy');

        $noFuelData = null;
        if ($noFuel !== null || $noFuelLegacy !== null) {
            $noFuelData = array_filter([
                'LinearAccelerationModifier' => $noFuel?->get('@linearAccelerationModifier') ?? $noFuelLegacy?->get('@linearAccelerationModifier'),
                'AngularAccelerationModifier' => $noFuel?->get('@angularAccelerationModifier') ?? $noFuelLegacy?->get('@angularAccelerationModifier'),
                'AngularVelocityModifier' => $noFuel?->get('@angularVelocityModifier') ?? $noFuelLegacy?->get('@angularVelocityModifier'),
                'LegacyMaxSpeed' => $noFuelLegacy?->get('@linearMaxSpeed'),
            ], static fn ($v) => $v !== null);
        }

        return $stats + [
            'Afterburner' => $afterburner,
            'AfterburnerNew' => new AfterburnerNew($this->item),
            'Gravlev' => new GravlevParams($this->item),
            'NoFuelParams' => $noFuelData,
        ];
    }

    private function applyBladeModifiers(array $stats, FoundryRecord $record): array
    {
        $angular = $record->get('vectors/SIFCSModifierVector[1]');
        $boosted = $record->get('vectors/SIFCSModifierVector[2]');

        foreach ([
            'ScmSpeed' => [$record->get('numbers/SIFCSModifierNumber[1]'), '@value'],
            'BoostSpeedForward' => [$record->get('numbers/SIFCSModifierNumber[2]'), '@value'],
            'MaxSpeed' => [$record->get('numbers/SIFCSModifierNumber[3]'), '@value'],
            'BoostSpeedBackward' => [$record->get('numbers/SIFCSModifierNumber[4]'), '@value'],
            'Pitch' => [$angular, 'value@x'],
            'Yaw' => [$angular, 'value@z'],
            'Roll' => [$angular, 'value@y'],
            'PitchBoosted' => [$boosted, 'value@x'],
            'YawBoosted' => [$boosted, 'value@z'],
            'RollBoosted' => [$boosted, 'value@y'],
        ] as $key => [$modifier, $path]) {
            $base = $stats[$key] ?? null;
            $value = $modifier?->get($path);

            if (! is_numeric($base) || ! is_numeric($value)) {
                continue;
            }

            $stats[$key] = match ($modifier?->get('@type')) {
                'Additive' => $base + $value,
                'Scalar' => $base * $value,
                default => $base,
            };
        }

        return $stats;
    }
}
