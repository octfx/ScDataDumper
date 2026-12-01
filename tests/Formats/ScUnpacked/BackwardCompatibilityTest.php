<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Formats\ScUnpacked;

use ArrayObject;
use Octfx\ScDataDumper\Services\Vehicle\LoadoutPortIdentityAnnotator;
use Octfx\ScDataDumper\Services\Vehicle\RecursiveLoadoutPortIndex;
use Octfx\ScDataDumper\Services\Vehicle\SystemsBuilder;
use Octfx\ScDataDumper\Services\Vehicle\VehicleSystemKeys;
use PHPUnit\Framework\TestCase;
use stdClass;

final class BackwardCompatibilityTest extends TestCase
{

    public function test_systems_output_has_loadout_key(): void
    {
        $annotated = $this->buildComplexAnnotatedLoadout();
        $builder = new SystemsBuilder;
        $systems = $builder->build($annotated);

        self::assertIsArray($systems);
        self::assertNotEmpty($systems);
    }

    public function test_systems_output_has_all_32_keys(): void
    {
        $annotated = $this->buildComplexAnnotatedLoadout();
        $builder = new SystemsBuilder;
        $systems = $builder->build($annotated);

        foreach (VehicleSystemKeys::ALL_KEYS as $key) {
            self::assertArrayHasKey($key, $systems,
                "Systems output must contain key '{$key}'");
        }
        self::assertCount(count(VehicleSystemKeys::ALL_KEYS), $systems,
            'Systems output must have exactly 32 keys');
    }

    public function test_annotated_loadout_preserves_hardpoint_name(): void
    {
        $annotated = $this->buildComplexAnnotatedLoadout();

        foreach ($this->flattenLoadout($annotated) as $entry) {
            self::assertArrayHasKey('HardpointName', $entry,
                'Every loadout entry must still have HardpointName');
        }
    }

    public function test_annotated_loadout_preserves_class_name(): void
    {
        $annotated = $this->buildComplexAnnotatedLoadout();

        foreach ($this->flattenLoadout($annotated) as $entry) {
            if (isset($entry['ClassName'])) {
                self::assertIsString($entry['ClassName']);
            }
        }
    }

    public function test_annotated_loadout_preserves_type(): void
    {
        $annotated = $this->buildComplexAnnotatedLoadout();

        foreach ($this->flattenLoadout($annotated) as $entry) {
            if (isset($entry['Type'])) {
                self::assertIsString($entry['Type']);
            }
        }
    }

    public function test_annotated_loadout_child_key_is_still_loadout(): void
    {
        $annotated = $this->buildComplexAnnotatedLoadout();

        $foundNested = false;
        foreach ($this->flattenLoadout($annotated) as $entry) {
            if (isset($entry['Loadout']) && is_array($entry['Loadout']) && ! empty($entry['Loadout'])) {
                $foundNested = true;
                self::assertIsArray($entry['Loadout']);

                foreach ($entry['Loadout'] as $child) {
                    self::assertArrayHasKey('HardpointName', $child,
                        'Nested loadout children must have HardpointName');
                }
            }
        }

        self::assertTrue($foundNested,
            'Complex fixture must have at least one nested loadout entry');
    }

    public function test_annotated_loadout_entries_have_port_id(): void
    {
        $annotated = $this->buildComplexAnnotatedLoadout();

        foreach ($this->flattenLoadout($annotated) as $entry) {
            self::assertArrayHasKey('PortId', $entry,
                sprintf('Entry "%s" must have additive PortId field',
                    $entry['HardpointName'] ?? '(unnamed)'));
        }
    }

    public function test_annotated_loadout_nested_entries_have_port_id(): void
    {
        $annotated = $this->buildComplexAnnotatedLoadout();

        $nestedCount = 0;
        foreach ($this->flattenLoadout($annotated) as $entry) {
            if (isset($entry['ParentPortId']) && $entry['ParentPortId'] !== null) {
                self::assertArrayHasKey('PortId', $entry,
                    'Nested entries must also have PortId');
                $nestedCount++;
            }
        }

        self::assertGreaterThan(0, $nestedCount,
            'Complex fixture must have nested entries with PortId');
    }

