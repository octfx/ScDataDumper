<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Formats\ScUnpacked;

use Octfx\ScDataDumper\Formats\ScUnpacked\JumpPerformance;
use Octfx\ScDataDumper\Formats\ScUnpacked\QuantumDrive;
use Octfx\ScDataDumper\Tests\Fixtures\TestRootDocument;
use PHPUnit\Framework\TestCase;

final class QuantumDriveTest extends TestCase
{

    public function test_fuel_rate_from_micro_units(): void
    {
        $qd = $this->makeDrive(microResourceUnits: 50000, driveSpeed: 200000000);
        $result = $qd->toArray();

        self::assertEqualsWithDelta(0.25, $result['FuelConsumptionSCUPerGM'], 0.000001);
        self::assertEqualsWithDelta(1, $result['FuelConsumptionSCUPerGM'] * $result['FuelEfficiencyGMPerSCU'], 0.000001);
    }

    public function test_fuel_rate_from_raw_requirement_fallback(): void
    {
        $qd = $this->makeDrive(quantumFuelRequirement: 25000000);
        $result = $qd->toArray();

        self::assertEqualsWithDelta(25000000.0, $result['FuelConsumptionSCUPerGM'], 0.01);
    }

    public function test_fuel_outputs_are_null_when_inputs_are_omitted(): void
    {
        $qd = $this->makeDrive(driveSpeed: 200000000);
        $result = $qd->toArray();

        self::assertNull($result['FuelRate']);
        self::assertNull($result['FuelConsumptionSCUPerGM']);
        self::assertNull($result['FuelEfficiencyGMPerSCU']);
        self::assertNull($result['FuelRequirement10GM']);
    }

    public function test_zero_raw_requirement_sets_zero_fuel_rate_but_no_consumption(): void
    {
        $qd = $this->makeDrive(quantumFuelRequirement: 0, driveSpeed: 200000000);
        $result = $qd->toArray();

        self::assertSame(0.0, $result['FuelRate']);
        self::assertNull($result['FuelConsumptionSCUPerGM']);
        self::assertNull($result['FuelEfficiencyGMPerSCU']);
        self::assertNull($result['FuelRequirement10GM']);
    }

    public function test_zero_travelling_rate_falls_back_to_raw_requirement(): void
    {
        $result = $this->makeDrive(driveSpeed: 200000000, quantumFuelRequirement: 0.05, microResourceUnits: 0)->toArray();

        self::assertSame(0.05, $result['FuelConsumptionSCUPerGM']);
        self::assertSame(20.0, $result['FuelEfficiencyGMPerSCU']);
        self::assertSame(0.5, $result['FuelRequirement10GM']);
    }

    public function test_cruise_consumption_requires_speed_when_rate_is_present(): void
    {
        $result = $this->makeDrive(quantumFuelRequirement: 0.05, microResourceUnits: 39)->toArray();

        self::assertNull($result['FuelConsumptionSCUPerGM']);
        self::assertNull($result['FuelEfficiencyGMPerSCU']);
        self::assertSame(0.39, $result['FuelRequirement10GM']);
    }

    public function test_fuel_efficiency_computed(): void
    {
        $qd = $this->makeDrive(driveSpeed: 200000000, microResourceUnits: 50000);
        $result = $qd->toArray();

        self::assertEqualsWithDelta(4.0, $result['FuelEfficiencyGMPerSCU'], 0.0001);
    }

    public function test_fuel_efficiency_matches_source_xml_for_wanderer(): void
    {
        $qd = $this->makeDrive(driveSpeed: 459859400, microResourceUnits: 39);
        $result = $qd->toArray();

        self::assertEqualsWithDelta(39e-6 / 0.4598594, $result['FuelConsumptionSCUPerGM'], 1e-12);
        self::assertEqualsWithDelta(11791.27, $result['FuelEfficiencyGMPerSCU'], 0.01);
        self::assertSame(0.39, $result['FuelRequirement10GM']);
    }

    public function test_fuel_efficiency_depends_on_drive_speed(): void
    {
        $qd = $this->makeDrive(driveSpeed: 559092200, microResourceUnits: 39);
        $result = $qd->toArray();

        self::assertEqualsWithDelta(39e-6 / 0.5590922, $result['FuelConsumptionSCUPerGM'], 1e-12);
        self::assertEqualsWithDelta(14335.7, $result['FuelEfficiencyGMPerSCU'], 0.01);
    }

    public function test_fuel_efficiency_falls_back_to_reciprocal_of_requirement(): void
    {
        $qd = $this->makeDrive(quantumFuelRequirement: 0.05, driveSpeed: 200000000);
        $result = $qd->toArray();

        self::assertEqualsWithDelta(20.0, $result['FuelEfficiencyGMPerSCU'], 0.001);
    }

    public function test_fuel_efficiency_null_when_zero_consumption(): void
    {
        $qd = $this->makeDrive(driveSpeed: 200000000);
        $result = $qd->toArray();

        self::assertNull($result['FuelEfficiencyGMPerSCU']);
    }

