<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\DocumentTypes;

use Octfx\ScDataDumper\DocumentTypes\Contract\ReadsPartialRewardPayout;

final class FoundryRecord extends RootDocument
{
    use ReadsPartialRewardPayout;

    public function getStringValue(string $path): ?string
    {
        return $this->getString($path);
    }

    public function getIntValue(string $path): ?int
    {
        return $this->getInt($path);
    }

    public function getFloatValue(string $path): ?float
    {
        return $this->getFloat($path);
    }

    public function getBoolValue(string $path): bool
    {
        return $this->getBool($path);
    }

    public function getValue(string $path): mixed
    {
        return $this->get($path);
    }

    public function getMissionOrganizationStrings(?string $variantTagUuid): array
    {
        $path = 'stringVariants/variants/MissionStringVariant';
        $values = $variantTagUuid === null
            ? [$this->getString($path.'@string')]
            : $this->getAll(sprintf('%s[@tag="%s"]@string', $path, $variantTagUuid), raw: true);

        return array_values(array_filter($values, static fn (mixed $value): bool => is_string($value) && $value !== ''));
    }
}
