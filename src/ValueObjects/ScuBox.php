<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\ValueObjects;

use Octfx\ScDataDumper\Services\DataOverrideService;

final class ScuBox
{
    private const array BOXES = [
        ['scu' => 32, 'dims' => [2.5, 2.5, 10.0]],
        ['scu' => 24, 'dims' => [2.5, 2.5, 7.5]],
        ['scu' => 16, 'dims' => [2.5, 2.5, 5.0]],
        ['scu' => 8, 'dims' => [2.5, 2.5, 2.5]],
        ['scu' => 4, 'dims' => [1.25, 2.5, 2.5]],
        ['scu' => 2, 'dims' => [1.25, 1.25, 2.5]],
        ['scu' => 1, 'dims' => [1.25, 1.25, 1.25]],
        ['scu' => 0.125, 'dims' => [0.625, 0.625, 0.625]],
    ];

    public static function withGridLimits(array $grid, DataOverrideService $overrides): array
    {
        $minSize = self::dimensions($grid['MinSize'] ?? null);
        $maxSize = self::dimensions($grid['MaxSize'] ?? null);

        if ($minSize !== null) {
            $grid['MinScuBox'] = self::smallestThatFits($minSize);
        }

        if ($maxSize !== null) {
            $uuid = $grid['UUID'] ?? $grid['uuid'] ?? null;
            $rule = is_string($uuid) && $uuid !== '' ? $overrides->cargoGridRule($uuid) : [];
            $expected = self::dimensions($rule['expected_max_size'] ?? null);
            $replacement = self::dimensions($rule['override_max_size'] ?? null);

            if ($maxSize == $expected && $replacement !== null && min($replacement) > 0) {
                $maxSize = $replacement;
                $grid['MaxSize'] = $replacement;
            }

            $grid['MaxScuBox'] = self::largestThatFits($maxSize, self::dimensions($grid));
        }

        return $grid;
    }

    public static function dimensions(mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }

        $size = [];

        foreach (['x', 'y', 'z'] as $axis) {
            $dimension = $value[$axis] ?? $value[strtoupper($axis)] ?? null;

            if (! is_numeric($dimension) || ! is_finite((float) $dimension)) {
                return null;
            }

            $size[$axis] = is_string($dimension) ? (float) $dimension : $dimension;
        }

        return $size;
    }

    public static function largestThatFits(array $maxSize, ?array $interior = null): int|float|null
    {
        $max = array_values($maxSize);

        sort($max);

        if ($interior !== null) {
            $interiorDims = array_values($interior);

            sort($interiorDims);

            $max = array_map(min(...), $max, $interiorDims);
        }

        $box = array_find(self::BOXES, fn (array $box) => $box['dims'][0] <= $max[0] && $box['dims'][1] <= $max[1] && $box['dims'][2] <= $max[2]);

        return $box['scu'] ?? null;
    }

    public static function smallestThatFits(array $minSize): int|float|null
    {
        $min = array_values($minSize);

        sort($min);

        $box = array_find(array_reverse(self::BOXES), fn (array $box) => $box['dims'][0] >= $min[0] && $box['dims'][1] >= $min[1] && $box['dims'][2] >= $min[2]);

        return $box['scu'] ?? null;
    }
}