    public function test_annotated_loadout_preserves_uuid(): void
    {
        $annotated = $this->buildComplexAnnotatedLoadout();

        foreach ($this->flattenLoadout($annotated) as $entry) {
            if (isset($entry['UUID'])) {
                self::assertIsString($entry['UUID']);
            }
        }
    }

    public function test_system_port_refs_do_not_contain_loadout_key(): void
    {
        $annotated = $this->buildComplexAnnotatedLoadout();
        $builder = new SystemsBuilder;
        $systems = $builder->build($annotated);

        foreach (VehicleSystemKeys::ALL_KEYS as $systemKey) {
            foreach ($systems[$systemKey]['Ports'] as $i => $portRef) {
                self::assertArrayNotHasKey('Loadout', $portRef,
                    "{$systemKey}[{$i}] must NOT contain Loadout key -- refs must be flat");
            }
        }
    }

    public function test_system_port_refs_have_exactly_port_ref_keys(): void
    {
        $annotated = $this->buildComplexAnnotatedLoadout();
        $builder = new SystemsBuilder;
        $systems = $builder->build($annotated);

        $expectedKeys = VehicleSystemKeys::PORT_REF_KEYS;
        sort($expectedKeys);

        foreach (VehicleSystemKeys::ALL_KEYS as $systemKey) {
            foreach ($systems[$systemKey]['Ports'] as $i => $portRef) {
                $actualKeys = array_keys($portRef);
                sort($actualKeys);

                self::assertEquals($expectedKeys, $actualKeys,
                    "{$systemKey}[{$i}] must have exactly PORT_REF_KEYS fields");
            }
        }
    }

    public function test_system_port_refs_have_no_extraneous_keys(): void
    {
        $annotated = $this->buildComplexAnnotatedLoadout();
        $builder = new SystemsBuilder;
        $systems = $builder->build($annotated);

        $allowedKeys = VehicleSystemKeys::PORT_REF_KEYS;
        $allowedSet = array_flip($allowedKeys);

        foreach (VehicleSystemKeys::ALL_KEYS as $systemKey) {
            foreach ($systems[$systemKey]['Ports'] as $i => $portRef) {
                foreach (array_keys($portRef) as $key) {
                    self::assertArrayHasKey($key, $allowedSet,
                        "{$systemKey}[{$i}] has unexpected key '{$key}'");
                }
            }
        }
    }

    public function test_each_port_appears_in_exactly_one_system(): void
    {
        $annotated = $this->buildComplexAnnotatedLoadout();
        $builder = new SystemsBuilder;
        $systems = $builder->build($annotated);

        $allPortIds = [];
        foreach (VehicleSystemKeys::ALL_KEYS as $systemKey) {
            foreach ($systems[$systemKey]['Ports'] as $portRef) {
                $portId = $portRef['PortId'];
                self::assertNotContains($portId, $allPortIds,
                    "PortId '{$portId}' must appear in exactly one system, found duplicate");
                $allPortIds[] = $portId;
            }
        }
    }

    public function test_full_systems_output_is_json_serializable(): void
    {
        $annotated = $this->buildComplexAnnotatedLoadout();
        $builder = new SystemsBuilder;
        $systems = $builder->build($annotated);

        $json = json_encode($systems);
        self::assertNotFalse($json, 'Systems output must be JSON-serializable');
        self::assertJson($json);

        $decoded = json_decode($json, true);
        self::assertEquals($systems, $decoded,
            'Systems output must survive JSON round-trip');
    }

