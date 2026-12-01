<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Formats\ScUnpacked;

use Octfx\ScDataDumper\DocumentTypes\Vehicle;
use Octfx\ScDataDumper\DocumentTypes\VehicleDefinition;
use Octfx\ScDataDumper\Formats\ScUnpacked\Ship;
use Octfx\ScDataDumper\Helper\VehicleWrapper;
use Octfx\ScDataDumper\Services\InventoryContainerService;
use Octfx\ScDataDumper\Services\ItemService;
use Octfx\ScDataDumper\Services\LocalizationService;
use Octfx\ScDataDumper\Services\ManufacturerService;
use Octfx\ScDataDumper\Services\ServiceFactory;
use Octfx\ScDataDumper\Services\Vehicle\VehicleSystemKeys;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;

final class VehicleSystemsContractTest extends ScDataTestCase
{

    public function test_loadout_entry_has_port_id(): void
    {
        $result = $this->produceMinimalShipOutput();

        $this->assertArrayHasKey('Loadout', $result, 'Ship output must contain a Loadout key');

        foreach ($this->flattenLoadout($result['Loadout']) as $port) {
            self::assertArrayHasKey('PortId', $port,
                sprintf('Loadout entry "%s" must have a PortId field', $port['HardpointName'] ?? '(unnamed)')
            );
        }
    }

    public function test_nested_bed_references_its_parent_port(): void
    {
        $result = $this->produceMinimalShipOutput();
        $seat = $this->findLoadoutPort($result['Loadout'], 'seat_mount');
        $bed = $this->findLoadoutPort($seat['Loadout'], 'BedPort');

        self::assertIsString($seat['PortId']);
        self::assertSame($seat['PortId'], $bed['ParentPortId'] ?? null);
    }

    public function test_loadout_entry_has_root_port_id(): void
    {
        $result = $this->produceMinimalShipOutput();

        $this->assertArrayHasKey('Loadout', $result);

        foreach ($this->flattenLoadout($result['Loadout']) as $port) {
            self::assertArrayHasKey('RootPortId', $port,
                sprintf('Loadout entry "%s" must have a RootPortId field', $port['HardpointName'] ?? '(unnamed)')
            );
        }
    }

    public function test_loadout_entry_has_path(): void
    {
        $result = $this->produceMinimalShipOutput();

        $this->assertArrayHasKey('Loadout', $result);

        foreach ($this->flattenLoadout($result['Loadout']) as $port) {
            self::assertArrayHasKey('Path', $port,
                sprintf('Loadout entry "%s" must have a Path field', $port['HardpointName'] ?? '(unnamed)')
            );
        }
    }

    public function test_top_level_loadout_entries_have_null_parent_port_id(): void
    {
        $result = $this->produceMinimalShipOutput();

        $this->assertArrayHasKey('Loadout', $result);

        foreach ($result['Loadout'] as $topLevelPort) {
            $hasKey = array_key_exists('ParentPortId', $topLevelPort);
            $value = $topLevelPort['ParentPortId'] ?? null;
            self::assertTrue(
                ! $hasKey || $value === null,
                sprintf(
                    'Top-level Loadout entry "%s" must have ParentPortId === null or absent (stripped)',
                    $topLevelPort['HardpointName'] ?? '(unnamed)'
                )
            );
        }
    }

    public function test_port_ids_are_unique_within_vehicle(): void
    {
        $result = $this->produceMinimalShipOutput();

        $this->assertArrayHasKey('Loadout', $result);

        $portIds = [];
        foreach ($this->flattenLoadout($result['Loadout']) as $port) {
            $portId = $port['PortId'] ?? null;
            self::assertNotNull($portId, 'Every loadout entry must have a PortId');

            self::assertNotContains($portId, $portIds,
                sprintf('PortId "%s" must be unique within the vehicle payload', $portId)
            );
            $portIds[] = $portId;
        }
    }

