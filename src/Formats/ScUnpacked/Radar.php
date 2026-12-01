<?php

namespace Octfx\ScDataDumper\Formats\ScUnpacked;

use Octfx\ScDataDumper\Formats\BaseFormat;

final class Radar extends BaseFormat
{
    protected ?string $elementKey = 'Components/SCItemRadarComponentParams';

    private const string GROUND_VEHICLE_CONTACT_GROUP_ID = '0ea6278c-4230-4325-95d8-13b68af5415e';

    private const array SIGNATURE_INDEX_MAP = [
        'IR' => 0,
        'CS' => 2,
        'EM' => 1,
        'RS' => 4,
        'dB' => 3,
    ];

    public function toArray(): ?array
    {
        if (! $this->canTransform()) {
            return null;
        }

        $signatureList = [];
        foreach (($this->get('Components/SCItemRadarComponentParams/signatureDetection')?->children() ?? []) as $sig) {
            $signatureList[] = $sig;
        }

        if (empty($signatureList)) {
            return null;
        }

        $sensitivity = $this->extractSignatureColumns($signatureList, 'sensitivity');
        $piercing = $this->extractSignatureColumns($signatureList, 'piercing');

        $gvSensitivityAddition = $this->findSensitivityAdditionForContactGroup();

        $gvScalar = $gvSensitivityAddition === null
            ? null
            : $this->quantizeToStep($this->clamp01(10 ** $gvSensitivityAddition), 0.25);

        $gvSensitivity = $this->repeatAcrossSignatureColumns($gvScalar);

        $rawSignatureDetection = [];
        foreach ($signatureList as $sig) {
            $rawSignatureDetection[] = [
                'Sensitivity' => $this->toFloatOrNull($sig->get('@sensitivity')),
                'Piercing' => $this->toFloatOrNull($sig->get('@piercing')),
                'PermitPassiveDetection' => $sig->get('@permitPassiveDetection'),
                'PermitActiveDetection' => $sig->get('@permitActiveDetection'),
            ];
        }

        $aimAssist = $this->item?->get('Components/SCItemRadarComponentParams/aimAssist');

        return [
            'Cooldown' => $this->toFloatOrNull($this->get('Components/SCItemRadarComponentParams/pingProperties@cooldownTime')),

            'Sensitivity' => $sensitivity,
            'GroundVehicleDetectionSensitivity' => $gvSensitivity,
            'Piercing' => $piercing,

            'GroundVehicleSensitivityAddition' => $this->toFloatOrNull($gvSensitivityAddition),
            'SignatureDetection' => $rawSignatureDetection,
            'AimAssist' => $aimAssist !== null ? [
                'DistanceMinAssignment' => $this->toFloatOrNull($aimAssist->get('@distanceMinAssignment')),
                'DistanceMaxAssignment' => $this->toFloatOrNull($aimAssist->get('@distanceMaxAssignment')),
                'OutsideRangeBufferDistance' => $this->toFloatOrNull($aimAssist->get('@outsideRangeBufferDistance')),
            ] : null,
        ];
    }

    private function extractSignatureColumns(array $signatureList, string $field): array
    {
        $out = [];

        foreach (self::SIGNATURE_INDEX_MAP as $label => $idx) {
            $sig = $signatureList[$idx] ?? null;
            $out[$label] = $sig ? $this->toFloatOrNull($sig->get('@'.$field)) : null;
        }

        return $out;
    }

    private function findSensitivityAdditionForContactGroup(): ?float
    {
        $basePath = 'Components/SCItemRadarComponentParams/sensitivityModifiers';
        $modList = $this->item->getAll($basePath.'/SCItemRadarSensitivityModifier');

        foreach ($modList as $mod) {
            $ref = $mod->get(
                'modifierType/SCItemRadarSensitivityModifierTypeContactGroups/contactGroups/Reference@value'
            );

            if ($ref === self::GROUND_VEHICLE_CONTACT_GROUP_ID) {
                return $this->toFloatOrNull($mod->get('@sensitivityAddition'));
            }
        }

        return $this->toFloatOrNull(
            $this->get($basePath.'/SCItemRadarSensitivityModifier@sensitivityAddition')
        );
    }

    private function repeatAcrossSignatureColumns(?float $value): array
    {
        return [
            'IR' => $value,
            'CS' => $value,
            'EM' => $value,
            'RS' => $value,
            'dB' => $value,
        ];
    }

    private function clamp01(float $v): float
    {
        if ($v < 0.0) {
            return 0.0;
        }
        if ($v > 1.0) {
            return 1.0;
        }

        return $v;
    }

    private function quantizeToStep(float $v, float $step): float
    {
        if ($step <= 0) {
            return $v;
        }

        $q = round($v / $step) * $step;

        return round($q, 2);
    }

    private function toFloatOrNull(mixed $v): ?float
    {
        if ($v === null) {
            return null;
        }

        if (is_numeric($v)) {
            return (float) $v;
        }

        return null;
    }
}