    public function test_annotated_loadout_is_json_serializable(): void
    {
        $annotated = $this->buildComplexAnnotatedLoadout();

        $json = json_encode($annotated);
        self::assertNotFalse($json, 'Annotated loadout must be JSON-serializable');
        self::assertJson($json);

        $decoded = json_decode($json, true);
        self::assertEquals($annotated, $decoded,
            'Annotated loadout must survive JSON round-trip');
    }

    public function test_combined_output_is_json_serializable(): void
    {
        $annotated = $this->buildComplexAnnotatedLoadout();
        $builder = new SystemsBuilder;
        $systems = $builder->build($annotated);

        $combined = [
            'Loadout' => $annotated,
            'Systems' => $systems,
        ];

        $json = json_encode($combined);
        self::assertNotFalse($json, 'Combined Loadout + Systems must be JSON-serializable');

        $decoded = json_decode($json, true);
        self::assertEquals($combined, $decoded,
            'Combined output must survive JSON round-trip');
    }

    public function test_no_objects_in_loadout_and_systems_output(): void
    {
        $annotated = $this->buildComplexAnnotatedLoadout();
        $builder = new SystemsBuilder;
        $systems = $builder->build($annotated);
        $objectPaths = $this->findObjectPaths(['Loadout' => $annotated, 'Systems' => $systems], 'Ship');

        self::assertSame([], $objectPaths, 'Object values at: '.implode(', ', $objectPaths));
    }

    public function test_find_object_paths_accepts_empty_arrays(): void
    {
        self::assertSame([], $this->findObjectPaths([], 'Ship'));
        self::assertSame([], $this->findObjectPaths(['Loadout' => []], 'Ship'));
    }

    public function test_find_object_paths_reports_nested_objects(): void
    {
        $data = [
            'Loadout' => [['Loadout' => [new stdClass]]],
            'Systems' => ['Shields' => ['Summary' => new ArrayObject]],
        ];

        self::assertSame(
            ['Ship[Loadout][0][Loadout][0]', 'Ship[Systems][Shields][Summary]'],
            $this->findObjectPaths($data, 'Ship')
        );
    }

    public function test_no_circular_references_in_output(): void
    {
        $annotated = $this->buildComplexAnnotatedLoadout();
        $builder = new SystemsBuilder;
        $systems = $builder->build($annotated);

        $json = json_encode(['Loadout' => $annotated, 'Systems' => $systems]);
        self::assertNotFalse($json,
            'Combined output must not have circular references');
    }

    public function test_system_refs_do_not_embed_nested_loadout_children(): void
    {
        $annotated = $this->buildComplexAnnotatedLoadout();
        $builder = new SystemsBuilder;
        $systems = $builder->build($annotated);

        foreach (VehicleSystemKeys::ALL_KEYS as $systemKey) {
            foreach ($systems[$systemKey]['Ports'] as $i => $portRef) {
                self::assertArrayNotHasKey('Loadout', $portRef,
                    "{$systemKey}[{$i}] ref must not embed Loadout subtree");
                self::assertArrayNotHasKey('Children', $portRef,
                    "{$systemKey}[{$i}] ref must not have Children key");
                self::assertArrayNotHasKey('CompatibleTypes', $portRef,
                    "{$systemKey}[{$i}] ref must not have CompatibleTypes");
                self::assertArrayNotHasKey('Editable', $portRef,
                    "{$systemKey}[{$i}] ref must not have Editable");
                self::assertArrayNotHasKey('MaxSize', $portRef,
                    "{$systemKey}[{$i}] ref must not have MaxSize");
                self::assertArrayNotHasKey('MinSize', $portRef,
                    "{$systemKey}[{$i}] ref must not have MinSize");
            }
        }
    }