    public function test_port_id_format_is_loadout_path(): void
    {
        $result = $this->produceMinimalShipOutput();

        $this->assertArrayHasKey('Loadout', $result);

        foreach ($this->flattenLoadout($result['Loadout']) as $port) {
            $portId = $port['PortId'] ?? null;
            self::assertMatchesRegularExpression(
                '/^loadout\.\d+(\.loadout\.\d+)*$/',
                $portId ?? '',
                sprintf('PortId "%s" must match the format loadout.<index>[.loadout.<index>...]', $portId ?? '(null)')
            );
        }
    }

    public function test_path_is_hardpoint_name_ancestry(): void
    {
        $result = $this->produceMinimalShipOutput();

        $this->assertArrayHasKey('Loadout', $result);

        foreach ($result['Loadout'] as $topLevelPort) {
            $path = $topLevelPort['Path'] ?? null;
            self::assertIsArray($path, 'Path must be an array');
            self::assertNotEmpty($path, 'Path must not be empty for top-level ports');
            self::assertSame(
                $topLevelPort['HardpointName'] ?? null,
                $path[0],
                'First Path element of a top-level port should be its HardpointName'
            );
        }
    }

    public function test_ship_output_contains_systems_key(): void
    {
        $result = $this->produceMinimalShipOutput();

        self::assertArrayHasKey('Systems', $result,
            'Ship output must contain a top-level Systems key'
        );
    }

    public function test_systems_is_an_array(): void
    {
        $result = $this->produceMinimalShipOutput();

        self::assertArrayHasKey('Systems', $result);
        self::assertIsArray($result['Systems'],
            'Systems must be an associative array keyed by system name'
        );
    }

    public function test_systems_contains_all_required_keys(): void
    {
        $result = $this->produceMinimalShipOutput();

        self::assertArrayHasKey('Systems', $result);

        foreach (VehicleSystemKeys::ALL_KEYS as $systemKey) {
            self::assertArrayHasKey($systemKey, $result['Systems'],
                sprintf('Systems must contain the key "%s"', $systemKey)
            );
        }
    }

    public function test_systems_contains_exactly_required_keys(): void
    {
        $result = $this->produceMinimalShipOutput();

        self::assertArrayHasKey('Systems', $result);

        $actualKeys = array_keys($result['Systems']);
        $expectedKeys = VehicleSystemKeys::ALL_KEYS;

        sort($actualKeys);
        sort($expectedKeys);

        self::assertSame($expectedKeys, $actualKeys,
            'Systems must contain exactly the required keys, no more, no less'
        );
    }

    public function test_each_system_has_ports_key(): void
    {
        $result = $this->produceMinimalShipOutput();

        self::assertArrayHasKey('Systems', $result);

        foreach (VehicleSystemKeys::ALL_KEYS as $systemKey) {
            self::assertArrayHasKey($systemKey, $result['Systems']);
            self::assertArrayHasKey('Ports', $result['Systems'][$systemKey],
                sprintf('System "%s" must have a Ports key', $systemKey)
            );
        }
    }

    public function test_each_system_ports_is_array(): void
    {
        $result = $this->produceMinimalShipOutput();

        self::assertArrayHasKey('Systems', $result);

        foreach (VehicleSystemKeys::ALL_KEYS as $systemKey) {
            self::assertIsArray($result['Systems'][$systemKey]['Ports'],
                sprintf('System "%s".Ports must be an array', $systemKey)
            );
        }
    }

