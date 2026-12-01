<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Formats\ScUnpacked;

use Octfx\ScDataDumper\Services\Vehicle\LoadoutPortIdentityAnnotator;
use PHPUnit\Framework\TestCase;

final class LoadoutPortIdentityAnnotatorTest extends TestCase
{

    private function duplicateHardpointFixture(): array
    {
        return [
            [
                'HardpointName' => 'hardpoint_turret_a',
                'Type' => 'TurretBase.MannedTurret',
                'ClassName' => 'TurretA',
                'UUID' => 'turret-a-uuid',
                'Loadout' => [
                    [
                        'HardpointName' => 'hardpoint_class_2',
                        'Type' => 'WeaponGun.Gun',
                        'ClassName' => 'WeaponA1',
                        'UUID' => 'weapon-a1-uuid',
                        'Loadout' => [],
                    ],
                ],
            ],
            [
                'HardpointName' => 'hardpoint_turret_b',
                'Type' => 'TurretBase.MannedTurret',
                'ClassName' => 'TurretB',
                'UUID' => 'turret-b-uuid',
                'Loadout' => [
                    [
                        'HardpointName' => 'hardpoint_class_2',
                        'Type' => 'WeaponGun.Gun',
                        'ClassName' => 'WeaponB1',
                        'UUID' => 'weapon-b1-uuid',
                        'Loadout' => [],
                    ],
                ],
            ],
        ];
    }