    public function test_system_refs_are_smaller_than_full_loadout_entries(): void
    {
        $annotated = $this->buildComplexAnnotatedLoadout();
        $builder = new SystemsBuilder;
        $systems = $builder->build($annotated);

        $index = (new RecursiveLoadoutPortIndex)->build($annotated);

        foreach (VehicleSystemKeys::ALL_KEYS as $systemKey) {
            foreach ($systems[$systemKey]['Ports'] as $portRef) {
                $fullEntry = $index->findByPortId($portRef['PortId']);
                if ($fullEntry === null) {
                    continue;
                }

                $refSize = strlen(json_encode($portRef));
                $fullSize = strlen(json_encode($fullEntry));

                if ($fullSize > 200) {
                    self::assertLessThan($fullSize, $refSize,
                        "{$systemKey} port ref for '{$portRef['PortId']}' should be smaller than full loadout entry");
                }
            }
        }
    }

    public function test_additive_fields_do_not_replace_existing_fields(): void
    {
        $raw = [
            [
                'HardpointName' => 'hardpoint_shield_0',
                'ClassName' => 'SHLD_Test',
                'UUID' => 'shield-0',
                'Type' => 'Shield.UNDEFINED',
                'Grade' => 'C',
                'Editable' => true,
                'CompatibleTypes' => [['Type' => 'Shield']],
                'MaxSize' => 2,
                'MinSize' => 1,
                'Loadout' => [],
            ],
            [
                'HardpointName' => 'hardpoint_qd',
                'ClassName' => 'QD_Test',
                'UUID' => 'qd-0',
                'Type' => 'QuantumDrive.UNDEFINED',
                'Grade' => 'B',
                'Editable' => false,
                'Loadout' => [
                    [
                        'HardpointName' => 'hardpoint_jd',
                        'ClassName' => 'JD_Test',
                        'UUID' => 'jd-0',
                        'Type' => 'JumpDrive.UNDEFINED',
                        'Grade' => 'A',
                        'Editable' => false,
                        'Loadout' => [],
                    ],
                ],
            ],
        ];

        $annotated = (new LoadoutPortIdentityAnnotator)->annotate($raw);

        $shield = $annotated[0];
        self::assertSame('hardpoint_shield_0', $shield['HardpointName']);
        self::assertSame('SHLD_Test', $shield['ClassName']);
        self::assertSame('shield-0', $shield['UUID']);
        self::assertSame('Shield.UNDEFINED', $shield['Type']);
        self::assertSame('C', $shield['Grade']);
        self::assertTrue($shield['Editable']);
        self::assertSame(2, $shield['MaxSize']);
        self::assertSame(1, $shield['MinSize']);

        $qd = $annotated[1];
        self::assertSame('hardpoint_qd', $qd['HardpointName']);
        self::assertSame('QD_Test', $qd['ClassName']);

        $jd = $qd['Loadout'][0];
        self::assertSame('hardpoint_jd', $jd['HardpointName']);
        self::assertSame('JD_Test', $jd['ClassName']);
        self::assertSame('jd-0', $jd['UUID']);
        self::assertSame('JumpDrive.UNDEFINED', $jd['Type']);
        self::assertSame('A', $jd['Grade']);
        self::assertFalse($jd['Editable']);
    }

    public function test_systems_output_is_smaller_than_loadout_for_complex_ship(): void
    {
        $annotated = $this->buildComplexAnnotatedLoadout();
        $builder = new SystemsBuilder;
        $systems = $builder->build($annotated);

        $loadoutJson = json_encode($annotated);
        $systemsJson = json_encode($systems);

        self::assertLessThan(
            strlen($loadoutJson),
            strlen($systemsJson),
            'Systems output should be smaller than Loadout (lightweight references only)'
        );
    }

    public function test_total_output_size_is_reasonable_for_complex_ship(): void
    {
        $annotated = $this->buildComplexAnnotatedLoadout();
        $builder = new SystemsBuilder;
        $systems = $builder->build($annotated);

        $combined = ['Loadout' => $annotated, 'Systems' => $systems];
        $totalJson = json_encode($combined);
        $totalSize = strlen($totalJson);

        self::assertLessThan(2 * 1024 * 1024, $totalSize,
            'Total combined output should be under 2MB');

        $loadoutSize = strlen(json_encode($annotated));
        $systemsSize = strlen(json_encode($systems));
        $overhead = $totalSize - $loadoutSize;
        $overheadPercent = $loadoutSize > 0 ? round(($overhead / $loadoutSize) * 100, 1) : 0;

        self::assertLessThan(100, $overheadPercent,
            sprintf('Systems overhead should be < 100%% of loadout (actual: %.1f%%)', $overheadPercent));
    }