    public function test_empty_systems_have_empty_ports_and_no_nonzero_summary(): void
    {
        $result = $this->produceMinimalShipOutput();
        $zeroStateFields = [
            'Thrusters' => [
                'FuelCapacity' => 0.0,
                'FuelIntakeRate' => 0.0,
                'FuelUsage' => ['Main' => 0.0, 'Retro' => 0.0, 'Vtol' => 0.0, 'Maneuvering' => 0.0],
                'ThrustCapacity' => ['Main' => 0, 'Retro' => 0, 'Vtol' => 0, 'Maneuvering' => 0],
            ],
            'Coolers' => [
                'GenerationSegments' => 0.0,
                'UsedSegmentsShields' => 0.0,
                'UsedSegmentsShieldsGrouped' => ['PowerPlant' => 0.0],
                'UsedSegmentsShieldsPct' => 0.0,
                'UsedSegmentsQuantum' => 0.0,
                'UsedSegmentsQuantumGrouped' => ['PowerPlant' => 0.0],
                'UsedSegmentsQuantumPct' => 0.0,
            ],
            'PowerPlants' => [
                'UsedSegmentsShields' => 0.0,
                'UsedSegmentsQuantum' => 0.0,
                'UsedSegmentsGrouped' => [],
                'MaxSegments' => [],
            ],
        ];

        foreach (VehicleSystemKeys::ALL_KEYS as $systemKey) {
            $system = $result['Systems'][$systemKey];

            self::assertSame([], $system['Ports'], "Systems.{$systemKey}.Ports");

            $summary = $system['Summary'] ?? null;

            if ($summary === null) {
                continue;
            }

            self::assertIsArray($summary, "Systems.{$systemKey}.Summary");
            self::assertArrayHasKey($systemKey, $zeroStateFields, "Unexpected summary for {$systemKey}");
            self::assertEqualsCanonicalizing(
                array_keys($zeroStateFields[$systemKey]),
                array_keys($summary),
                "Systems.{$systemKey}.Summary fields"
            );

            foreach ($zeroStateFields[$systemKey] as $field => $expected) {
                self::assertSame($expected, $summary[$field] ?? null, "Systems.{$systemKey}.Summary.{$field}");
            }
        }
    }

    public function test_system_port_references_have_required_fields(): void
    {
        $result = $this->produceShipOutputWithQuantumDrive();

        self::assertArrayHasKey('Systems', $result);

        $qdPorts = $result['Systems']['QuantumDrives']['Ports'] ?? [];
        self::assertNotEmpty($qdPorts,
            'Ship with a quantum drive must have at least one port in Systems.QuantumDrives.Ports'
        );

        foreach ($qdPorts as $i => $portRef) {
            $requiredNonNullable = ['PortId', 'HardpointName'];
            foreach ($requiredNonNullable as $field) {
                self::assertArrayHasKey($field, $portRef,
                    sprintf('System port reference [%d] must have field "%s"', $i, $field)
                );
            }
        }
    }

    public function test_system_port_reference_port_id_resolves_to_loadout_entry(): void
    {
        $result = $this->produceShipOutputWithQuantumDrive();

        self::assertArrayHasKey('Systems', $result);
        self::assertArrayHasKey('Loadout', $result);

        $loadoutPortIds = [];
        foreach ($this->flattenLoadout($result['Loadout']) as $port) {
            $loadoutPortIds[$port['PortId']] = $port;
        }

        foreach (VehicleSystemKeys::ALL_KEYS as $systemKey) {
            $ports = $result['Systems'][$systemKey]['Ports'] ?? [];
            foreach ($ports as $i => $portRef) {
                self::assertArrayHasKey($portRef['PortId'], $loadoutPortIds,
                    sprintf(
                        'Systems.%s.Ports[%d].PortId "%s" must resolve to exactly one Loadout entry',
                        $systemKey, $i, $portRef['PortId']
                    )
                );
            }
        }
    }

    public function test_system_port_reference_type_is_normalized(): void
    {
        $result = $this->produceShipOutputWithQuantumDrive();

        self::assertArrayHasKey('Systems', $result);

        $qdPorts = $result['Systems']['QuantumDrives']['Ports'] ?? [];
        self::assertNotEmpty($qdPorts);

        foreach ($qdPorts as $portRef) {
            $type = $portRef['Type'] ?? null;
            self::assertNotNull($type);
            self::assertStringNotContainsString('.', $type ?? '',
                sprintf('System port reference Type "%s" should be normalized (no dot)', $type ?? '(null)')
            );
        }
    }

    public function test_quantum_drives_jump_drives_and_quantum_fuel_tanks_are_separate(): void
    {
        $result = $this->produceShipOutputWithQuantumDrive();
        $drive = $this->findLoadoutPort($result['Loadout'], 'hardpoint_quantum_drive');
        $jumpDrive = $this->findLoadoutPort($drive['Loadout'], 'hardpoint_Jump_Drive');
        $frontTank = $this->findLoadoutPort($result['Loadout'], 'hardpoint_quantum_fuel_tank_front');
        $rearTank = $this->findLoadoutPort($result['Loadout'], 'hardpoint_quantum_fuel_tank_rear');

        $this->assertSystemReferences($result['Systems'], 'QuantumDrives', $drive);
        $this->assertSystemReferences($result['Systems'], 'JumpDrives', $jumpDrive);
        $this->assertSystemReferences($result['Systems'], 'QuantumFuelTanks', $frontTank, $rearTank);
    }