    public function test_fuel_efficiency_null_when_zero_drive_speed(): void
    {
        $qd = $this->makeDrive(driveSpeed: 0, microResourceUnits: 50000);
        $result = $qd->toArray();

        self::assertNull($result['FuelEfficiencyGMPerSCU']);
        self::assertNull($result['FuelConsumptionSCUPerGM']);
        self::assertSame(500.0, $result['FuelRequirement10GM']);
    }

    public function test_fuel_for_10gm(): void
    {
        $qd = $this->makeDrive(microResourceUnits: 50000, driveSpeed: 200000000);
        $result = $qd->toArray();

        self::assertEqualsWithDelta(500.0, $result['FuelRequirement10GM'], 0.01);
    }

    public function test_fuel_null_when_consumption_null(): void
    {
        $qd = $this->makeDrive(driveSpeed: 200000000);
        $result = $qd->toArray();

        self::assertNull($result['FuelRequirement10GM']);
    }

    public function test_travel_time_long_trip_has_cruise_phase(): void
    {
        $qd = $this->makeDrive(driveSpeed: 10000, stageOneAccel: 1000, stageTwoAccel: 2000);
        $result = $qd->toArray();

        self::assertNotNull($result['TravelTime10GMSeconds']);
        self::assertGreaterThan(0, $result['TravelTime10GMSeconds']);
    }

    public function test_travel_time_with_known_values(): void
    {
        $qd = $this->makeDrive(driveSpeed: 10000, stageOneAccel: 1000, stageTwoAccel: 2000);
        $result = $qd->toArray();

        self::assertEqualsWithDelta(1_000_007, $result['TravelTime10GMSeconds'], 1);
    }

    public function test_travel_time_short_trip_binary_search(): void
    {
        $qd = $this->makeDrive(driveSpeed: 200000000, stageOneAccel: 500, stageTwoAccel: 1000);
        $result = $qd->toArray();

        self::assertNotNull($result['TravelTime10GMSeconds']);
        self::assertGreaterThan(0, $result['TravelTime10GMSeconds']);
        self::assertLessThan(533_334, $result['TravelTime10GMSeconds']);
    }

    public function test_travel_time_null_when_zero_vmax(): void
    {
        $qd = $this->makeDrive(driveSpeed: 0, stageOneAccel: 500, stageTwoAccel: 1000);
        $result = $qd->toArray();

        self::assertNull($result['TravelTime10GMSeconds']);
    }

    public function test_travel_time_null_when_zero_acceleration(): void
    {
        $qd = $this->makeDrive(driveSpeed: 200000000, stageOneAccel: 0, stageTwoAccel: 0);
        $result = $qd->toArray();

        self::assertNull($result['TravelTime10GMSeconds']);
    }

    public function test_travel_time_under_one_minute_uses_zero_minutes(): void
    {
        $qd = $this->makeDrive(driveSpeed: 250_000_000, stageOneAccel: 100_000_000, stageTwoAccel: 100_000_000);
        $result = $qd->toArray();

        self::assertSame('0:42', $result['TravelTime10GM']);
        self::assertSame(43.0, $result['TravelTime10GMSeconds']);
    }

    public function test_format_duration_over_one_hour(): void
    {
        $qd = $this->makeDrive(driveSpeed: 10000, stageOneAccel: 1000, stageTwoAccel: 2000);
        $result = $qd->toArray();

        self::assertMatchesRegularExpression('/^\d+:\d{2}:\d{2}$/', $result['TravelTime10GM']);
    }

    public function test_to_array_returns_null_when_no_element(): void
    {
        $doc = $this->loadXmlAsFile('<?xml version="1.0"?><EntityClassDefinition.NoParams __type="EntityClassDefinition"/>');

        $qd = new QuantumDrive($doc);

        self::assertNull($qd->toArray());
    }

    public function test_to_array_full_structure_has_expected_keys(): void
    {
        $qd = $this->makeDrive(
            driveSpeed: 200000000,
            stageOneAccel: 500,
            stageTwoAccel: 1000,
            quantumFuelRequirement: 10000000,
        );
        $result = $qd->toArray();

        self::assertNotNull($result);
        self::assertArrayHasKey('FuelRate', $result);
        self::assertArrayHasKey('FuelConsumptionSCUPerGM', $result);
        self::assertArrayHasKey('FuelEfficiencyGMPerSCU', $result);
        self::assertArrayHasKey('FuelRequirement10GM', $result);
        self::assertArrayHasKey('TravelTime10GMSeconds', $result);
        self::assertArrayHasKey('TravelTime10GM', $result);
        self::assertArrayHasKey('StandardJump', $result);
        self::assertArrayHasKey('Heat', $result);
        self::assertArrayHasKey('Boost', $result);
    }

