<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Services\Vehicle;

use Octfx\ScDataDumper\Services\Vehicle\StandardisedPartWalker;
use Octfx\ScDataDumper\Services\Vehicle\VehicleDataContext;
use Octfx\ScDataDumper\Services\Vehicle\WeaponDpsAggregator;
use Octfx\ScDataDumper\Tests\Fixtures\BuildsTestItems;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class WeaponDpsAggregatorTest extends TestCase
{
    use BuildsTestItems;

    public function test_empty_parts_returns_empty(): void
    {
        $aggregator = new WeaponDpsAggregator(new StandardisedPartWalker);
        $result = $aggregator->calculate($this->makeContext([]));

        self::assertSame([], $result);
    }

    public function test_fixed_weapon_dps_and_alpha_aggregated(): void
    {
        $result = $this->calculateForItems([
            $this->makeWeapon('WeaponGun.Gun', 'Laser_S3', 420.0, 504.0, 300.0),
            $this->makeWeapon('WeaponGun.Gun', 'Laser_S3', 420.0, 504.0, 300.0),
        ]);

        $weaponry = $result['Weaponry'];
        self::assertArrayHasKey('FixedWeapons', $weaponry);
        self::assertSame(840.0, $weaponry['FixedWeapons']['DpsTotal']);
        self::assertSame(1008.0, $weaponry['FixedWeapons']['AlphaTotal']);
        self::assertSame(600.0, $weaponry['FixedWeapons']['SustainedDpsTotal']);
        self::assertCount(2, $weaponry['FixedWeapons']['Weapons']);
        self::assertSame('Laser_S3_UUID', $weaponry['FixedWeapons']['Weapons'][0]['UUID']);
        self::assertSame('Laser_S3', $weaponry['FixedWeapons']['Weapons'][0]['ClassName']);

        self::assertSame(840.0, $weaponry['PilotDps']);
        self::assertSame(1008.0, $weaponry['PilotAlpha']);
        self::assertSame(600.0, $weaponry['PilotSustainedDps']);
    }

    public function test_beam_modes_contribute_to_fixed_weapon_summary(): void
    {
        $beams = [
            'HRST_LaserBeam_Tiburon' => 18000.0,
            'VNCL_Gen2_TachyonBeam_S10' => 200000.0,
            'VNCL_Gen2_LaserBeam_S9' => 27500.0,
            'HRST_LaserBeam_Bespoke' => 15000.0,
            'Vanduul_LaserBeam_S12_TSG' => 200000.0,
        ];

        $aggregator = new WeaponDpsAggregator(new StandardisedPartWalker);

        foreach ($beams as $className => $dps) {
            $beam = $this->makeItem('WeaponGun.Gun', [
                'ClassName' => $className,
                'Weapon' => [
                    'Damage' => null,
                    'Modes' => [
                        ['FireType' => 'beam', 'Dps' => 1000, 'DamagePerSecond' => 300000, 'Alpha' => 0],
                        ['FireType' => 'beam', 'DamagePerSecond' => $dps, 'Alpha' => 0],
                    ],
                ],
            ]);
            $weaponry = $this->calculateForItems([$beam])['Weaponry'] ?? [];

            self::assertSame(['Dps' => $dps, 'Alpha' => 0.0], $aggregator->installedCombatStats($beam), $className);

            self::assertArrayHasKey('FixedWeapons', $weaponry, $className);
            $row = $weaponry['FixedWeapons']['Weapons'][0];
            self::assertSame($className, $row['ClassName']);
            self::assertSame($dps, $row['Dps']);
            self::assertSame(0.0, $row['Alpha']);
            self::assertNull($row['SustainedDps']);
            self::assertSame($dps, $weaponry['PilotDps']);
        }
    }

    #[TestWith([['DpsTotal' => 120, 'Burst' => 240, 'Sustained' => 0], ['Dps' => 120.0, 'SustainedDps' => 0.0]], 'total before burst')]
    #[TestWith([['DpsTotal' => 0, 'Burst' => 240, 'AlphaTotal' => 10], ['Dps' => 0.0, 'Alpha' => 10.0]], 'reported zero DPS')]
    #[TestWith([['AlphaTotal' => 10], ['Alpha' => 10.0]], 'missing aggregate DPS')]
    #[TestWith([['Burst' => 120], ['Dps' => 120.0]], 'burst fallback')]
    public function test_aggregate_damage_blocks_mode_fallback(array $damage, array $expectedStats): void
    {
        $item = $this->makeItem('WeaponGun.Gun', ['Weapon' => [
            'Damage' => $damage,
            'Modes' => [['Dps' => 1000, 'Alpha' => 80]],
        ]]);
        $aggregator = new WeaponDpsAggregator(new StandardisedPartWalker);

        self::assertSame($expectedStats, $aggregator->installedCombatStats($item));

        $weaponry = $this->calculateForItems([$item])['Weaponry'];
        $fixed = $weaponry['FixedWeapons'];
        $row = $fixed['Weapons'][0];

        self::assertSame($expectedStats['Dps'] ?? 0.0, $row['Dps']);
        self::assertSame($expectedStats['Alpha'] ?? 0.0, $row['Alpha']);
        self::assertSame($expectedStats['SustainedDps'] ?? null, $row['SustainedDps']);
        self::assertSame($expectedStats['SustainedDps'] ?? null, $fixed['SustainedDpsTotal']);
        self::assertArrayNotHasKey('PilotSustainedDps', $weaponry);
    }

    public function test_turret_weapons_grouped_by_hardpoint(): void
    {
        $parts = [
            // Turret base
            [
                'Name' => 'hardpoint_remote_turret_top',
                'Port' => [
                    'PortName' => 'hardpoint_remote_turret_top',
                    'InstalledItem' => $this->makeItem('TurretBase.RemoteTurret'),
                ],
                'Parts' => [
                    // Gimbal left with weapon
                    [
                        'Name' => 'turret_left',
                        'Port' => [
                            'PortName' => 'turret_left',
                            'InstalledItem' => $this->makeItem(
                                'Turret.GunTurret',
                                [
                                    'Weapon' => null, // gimbal has no weapon damage
                                ]
                            ),
                            'InstalledItem' => array_merge(
                                $this->makeItem('Turret.GunTurret'),
                                [
                                    'stdItem' => [
                                        'Ports' => [
                                            [
                                                'PortName' => 'hardpoint_class_2',
                                                'InstalledItem' => $this->makeWeapon('WeaponGun.Gun', 'Laser_S3', 420.0, 504.0, 300.0),
                                            ],
                                        ],
                                    ],
                                ]
                            ),
                        ],
                    ],
                ],
            ],
        ];

        $aggregator = new WeaponDpsAggregator(new StandardisedPartWalker);
        $result = $aggregator->calculate($this->makeContext($parts));
        $weaponry = $result['Weaponry'];

        // The weapon should be detected as being inside the turret
        self::assertArrayHasKey('Turrets', $weaponry);
        self::assertCount(1, $weaponry['Turrets']);
        self::assertSame('hardpoint_remote_turret_top', $weaponry['Turrets'][0]['HardpointName']);
        self::assertSame(420.0, $weaponry['Turrets'][0]['DpsTotal']);
        self::assertSame(504.0, $weaponry['Turrets'][0]['AlphaTotal']);
    }

    public function test_missile_damage_summed_per_type(): void
    {
        $result = $this->calculateForItems([
            $this->makeMissile('MISL_S1', ['Physical' => 750, 'Energy' => 0]),
            $this->makeMissile('MISL_S2', ['Physical' => 1500, 'Energy' => 100]),
            $this->makeMissile('MISL_S1', ['Physical' => 750, 'Energy' => 0]),
        ]);

        $weaponry = $result['Weaponry'];
        self::assertSame(3, $weaponry['Missiles']['Count']);
        self::assertSame(3000.0, $weaponry['Missiles']['Damage']['Physical']);
        self::assertSame(100.0, $weaponry['Missiles']['Damage']['Energy']);
        self::assertSame(3100.0, $weaponry['Missiles']['Damage']['Total']);
        self::assertSame(3100.0, $weaponry['TotalMissiles']);
    }

    public function test_countermeasures_summed_by_type(): void
    {
        $result = $this->calculateForItems([
            $this->makeCountermeasure('CM_Flare', 'Flare', 48),
            $this->makeCountermeasure('CM_Flare_2', 'Flare', 24),
            $this->makeCountermeasure('CM_Noise', 'Noise', 10),
        ]);

        $weaponry = $result['Weaponry'];
        self::assertSame(72, $weaponry['Countermeasures']['Flare']);
        self::assertSame(10, $weaponry['Countermeasures']['Noise']);
    }

    public function test_modes_without_dps_contribute_only_to_installed_stats(): void
    {
        $alphaOnly = $this->makeItem('WeaponGun.Gun', ['Weapon' => ['Modes' => [['Alpha' => 100]]]]);
        $result = $this->calculateForItems([
            $this->makeItem('WeaponGun.Gun', ['Weapon' => null]),
            $alphaOnly,
        ]);
        $aggregator = new WeaponDpsAggregator(new StandardisedPartWalker);

        self::assertSame([], $result);
        self::assertSame(['Alpha' => 100.0], $aggregator->installedCombatStats($alphaOnly));
    }

    public function test_mixed_loadout(): void
    {
        $result = $this->calculateForItems([
            $this->makeWeapon('WeaponGun.Gun', 'Laser_S3', 420.0, 504.0, 300.0),
            $this->makeMissile('MISL_S1', ['Physical' => 750]),
            $this->makeCountermeasure('CM_Flare', 'Flare', 48),
        ]);

        $weaponry = $result['Weaponry'];
        self::assertArrayHasKey('FixedWeapons', $weaponry);
        self::assertSame(420.0, $weaponry['FixedWeapons']['DpsTotal']);
        self::assertSame(1, $weaponry['Missiles']['Count']);
        self::assertSame(750.0, $weaponry['TotalMissiles']);
        self::assertSame(48, $weaponry['Countermeasures']['Flare']);
    }

    public function test_sustained_dps_null_when_missing(): void
    {
        $result = $this->calculateForItems([
            $this->makeWeapon('WeaponGun.Gun', 'Ballistic_S3', 200.0, 150.0, null),
        ]);

        $weaponry = $result['Weaponry'];
        self::assertNull($weaponry['FixedWeapons']['SustainedDpsTotal']);
        self::assertArrayNotHasKey('PilotSustainedDps', $weaponry);
    }

    public function test_turret_weapon_inherits_is_pilot_slaveable(): void
    {
        $parts = [
            [
                'Name' => 'hardpoint_remote_turret_top',
                'Port' => [
                    'PortName' => 'hardpoint_remote_turret_top',
                    'Category' => 'Remote turrets',
                    'InstalledItem' => array_merge(
                        $this->makeItem('Turret.GunTurret'),
                        [
                            'stdItem' => [
                                'Ports' => [
                                    [
                                        'PortName' => 'hardpoint_class_2',
                                        'InstalledItem' => $this->makeWeapon('WeaponGun.Gun', 'CF-447', 500.0, 100.0, 350.0),
                                    ],
                                ],
                            ],
                        ]
                    ),
                ],
            ],
        ];

        $context = new VehicleDataContext(
            standardisedParts: $parts,
            portSummary: [],
            ifcsLoadoutEntry: null,
            mass: 0.0,
            loadoutMass: 0.0,
            isVehicle: false,
            isGravlev: false,
            isSpaceship: true,
            turretControlMap: ['hardpoint_remote_turret_top'],
        );

        $aggregator = new WeaponDpsAggregator(new StandardisedPartWalker);
        $result = $aggregator->calculate($context);
        $weapons = $result['Weaponry']['Turrets'][0]['Weapons'];

        self::assertCount(1, $weapons);
        self::assertSame('CF-447_UUID', $weapons[0]['UUID']);
        self::assertSame('CF-447', $weapons[0]['ClassName']);
        self::assertTrue($weapons[0]['IsPilotSlaveable']);
    }

    public function test_turret_weapon_is_pilot_slaveable_false_when_not_bridge(): void
    {
        $parts = [
            [
                'Name' => 'hardpoint_remote_turret_top',
                'Port' => [
                    'PortName' => 'hardpoint_remote_turret_top',
                    'Category' => 'Remote turrets',
                    'InstalledItem' => array_merge(
                        $this->makeItem('Turret.GunTurret'),
                        [
                            'stdItem' => [
                                'Ports' => [
                                    [
                                        'PortName' => 'hardpoint_class_2',
                                        'InstalledItem' => $this->makeWeapon('WeaponGun.Gun', 'CF-447', 500.0, 100.0, 350.0),
                                    ],
                                ],
                            ],
                        ]
                    ),
                ],
            ],
        ];

        $context = new VehicleDataContext(
            standardisedParts: $parts,
            portSummary: [],
            ifcsLoadoutEntry: null,
            mass: 0.0,
            loadoutMass: 0.0,
            isVehicle: false,
            isGravlev: false,
            isSpaceship: true,
            turretControlMap: [],
        );

        $aggregator = new WeaponDpsAggregator(new StandardisedPartWalker);
        $result = $aggregator->calculate($context);
        $weapons = $result['Weaponry']['Turrets'][0]['Weapons'];

        self::assertFalse($weapons[0]['IsPilotSlaveable']);
    }

    public function test_autonomous_turret_detected_by_port_category(): void
    {
        // Asgard-style autonomous door turret: WeaponGun.Gun mount with port category 'Autonomous turrets'
        // The mount contains a WeaponController sub-port, which contains the actual weapon
        $parts = [
            [
                'Name' => 'hardpoint_door_left',
                'Port' => [
                    'PortName' => 'hardpoint_door_left',
                    'Category' => 'Autonomous turrets',
                    'InstalledItem' => array_merge(
                        $this->makeItem('WeaponGun.Gun'),
                        [
                            'stdItem' => [
                                'Ports' => [
                                    // WeaponController sub-port containing the actual gun
                                    [
                                        'PortName' => 'weapon_controller',
                                        'InstalledItem' => array_merge(
                                            $this->makeItem('WeaponController.UnmannedTurret'),
                                            [
                                                'stdItem' => [
                                                    'Ports' => [
                                                        [
                                                            'PortName' => 'hardpoint_class_1',
                                                            'InstalledItem' => $this->makeWeapon('WeaponGun.Gun', 'YellowJacket', 200.0, 50.0, null),
                                                        ],
                                                    ],
                                                ],
                                            ]
                                        ),
                                    ],
                                ],
                            ],
                        ]
                    ),
                ],
            ],
        ];

        $aggregator = new WeaponDpsAggregator(new StandardisedPartWalker);
        $result = $aggregator->calculate($this->makeContext($parts));
        $weaponry = $result['Weaponry'];

        self::assertArrayHasKey('Turrets', $weaponry);
        self::assertCount(1, $weaponry['Turrets']);
        self::assertSame('hardpoint_door_left', $weaponry['Turrets'][0]['HardpointName']);
        self::assertSame(200.0, $weaponry['Turrets'][0]['DpsTotal']);
        self::assertSame(50.0, $weaponry['Turrets'][0]['AlphaTotal']);
    }

    public function test_remote_turret_detected_by_port_category(): void
    {
        // A2-style remote turret: Turret.GunTurret item with port category 'Remote turrets'
        $parts = [
            [
                'Name' => 'hardpoint_forward_left_remote_turret',
                'Port' => [
                    'PortName' => 'hardpoint_forward_left_remote_turret',
                    'Category' => 'Remote turrets',
                    'InstalledItem' => array_merge(
                        $this->makeItem('Turret.GunTurret'),
                        [
                            'stdItem' => [
                                'Ports' => [
                                    [
                                        'PortName' => 'hardpoint_class_2',
                                        'InstalledItem' => $this->makeWeapon('WeaponGun.Gun', 'CF-447', 500.0, 100.0, 350.0),
                                    ],
                                ],
                            ],
                        ]
                    ),
                ],
            ],
        ];

        $aggregator = new WeaponDpsAggregator(new StandardisedPartWalker);
        $result = $aggregator->calculate($this->makeContext($parts));
        $weaponry = $result['Weaponry'];

        self::assertArrayHasKey('Turrets', $weaponry);
        self::assertCount(1, $weaponry['Turrets']);
        self::assertSame('hardpoint_forward_left_remote_turret', $weaponry['Turrets'][0]['HardpointName']);
        self::assertSame(500.0, $weaponry['Turrets'][0]['DpsTotal']);
    }

    public function test_bomb_counted_as_missile(): void
    {
        $result = $this->calculateForItems([
            $this->makeBomb('Colossus_Bomb', ['Physical' => 568297.0]),
            $this->makeBomb('Colossus_Bomb', ['Physical' => 568297.0]),
        ]);

        $weaponry = $result['Weaponry'];
        self::assertSame(2, $weaponry['Missiles']['Count']);
        self::assertSame(1136594.0, $weaponry['Missiles']['Damage']['Physical']);
    }

    private function calculateForItems(array $items): array
    {
        $parts = $this->wrapItemsAsParts($items);

        $aggregator = new WeaponDpsAggregator(new StandardisedPartWalker);

        return $aggregator->calculate($this->makeContext($parts));
    }

    private function makeContext(array $parts): VehicleDataContext
    {
        return new VehicleDataContext(
            standardisedParts: $parts,
            portSummary: [],
            ifcsLoadoutEntry: null,
            mass: 0.0,
            loadoutMass: 0.0,
            isVehicle: false,
            isGravlev: false,
            isSpaceship: true,
        );
    }

    private function makeMissile(string $className, array $damageByType): array
    {
        $damage = array_merge(
            ['Physical' => 0, 'Energy' => 0, 'Distortion' => 0, 'Thermal' => 0, 'Biochemical' => 0, 'Stun' => 0],
            $damageByType
        );

        return $this->makeItem('Missile.Missile', [
            'ClassName' => $className,
            'Missile' => [
                'Damage' => $damage,
            ],
        ]);
    }

    private function makeCountermeasure(string $className, string $type, int $capacity): array
    {
        return $this->makeItem('WeaponDefensive', [
            'ClassName' => $className,
            'WeaponDefensive' => [
                'Type' => $type,
                'Capacity' => $capacity,
            ],
        ]);
    }

    private function makeBomb(string $className, array $damageByType): array
    {
        $damage = array_merge(
            ['Physical' => 0, 'Energy' => 0, 'Distortion' => 0, 'Thermal' => 0, 'Biochemical' => 0, 'Stun' => 0],
            $damageByType
        );

        return $this->makeItem('Bomb.Utility', [
            'ClassName' => $className,
            'Missile' => [
                'Damage' => $damage,
            ],
        ]);
    }
}