    public function test_weapons_weapon_mounts_missile_racks_and_missiles_are_separate(): void
    {
        $result = $this->produceShipOutput($this->makeAuroraWeaponLoadout());
        $mount = $this->findLoadoutPort($result['Loadout'], 'hardpoint_weapon_0');
        $weapon = $this->findLoadoutPort($mount['Loadout'], 'hardpoint_class_2');
        $rack = $this->findLoadoutPort($result['Loadout'], 'hardpoint_missile_rack_0');
        $missile = $this->findLoadoutPort($rack['Loadout'], 'hardpoint_missile_0');

        $this->assertSystemReferences($result['Systems'], 'WeaponMounts', $mount);
        $this->assertSystemReferences($result['Systems'], 'Weapons', $weapon);
        $this->assertSystemReferences($result['Systems'], 'MissileRacks', $rack);
        $this->assertSystemReferences($result['Systems'], 'Missiles', $missile);
    }

    public function test_turret_roots_do_not_swallow_nested_weapons_and_mounts(): void
    {
        $result = $this->produceShipOutput($this->makeCarrackTurretLoadout());
        $frontTurret = $this->findLoadoutPort($result['Loadout'], 'hardpoint_turret_front');
        $rearTurret = $this->findLoadoutPort($result['Loadout'], 'hardpoint_turret_back_rear');
        $frontMount = $this->findLoadoutPort($frontTurret['Loadout'], 'turret_left');
        $rearMount = $this->findLoadoutPort($rearTurret['Loadout'], 'turret_left');
        $frontWeapon = $this->findLoadoutPort($frontMount['Loadout'], 'hardpoint_class_2');
        $rearWeapon = $this->findLoadoutPort($rearMount['Loadout'], 'hardpoint_class_2');

        $this->assertSystemReferences($result['Systems'], 'MannedTurrets', $frontTurret, $rearTurret);
        $this->assertSystemReferences($result['Systems'], 'WeaponMounts', $frontMount, $rearMount);
        $this->assertSystemReferences($result['Systems'], 'Weapons', $frontWeapon, $rearWeapon);
    }

    public function test_duplicate_nested_hardpoint_names_resolve_correctly(): void
    {
        $result = $this->produceShipOutput($this->makeCarrackTurretLoadout());
        $weapons = array_column($result['Systems']['Weapons']['Ports'], null, 'ClassName');
        $weaponPortIds = [];

        foreach (['front' => 'hardpoint_turret_front', 'rear' => 'hardpoint_turret_back_rear'] as $side => $turretName) {
            $turret = $this->findLoadoutPort($result['Loadout'], $turretName);
            $mount = $this->findLoadoutPort($turret['Loadout'], 'turret_left');
            $weapon = $this->findLoadoutPort($mount['Loadout'], 'hardpoint_class_2');
            $className = "WPN_Carrack_{$side}";

            self::assertArrayHasKey($className, $weapons);
            self::assertSame('hardpoint_class_2', $weapons[$className]['HardpointName']);
            self::assertSame($weapon['PortId'], $weapons[$className]['PortId']);
            self::assertSame($mount['PortId'], $weapons[$className]['ParentPortId'] ?? null);
            self::assertSame($turret['PortId'], $weapons[$className]['RootPortId']);

            $weaponPortIds[] = $weapons[$className]['PortId'];
        }

        self::assertNotSame($weaponPortIds[0], $weaponPortIds[1]);
    }

    public function test_quantum_drives_summary_has_speed_and_spool_time(): void
    {
        $result = $this->produceShipOutputWithQuantumDrive();
        $summary = $result['Systems']['QuantumDrives']['Summary'] ?? [];

        self::assertSame(319_000_000.0, $summary['Speed'] ?? null);
        self::assertSame(7.0, $summary['SpoolTime'] ?? null);
    }

