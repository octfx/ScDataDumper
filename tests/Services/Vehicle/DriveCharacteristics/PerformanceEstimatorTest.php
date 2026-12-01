<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Services\Vehicle\DriveCharacteristics;

use Octfx\ScDataDumper\DocumentTypes\Vehicle;
use Octfx\ScDataDumper\Services\Vehicle\DriveCharacteristics\PerformanceEstimator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PerformanceEstimatorTest extends TestCase
{
    #[DataProvider('physicalWheeledReverseSpeeds')]
    public function test_physical_wheeled_reverse_speed(
        array $gears,
        ?float $explicitSpeed,
        ?float $expectedMs,
        ?float $expectedKph,
    ): void {
        $vehicle = new Vehicle;

        $vehicle->loadXML('<Vehicle />');

        $result = (new PerformanceEstimator)->estimate($vehicle, [
            'Movement' => [
                'PhysicalWheeled' => [
                    'Handling' => ['Power' => ['TopSpeed' => 14.0, 'ReverseSpeed' => $explicitSpeed]],
                    'PhysicsParams' => ['Gears' => $gears],
                ],
            ],
        ], []);

        self::assertNotNull($result);

        if ($expectedMs === null) {
            self::assertNull($result['Speed']['ReverseSpeedMs']);
            self::assertNull($result['Speed']['ReverseSpeedKph']);

            return;
        }

        self::assertIsFloat($result['Speed']['ReverseSpeedMs']);
        self::assertIsFloat($result['Speed']['ReverseSpeedKph']);
        self::assertEqualsWithDelta($expectedMs, $result['Speed']['ReverseSpeedMs'], 0.000001);
        self::assertEqualsWithDelta($expectedKph, $result['Speed']['ReverseSpeedKph'], 0.000001);
    }

    public static function physicalWheeledReverseSpeeds(): iterable
    {
        yield 'zero denominator' => [['First' => 4.0, 'Reverse' => -4.0], null, null, null];
        yield 'opposite signs with nonzero denominator' => [['First' => 4.0, 'Reverse' => -2.0], null, null, null];
        yield 'zero reverse ratio' => [['First' => 4.0, 'Reverse' => 0.0], null, null, null];
        yield 'missing reverse ratio' => [['First' => 4.0], null, null, null];
        yield 'CSV gear ratios' => [['First' => 0.4, 'Reverse' => 0.3], null, 6.0, 21.6];
        yield 'explicit speed with zero denominator' => [['First' => 4.0, 'Reverse' => -4.0], 5.0, 5.0, 18.0];
        yield 'explicit zero speed with positive ratios' => [['First' => 0.4, 'Reverse' => 0.3], 0.0, 0.0, 0.0];
    }
}