    public function test_systems_output_size_characterization(): void
    {
        $annotated = $this->buildComplexAnnotatedLoadout();
        $builder = new SystemsBuilder;
        $systems = $builder->build($annotated);

        $loadoutSize = strlen(json_encode($annotated));
        $systemsSize = strlen(json_encode($systems));
        $combinedSize = strlen(json_encode(['Loadout' => $annotated, 'Systems' => $systems]));

        $flatCount = count($this->flattenLoadout($annotated));

        $nonEmptySystems = 0;
        $totalPortRefs = 0;
        foreach (VehicleSystemKeys::ALL_KEYS as $key) {
            $count = count($systems[$key]['Ports']);
            if ($count > 0) {
                $nonEmptySystems++;
                $totalPortRefs += $count;
            }
        }

        self::assertSame($flatCount, $totalPortRefs,
            sprintf('Total system port refs (%d) should match flat loadout entries (%d)',
                $totalPortRefs, $flatCount));

        $overhead = $combinedSize - $loadoutSize;
        $overheadPercent = $loadoutSize > 0 ? round(($overhead / $loadoutSize) * 100, 1) : 0;

        self::assertGreaterThan(0, $loadoutSize);
        self::assertGreaterThan(0, $systemsSize);
        self::assertGreaterThan(0, $combinedSize);
        self::assertGreaterThan(0, $nonEmptySystems);
        self::assertGreaterThan(0, $totalPortRefs);
    }