    public function test_quantum_fuel_tanks_summary_sums_capacity(): void
    {
        $result = $this->produceShipOutputWithQuantumDrive();

        self::assertCount(2, $result['Systems']['QuantumFuelTanks']['Ports']);
        self::assertSame(4_000.0, $result['Systems']['QuantumFuelTanks']['Summary']['Capacity'] ?? null);
    }

    public function test_existing_top_level_summary_keys_remain(): void
    {
        $result = $this->produceShipOutput([
            ...$this->makeQuantumLoadout(),
            $this->makeLoadoutEntry('hardpoint_flight_controller', 'FlightController.UNDEFINED', 'FC_TEST', [
                'Ifcs' => ['ScmSpeed' => 210.0],
            ]),
            $this->makeLoadoutEntry('hardpoint_hydrogen_fuel_tank', 'FuelTank.UNDEFINED', 'HFT_TEST', [
                'FuelTank' => ['Capacity' => 5.0],
            ]),
            $this->makeLoadoutEntry('hardpoint_cooler', 'Cooler.UNDEFINED', 'COOLER_TEST', [
                'ResourceNetwork' => ['Generation' => ['Coolant' => 9.0]],
            ]),
            $this->makeLoadoutEntry('hardpoint_power_plant', 'PowerPlant.UNDEFINED', 'POWER_TEST', [
                'ResourceNetwork' => ['Generation' => ['Power' => 12.0]],
            ]),
        ]);

        self::assertArrayHasKey('Systems', $result);
        self::assertSame(319_000_000.0, $result['QuantumTravel']['Speed'] ?? null, 'QuantumTravel.Speed');
        self::assertSame(5_000.0, $result['Propulsion']['FuelCapacity'] ?? null, 'Propulsion.FuelCapacity');
        self::assertSame(210.0, $result['FlightCharacteristics']['Speeds']['Scm'] ?? null, 'FlightCharacteristics.Speeds.Scm');
        self::assertSame(9.0, $result['Cooling']['GenerationSegments'] ?? null, 'Cooling.GenerationSegments');
        self::assertSame(12, $result['Power']['GenerationSegments'] ?? null, 'Power.GenerationSegments');
    }

    private function produceMinimalShipOutput(): array
    {
        return $this->produceShipOutput($this->makeMinimalLoadout(), $this->writeStandardVehicleImplementationFile());
    }

    private function produceShipOutputWithQuantumDrive(): array
    {
        return $this->produceShipOutput($this->makeQuantumLoadout());
    }

    private function produceShipOutput(array $loadout, ?string $vehiclePath = null): array
    {
        $this->setupMinimalShipServices();

        $entity = new VehicleDefinition;
        $entity->load($this->writeVehicleEntityFile());

        $vehicle = new Vehicle;

        $vehicle->load($vehiclePath ?? $this->writeLoadoutVehicleFile($loadout));

        return new Ship(new VehicleWrapper($vehicle, $entity, $loadout))->toArray();
    }

    private function writeLoadoutVehicleFile(array $loadout): string
    {
        $parts = [];

        foreach ($loadout as $entry) {
            [$type, $subtype] = explode('.', $entry['Item']['stdItem']['Type']);
            $portName = $entry['portName'];
            $parts[] = <<<XML
                <Part name="{$portName}" mass="100">
                    <ItemPort minSize="1" maxSize="2">
                        <Types><Type type="{$type}" subtypes="{$subtype}" /></Types>
                    </ItemPort>
                </Part>
                XML;
        }

        return $this->writeFile(
            'records/vehicles/test_ship_impl.xml',
            '<Vehicle.TEST_SHIP_IMPL><Parts>'.implode("\n", $parts).'</Parts></Vehicle.TEST_SHIP_IMPL>'
        );
    }

