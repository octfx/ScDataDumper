<?php

namespace Octfx\ScDataDumper\Formats\ScUnpacked;

use Octfx\ScDataDumper\Formats\BaseFormat;

final class QuantumDrive extends BaseFormat
{
    protected ?string $elementKey = 'Components/SCItemQuantumDriveParams';

    private const float DEFAULT_DISTANCE_GM = 10.0;

    private const float CONSUMPTION_MICRO_TO_SCU_PER_GM = 1000.0;

    private const float MICRO_UNITS_PER_SCU = 1_000_000.0;

    private const float METERS_PER_GM = 1_000_000_000.0;

    public function toArray(): ?array
    {
        if (! $this->canTransform()) {
            return null;
        }

        $quantum = $this->get();

        $rawRequirement = $quantum->get('@quantumFuelRequirement');
        $microRatePerSecond = $this->getQuantumFuelMicroUnitsPerSecond();

        $standardParams = $quantum->get('params');
        $splineParams = $quantum->get('splineJumpParams');
        $driveSpeed = $standardParams?->get('@driveSpeed');
        $legacyConsumption = $this->getLegacyFuelConsumption($rawRequirement, $microRatePerSecond);
        $consumptionPerGm = $microRatePerSecond !== null && $microRatePerSecond > 0
            ? ($driveSpeed !== null && $driveSpeed > 0 ? ($microRatePerSecond / self::MICRO_UNITS_PER_SCU) / ($driveSpeed / self::METERS_PER_GM) : null)
            : $legacyConsumption;

        $standardTravelSeconds10Gm = $this->estimateTravelTimeSeconds($standardParams, self::DEFAULT_DISTANCE_GM);

        return $quantum->attributesToArray([
            'tracePoint',
        ], true) + [
            'FuelRate' => $this->formatFuelRate($rawRequirement),
            'StandardJump' => new JumpPerformance($standardParams),
            'SplineJump' => new JumpPerformance($splineParams),
            'Heat' => $this->formatHeat($quantum->get('heatParams')),
            'Boost' => $this->formatBoost($quantum->get('quantumBoostParams')),

            'FuelConsumptionSCUPerGM' => $consumptionPerGm,
            'FuelEfficiencyGMPerSCU' => $this->formatFuelEfficiencyGmPerScu($microRatePerSecond, $driveSpeed, $consumptionPerGm),
            'FuelRequirement10GM' => $this->formatFuelForDistanceGm($legacyConsumption, self::DEFAULT_DISTANCE_GM),
            'TravelTime10GMSeconds' => $standardTravelSeconds10Gm !== null ? round($standardTravelSeconds10Gm) : null,
            'TravelTime10GM' => $this->formatDuration($standardTravelSeconds10Gm),
        ];
    }

    private function formatHeat($heatParams): ?array
    {
        if ($heatParams === null) {
            return null;
        }

        return [
            'PreRampUpThermalEnergyDraw' => $heatParams->get('@preRampUpThermalEnergyDraw'),
            'RampUpThermalEnergyDraw' => $heatParams->get('@rampUpThermalEnergyDraw'),
            'InFlightThermalEnergyDraw' => $heatParams->get('@inFlightThermalEnergyDraw'),
            'RampDownThermalEnergyDraw' => $heatParams->get('@rampDownThermalEnergyDraw'),
            'PostRampDownThermalEnergyDraw' => $heatParams->get('@postRampDownThermalEnergyDraw'),
        ];
    }

    private function formatBoost($boostParams): ?array
    {
        if ($boostParams === null) {
            return null;
        }

        return [
            'MaxBoostSpeed' => $boostParams->get('@maxBoostSpeed'),
            'TimeToMaxBoostSpeed' => $boostParams->get('@timeToMaxBoostSpeed'),
            'BoostUseTime' => $boostParams->get('@boostUseTime'),
            'BoostRechargeTime' => $boostParams->get('@boostRechargeTime'),
            'StopTime' => $boostParams->get('@stopTime'),
            'MinJumpDistance' => $boostParams->get('@minJumpDistance'),
            'IfcsHandoverDownTime' => $boostParams->get('@ifcsHandoverDownTime'),
            'IfcsHandoverRespoolTime' => $boostParams->get('@ifcsHandoverRespoolTime'),
        ];
    }

    private function formatFuelRate(mixed $rawRequirement): ?float
    {
        if ($rawRequirement === null) {
            return null;
        }

        return (float) $rawRequirement / 1e6;
    }