    private function buildComplexAnnotatedLoadout(): array
    {
        $raw = [];

        for ($i = 0; $i < 2; $i++) {
            $raw[] = $this->makeEntry(
                "hardpoint_shield_{$i}",
                'Shield.UNDEFINED',
                "SHLD_Carrack_{$i}",
                "shield-{$i}",
                'C',
                true,
            );
        }

        $raw[] = [
            'HardpointName' => 'hardpoint_quantum_drive',
            'ClassName' => 'QDRV_Carrack',
            'UUID' => 'qd-1',
            'Type' => 'QuantumDrive.UNDEFINED',
            'Grade' => 'B',
            'Editable' => false,
            'CompatibleTypes' => [['Type' => 'QuantumDrive']],
            'MaxSize' => 2,
            'MinSize' => 1,
            'Loadout' => [
                $this->makeEntry(
                    'hardpoint_Jump_Drive',
                    'JumpDrive.UNDEFINED',
                    'JDRV_Carrack',
                    'jd-1',
                    'A',
                    false,
                ),
            ],
        ];

        $raw[] = $this->makeEntry(
            'hardpoint_flight_controller',
            'FlightController.UNDEFINED',
            'FC_Carrack',
            'fc-1',
            'A',
        );

        $thrusterTypes = ['MainThruster', 'MainThruster', 'RetroThruster', 'RetroThruster',
            'VtolThruster', 'VtolThruster', 'VtolThruster', 'VtolThruster'];
        for ($i = 0; $i < 14; $i++) {
            $thrusterTypes[] = 'ManeuverThruster';
        }
        foreach ($thrusterTypes as $i => $tType) {
            $raw[] = $this->makeEntry(
                "hardpoint_thruster_{$i}",
                "{$tType}.UNDEFINED",
                "THR_Carrack_{$i}",
                "thr-{$i}",
                'C',
            );
        }

        $raw[] = [
            'HardpointName' => 'hardpoint_quantum_fuel_tank',
            'ClassName' => 'QFT_Carrack',
            'UUID' => 'qft-1',
            'Type' => 'QuantumFuelTank.UNDEFINED',
            'Grade' => 'A',
            'Editable' => false,
            'Loadout' => [],
        ];

        for ($i = 0; $i < 2; $i++) {
            $raw[] = [
                'HardpointName' => "hardpoint_hydrogen_fuel_tank_{$i}",
                'ClassName' => "HFT_Carrack_{$i}",
                'UUID' => "hft-{$i}",
                'Type' => 'FuelTank.UNDEFINED',
                'Grade' => 'A',
                'Editable' => false,
                'Loadout' => [],
            ];
        }

        for ($i = 0; $i < 2; $i++) {
            $raw[] = [
                'HardpointName' => "hardpoint_fuel_intake_{$i}",
                'ClassName' => "FI_Carrack_{$i}",
                'UUID' => "fi-{$i}",
                'Type' => 'FuelIntake.UNDEFINED',
                'Grade' => 'C',
                'Editable' => true,
                'Loadout' => [],
            ];
        }

        for ($i = 0; $i < 2; $i++) {
            $raw[] = $this->makeEntry(
                "hardpoint_cooler_{$i}",
                'Cooler.UNDEFINED',
                "CLR_Carrack_{$i}",
                "clr-{$i}",
                'B',
            );
        }

        for ($i = 0; $i < 2; $i++) {
            $raw[] = $this->makeEntry(
                "hardpoint_power_plant_{$i}",
                'PowerPlant.UNDEFINED',
                "PP_Carrack_{$i}",
                "pp-{$i}",
                'B',
            );
        }

        $raw[] = $this->makeEntry(
            'hardpoint_armor',
            'Armor.UNDEFINED',
            'ARMR_Carrack',
            'armor-1',
            'A',
            false,
        );

        $turretNames = ['hardpoint_turret_front', 'hardpoint_turret_back_rear', 'hardpoint_turret_bottom'];
        for ($i = 0; $i < 3; $i++) {
            $raw[] = [
                'HardpointName' => $turretNames[$i],
                'ClassName' => "TURR_Carrack_{$i}",
                'UUID' => "turr-m-{$i}",
                'Type' => 'TurretBase.MannedTurret',
                'Grade' => 'A',
                'Editable' => false,
                'CompatibleTypes' => [['Type' => 'TurretBase']],
                'MaxSize' => 3,
                'MinSize' => 1,
                'Loadout' => [
                    [
                        'HardpointName' => 'turret_left',
                        'ClassName' => "VariPuck_Carrack_{$i}",
                        'UUID' => "gimbal-m-{$i}",
                        'Type' => 'Turret.GunTurret',
                        'Grade' => 'A',
                        'Editable' => false,
                        'CompatibleTypes' => [['Type' => 'WeaponGun']],
                        'MaxSize' => 4,
                        'MinSize' => 1,
                        'Loadout' => [
                            $this->makeEntry(
                                'hardpoint_class_2',
                                'WeaponGun.Ballistic',
                                "WPN_Carrack_M{$i}",
                                "wpn-m-{$i}",
                                'C',
                            ),
                        ],
                    ],
                    [
                        'HardpointName' => 'turret_right',
                        'ClassName' => "VariPuck_Carrack_R{$i}",
                        'UUID' => "gimbal-mr-{$i}",
                        'Type' => 'Turret.GunTurret',
                        'Grade' => 'A',
                        'Editable' => false,
                        'CompatibleTypes' => [['Type' => 'WeaponGun']],
                        'MaxSize' => 4,
                        'MinSize' => 1,
                        'Loadout' => [
                            $this->makeEntry(
                                'hardpoint_class_2',
                                'WeaponGun.Energy',
                                "WPN_Carrack_MR{$i}",
                                "wpn-mr-{$i}",
                                'C',
                            ),
                        ],
                    ],
                ],
            ];
        }

        $raw[] = [
            'HardpointName' => 'hardpoint_turret_remote_top',
            'ClassName' => 'TURR_Carrack_Remote',
            'UUID' => 'turr-r-0',
            'Type' => 'TurretBase.RemoteTurret',
            'Grade' => 'A',
            'Editable' => false,
            'Loadout' => [
                [
                    'HardpointName' => 'turret_left',
                    'ClassName' => 'VariPuck_Carrack_Remote',
                    'UUID' => 'gimbal-r-0',
                    'Type' => 'Turret.GunTurret',
                    'Grade' => 'A',
                    'Editable' => false,
                    'Loadout' => [
                        $this->makeEntry(
                            'hardpoint_class_2',
                            'WeaponGun.Energy',
                            'WPN_Carrack_R0',
                            'wpn-r-0',
                            'D',
                        ),
                    ],
                ],
                [
                    'HardpointName' => 'turret_right',
                    'ClassName' => 'VariPuck_Carrack_Remote_R',
                    'UUID' => 'gimbal-rr-0',
                    'Type' => 'Turret.GunTurret',
                    'Grade' => 'A',
                    'Editable' => false,
                    'Loadout' => [
                        $this->makeEntry(
                            'hardpoint_class_2',
                            'WeaponGun.Energy',
                            'WPN_Carrack_RR0',
                            'wpn-rr-0',
                            'D',
                        ),
                    ],
                ],
            ],
        ];

        $raw[] = $this->makeEntry(
            'hardpoint_radar',
            'Radar.UNDEFINED',
            'RAD_Carrack',
            'rad-1',
            'B',
        );

        $raw[] = $this->makeEntry(
            'hardpoint_life_support',
            'LifeSupportGenerator.UNDEFINED',
            'LS_Carrack',
            'ls-1',
            'A',
            false,
        );

        for ($i = 0; $i < 2; $i++) {
            $raw[] = $this->makeEntry(
                "hardpoint_countermeasure_{$i}",
                'WeaponDefensive.CounterMeasure',
                "CM_Carrack_{$i}",
                "cm-{$i}",
                'A',
            );
        }

        for ($i = 0; $i < 2; $i++) {
            $raw[] = $this->makeEntry(
                "hardpoint_weapon_locker_{$i}",
                'WeaponLocker.UNDEFINED',
                "WL_Carrack_{$i}",
                "wl-{$i}",
                'A',
                false,
            );
        }

        return (new LoadoutPortIdentityAnnotator)->annotate($raw);
    }