    private function setupMinimalShipServices(): void
    {
        $manufacturerPath = $this->writeFallbackManufacturerFile();
        $this->writeCacheFiles(
            classToPathMap: [
                'SCItemManufacturer' => ['FALLBACK' => $manufacturerPath],
            ],
            uuidToClassMap: ['11111111-1111-1111-1111-111111111111' => 'FALLBACK'],
            classToUuidMap: ['FALLBACK' => '11111111-1111-1111-1111-111111111111'],
            uuidToPathMap: ['11111111-1111-1111-1111-111111111111' => $manufacturerPath],
        );

        $this->writeFile(
            'Data/Localization/english/global.ini',
            "LOC_EMPTY=\nmanufacturer_name=Fallback Industries\nvehicle_name=Test Ship\nvehicle_description=Test"
        );

        $inventoryContainerService = new InventoryContainerService($this->tempDir);
        $inventoryContainerService->initialize();

        $manufacturerService = new ManufacturerService($this->tempDir);
        $manufacturerService->initialize();

        $itemService = new ItemService($this->tempDir);
        $itemService->initialize();

        $localizationService = new LocalizationService($this->tempDir);
        $localizationService->initialize();

        $this->setPrivateProperty(ServiceFactory::class, 'initialized', true);
        $this->setPrivateProperty(ServiceFactory::class, 'activeScDataPath', $this->tempDir);
        $this->setPrivateProperty(ServiceFactory::class, 'services', [
            'InventoryContainerService' => $inventoryContainerService,
            'ManufacturerService' => $manufacturerService,
            'ItemService' => $itemService,
            'LocalizationService' => $localizationService,
        ]);
    }

    private function writeVehicleEntityFile(): string
    {
        return $this->writeFile(
            'records/entity/test_ship.xml',
            <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <VehicleDefinition.TEST_SHIP __type="EntityClassDefinition" __ref="ship-uuid" __path="libs/foundry/records/entityclassdefinition/test_ship.xml">
                <Components>
                    <SAttachableComponentParams>
                        <AttachDef Type="Vehicle" SubType="Ship" Size="2" manufacturer="11111111-1111-1111-1111-111111111111">
                            <Localization Name="@vehicle_name" ShortName="@LOC_EMPTY" Description="@LOC_EMPTY" />
                        </AttachDef>
                    </SAttachableComponentParams>
                    <VehicleComponentParams vehicleName="@vehicle_name" vehicleDescription="@vehicle_description" />
                </Components>
                <StaticEntityClassData>
                    <SEntityInsuranceProperties>
                        <displayParams manufacturer="11111111-1111-1111-1111-111111111111" />
                    </SEntityInsuranceProperties>
                </StaticEntityClassData>
            </VehicleDefinition.TEST_SHIP>
            XML
        );
    }

    private function makeMinimalLoadout(): array
    {
        return [[
            'portName' => 'seat_mount',
            'className' => 'SEAT_TEST',
            'entries' => [[
                'portName' => 'BedPort',
                'className' => 'BED_TEST',
                'entries' => [],
                'Item' => [
                    'type' => 'Bed',
                    'stdItem' => [
                        'ClassName' => 'BED_TEST',
                        'UUID' => 'bed-uuid',
                        'Name' => 'Captain Bed',
                        'Manufacturer' => ['Name' => 'Test'],
                        'Type' => 'Bed.Captain',
                        'Grade' => 'A',
                        'Mass' => 10.0,
                        'Ports' => [],
                    ],
                ],
            ]],
            'Item' => [
                'type' => 'Seat',
                'stdItem' => [
                    'ClassName' => 'SEAT_TEST',
                    'UUID' => 'seat-uuid',
                    'Name' => 'Pilot Seat',
                    'Manufacturer' => ['Name' => 'Test'],
                    'Type' => 'Seat.Pilot',
                    'Grade' => 'A',
                    'Mass' => 25.0,
                    'Ports' => [[
                        'PortName' => 'BedPort',
                        'DisplayName' => 'Bed Port',
                        'Types' => ['Bed.Captain'],
                        'Flags' => [],
                        'RequiredTags' => [],
                        'MinSize' => 1,
                        'MaxSize' => 1,
                        'Uneditable' => true,
                    ]],
                ],
            ],
        ]];
    }