    private function deepNestingFixture(): array
    {
        return [
            [
                'HardpointName' => 'hardpoint_turret_back_rear',
                'Type' => 'TurretBase.MannedTurret',
                'ClassName' => 'TurretRoot',
                'UUID' => 'turret-root-uuid',
                'Loadout' => [
                    [
                        'HardpointName' => 'turret_left',
                        'Type' => 'Turret.GunTurret',
                        'ClassName' => 'VariPuck',
                        'UUID' => 'mount-uuid',
                        'Loadout' => [
                            [
                                'HardpointName' => 'hardpoint_class_2',
                                'Type' => 'WeaponGun.Gun',
                                'ClassName' => 'KLWE_LaserRepeater_S4',
                                'UUID' => 'weapon-uuid',
                                'Loadout' => [],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    private function unnamedPortFixture(): array
    {
        return [
            [
                'Type' => 'Generic',
                'ClassName' => 'UnnamedPort',
                'UUID' => 'unnamed-uuid',
                'Loadout' => [],
            ],
        ];
    }

    private function deeplyUnnamedFixture(): array
    {
        return [
            [
                'Type' => 'Container',
                'ClassName' => 'Parent',
                'UUID' => 'parent-uuid',
                'Loadout' => [
                    [
                        'Type' => 'Generic',
                        'ClassName' => 'Child',
                        'UUID' => 'child-uuid',
                        'Loadout' => [],
                    ],
                ],
            ],
        ];
    }

    private function emptyLoadoutFixture(): array
    {
        return [
            [
                'HardpointName' => 'hardpoint_shield_1',
                'Type' => 'Shield.UNDEFINED',
                'ClassName' => 'SHLD_TEST',
                'UUID' => 'shield-uuid',
                'Loadout' => [],
            ],
        ];
    }

    private function missingLoadoutKeyFixture(): array
    {
        return [
            [
                'HardpointName' => 'hardpoint_armor',
                'Type' => 'Armor.UNDEFINED',
                'ClassName' => 'ARMR_TEST',
                'UUID' => 'armor-uuid',
            ],
        ];
    }

    public function test_top_level_entries_get_port_id(): void
    {
        $annotator = new LoadoutPortIdentityAnnotator;
        $result = $annotator->annotate($this->duplicateHardpointFixture());

        self::assertSame('loadout.0', $result[0]['PortId']);
        self::assertSame('loadout.1', $result[1]['PortId']);
    }

    public function test_top_level_entries_have_null_parent_port_id(): void
    {
        $annotator = new LoadoutPortIdentityAnnotator;
        $result = $annotator->annotate($this->duplicateHardpointFixture());

        self::assertNull($result[0]['ParentPortId']);
        self::assertNull($result[1]['ParentPortId']);
    }

    public function test_top_level_entries_root_port_id_equals_own_port_id(): void
    {
        $annotator = new LoadoutPortIdentityAnnotator;
        $result = $annotator->annotate($this->duplicateHardpointFixture());

        self::assertSame('loadout.0', $result[0]['RootPortId']);
        self::assertSame('loadout.1', $result[1]['RootPortId']);
    }

    public function test_nested_entries_get_unique_port_id_despite_duplicate_hardpoint_name(): void
    {
        $annotator = new LoadoutPortIdentityAnnotator;
        $result = $annotator->annotate($this->duplicateHardpointFixture());

        $child0 = $result[0]['Loadout'][0];
        $child1 = $result[1]['Loadout'][0];

        self::assertSame('hardpoint_class_2', $child0['HardpointName']);
        self::assertSame('hardpoint_class_2', $child1['HardpointName']);
        self::assertNotSame($child0['PortId'], $child1['PortId'],
            'Nested entries with duplicate HardpointName must have unique PortId');
    }

    public function test_nested_entry_parent_port_id_points_to_parent(): void
    {
        $annotator = new LoadoutPortIdentityAnnotator;
        $result = $annotator->annotate($this->duplicateHardpointFixture());

        self::assertSame('loadout.0', $result[0]['Loadout'][0]['ParentPortId']);
        self::assertSame('loadout.1', $result[1]['Loadout'][0]['ParentPortId']);
    }

    public function test_nested_entry_root_port_id_points_to_top_level_ancestor(): void
    {
        $annotator = new LoadoutPortIdentityAnnotator;
        $result = $annotator->annotate($this->duplicateHardpointFixture());

        self::assertSame('loadout.0', $result[0]['Loadout'][0]['RootPortId']);
        self::assertSame('loadout.1', $result[1]['Loadout'][0]['RootPortId']);
    }

    public function test_path_for_top_level_is_own_hardpoint_name(): void
    {
        $annotator = new LoadoutPortIdentityAnnotator;
        $result = $annotator->annotate($this->duplicateHardpointFixture());

        self::assertSame(['hardpoint_turret_a'], $result[0]['Path']);
        self::assertSame(['hardpoint_turret_b'], $result[1]['Path']);
    }

    public function test_path_for_nested_entries_includes_ancestry(): void
    {
        $annotator = new LoadoutPortIdentityAnnotator;
        $result = $annotator->annotate($this->duplicateHardpointFixture());

        self::assertSame(
            ['hardpoint_turret_a', 'hardpoint_class_2'],
            $result[0]['Loadout'][0]['Path']
        );
        self::assertSame(
            ['hardpoint_turret_b', 'hardpoint_class_2'],
            $result[1]['Loadout'][0]['Path']
        );
    }

    public function test_path_for_deeply_nested_entries_has_full_ancestry(): void
    {
        $annotator = new LoadoutPortIdentityAnnotator;
        $result = $annotator->annotate($this->deepNestingFixture());

        self::assertSame(['hardpoint_turret_back_rear'], $result[0]['Path']);
        self::assertSame(
            ['hardpoint_turret_back_rear', 'turret_left'],
            $result[0]['Loadout'][0]['Path']
        );

        self::assertSame(
            ['hardpoint_turret_back_rear', 'turret_left', 'hardpoint_class_2'],
            $result[0]['Loadout'][0]['Loadout'][0]['Path']
        );
    }

    public function test_path_contains_null_for_unnamed_ports(): void
    {
        $annotator = new LoadoutPortIdentityAnnotator;
        $result = $annotator->annotate($this->unnamedPortFixture());

        self::assertSame([null], $result[0]['Path']);
    }

    public function test_path_contains_null_for_deeply_unnamed_ports(): void
    {
        $annotator = new LoadoutPortIdentityAnnotator;
        $result = $annotator->annotate($this->deeplyUnnamedFixture());

        self::assertSame([null], $result[0]['Path']);
        self::assertSame([null, null], $result[0]['Loadout'][0]['Path']);
    }

    public function test_port_id_format_is_loadout_dot_index(): void
    {
        $annotator = new LoadoutPortIdentityAnnotator;
        $result = $annotator->annotate($this->deepNestingFixture());

        self::assertSame('loadout.0', $result[0]['PortId']);
        self::assertSame('loadout.0.loadout.0', $result[0]['Loadout'][0]['PortId']);
        self::assertSame(
            'loadout.0.loadout.0.loadout.0',
            $result[0]['Loadout'][0]['Loadout'][0]['PortId']
        );
    }

    public function test_all_port_ids_are_unique(): void
    {
        $annotator = new LoadoutPortIdentityAnnotator;
        $result = $annotator->annotate($this->duplicateHardpointFixture());

        $allPortIds = $this->collectPortIds($result);

        self::assertCount(4, $allPortIds, 'Fixture should have 4 ports total');
        self::assertCount(4, array_unique($allPortIds), 'All PortIds must be unique');
    }

    public function test_original_fields_are_preserved(): void
    {
        $annotator = new LoadoutPortIdentityAnnotator;
        $fixture = $this->duplicateHardpointFixture();
        $result = $annotator->annotate($fixture);

        self::assertSame('hardpoint_turret_a', $result[0]['HardpointName']);
        self::assertSame('TurretBase.MannedTurret', $result[0]['Type']);
        self::assertSame('TurretA', $result[0]['ClassName']);
        self::assertSame('turret-a-uuid', $result[0]['UUID']);

        $child = $result[0]['Loadout'][0];
        self::assertSame('hardpoint_class_2', $child['HardpointName']);
        self::assertSame('WeaponGun.Gun', $child['Type']);
        self::assertSame('WeaponA1', $child['ClassName']);
        self::assertSame('weapon-a1-uuid', $child['UUID']);
    }

    public function test_loadout_children_are_preserved(): void
    {
        $annotator = new LoadoutPortIdentityAnnotator;
        $result = $annotator->annotate($this->duplicateHardpointFixture());

        self::assertCount(1, $result[0]['Loadout']);
        self::assertCount(1, $result[1]['Loadout']);
    }

    public function test_empty_loadout_returns_empty_array(): void
    {
        $annotator = new LoadoutPortIdentityAnnotator;
        $result = $annotator->annotate([]);

        self::assertSame([], $result);
    }

    public function test_entries_with_empty_loadout_array_get_identity(): void
    {
        $annotator = new LoadoutPortIdentityAnnotator;
        $result = $annotator->annotate($this->emptyLoadoutFixture());

        self::assertSame('loadout.0', $result[0]['PortId']);
        self::assertNull($result[0]['ParentPortId']);
        self::assertSame('loadout.0', $result[0]['RootPortId']);
        self::assertSame(['hardpoint_shield_1'], $result[0]['Path']);
        self::assertSame([], $result[0]['Loadout']);
    }

    public function test_entries_without_loadout_key_get_identity(): void
    {
        $annotator = new LoadoutPortIdentityAnnotator;
        $result = $annotator->annotate($this->missingLoadoutKeyFixture());

        self::assertSame('loadout.0', $result[0]['PortId']);
        self::assertSame(['hardpoint_armor'], $result[0]['Path']);
        self::assertArrayNotHasKey('Loadout', $result[0]);
    }

    public function test_unnamed_port_still_gets_port_id(): void
    {
        $annotator = new LoadoutPortIdentityAnnotator;
        $result = $annotator->annotate($this->unnamedPortFixture());

        self::assertSame('loadout.0', $result[0]['PortId']);
    }

    public function test_deeply_nested_entry_has_correct_ancestry(): void
    {
        $annotator = new LoadoutPortIdentityAnnotator;
        $result = $annotator->annotate($this->deepNestingFixture());

        $root = $result[0];
        $mount = $root['Loadout'][0];
        $weapon = $mount['Loadout'][0];

        self::assertSame('loadout.0', $root['PortId']);
        self::assertNull($root['ParentPortId']);
        self::assertSame('loadout.0', $root['RootPortId']);

        self::assertSame('loadout.0.loadout.0', $mount['PortId']);
        self::assertSame('loadout.0', $mount['ParentPortId']);
        self::assertSame('loadout.0', $mount['RootPortId']);

        self::assertSame('loadout.0.loadout.0.loadout.0', $weapon['PortId']);
        self::assertSame('loadout.0.loadout.0', $weapon['ParentPortId']);
        self::assertSame('loadout.0', $weapon['RootPortId']);
    }

    public function test_deeply_nested_preserves_original_fields(): void
    {
        $annotator = new LoadoutPortIdentityAnnotator;
        $result = $annotator->annotate($this->deepNestingFixture());

        $mount = $result[0]['Loadout'][0];
        $weapon = $mount['Loadout'][0];

        self::assertSame('turret_left', $mount['HardpointName']);
        self::assertSame('VariPuck', $mount['ClassName']);
        self::assertSame('hardpoint_class_2', $weapon['HardpointName']);
        self::assertSame('KLWE_LaserRepeater_S4', $weapon['ClassName']);
    }

    public function test_annotator_is_pure_and_deterministic(): void
    {
        $annotator = new LoadoutPortIdentityAnnotator;
        $fixture = $this->duplicateHardpointFixture();

        $result1 = $annotator->annotate($fixture);
        $result2 = $annotator->annotate($fixture);

        self::assertSame($result1, $result2,
            'Annotator must be deterministic: same input always produces same output');
    }

    public function test_annotator_does_not_mutate_original(): void
    {
        $annotator = new LoadoutPortIdentityAnnotator;
        $fixture = $this->duplicateHardpointFixture();

        $originalSnapshot = json_decode(json_encode($fixture), true);

        $annotator->annotate($fixture);

        self::assertSame($originalSnapshot, $fixture,
            'Annotator must not mutate the input array');
    }

    public function test_multiple_children_under_same_parent(): void
    {
        $fixture = [
            [
                'HardpointName' => 'hardpoint_turret_front',
                'Type' => 'TurretBase.MannedTurret',
                'Loadout' => [
                    [
                        'HardpointName' => 'turret_left',
                        'Type' => 'Turret.GunTurret',
                        'Loadout' => [],
                    ],
                    [
                        'HardpointName' => 'turret_right',
                        'Type' => 'Turret.GunTurret',
                        'Loadout' => [],
                    ],
                ],
            ],
        ];

        $annotator = new LoadoutPortIdentityAnnotator;
        $result = $annotator->annotate($fixture);

        self::assertSame('loadout.0', $result[0]['PortId']);
        self::assertSame('loadout.0.loadout.0', $result[0]['Loadout'][0]['PortId']);
        self::assertSame('loadout.0.loadout.1', $result[0]['Loadout'][1]['PortId']);

        self::assertSame(
            ['hardpoint_turret_front', 'turret_left'],
            $result[0]['Loadout'][0]['Path']
        );
        self::assertSame(
            ['hardpoint_turret_front', 'turret_right'],
            $result[0]['Loadout'][1]['Path']
        );
    }

    /**
     * Recursively collect all PortIds from an annotated loadout.
     *
     * @param  list<array<string, mixed>>  $loadout
     * @return list<string>
     */
    private function collectPortIds(array $loadout): array
    {
        $ids = [];
        foreach ($loadout as $entry) {
            $ids[] = $entry['PortId'];
            if (! empty($entry['Loadout']) && is_array($entry['Loadout'])) {
                $ids = array_merge($ids, $this->collectPortIds($entry['Loadout']));
            }
        }

        return $ids;
    }
}