    public function test_to_array_missing_heat_params_returns_null_heat(): void
    {
        $xml = <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <EntityClassDefinition.QD_Test __type="EntityClassDefinition">
            <Components>
                <SCItemQuantumDriveParams quantumFuelRequirement="10000000">
                    <params driveSpeed="200000000" stageOneAccelRate="500" stageTwoAccelRate="1000" engageSpeed="0" cooldownTime="0" />
                    <splinejumpParams />
                    <quantumBoostParams />
                </SCItemQuantumDriveParams>
            </Components>
        </EntityClassDefinition.QD_Test>
        XML;

        $doc = $this->loadXmlAsFile($xml);

        $qd = new QuantumDrive($doc);
        $result = $qd->toArray();

        self::assertNull($result['Heat']);
    }

    public function test_to_array_missing_boost_params_returns_null_boost(): void
    {
        $xml = <<<'XML'
        <?xml version="1.0" encoding="UTF-8"?>
        <EntityClassDefinition.QD_Test __type="EntityClassDefinition">
            <Components>
                <SCItemQuantumDriveParams quantumFuelRequirement="10000000">
                    <params driveSpeed="200000000" stageOneAccelRate="500" stageTwoAccelRate="1000" engageSpeed="0" cooldownTime="0" />
                    <splinejumpParams />
                    <heatParams />
                </SCItemQuantumDriveParams>
            </Components>
        </EntityClassDefinition.QD_Test>
        XML;

        $doc = $this->loadXmlAsFile($xml);

        $qd = new QuantumDrive($doc);
        $result = $qd->toArray();

        self::assertNull($result['Boost']);
    }

    public function test_format_fuel_rate_divides_by_1e6(): void
    {
        $qd = $this->makeDrive(quantumFuelRequirement: 25000000, driveSpeed: 200000000);
        $result = $qd->toArray();

        self::assertEqualsWithDelta(25.0, $result['FuelRate'], 0.01);
    }

    public function test_zero_raw_requirement_sets_zero_fuel_rate_with_travelling_rate(): void
    {
        $qd = $this->makeDrive(driveSpeed: 200000000, microResourceUnits: 50000, quantumFuelRequirement: 0);
        $result = $qd->toArray();

        self::assertSame(0.0, $result['FuelRate']);
    }

    public function test_standard_jump_is_a_jump_performance_object(): void
    {
        $qd = $this->makeDrive(driveSpeed: 200000000, stageOneAccel: 500, stageTwoAccel: 1000);
        $result = $qd->toArray();

        self::assertNotNull($result);
        $standardJump = $result['StandardJump'];

        self::assertInstanceOf(JumpPerformance::class, $standardJump);
    }

    private function makeDrive(
        ?float $driveSpeed = null,
        ?float $stageOneAccel = null,
        ?float $stageTwoAccel = null,
        ?float $quantumFuelRequirement = null,
        ?float $microResourceUnits = null,
    ): QuantumDrive {
        $microXml = '';
        if ($microResourceUnits !== null) {
            $microXml = <<<XML
                <ItemResourceComponentParams>
                    <states>
                        <ItemResourceState name="Travelling">
                            <deltas>
                                <ItemResourceDeltaConsumption>
                                    <consumption resource="QuantumFuel">
                                        <resourceAmountPerSecond>
                                            <SMicroResourceUnit microResourceUnits="{$microResourceUnits}" />
                                        </resourceAmountPerSecond>
                                    </consumption>
                                </ItemResourceDeltaConsumption>
                            </deltas>
                        </ItemResourceState>
                    </states>
                </ItemResourceComponentParams>
            XML;
        }

        $paramsXml = '';
        if ($driveSpeed !== null) {
            $s1 = $stageOneAccel ?? 500;
            $s2 = $stageTwoAccel ?? 1000;

            $paramsXml = <<<XML
                <params driveSpeed="{$driveSpeed}" stageOneAccelRate="{$s1}" stageTwoAccelRate="{$s2}" engageSpeed="0" cooldownTime="0" />
                <splinejumpParams />
                <heatParams />
                <quantumBoostParams />
            XML;
        }

        $fuelAttr = $quantumFuelRequirement !== null
            ? " quantumFuelRequirement=\"{$quantumFuelRequirement}\""
            : '';

        $xml = <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <EntityClassDefinition.QD_Test __type="EntityClassDefinition">
                <Components>
                    <SCItemQuantumDriveParams{$fuelAttr}>
                        {$paramsXml}
                    </SCItemQuantumDriveParams>
                    {$microXml}
                </Components>
            </EntityClassDefinition.QD_Test>
        XML;

        $tmpFile = sys_get_temp_dir().'/qd_test_'.uniqid().'.xml';
        file_put_contents($tmpFile, trim($xml));

        try {
            $doc = new TestRootDocument;
            $doc->load($tmpFile);

            return new QuantumDrive($doc);
        } finally {
            @unlink($tmpFile);
        }
    }

    private function loadXmlAsFile(string $xml): TestRootDocument
    {
        $tmpFile = sys_get_temp_dir().'/qd_test_'.uniqid().'.xml';
        file_put_contents($tmpFile, $xml);

        try {
            $doc = new TestRootDocument;
            $doc->load($tmpFile);

            return $doc;
        } finally {
            @unlink($tmpFile);
        }
    }
}