    private function makeQuantumLoadout(): array
    {
        return [
            $this->makeLoadoutEntry('hardpoint_quantum_drive', 'QuantumDrive.UNDEFINED', 'QD_TEST', [
                'QuantumDrive' => [
                    'StandardJump' => ['DriveSpeed' => 319_000_000.0, 'SpoolUpTime' => 7.0],
                    'QuantumFuelRequirement' => 0.001,
                ],
            ], [
                $this->makeLoadoutEntry('hardpoint_Jump_Drive', 'JumpDrive.UNDEFINED', 'JD_TEST'),
            ]),
            $this->makeLoadoutEntry('hardpoint_quantum_fuel_tank_front', 'QuantumFuelTank.UNDEFINED', 'QFT_FRONT', [
                'ResourceContainer' => ['Capacity' => ['SCU' => 1.25]],
            ]),
            $this->makeLoadoutEntry('hardpoint_quantum_fuel_tank_rear', 'QuantumFuelTank.UNDEFINED', 'QFT_REAR', [
                'ResourceContainer' => ['Capacity' => ['SCU' => 2.75]],
            ]),
        ];
    }

    private function makeAuroraWeaponLoadout(): array
    {
        return [
            $this->makeLoadoutEntry('hardpoint_weapon_0', 'Turret.GunTurret', 'VariPuck_Aurora', children: [
                $this->makeLoadoutEntry('hardpoint_class_2', 'WeaponGun.Ballistic', 'WPN_Aurora_0'),
            ]),
            $this->makeLoadoutEntry('hardpoint_missile_rack_0', 'MissileLauncher.MissileRack', 'MSLR_Aurora_0', children: [
                $this->makeLoadoutEntry('hardpoint_missile_0', 'Missile.UNDEFINED', 'MSL_Aurora_0_0'),
            ]),
        ];
    }

    private function makeCarrackTurretLoadout(): array
    {
        return [
            $this->makeLoadoutEntry('hardpoint_turret_front', 'TurretBase.MannedTurret', 'TURR_Carrack_front', children: [
                $this->makeLoadoutEntry('turret_left', 'Turret.GunTurret', 'VariPuck_Carrack_front', children: [
                    $this->makeLoadoutEntry('hardpoint_class_2', 'WeaponGun.Ballistic', 'WPN_Carrack_front'),
                ]),
            ]),
            $this->makeLoadoutEntry('hardpoint_turret_back_rear', 'TurretBase.MannedTurret', 'TURR_Carrack_rear', children: [
                $this->makeLoadoutEntry('turret_left', 'Turret.GunTurret', 'VariPuck_Carrack_rear', children: [
                    $this->makeLoadoutEntry('hardpoint_class_2', 'WeaponGun.Energy', 'WPN_Carrack_rear'),
                ]),
            ]),
        ];
    }

    private function makeLoadoutEntry(string $portName, string $type, string $className, array $fields = [], array $children = []): array
    {
        return [
            'portName' => $portName,
            'className' => $className,
            'entries' => $children,
            'Item' => [
                'type' => explode('.', $type)[0],
                'stdItem' => [
                    'ClassName' => $className,
                    'Type' => $type,
                    'Ports' => array_map(static fn (array $child): array => [
                        'PortName' => $child['portName'],
                        'Types' => [$child['Item']['stdItem']['Type']],
                        'Uneditable' => false,
                    ], $children),
                    ...$fields,
                ],
            ],
        ];
    }

    private function findLoadoutPort(array $loadout, string $hardpointName): array
    {
        $port = array_find($loadout, static fn (array $entry): bool => $entry['HardpointName'] === $hardpointName);

        self::assertNotNull($port, "Loadout must contain {$hardpointName}");

        return $port;
    }

    private function assertSystemReferences(array $systems, string $systemKey, array ...$loadoutPorts): void
    {
        $references = $systems[$systemKey]['Ports'];
        $expected = array_column($loadoutPorts, 'HardpointName', 'PortId');
        $actual = array_column($references, 'HardpointName', 'PortId');

        ksort($expected);
        ksort($actual);

        self::assertCount(count($loadoutPorts), $references, "Systems.{$systemKey}.Ports");
        self::assertSame($expected, $actual, "Systems.{$systemKey}.Ports must reference the matching Loadout entries");
    }

    /**
     * Recursively flatten a loadout tree into a flat list of port entries.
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
}
