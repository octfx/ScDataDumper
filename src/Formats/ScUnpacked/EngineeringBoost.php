<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Formats\ScUnpacked;

use Octfx\ScDataDumper\DocumentTypes\EntityClassDefinition;
use Octfx\ScDataDumper\Formats\BaseFormat;
use Octfx\ScDataDumper\Helper\Element;

final class EngineeringBoost extends BaseFormat
{
    protected ?string $elementKey = 'Components/EntityComponentAttachableModifierParams';

    public function toArray(): ?array
    {
        if (! $this->canTransform()) {
            return null;
        }

        /** @var Element|null $component */
        $component = $this->get();

        $modifiersRoot = $component?->get('modifiers/ItemportTraversingModifiersParams/modifiers/ItemWeaponModifiersParams');
        if ($modifiersRoot === null) {
            return null;
        }

        $weaponStats = $modifiersRoot->get('weaponModifier/weaponStats');
        $regen = $weaponStats?->get('regenModifier');

        if ($regen === null) {
            return null;
        }

        $data = [
            'UUID' => $this->item->getUuid(),
            'PowerRatio' => (float) $regen->get('@powerRatioMultiplier', 1.0),
            'MaxAmmoLoad' => (float) $regen->get('@maxAmmoLoadMultiplier', 1.0),
            'MaxRegenPerSec' => (float) $regen->get('@maxRegenPerSecMultiplier', 1.0),
        ];

        if ($data['PowerRatio'] === 1.0 && $data['MaxAmmoLoad'] === 1.0 && $data['MaxRegenPerSec'] === 1.0) {
            return null;
        }

        return $this->removeNullValues($data);
    }

    public function canTransform(): bool
    {
        if ($this->item === null || ! $this->has($this->elementKey ?? '')) {
            return false;
        }

        return $this->item->get('Components/EntityComponentAttachableModifierParams/modifiers/ItemportTraversingModifiersParams') !== null;
    }
}
