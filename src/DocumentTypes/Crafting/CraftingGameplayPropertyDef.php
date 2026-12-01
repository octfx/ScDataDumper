<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\DocumentTypes\Crafting;

use Octfx\ScDataDumper\DocumentTypes\RootDocument;
use Octfx\ScDataDumper\Helper\Element;
use Octfx\ScDataDumper\Services\ServiceFactory;
use RuntimeException;

final class CraftingGameplayPropertyDef extends RootDocument
{
    public function getPropertyKey(): string
    {
        $source = pathinfo($this->getPath(), PATHINFO_FILENAME);

        if ($source === '') {
            $source = $this->getClassName();
        }

        $normalized = strtolower($source);

        if (str_starts_with($normalized, 'gpp_')) {
            $normalized = substr($normalized, 4);
        }

        return $normalized;
    }

    public function getNormalizedPropertyKey(): ?string
    {
        $key = $this->getPropertyKey();

        return $key === '' ? null : $key;
    }

    public function getUnitFormat(): ?string
    {
        $value = $this->getString('@unitFormat');

        if ($value === '@LOC_EMPTY' || $value === '') {
            return null;
        }

        return $value;
    }

    public function getDisplayScale(): ?float
    {
        $scale = $this->get('displayTransformation/CraftingDisplayTransformation_Scale@scale');

        if ($scale === null) {
            return null;
        }

        return (float) $scale;
    }

    /**
     * Returns structured name override data, or null when not defined.
     *
     * @return list<array{property_name: string, match_item_types: list<string>}>|null
     */
    public function getNameOverrides(): ?array
    {
        $overrides = $this->get('nameOverrides');

        if (! $overrides instanceof Element) {
            return null;
        }

        $results = [];

        foreach ($overrides->children() as $override) {
            $nodeName = $override->nodeName ?? '';

            if ($nodeName !== 'CraftingPropertyNameOverride') {
                continue;
            }

            $propertyName = $override->get('@propertyName');
            $matchTypes = [];

            $matchItemTypes = $override->get('condition/CraftingPropertyNameOverrideCondition_ItemType/matchItemTypes');

            if ($matchItemTypes instanceof Element) {
                foreach ($matchItemTypes->children() as $enum) {
                    if (($enum->nodeName ?? '') === 'Enum') {
                        $value = $enum->get('@value');

                        if (is_string($value) && $value !== '') {
                            $matchTypes[] = $value;
                        }
                    }
                }
            }

            $results[] = [
                'property_name' => $propertyName,
                'match_item_types' => $matchTypes,
            ];
        }

        return $results === [] ? null : $results;
    }

    public function getPropertyName(): ?string
    {
        $rawName = $this->getString('@propertyName');

        if ($rawName === null || $rawName === '') {
            return null;
        }

        try {
            return ServiceFactory::getLocalizationService()->translateValue($rawName);
        } catch (RuntimeException) {
            return null;
        }
    }

    public function getResolvedPropertyName(?string $itemType): ?string
    {
        if ($itemType !== null) {
            $overrides = $this->getNameOverrides();

            if ($overrides !== null) {
                foreach ($overrides as $override) {
                    if (in_array($itemType, $override['match_item_types'], true)) {
                        $rawOverrideName = $override['property_name'];

                        try {
                            $translated = ServiceFactory::getLocalizationService()->translateValue($rawOverrideName);
                        } catch (RuntimeException) {
                            break;
                        }

                        if ($translated !== null) {
                            return $translated;
                        }

                        break;
                    }
                }
            }
        }

        return $this->getPropertyName();
    }

    public static function resolveFromModifier(Element $modifier): ?self
    {
        $property = $modifier->get('GameplayProperty');

        if ($property instanceof Element) {
            $resolved = self::fromNode($property->getNode());

            if ($resolved instanceof self) {
                return $resolved;
            }
        }

        $reference = $modifier->get('@gameplayPropertyRecord');

        return is_string($reference) && $reference !== ''
            ? ServiceFactory::getFoundryLookupService()->getCraftingGameplayPropertyByReference($reference)
            : null;
    }
}