    private function getLegacyFuelConsumption(?float $rawRequirement, ?float $microRate): ?float
    {
        if ($microRate !== null && $microRate > 0) {
            return $microRate / self::CONSUMPTION_MICRO_TO_SCU_PER_GM;
        }

        if ($rawRequirement === null) {
            return null;
        }

        $v = (float) $rawRequirement;

        return $v > 0 ? $v : null;
    }

    private function formatFuelEfficiencyGmPerScu(?float $microRatePerSecond, ?float $driveSpeed, ?float $consumptionPerGm): ?float
    {
        if ($microRatePerSecond !== null && $microRatePerSecond > 0) {
            if ($driveSpeed === null || $driveSpeed <= 0) {
                return null;
            }

            $gmPerSecond = $driveSpeed / self::METERS_PER_GM;
            $scuPerSecond = $microRatePerSecond / self::MICRO_UNITS_PER_SCU;

            return round($gmPerSecond / $scuPerSecond, 2);
        }

        if ($consumptionPerGm === null || $consumptionPerGm <= 0) {
            return null;
        }

        return round(1.0 / $consumptionPerGm, 2);
    }

    private function formatFuelForDistanceGm(?float $consumptionPerGm, float $distanceGm): ?float
    {
        if ($consumptionPerGm === null || $consumptionPerGm < 0 || $distanceGm < 0) {
            return null;
        }

        return round($consumptionPerGm * $distanceGm, 2);
    }

    private function estimateTravelTimeSeconds($jumpParams, float $distanceGm): ?float
    {
        if ($jumpParams === null) {
            return null;
        }

        $vmax = (float) $jumpParams->get('@driveSpeed');
        $a1 = (float) $jumpParams->get('@stageOneAccelRate');
        $a2 = (float) $jumpParams->get('@stageTwoAccelRate');

        if ($distanceGm <= 0) {
            return 0.0;
        }

        if ($vmax <= 0 || $a1 <= 0 || $a2 <= 0) {
            return null;
        }

        $distanceM = $distanceGm * self::METERS_PER_GM;

        $tRamp = (2.0 * $vmax) / ($a1 + $a2);

        $sumA = $a1 + $a2;
        $dRamp = (2.0 * $vmax * $vmax / ($sumA * $sumA)) * ((($a2 - $a1) / 3.0) + $a1);
        $dTwoRamps = 2.0 * $dRamp;

        if ($distanceM >= $dTwoRamps) {
            $cruiseDist = $distanceM - $dTwoRamps;

            return (2.0 * $tRamp) + ($cruiseDist / $vmax);
        }

        $halfDist = $distanceM / 2.0;
        $tHalf = $this->solveRampTimeForDistance($halfDist, $a1, $a2, $tRamp);
        if ($tHalf === null) {
            return null;
        }

        return 2.0 * $tHalf;
    }

    private function rampDistance(float $t, float $a1, float $a2, float $tRamp): float
    {
        $delta = $a2 - $a1;

        return (0.5 * $a1 * $t * $t) + (($delta * $t * $t * $t) / (6.0 * $tRamp));
    }

    private function solveRampTimeForDistance(float $targetDistance, float $a1, float $a2, float $tRamp): ?float
    {
        if ($targetDistance < 0 || $tRamp <= 0) {
            return null;
        }

        $low = 0.0;
        $high = $tRamp;

        $maxDist = $this->rampDistance($tRamp, $a1, $a2, $tRamp);
        if ($targetDistance > $maxDist) {
            return null;
        }

        for ($i = 0; $i < 60; $i++) {
            $mid = ($low + $high) / 2.0;
            $d = $this->rampDistance($mid, $a1, $a2, $tRamp);

            if ($d < $targetDistance) {
                $low = $mid;
            } else {
                $high = $mid;
            }
        }

        return ($low + $high) / 2.0;
    }

    private function getQuantumFuelMicroUnitsPerSecond(): ?float
    {
        $basePath = 'Components/ItemResourceComponentParams/states/ItemResourceState[@name="Travelling"]/deltas/ItemResourceDeltaConsumption/consumption[@resource="QuantumFuel"]/resourceAmountPerSecond';
        $micro = $this->get($basePath.'/SMicroResourceUnit@microResourceUnits');

        if ($micro === null) {
            return null;
        }

        return (float) $micro;
    }

    private function formatDuration(?float $seconds): ?string
    {
        if ($seconds === null) {
            return null;
        }

        $s = (int) floor($seconds);
        if ($s < 0) {
            return null;
        }

        $hours = intdiv($s, 3600);
        $minutes = intdiv($s % 3600, 60);
        $secs = $s % 60;

        if ($hours > 0) {
            return sprintf('%d:%02d:%02d', $hours, $minutes, $secs);
        }

        return sprintf('%d:%02d', $minutes, $secs);
    }
}