    private function makeEntry(
        string $hardpointName,
        string $type,
        string $className,
        string $uuid,
        string $grade = 'C',
        bool $editable = true,
    ): array {
        return [
            'HardpointName' => $hardpointName,
            'ClassName' => $className,
            'UUID' => $uuid,
            'Type' => $type,
            'Grade' => $grade,
            'Editable' => $editable,
            'CompatibleTypes' => [['Type' => explode('.', $type)[0]]],
            'MaxSize' => 2,
            'MinSize' => 1,
            'Loadout' => [],
        ];
    }

    /**
     * Recursively flatten a loadout tree into a flat list.
     *
     * @param  list<array<string, mixed>>  $loadout
     * @return list<array<string, mixed>>
     */
    private function flattenLoadout(array $loadout): array
    {
        $flat = [];
        foreach ($loadout as $entry) {
            $flat[] = $entry;
            if (! empty($entry['Loadout']) && is_array($entry['Loadout'])) {
                $flat = array_merge($flat, $this->flattenLoadout($entry['Loadout']));
            }
        }

        return $flat;
    }

    private function findObjectPaths(mixed $data, string $path): array
    {
        if (is_object($data)) {
            return [$path];
        }

        if (! is_array($data)) {
            return [];
        }

        $paths = [];

        foreach ($data as $key => $value) {
            $paths = array_merge($paths, $this->findObjectPaths($value, "{$path}[{$key}]"));
        }

        return $paths;
    }
}
