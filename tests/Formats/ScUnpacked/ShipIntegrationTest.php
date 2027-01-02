<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Formats\ScUnpacked;

use JsonException;
use Octfx\ScDataDumper\DocumentTypes\EntityClassDefinition;
use Octfx\ScDataDumper\DocumentTypes\Vehicle;
use Octfx\ScDataDumper\DocumentTypes\VehicleDefinition;
use Octfx\ScDataDumper\Formats\ScUnpacked\InventoryContainer;
use Octfx\ScDataDumper\Formats\ScUnpacked\Ship;
use Octfx\ScDataDumper\Helper\VehicleWrapper;
use Octfx\ScDataDumper\Services\InventoryContainerService;
use Octfx\ScDataDumper\Services\ItemService;
use Octfx\ScDataDumper\Services\LocalizationService;
use Octfx\ScDataDumper\Services\ManufacturerService;
use Octfx\ScDataDumper\Services\ServiceFactory;
use Octfx\ScDataDumper\Services\Vehicle\LoadoutBuilder;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;
use PHPUnit\Framework\Attributes\TestWith;

final class ShipIntegrationTest extends ScDataTestCase
{
    private const MANUFACTURER_UUID = '11111111-1111-1111-1111-111111111111';

    /**
     * @throws JsonException
     */
    public function test_to_array_uses_manufacturer_fallback_and_exports_nested_loadout_shape(): void
    {
        $manufacturerPath = $this->writeManufacturerFile();
        $this->writeShipTestCacheFiles($manufacturerPath);
        $this->configureServiceFactory();

        $entity = new VehicleDefinition;
        $entity->load($this->writeVehicleEntityFile());

        $vehicle = new Vehicle;
        $vehicle->load($this->writeVehicleImplementationFile());

        $loadout = $this->makeLoadout();
        $loadout[0]['Item']['stdItem']['Ports'][] = [
            'PortName' => 'internal_attachment', 'Types' => ['WeaponGun.Gun'], 'Uneditable' => true,
        ];
        $loadout[0]['entries'][0]['Item']['stdItem']['Ports'][] = [
            'PortName' => 'bed_attachment', 'Types' => ['Item'], 'Uneditable' => false,
        ];
        $ship = new Ship(new VehicleWrapper($vehicle, $entity, $loadout));
        $result = $ship->toArray();

        self::assertSame(self::MANUFACTURER_UUID, $result['Manufacturer']['UUID']);
        self::assertSame('FALL', $result['Manufacturer']['Code']);
        self::assertSame('Fallback Industries', $result['Manufacturer']['Name']);
        self::assertSame("Manufacturer: Fallback Industries\nFocus: Cargo\n\nFast hauler.", $result['Description']);
        self::assertSame(['Manufacturer' => 'Fallback Industries', 'Focus' => 'Cargo'], $result['DescriptionData']);
        self::assertSame('Fast hauler.', $result['DescriptionText']);
        self::assertSame('Combat', $result['Career']);
        self::assertSame('Light Fighter', $result['Role']);

        self::assertSame(100.0, $result['Mass']);
        self::assertSame(35.0, $result['MassLoadout']);
        self::assertSame(135.0, $result['MassTotal']);
        self::assertSame(1, $result['Seating']['CrewStations']);
        self::assertSame(1, $result['Seating']['TotalBeds']);
        self::assertArrayNotHasKey('MedicalBeds', $result['Seating']);

        self::assertSame([], $result['MountingPositions']);
        self::assertArrayHasKey('Loadout', $result);
        self::assertCount(1, $result['Loadout']);

        $seatEntry = $result['Loadout'][0];
        self::assertSame('seat_mount', $seatEntry['HardpointName']);
        self::assertSame('Seat.Pilot', $seatEntry['Type']);
        self::assertTrue($seatEntry['Editable']);
        self::assertFalse($seatEntry['EditableChildren']);
        self::assertArrayHasKey('Loadout', $seatEntry);
        self::assertCount(2, $seatEntry['Loadout']);

        [$bedEntry, $internalAttachment] = $seatEntry['Loadout'];

        self::assertSame('internal_attachment', $internalAttachment['HardpointName']);
        self::assertArrayNotHasKey('Loadout', $internalAttachment);
        self::assertFalse($internalAttachment['Editable']);
        self::assertFalse($internalAttachment['EditableChildren']);

        self::assertSame('BedPort', $bedEntry['HardpointName']);
        self::assertSame('Bed.Captain', $bedEntry['Type']);
        self::assertFalse($bedEntry['Editable']);

        $bedAttachment = $bedEntry['Loadout'][0];

        self::assertSame('bed_attachment', $bedAttachment['HardpointName']);
        self::assertArrayNotHasKey('Loadout', $bedAttachment);
        self::assertTrue($bedAttachment['Editable']);
        self::assertTrue($bedAttachment['EditableChildren']);
        self::assertTrue($bedEntry['EditableChildren']);
    }

    public function test_to_array_exports_editable_immediate_child_for_locked_parent(): void
    {
        $this->writeShipTestCacheFiles($this->writeManufacturerFile());
        $this->configureServiceFactory();

        $entity = new VehicleDefinition;

        $entity->load($this->writeVehicleEntityFile());

        $vehicle = new Vehicle;

        $vehicle->load($this->writeFile('records/vehicles/test_ship_impl.xml', <<<'XML'
            <Vehicle.TEST_SHIP_IMPL>
                <Parts>
                    <Part name="seat_mount">
                        <ItemPort flags="$uneditable"><Types><Type type="Seat" subtypes="Pilot" /></Types></ItemPort>
                    </Part>
                </Parts>
            </Vehicle.TEST_SHIP_IMPL>
            XML));

        $loadout = $this->makeLoadout();
        $loadout[0]['Item']['stdItem']['Ports'][] = [
            'PortName' => 'internal_attachment', 'Types' => ['Item'], 'Uneditable' => false,
        ];

        $seat = new Ship(new VehicleWrapper($vehicle, $entity, $loadout))->toArray()['Loadout'][0];

        self::assertFalse($seat['Editable']);
        self::assertSame([false, true], array_column($seat['Loadout'], 'Editable'));
        self::assertTrue($seat['EditableChildren']);
    }

    /**
     * @throws JsonException
     */
    #[TestWith([false])]
    #[TestWith([true])]
    public function test_to_array_exports_pilot_slaveability_for_gun_and_missile_turrets(bool $repeatHardpoint): void
    {
        $this->writeShipTestCacheFiles($this->writeManufacturerFile());
        $this->configureServiceFactory();

        $entity = new VehicleDefinition;
        $entity->load($this->writeVehicleEntityFile());
        $vehicle = new Vehicle;
        $implementation = <<<'XML'
            <Vehicle.TEST_SHIP_IMPL>
                <Parts>
                    <Part name="hardpoint_seat_driver">
                        <ItemPort>
                            <Types><Type type="Seat"/></Types>
                            <ControllerDef controllableTags="pilotSeat">
                                <UserDef><PriorityGroups>
                                    <PriorityGroup itemType="WeaponController" defaultPriority="no_control">
                                        <tags tag="remote_turret"><Priority value="exclusive_control"/></tags>
                                    </PriorityGroup>
                                </PriorityGroups></UserDef>
                            </ControllerDef>
                        </ItemPort>
                    </Part>
                    <Part name="vacant_gun"><ItemPort><Types><Type type="WeaponGun"/></Types></ItemPort></Part>
                    <Part name="hardpoint_missile_rack_outer"><ItemPort minSize="3" maxSize="3" flags="editable"><Types><Type type="MissileLauncher" subtypes="MissileRack"/><Type type="BombLauncher" subtypes="BombRack"/></Types></ItemPort></Part>
                    <Part name="unused_locked_rack"><ItemPort minSize="5" maxSize="5" flags="$uneditable"><Types><Type type="MissileLauncher" subtypes="MissileRack"/></Types></ItemPort></Part>
                    <Part name="hardpoint_ulility_mount"><ItemPort minSize="1" maxSize="2" flags="$editable"><Types><Type type="TractorBeam"/></Types></ItemPort></Part>
                    <Part name="interdiction"><ItemPort><Types><Type type="QuantumInterdictionGenerator"/></Types></ItemPort></Part>
                    <Part name="weapon_shield"><ItemPort><Types><Type type="Shield"/></Types></ItemPort></Part>
                    <Part name="weapon_locker"><ItemPort><Types><Type type="WeaponPersonal"/></Types></ItemPort></Part>
                    <Part name="gun_turret">
                        <ItemPort>
                            <Types><Type type="Turret"/></Types>
                            <ControllerDef controllableTags="remote_turret"/>
                        </ItemPort>
                    </Part>
                    <Part name="missile_turret">
                        <ItemPort>
                            <Types><Type type="Turret"/></Types>
                            <ControllerDef controllableTags="remote_turret"/>
                        </ItemPort>
                    </Part>
                    <Part name="crew_missile_turret">
                        <ItemPort>
                            <Types><Type type="Turret"/></Types>
                            <ControllerDef controllableTags="crew_turret"/>
                        </ItemPort>
                    </Part>
                </Parts>
            </Vehicle.TEST_SHIP_IMPL>
            XML;

        if ($repeatHardpoint) {
            $implementation = str_replace('</Parts>', '<Part name="gun_turret"><ItemPort><Types><Type type="Turret"/></Types></ItemPort></Part></Parts>', $implementation);
        }
        $vehicle->load($this->writeFile('records/vehicles/test_ship_impl.xml', $implementation));

        $loadout = [];
        $payloadTypes = [
            'gun_turret' => 'WeaponGun.Gun',
            'missile_turret' => 'MissileLauncher.MissileRack',
            'crew_missile_turret' => 'MissileLauncher.MissileRack',
        ];

        foreach ($payloadTypes as $hardpoint => $type) {
            $payload = ['ClassName' => $type, 'Type' => $type];

            if ($hardpoint === 'gun_turret') {
                $payload['Weapon']['Damage'] = ['DpsTotal' => 100];
            }

            $installedItem = ['type' => explode('.', $type)[0], 'stdItem' => $payload];
            $payloadPort = [
                'PortName' => 'payload',
                'Types' => [$type],
                'Uneditable' => false,
                'InstalledItem' => $installedItem,
            ];
            $ports = [$payloadPort];
            $childLoadoutOverrides = [[
                'portName' => 'payload',
                'className' => $type,
                'Item' => $installedItem,
                'entries' => [],
            ]];

            if ($repeatHardpoint && $hardpoint === 'gun_turret') {
                $firstGun = $secondGun = $payloadPort;
                $firstGun['InstalledItem']['stdItem']['ClassName'] = 'first_gun';
                $firstGun['InstalledItem']['stdItem']['Weapon']['Damage']['DpsTotal'] = 60;
                $secondGun['InstalledItem']['stdItem']['ClassName'] = 'second_gun';
                $secondGun['InstalledItem']['stdItem']['Weapon']['Damage']['DpsTotal'] = 40;
                $ports = [$firstGun, $secondGun];
                $childLoadoutOverrides = [];
            }

            $loadout[] = [
                'portName' => $hardpoint,
                'className' => 'remote_'.$hardpoint,
                'Item' => ['type' => 'Turret', 'stdItem' => [
                    'ClassName' => 'remote_'.$hardpoint,
                    'Type' => 'TurretBase.RemoteTurret',
                    'Ports' => $ports,
                ]],
                'entries' => $childLoadoutOverrides,
            ];
        }

        $result = new Ship(new VehicleWrapper($vehicle, $entity, $loadout))->toArray();
        $turrets = array_column($result['RemoteTurrets'], null, 'HardpointName');

        $positions = array_column($result['MountingPositions'], null, 'HardpointName');
        self::assertSame(['vacant_gun', 'hardpoint_missile_rack_outer', 'hardpoint_ulility_mount', 'gun_turret', 'missile_turret', 'crew_missile_turret'], array_keys($positions));
        $ports = array_column($result['Loadout'], null, 'PortId');

        foreach ($positions as $position) {
            $port = $ports[$position['PortId']];
            self::assertSame($port['HardpointName'], $position['HardpointName']);
            self::assertSame($port['MountType'] ?? null, $position['MountType'] ?? null);
            self::assertSame($port['TurretRole'] ?? null, $position['TurretRole'] ?? null);
        }

        foreach (['vacant_gun' => [0, 0], 'hardpoint_missile_rack_outer' => [3, 3], 'hardpoint_ulility_mount' => [1, 2]] as $name => [$min, $max]) {
            $vacancy = $positions[$name];
            self::assertFalse($vacancy['Occupied']);
            self::assertSame([$min, $max], [$vacancy['MinSize'], $vacancy['MaxSize']]);
            self::assertArrayNotHasKey('MountType', $vacancy);
            self::assertSame([], $vacancy['Payload']);
            self::assertContains($vacancy['PortId'], array_column($result['Loadout'], 'PortId'));
        }
        self::assertSame('Turret', $positions['gun_turret']['MountType']);
        self::assertSame('Remote', $positions['gun_turret']['TurretRole']);
        self::assertSame('WeaponGun.Gun', $positions['gun_turret']['Payload'][0]['Type']);
        self::assertArrayNotHasKey('ControlRoutes', $positions['missile_turret']);

        if ($repeatHardpoint) {
            $gunPositions = array_values(array_filter($result['MountingPositions'], static fn ($position) => $position['HardpointName'] === 'gun_turret'));
            self::assertCount(2, $gunPositions);
            self::assertNotSame($gunPositions[0]['PortId'], $gunPositions[1]['PortId']);
            self::assertSame(200.0, $turrets['gun_turret']['DpsTotal']);

            $expectedDps = ['first_gun' => 60.0, 'second_gun' => 40.0];

            foreach ($gunPositions as $position) {
                $parentPort = $ports[$position['PortId']];

                self::assertArrayNotHasKey('_sourcePort', $parentPort);

                $childPorts = array_column($parentPort['Loadout'], null, 'PortId');

                self::assertSame(['payload', 'payload'], array_column($childPorts, 'HardpointName'));
                self::assertSame(array_keys($expectedDps), array_column($childPorts, 'ClassName'));
                self::assertSame(array_keys($childPorts), array_column($position['Payload'], 'PortId'));

                foreach ($position['Payload'] as $payload) {
                    $gun = $childPorts[$payload['PortId']];

                    self::assertArrayNotHasKey('_sourcePort', $gun);
                    self::assertSame($gun['ClassName'], $payload['ClassName']);
                    self::assertSame(['Dps' => $expectedDps[$gun['ClassName']]], $payload['CombatStats']);
                }

                self::assertSame(['Dps' => 100.0], $position['CombatStats']);
                self::assertArrayNotHasKey('LegacyTurret', $position);
            }
        } else {
            self::assertArrayNotHasKey('LegacyTurret', $positions['gun_turret']);
            self::assertSame(['Dps' => 100.0], $positions['gun_turret']['CombatStats']);
            self::assertSame(100.0, $turrets['gun_turret']['DpsTotal']);
        }
        self::assertNull($turrets['missile_turret']['DpsTotal'] ?? null);
        self::assertTrue($turrets['gun_turret']['IsPilotSlaveable']);
        self::assertTrue($turrets['missile_turret']['IsPilotSlaveable'] ?? null);
        self::assertArrayNotHasKey('IsPilotSlaveable', $turrets['crew_missile_turret']);

        $rackIds = [];

        foreach (['missile_turret', 'crew_missile_turret'] as $hardpoint) {
            $rackIds[] = $ports[$positions[$hardpoint]['PortId']]['Loadout'][0]['PortId'];
        }

        $racks = $result['Systems']['MissileRacks'];

        self::assertSame(2, $racks['Summary']['Count']);
        self::assertEqualsCanonicalizing($rackIds, array_column($racks['Ports'], 'PortId'));
    }

    public function test_to_array_indexes_nested_ground_missile_racks_by_loadout_port_id(): void
    {
        $this->writeShipTestCacheFiles($this->writeManufacturerFile());
        $this->configureServiceFactory();

        $entity = new VehicleDefinition;

        $entity->load($this->writeVehicleEntityFile());

        $vehicle = new Vehicle;

        $vehicle->load($this->writeFile('records/vehicles/test_ship_impl.xml', <<<'XML'
            <Vehicle.TEST_SHIP_IMPL>
                <Parts>
                    <Part name="ground_turret"><ItemPort><Types><Type type="TurretBase"/></Types></ItemPort></Part>
                </Parts>
            </Vehicle.TEST_SHIP_IMPL>
            XML));

        $rackType = 'GroundVehicleMissileLauncher.GroundVehicleMissileRack';
        $rackNames = ['rack_s05_left', 'rack_s05_right', 'rack_s07_left', 'rack_s07_right'];
        $rackPorts = [];

        foreach ($rackNames as $index => $name) {
            $rackPorts[] = [
                'PortName' => $name,
                'Types' => [$rackType],
                'InstalledItem' => ['type' => 'GroundVehicleMissileLauncher', 'stdItem' => [
                    'ClassName' => $index < 2 ? 'GMRCK_TEST_S05' : 'GMRCK_TEST_S07',
                    'Type' => $rackType,
                ]],
            ];
        }

        $rackPorts[] = ['PortName' => 'vacant_rack', 'Types' => [$rackType]];
        $loadout = [[
            'portName' => 'ground_turret',
            'className' => 'TEST_GROUND_TURRET',
            'Item' => ['type' => 'TurretBase', 'stdItem' => [
                'ClassName' => 'TEST_GROUND_TURRET',
                'Type' => 'TurretBase.Unmanned',
                'Ports' => $rackPorts,
            ]],
        ]];

        $result = new Ship(new VehicleWrapper($vehicle, $entity, $loadout))->toArray();

        self::assertCount(1, $result['Loadout']);

        $turret = $result['Loadout'][0];

        self::assertSame('ground_turret', $turret['HardpointName']);

        $nestedPorts = array_column($turret['Loadout'], null, 'HardpointName');
        $rackIds = array_map(static fn (string $name) => $nestedPorts[$name]['PortId'], $rackNames);
        $racks = $result['Systems']['MissileRacks'];

        self::assertCount(4, array_unique($rackIds));
        self::assertSame(4, $racks['Summary']['Count'] ?? null);
        self::assertEqualsCanonicalizing($rackIds, array_column($racks['Ports'], 'PortId'));

        $indexedPorts = array_column($racks['Ports'], null, 'PortId');

        foreach ($rackIds as $rackId) {
            self::assertSame($turret['PortId'], $indexedPorts[$rackId]['ParentPortId']);
        }
    }

    #[TestWith(['Unmanned', false])]
    #[TestWith(['MannedTurret', true])]
    public function test_to_array_counts_turret_seats_only_with_a_seat_component(string $turretSubtype, bool $hasSeat): void
    {
        $turretUuid = '33333333-3333-4333-8333-333333333333';
        $seatComponent = $hasSeat ? '<SCItemSeatParams/>' : '';
        $turretPath = $this->writeFile('records/entity/test_turret.xml', <<<XML
            <EntityClassDefinition.TEST_TURRET __ref="{$turretUuid}">
                <Components>
                    <SAttachableComponentParams><AttachDef Type="TurretBase" SubType="{$turretSubtype}"/></SAttachableComponentParams>
                    {$seatComponent}
                </Components>
            </EntityClassDefinition.TEST_TURRET>
            XML);

        $this->writeCacheFiles(
            classToPathMap: ['EntityClassDefinition' => ['TEST_TURRET' => $turretPath]],
            uuidToPathMap: [$turretUuid => $turretPath],
        );

        $this->configureServiceFactory();

        $entity = new VehicleDefinition;

        $entity->load($this->writeVehicleEntityFile());

        $vehicle = new Vehicle;

        $vehicle->load($this->writeVehicleImplementationFile());

        $loadout = [];

        foreach ([
            'seat_mount' => ['TEST_PILOT', 'Seat', 'Pilot'],
            'copilot_mount' => ['TEST_COPILOT', 'Seat', 'CoPilot'],
            'med_bed_mount' => ['Bed_Medical_T3_Test', 'Bed', 'Medical'],
        ] as $hardpoint => [$className, $type, $subType]) {
            $loadout[] = [
                'portName' => $hardpoint,
                'className' => $className,
                'Item' => ['type' => $type, 'stdItem' => ['ClassName' => $className, 'Type' => "{$type}.{$subType}"]],
            ];
        }

        $loadout[] = ['portName' => 'turret_mount', 'classReference' => $turretUuid];

        $result = new Ship(new VehicleWrapper($vehicle, $entity, $loadout))->toArray();
        $expectedSeats = $hasSeat ? ['TEST_PILOT', 'TEST_COPILOT', 'TEST_TURRET'] : ['TEST_PILOT', 'TEST_COPILOT'];

        self::assertSame(count($expectedSeats), $result['Seats']);
        self::assertSame(count($expectedSeats), $result['Seating']['CrewStations']);
        self::assertSame($expectedSeats, array_column($result['Seating']['Seats'], 'ClassName'));
        self::assertSame(1, $result['Seating']['TotalBeds']);
        self::assertSame([['Tier' => 'T3', 'Count' => 1]], $result['Seating']['MedicalBeds']);

        $ports = array_column($result['Loadout'], null, 'HardpointName');

        self::assertSame('TEST_TURRET', $ports['turret_mount']['ClassName']);
        self::assertSame("TurretBase.{$turretSubtype}", $ports['turret_mount']['Type']);
    }

    public function test_to_array_exports_the_resolved_uuid_relay_class_at_the_matching_hardpoint(): void
    {
        $relayUuid = '44444444-4444-4444-8444-444444444444';
        $relayPath = $this->writeFile('records/entity/test_relay.xml', <<<XML
            <EntityClassDefinition.RELAY_1slot_slim __ref="{$relayUuid}">
                <Components>
                    <SAttachableComponentParams><AttachDef Type="Relay"/></SAttachableComponentParams>
                    <SItemPortContainerComponentParams>
                        <Ports><SItemPortDef Name="\$slot_fuse_01"/></Ports>
                    </SItemPortContainerComponentParams>
                </Components>
            </EntityClassDefinition.RELAY_1slot_slim>
            XML);

        $this->writeCacheFiles(
            classToPathMap: ['EntityClassDefinition' => ['RELAY_1slot_slim' => $relayPath]],
            uuidToPathMap: [$relayUuid => $relayPath],
        );

        $this->configureServiceFactory();

        $entity = new VehicleDefinition;

        $entity->load($this->writeFile('records/entity/test_relay_ship.xml', <<<XML
            <VehicleDefinition.TEST_RELAY_SHIP __ref="test-relay-ship">
                <Components>
                    <SAttachableComponentParams><AttachDef Type="Vehicle"><Localization Name="Test Relay Ship" Description="Test relay links."/></AttachDef></SAttachableComponentParams>
                    <SItemPortContainerComponentParams>
                        <InternalHardpointLinks>
                            <SInternalHardpointLink port1="hardpoint_relay_cm_docking" port2="hardpoint_dock"/>
                            <SInternalHardpointLink port1="hardpoint_relay_main" port2="hardpoint_engine"/>
                        </InternalHardpointLinks>
                    </SItemPortContainerComponentParams>
                    <SItemPortLoadoutManualParams>
                        <entries>
                            <SItemPortLoadoutEntryParams itemPortName="hardpoint_relay_cm_docking" entityClassReference="{$relayUuid}"/>
                            <SItemPortLoadoutEntryParams itemPortName="hardpoint_relay_main" entityClassName="RELAY_13slot"/>
                        </entries>
                    </SItemPortLoadoutManualParams>
                </Components>
            </VehicleDefinition.TEST_RELAY_SHIP>
            XML));

        $vehicle = new Vehicle;

        $vehicle->load($this->writeVehicleImplementationFile());

        $loadout = new LoadoutBuilder(ServiceFactory::getItemService(), ServiceFactory::getItemClassifierService())
            ->build($entity->get('Components/SItemPortLoadoutManualParams'));

        $result = new Ship(new VehicleWrapper($vehicle, $entity, $loadout))->toArray();
        $ports = array_column($result['Loadout'], null, 'HardpointName');
        $relays = array_column($result['RelayNetwork']['Relays'], null, 'HardpointName');
        $hardpoint = 'hardpoint_relay_cm_docking';

        self::assertSame($relayUuid, $ports[$hardpoint]['UUID']);
        self::assertSame('RELAY_1slot_slim', $ports[$hardpoint]['ClassName']);
        self::assertSame($ports[$hardpoint]['ClassName'], $relays[$hardpoint]['ClassName'] ?? null);
        self::assertSame(1, $relays[$hardpoint]['FuseSlots']);
        self::assertSame(14, $result['RelayNetwork']['TotalFuses']);
    }

    public function test_to_array_expands_nested_port_defaults_and_overrides_until_a_cycle(): void
    {
        $fallbackUuid = '55555555-5555-4555-8555-555555555555';
        $fallbackSeat = $this->writeFile('records/entity/fallback_seat.xml', <<<XML
            <EntityClassDefinition.FALLBACK_SEAT __ref="{$fallbackUuid}">
                <Components><SAttachableComponentParams><AttachDef Type="Seat" SubType="Pilot"/></SAttachableComponentParams></Components>
            </EntityClassDefinition.FALLBACK_SEAT>
            XML);
        $carrierSeat = $this->writeFile('records/entity/carrier_seat.xml', <<<XML
            <EntityClassDefinition.CARRIER_SEAT __ref="carrier-seat">
                <Components>
                    <SAttachableComponentParams><AttachDef Type="Seat" SubType="Pilot"/></SAttachableComponentParams>
                    <SItemPortContainerComponentParams>
                        <Ports>
                            <SItemPortDef Name="DefaultPort"><defaultItem entityClass="{$fallbackUuid}"/></SItemPortDef>
                            <SItemPortDef Name="LoopPort"><defaultItem entityClass="{$fallbackUuid}"/></SItemPortDef>
                            <SItemPortDef Name="BlankPort"><defaultItem entityClass="{$fallbackUuid}"/></SItemPortDef>
                        </Ports>
                    </SItemPortContainerComponentParams>
                    <SEntityComponentDefaultLoadoutParams>
                        <loadout><SItemPortLoadoutManualParams><entries>
                            <SItemPortLoadoutEntryParams itemPortName="LoopPort" entityClassName="FALLBACK_SEAT"/>
                        </entries></SItemPortLoadoutManualParams></loadout>
                    </SEntityComponentDefaultLoadoutParams>
                </Components>
            </EntityClassDefinition.CARRIER_SEAT>
            XML);
        $rootSeat = $this->writeFile('records/entity/root_seat.xml', <<<'XML'
            <EntityClassDefinition.ROOT_SEAT __ref="root-seat">
                <Components>
                    <SAttachableComponentParams><AttachDef Type="Seat" SubType="Pilot"/></SAttachableComponentParams>
                    <SItemPortContainerComponentParams>
                        <Ports><SItemPortDef Name="CarrierPort"/></Ports>
                    </SItemPortContainerComponentParams>
                    <SEntityComponentDefaultLoadoutParams>
                        <loadout><SItemPortLoadoutManualParams><entries>
                            <SItemPortLoadoutEntryParams itemPortName="CarrierPort" entityClassName="CARRIER_SEAT">
                                <loadout><SItemPortLoadoutManualParams><entries>
                                    <SItemPortLoadoutEntryParams itemPortName="loopport" entityClassName="ROOT_SEAT"/>
                                    <SItemPortLoadoutEntryParams itemPortName="BlankPort" entityClassName=""/>
                                </entries></SItemPortLoadoutManualParams></loadout>
                            </SItemPortLoadoutEntryParams>
                        </entries></SItemPortLoadoutManualParams></loadout>
                    </SEntityComponentDefaultLoadoutParams>
                </Components>
            </EntityClassDefinition.ROOT_SEAT>
            XML);

        $this->writeCacheFiles(
            classToPathMap: ['EntityClassDefinition' => [
                'ROOT_SEAT' => $rootSeat,
                'CARRIER_SEAT' => $carrierSeat,
                'FALLBACK_SEAT' => $fallbackSeat,
            ]],
            uuidToPathMap: [$fallbackUuid => $fallbackSeat],
        );

        $this->initializeMinimalItemServices();

        $entityPath = $this->writeFile('records/entity/test_loadout_ship.xml', <<<'XML'
            <VehicleDefinition.TEST_LOADOUT_SHIP __ref="test-loadout-ship">
                <Components>
                    <SAttachableComponentParams><AttachDef Type="Vehicle"><Localization Name="Test Loadout Ship" Description="Test nested loadout."/></AttachDef></SAttachableComponentParams>
                    <VehicleComponentParams vehicleDefinition="test_loadout_ship.xml"/>
                    <SEntityComponentDefaultLoadoutParams>
                        <loadout><SItemPortLoadoutManualParams><entries>
                            <SItemPortLoadoutEntryParams itemPortName="seat_mount" entityClassName="ROOT_SEAT"/>
                        </entries></SItemPortLoadoutManualParams></loadout>
                    </SEntityComponentDefaultLoadoutParams>
                </Components>
            </VehicleDefinition.TEST_LOADOUT_SHIP>
            XML);

        $this->writeFile('Data/Scripts/Entities/Vehicles/Implementations/Xml/test_loadout_ship.xml', <<<'XML'
            <Vehicle.TEST_LOADOUT_SHIP_IMPL>
                <Parts><Part name="seat_mount"><ItemPort><Types><Type type="Seat" subtypes="Pilot"/></Types></ItemPort></Part></Parts>
            </Vehicle.TEST_LOADOUT_SHIP_IMPL>
            XML);

        $vehicle = ServiceFactory::getVehicleService()->load($entityPath);

        self::assertNotNull($vehicle);

        $result = new Ship($vehicle)->toArray();
        $rootPorts = array_column($result['Loadout'], null, 'HardpointName');
        $seatPorts = array_column($rootPorts['seat_mount']['Loadout'], null, 'HardpointName');
        $carrier = $seatPorts['CarrierPort'];
        $ports = array_column($carrier['Loadout'], null, 'HardpointName');

        self::assertSame('CARRIER_SEAT', $carrier['ClassName']);
        self::assertSame($fallbackUuid, $ports['DefaultPort']['UUID']);
        self::assertArrayNotHasKey('ClassName', $ports['BlankPort']);
        self::assertSame('ROOT_SEAT', $ports['LoopPort']['ClassName']);
        self::assertSame(['CarrierPort'], array_column($ports['LoopPort']['Loadout'], 'HardpointName'));
        self::assertArrayNotHasKey('ClassName', $ports['LoopPort']['Loadout'][0]);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_to_array_resolves_each_nested_item_from_its_own_reference_and_name(bool $reverse): void
    {
        $leftUuid = '11111111-1111-4111-8111-111111111111';
        $rightUuid = '22222222-2222-4222-8222-222222222222';
        $missingUuid = '33333333-3333-4333-8333-333333333333';
        $propUuid = '44444444-4444-4444-8444-444444444444';
        $itemPaths = [];

        foreach (['LEFT_SEAT' => $leftUuid, 'RIGHT_SEAT' => $rightUuid] as $className => $uuid) {
            $itemPaths[$className] = $this->writeFile("records/entity/{$className}.xml", <<<XML
                <EntityClassDefinition.{$className} __ref="{$uuid}">
                    <Components><SAttachableComponentParams><AttachDef Type="Seat" SubType="Pilot"/></SAttachableComponentParams></Components>
                </EntityClassDefinition.{$className}>
                XML);
        }

        $prop = $this->writeFile('records/entity/screen_prop.xml', <<<XML
            <EntityClassDefinition.SCREEN_PROP __ref="{$propUuid}"><Components/></EntityClassDefinition.SCREEN_PROP>
            XML);
        $loadout = [
            'LeftPort' => [$missingUuid, 'LEFT_SEAT'],
            'RightPort' => [$missingUuid, 'RIGHT_SEAT'],
            'ReferencePort' => [$leftUuid, 'RIGHT_SEAT'],
            'LegacyPort' => ['RIGHT_SEAT', ''],
            'MissingNamePort' => ['RIGHT_SEAT', 'MISSING_SEAT'],
            'NullReferencePort' => ['00000000-0000-0000-0000-000000000000', 'LEFT_SEAT'],
            'PropPort' => [$propUuid, 'LEFT_SEAT'],
        ];

        if ($reverse) {
            $loadout = array_reverse($loadout, true);
        }

        $entries = '';
        $ports = '';

        foreach ($loadout as $portName => [$reference, $className]) {
            $ports .= "<SItemPortDef Name=\"{$portName}\"/>";
            $entries .= "<SItemPortLoadoutEntryParams itemPortName=\"{$portName}\" entityClassReference=\"{$reference}\" entityClassName=\"{$className}\"/>";
        }

        $itemPaths['PARENT_SEAT'] = $this->writeFile('records/entity/parent_seat.xml', <<<XML
            <EntityClassDefinition.PARENT_SEAT __ref="parent-seat">
                <Components>
                    <SAttachableComponentParams><AttachDef Type="Seat" SubType="Pilot"/></SAttachableComponentParams>
                    <SItemPortContainerComponentParams><Ports>{$ports}</Ports></SItemPortContainerComponentParams>
                </Components>
            </EntityClassDefinition.PARENT_SEAT>
            XML);

        $this->writeCacheFiles(
            classToPathMap: ['EntityClassDefinition' => $itemPaths],
            uuidToPathMap: [$leftUuid => $itemPaths['LEFT_SEAT'], $propUuid => $prop],
        );

        $this->initializeMinimalItemServices();

        $entityPath = $this->writeFile('records/entity/test_fallback_ship.xml', <<<XML
            <VehicleDefinition.TEST_FALLBACK_SHIP __ref="test-fallback-ship">
                <Components>
                    <SAttachableComponentParams><AttachDef Type="Vehicle"><Localization Name="Test Fallback Ship" Description="Test nested fallbacks."/></AttachDef></SAttachableComponentParams>
                    <VehicleComponentParams vehicleDefinition="test_fallback_ship.xml"/>
                    <SEntityComponentDefaultLoadoutParams>
                        <loadout><SItemPortLoadoutManualParams><entries>
                            <SItemPortLoadoutEntryParams itemPortName="seat_mount" entityClassName="PARENT_SEAT">
                                <loadout><SItemPortLoadoutManualParams><entries>{$entries}</entries></SItemPortLoadoutManualParams></loadout>
                            </SItemPortLoadoutEntryParams>
                        </entries></SItemPortLoadoutManualParams></loadout>
                    </SEntityComponentDefaultLoadoutParams>
                </Components>
            </VehicleDefinition.TEST_FALLBACK_SHIP>
            XML);

        $this->writeFile('Data/Scripts/Entities/Vehicles/Implementations/Xml/test_fallback_ship.xml', <<<'XML'
            <Vehicle.TEST_FALLBACK_SHIP_IMPL>
                <Parts><Part name="seat_mount"><ItemPort><Types><Type type="Seat" subtypes="Pilot"/></Types></ItemPort></Part></Parts>
            </Vehicle.TEST_FALLBACK_SHIP_IMPL>
            XML);

        $vehicle = ServiceFactory::getVehicleService()->load($entityPath);

        self::assertNotNull($vehicle);

        $rootPorts = array_column(new Ship($vehicle)->toArray()['Loadout'], null, 'HardpointName');
        $nestedPorts = array_column($rootPorts['seat_mount']['Loadout'], null, 'HardpointName');

        $expected = [
            'LeftPort' => ['LEFT_SEAT', $leftUuid],
            'RightPort' => ['RIGHT_SEAT', $rightUuid],
            'ReferencePort' => ['LEFT_SEAT', $leftUuid],
            'LegacyPort' => ['RIGHT_SEAT', $rightUuid],
            'NullReferencePort' => ['LEFT_SEAT', $leftUuid],
        ];

        self::assertSame(array_keys($loadout), array_keys($nestedPorts));

        foreach ($expected as $portName => $item) {
            self::assertSame($item, [$nestedPorts[$portName]['ClassName'], $nestedPorts[$portName]['UUID']], $portName);
        }

        self::assertArrayNotHasKey('ClassName', $nestedPorts['MissingNamePort']);
        self::assertArrayNotHasKey('ClassName', $nestedPorts['PropPort']);
    }

    public function test_to_array_strips_trailing_newline_from_localized_vehicle_name(): void
    {
        $manufacturerPath = $this->writeManufacturerFile();
        $this->writeShipTestCacheFiles($manufacturerPath);
        $this->configureServiceFactory();

        $entity = new VehicleDefinition;
        $entity->load($this->writeVehicleEntityFile());

        $vehicle = new Vehicle;
        $vehicle->load($this->writeVehicleImplementationFile());

        $ship = new Ship(new VehicleWrapper($vehicle, $entity, $this->makeLoadout()));
        $result = $ship->toArray();

        self::assertSame('Argo CSV-SM', $result['Name']);
    }

    /**
     * @throws JsonException
     */
    public function test_to_array_keeps_shield_system_summary_in_parity_with_top_level_shields_total(): void
    {
        $manufacturerPath = $this->writeManufacturerFile();
        $this->writeShipTestCacheFiles($manufacturerPath);
        $this->configureServiceFactory();

        $entity = new VehicleDefinition;
        $entity->load($this->writeVehicleEntityFileWithShieldPool());

        $vehicle = new Vehicle;
        $vehicle->load($this->writeShieldVehicleImplementationFile());

        $ship = new Ship(new VehicleWrapper($vehicle, $entity, $this->makeShieldLoadout()));
        $result = $ship->toArray();

        self::assertSame(
            $result['ShieldsTotal']['Resistance'],
            $result['Systems']['Shields']['Summary']['Resistance'],
        );
        self::assertSame(
            $result['ShieldsTotal']['Absorption'],
            $result['Systems']['Shields']['Summary']['Absorption'],
        );
    }

    /**
     * @throws JsonException
     */
    public function test_to_array_uses_attachdef_localization_for_actor_vehicles_without_vehicle_component_params(): void
    {
        $this->useWikiManufacturers(['BANU' => 'Banu Souli']);

        $manufacturerPath = $this->writeManufacturerFile();
        $this->writeBanuManufacturerFile();
        $this->writeShipTestCacheFiles($manufacturerPath, extraManufacturers: [
            '22222222-2222-2222-2222-222222222222' => [
                'class' => 'BANU',
                'path' => $this->tempDir.DIRECTORY_SEPARATOR.'records'.DIRECTORY_SEPARATOR.'scitemmanufacturer'.DIRECTORY_SEPARATOR.'banu.xml',
            ],
        ]);
        $this->configureServiceFactory();

        $entity = new VehicleDefinition;
        $entity->load($this->writeActorVehicleEntityFile());

        $vehicle = new Vehicle;
        $vehicle->load($this->writeVehicleImplementationFile());

        $ship = new Ship(new VehicleWrapper($vehicle, $entity, $this->makeLoadout()));
        $result = $ship->toArray();

        self::assertSame('Argo ATLS IKTI', $result['Name']);
        self::assertSame(
            "Manufacturer: Banu\nFocus: Combat\n\nHandcrafted by Wikelo.",
            $result['Description']
        );
        self::assertSame(['Manufacturer' => 'Banu', 'Focus' => 'Combat'], $result['DescriptionData']);
        self::assertSame('Handcrafted by Wikelo.', $result['DescriptionText']);
        self::assertSame('22222222-2222-2222-2222-222222222222', $result['Manufacturer']['UUID']);
        self::assertSame('BANU', $result['Manufacturer']['Code']);
        self::assertSame('Banu Souli', $result['Manufacturer']['Name']);
        self::assertSame('', $result['Career']);
        self::assertSame('', $result['Role']);
    }

    /**
     * @throws JsonException
     */
    public function test_to_array_applies_wiki_manufacturer_code_to_fix_variant_name(): void
    {
        $this->useWikiManufacturers(['BANU' => 'Banu Souli']);

        $manufacturerPath = $this->writeBanuManufacturerFile();
        $this->writeShipTestCacheFiles($manufacturerPath, extraManufacturers: [
            '22222222-2222-2222-2222-222222222222' => [
                'class' => 'BANU',
                'path' => $this->tempDir.DIRECTORY_SEPARATOR.'records'.DIRECTORY_SEPARATOR.'scitemmanufacturer'.DIRECTORY_SEPARATOR.'banu.xml',
            ],
        ]);
        $this->configureServiceFactory();

        $entity = new VehicleDefinition;
        $entity->load($this->writeCuratedBanuVehicleEntityFile());

        $vehicle = new Vehicle;
        $vehicle->load($this->writeVehicleImplementationFile());

        $ship = new Ship(new VehicleWrapper($vehicle, $entity, $this->makeLoadout()));
        $result = $ship->toArray();

        self::assertSame('BANU', $result['Manufacturer']['Code']);
        self::assertSame('Banu Souli', $result['Manufacturer']['Name']);
    }

    /**
     * @throws JsonException
     */
    public function test_to_array_uses_resolved_cargo_grid_container_capacity_when_loadout_items_only_have_container_refs(): void
    {
        $manufacturerPath = $this->writeManufacturerFile();
        $containerPath = $this->writeInventoryContainerFile();
        $this->writeShipTestCacheFiles($manufacturerPath, $containerPath);
        $this->configureServiceFactory();

        $entity = new VehicleDefinition;
        $entity->load($this->writeVehicleEntityFile());

        $vehicle = new Vehicle;
        $vehicle->load($this->writeVehicleImplementationFile());

        $ship = new Ship(new VehicleWrapper($vehicle, $entity, $this->makeCargoGridLoadout()));
        $result = $ship->toArray();

        self::assertSame(18.0, $result['Cargo']);
        self::assertCount(1, $result['CargoGrids']);
        self::assertSame(18.0, $result['CargoGrids'][0]['SCU']);
    }

    #[TestWith([['x' => 1.25, 'y' => 1.25, 'z' => 1.25], true, ['X' => 2.5, 'Y' => 10, 'Z' => 2.5], 32])]
    #[TestWith([['x' => 2.5, 'y' => 7.5, 'z' => 2.5], true, ['X' => 2.5, 'Y' => 7.5, 'Z' => 2.5], 24])]
    #[TestWith([['x' => 1.25, 'y' => 1.25, 'z' => 1.25], false, ['X' => 1.25, 'Y' => 1.25, 'Z' => 1.25], 1])]
    public function test_ship_and_grid_item_export_the_same_cargo_grid_limits(
        array $gameMaximum,
        bool $hasRule,
        array $effectiveMaximum,
        int $maxScuBox,
    ): void {
        $uuid = '54e1e16b-4c06-43d5-b957-8ccd42d3c851';
        $gridPath = $this->writeInventoryContainerFile(
            reference: $uuid,
            dimensions: ['x' => 5.0, 'y' => 22.5, 'z' => 2.5],
            maxSize: $gameMaximum,
        );

        if ($hasRule) {
            $this->writeFile('wiki_cargo_grids.json', json_encode([
                $uuid => [
                    'expected_max_size' => ['x' => 1.25, 'y' => 1.25, 'z' => 1.25],
                    'override_max_size' => ['x' => 2.5, 'y' => 10, 'z' => 2.5],
                ],
            ], JSON_THROW_ON_ERROR));
        }

        $this->writeCacheFilesWithInventoryContainers($this->writeManufacturerFile(), [
            'TEST_CARGO_GRID' => ['uuid' => $uuid, 'path' => $gridPath],
        ]);

        $this->configureServiceFactory();

        $entity = new VehicleDefinition;

        $entity->load($this->writeVehicleEntityFile());

        $vehicle = new Vehicle;

        $vehicle->load($this->writeVehicleImplementationFile());

        $item = new EntityClassDefinition;

        $item->load($this->writeFile('records/entity/grid_item.xml', <<<XML
            <EntityClassDefinition.GRID_ITEM __ref="grid-item-uuid">
                <Components>
                    <SCItemInventoryContainerComponentParams containerParams="{$uuid}" />
                </Components>
            </EntityClassDefinition.GRID_ITEM>
            XML));

        $loadout = $this->makeCargoGridLoadout($uuid);
        $loadout[] = ['portName' => 'hardpoint_cargogrid_second'] + $loadout[0];
        $ship = new Ship(new VehicleWrapper($vehicle, $entity, $loadout))->toArray();
        $itemGrid = new InventoryContainer($item)->toArray();

        self::assertSame(288.0, $ship['Cargo']);
        self::assertCount(2, $ship['CargoGrids']);

        foreach ([...$ship['CargoGrids'], $itemGrid, $ship['CargoSizeLimits']] as $limits) {
            self::assertEquals($effectiveMaximum, $limits['MaxSize']);
            self::assertSame($maxScuBox, $limits['MaxScuBox']);
            self::assertSame(1, $limits['MinScuBox']);
        }

        self::assertSame($gameMaximum, $item->getInventoryContainer()?->getMaxPermittedItemSize());
    }

    /**
     * @throws JsonException
     */
    public function test_to_array_prefers_loadout_inline_cargo_capacity_over_vehicle_inventory_fallback(): void
    {
        $manufacturerPath = $this->writeManufacturerFile();
        $vehicleInventoryPath = $this->writeInventoryContainerFile(
            fileName: 'ship_inventory.xml',
            className: 'TEST_SHIP_INVENTORY',
            reference: 'ship-inventory-container-uuid',
            dimensions: ['x' => 3.125, 'y' => 2.5, 'z' => 2.0]
        );
        $this->writeCacheFilesWithInventoryContainers($manufacturerPath, [
            'TEST_SHIP_INVENTORY' => [
                'uuid' => 'ship-inventory-container-uuid',
                'path' => $vehicleInventoryPath,
            ],
        ]);
        $this->configureServiceFactory();

        $entity = new VehicleDefinition;
        $entity->load($this->writeVehicleEntityFile('ship-inventory-container-uuid'));

        $vehicle = new Vehicle;
        $vehicle->load($this->writeVehicleImplementationFile());

        $ship = new Ship(new VehicleWrapper($vehicle, $entity, $this->makeInlineCargoGridLoadout()));
        $result = $ship->toArray();

        self::assertSame(224.0, $result['Cargo']);
        self::assertCount(1, $result['CargoGrids']);
        self::assertSame(224.0, $result['CargoGrids'][0]['SCU']);
    }

    /**
     * @throws JsonException
     */
    public function test_to_array_prefers_resolved_template_named_cargo_grids_over_vehicle_inventory_fallback(): void
    {
        $manufacturerPath = $this->writeManufacturerFile();
        $cargoGridPath = $this->writeInventoryContainerFile(
            fileName: 'cargo_grid_template.xml',
            className: 'TEST_CARGO_GRID_TEMPLATE',
            reference: 'cargo-grid-template-uuid',
            dimensions: ['x' => 2.5, 'y' => 20.0, 'z' => 2.5]
        );
        $vehicleInventoryPath = $this->writeInventoryContainerFile(
            fileName: 'ship_inventory.xml',
            className: 'TEST_SHIP_INVENTORY',
            reference: 'ship-inventory-container-uuid',
            dimensions: ['x' => 3.125, 'y' => 2.5, 'z' => 2.0]
        );
        $this->writeCacheFilesWithInventoryContainers($manufacturerPath, [
            'TEST_CARGO_GRID_TEMPLATE' => [
                'uuid' => 'cargo-grid-template-uuid',
                'path' => $cargoGridPath,
            ],
            'TEST_SHIP_INVENTORY' => [
                'uuid' => 'ship-inventory-container-uuid',
                'path' => $vehicleInventoryPath,
            ],
        ]);
        $this->configureServiceFactory();

        $entity = new VehicleDefinition;
        $entity->load($this->writeVehicleEntityFile('ship-inventory-container-uuid'));

        $vehicle = new Vehicle;
        $vehicle->load($this->writeVehicleImplementationFile());

        $loadout = [
            [
                'portName' => 'hardpoint_cargogrid_left',
                'className' => 'REAL_CARGO_GRID_LEFT',
                'entries' => [],
                'ItemRaw' => [
                    'className' => 'REAL_CARGO_GRID_LEFT',
                    'Components' => [
                        'SAttachableComponentParams' => [
                            'AttachDef' => [
                                'Type' => 'CargoGrid',
                            ],
                        ],
                        'SCItemInventoryContainerComponentParams' => [
                            'containerParams' => 'cargo-grid-template-uuid',
                        ],
                    ],
                ],
            ],
            [
                'portName' => 'hardpoint_cargogrid_right',
                'className' => 'REAL_CARGO_GRID_RIGHT',
                'entries' => [],
                'ItemRaw' => [
                    'className' => 'REAL_CARGO_GRID_RIGHT',
                    'Components' => [
                        'SAttachableComponentParams' => [
                            'AttachDef' => [
                                'Type' => 'CargoGrid',
                            ],
                        ],
                        'SCItemInventoryContainerComponentParams' => [
                            'containerParams' => 'cargo-grid-template-uuid',
                        ],
                    ],
                ],
            ],
        ];

        $ship = new Ship(new VehicleWrapper($vehicle, $entity, $loadout));
        $result = $ship->toArray();

        self::assertSame(128.0, $result['Cargo']);
        self::assertCount(2, $result['CargoGrids']);
        self::assertSame('TEST_CARGO_GRID_TEMPLATE', $result['CargoGrids'][0]['Class']);
        self::assertSame(64.0, $result['CargoGrids'][0]['SCU']);
    }

    public function test_to_array_exports_vehicle_level_port_tags(): void
    {
        $manufacturerPath = $this->writeManufacturerFile();
        $this->writeShipTestCacheFiles($manufacturerPath);
        $this->configureServiceFactory();

        $entity = new VehicleDefinition;
        $entity->load($this->writeVehicleEntityFile());

        $vehicle = new Vehicle;
        $vehicle->load($this->writeVehicleImplementationFileWithPortTags('AEGS_Avenger_Base'));

        $ship = new Ship(new VehicleWrapper($vehicle, $entity, $this->makeLoadout()));
        $result = $ship->toArray();

        self::assertArrayHasKey('PortTags', $result);
        self::assertSame(['AEGS_Avenger_Base'], $result['PortTags']);
    }

    public function test_to_array_exports_empty_port_tags_when_vehicle_has_none(): void
    {
        $manufacturerPath = $this->writeManufacturerFile();
        $this->writeShipTestCacheFiles($manufacturerPath);
        $this->configureServiceFactory();

        $entity = new VehicleDefinition;
        $entity->load($this->writeVehicleEntityFile());

        $vehicle = new Vehicle;
        $vehicle->load($this->writeVehicleImplementationFile());

        $ship = new Ship(new VehicleWrapper($vehicle, $entity, $this->makeLoadout()));
        $result = $ship->toArray();

        self::assertArrayHasKey('PortTags', $result);
        self::assertSame([], $result['PortTags']);
    }

    public function test_to_array_exports_multiple_space_separated_port_tags(): void
    {
        $manufacturerPath = $this->writeManufacturerFile();
        $this->writeShipTestCacheFiles($manufacturerPath);
        $this->configureServiceFactory();

        $entity = new VehicleDefinition;
        $entity->load($this->writeVehicleEntityFile());

        $vehicle = new Vehicle;
        $vehicle->load($this->writeVehicleImplementationFileWithPortTags('ANVL_Hurricane DRAK_Cutlass_Base ANVL_Gladiator'));

        $ship = new Ship(new VehicleWrapper($vehicle, $entity, $this->makeLoadout()));
        $result = $ship->toArray();

        self::assertArrayHasKey('PortTags', $result);
        self::assertSame(['ANVL_Hurricane', 'DRAK_Cutlass_Base', 'ANVL_Gladiator'], $result['PortTags']);
    }

    private function configureServiceFactory(): void
    {
        $this->writeLocalizationFile();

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

    private function writeManufacturerFile(): string
    {
        return $this->writeFallbackManufacturerFile();
    }

    private function writeBanuManufacturerFile(): string
    {
        return $this->writeFallbackManufacturerFile(
            code: 'BANU',
            uuid: '22222222-2222-2222-2222-222222222222',
            className: 'BANU',
            fileName: 'banu.xml',
            nameKey: '@manufacturer_name_banu',
        );
    }

    private function writeVehicleEntityFile(?string $inventoryContainerRef = null): string
    {
        $inventoryContainerAttribute = $inventoryContainerRef !== null
            ? sprintf(' inventoryContainerParams="%s"', $inventoryContainerRef)
            : '';

        return $this->writeFile(
            'records/entity/test_ship.xml',
            <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <VehicleDefinition.TEST_SHIP __type="EntityClassDefinition" __ref="ship-uuid" __path="libs/foundry/records/entityclassdefinition/test_ship.xml">
                <Components>
                    <SAttachableComponentParams>
                        <AttachDef Type="Vehicle" SubType="Ship" Size="2" manufacturer="00000000-0000-0000-0000-000000000000">
                            <Localization Name="@vehicle_name" ShortName="@LOC_EMPTY" Description="@LOC_EMPTY" />
                        </AttachDef>
                    </SAttachableComponentParams>
                    <VehicleComponentParams vehicleName="@vehicle_name" vehicleDescription="@vehicle_description" vehicleCareer="@vehicle_career" vehicleRole="@vehicle_role"{$inventoryContainerAttribute} />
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

    private function writeVehicleEntityFileWithShieldPool(int $maxShieldCount = 1): string
    {
        return $this->writeFile(
            'records/entity/test_ship.xml',
            <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <VehicleDefinition.TEST_SHIP __type="EntityClassDefinition" __ref="ship-uuid" __path="libs/foundry/records/entityclassdefinition/test_ship.xml">
                <Components>
                    <SAttachableComponentParams>
                        <AttachDef Type="Vehicle" SubType="Ship" Size="2" manufacturer="00000000-0000-0000-0000-000000000000">
                            <Localization Name="@vehicle_name" ShortName="@LOC_EMPTY" Description="@LOC_EMPTY" />
                        </AttachDef>
                    </SAttachableComponentParams>
                    <VehicleComponentParams vehicleName="@vehicle_name" vehicleDescription="@vehicle_description" vehicleCareer="@vehicle_career" vehicleRole="@vehicle_role" />
                    <SItemPortContainerComponentParams>
                        <resourceNetworkPowerPools>
                            <itemPools>
                                <Pool itemType="Shield" maxItemCount="{$maxShieldCount}" />
                            </itemPools>
                        </resourceNetworkPowerPools>
                    </SItemPortContainerComponentParams>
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

    private function writeActorVehicleEntityFile(): string
    {
        return $this->writeFile(
            'records/entity/actor_ship.xml',
            <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <VehicleDefinition.ACTOR_SHIP __type="EntityClassDefinition" __ref="actor-ship-uuid" __path="libs/foundry/records/entityclassdefinition/actor_ship.xml">
                <Components>
                    <SAttachableComponentParams>
                        <AttachDef Type="NOITEM_Vehicle" SubType="Vehicle_PowerSuit" Size="1" Grade="1" Manufacturer="22222222-2222-2222-2222-222222222222">
                            <Localization Name="@actor_vehicle_name" ShortName="@LOC_EMPTY" Description="@actor_vehicle_description" />
                        </AttachDef>
                    </SAttachableComponentParams>
                </Components>
                <StaticEntityClassData>
                    <SEntityInsuranceProperties>
                        <displayParams name="@actor_vehicle_name" manufacturer="11111111-1111-1111-1111-111111111111" />
                    </SEntityInsuranceProperties>
                </StaticEntityClassData>
            </VehicleDefinition.ACTOR_SHIP>
            XML
        );
    }

    private function writeCuratedBanuVehicleEntityFile(): string
    {
        return $this->writeFile(
            'records/entity/curated_banu_ship.xml',
            <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <VehicleDefinition.CURATED_BANU_SHIP __type="EntityClassDefinition" __ref="4a7a4b9d-ae3c-4375-af63-4100f831f43c" __path="libs/foundry/records/entityclassdefinition/curated_banu_ship.xml">
                <Components>
                    <SAttachableComponentParams>
                        <AttachDef Type="Vehicle" SubType="Ship" Size="2" Grade="1" Manufacturer="22222222-2222-2222-2222-222222222222">
                            <Localization Name="@vehicle_name" ShortName="@LOC_EMPTY" Description="@LOC_EMPTY" />
                        </AttachDef>
                    </SAttachableComponentParams>
                    <VehicleComponentParams vehicleName="@vehicle_name" vehicleDescription="@LOC_EMPTY" vehicleCareer="@LOC_EMPTY" vehicleRole="@LOC_EMPTY" />
                </Components>
                <StaticEntityClassData>
                    <SEntityInsuranceProperties>
                        <displayParams manufacturer="22222222-2222-2222-2222-222222222222" />
                    </SEntityInsuranceProperties>
                </StaticEntityClassData>
            </VehicleDefinition.CURATED_BANU_SHIP>
            XML
        );
    }

    private function writeVehicleImplementationFile(): string
    {
        return $this->writeStandardVehicleImplementationFile();
    }

    private function writeShieldVehicleImplementationFile(): string
    {
        return $this->writeFile(
            'records/vehicles/test_ship_impl.xml',
            <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <Vehicle.TEST_SHIP_IMPL>
                <Parts>
                    <Part name="shield_mount" mass="100" damageMax="500">
                        <ItemPort maxSize="2" minSize="1">
                            <Types>
                                <Type type="Shield" />
                            </Types>
                        </ItemPort>
                    </Part>
                </Parts>
            </Vehicle.TEST_SHIP_IMPL>
            XML
        );
    }

    private function writeVehicleImplementationFileWithPortTags(string $portTags): string
    {
        return $this->writeFile(
            'records/vehicles/test_ship_impl.xml',
            <<<XML
            <?xml version="1.0" encoding="UTF-8"?>
            <Vehicle.TEST_SHIP_IMPL itemPortTags="{$portTags}">
                <Parts>
                    <Part name="seat_mount" mass="100" damageMax="500">
                        <ItemPort maxSize="1" minSize="1">
                            <Types>
                                <Type type="Seat" subtypes="Pilot" />
                            </Types>
                        </ItemPort>
                    </Part>
                </Parts>
            </Vehicle.TEST_SHIP_IMPL>
            XML
        );
    }

    private function writeInventoryContainerFile(
        string $fileName = 'cargo_grid.xml',
        string $className = 'TEST_CARGO_GRID',
        string $reference = 'cargo-grid-container-uuid',
        array $dimensions = ['x' => 3.75, 'y' => 2.5, 'z' => 3.75],
        array $maxSize = ['x' => 2.5, 'y' => 2.5, 'z' => 2.5],
    ): string {
        $normalizedPath = sprintf('libs/foundry/records/inventorycontainers/%s', $fileName);

        return $this->writeFile(
            "records/inventorycontainers/{$fileName}",
            <<<XML
            <InventoryContainer.{$className} __type="InventoryContainer" __ref="{$reference}" __path="{$normalizedPath}">
                <interiorDimensions x="{$dimensions['x']}" y="{$dimensions['y']}" z="{$dimensions['z']}" />
                <inventoryType>
                    <InventoryOpenContainerType isExternalContainer="0">
                        <minPermittedItemSize x="1.25" y="1.25" z="1.25" />
                        <maxPermittedItemSize x="{$maxSize['x']}" y="{$maxSize['y']}" z="{$maxSize['z']}" />
                    </InventoryOpenContainerType>
                </inventoryType>
            </InventoryContainer.{$className}>
            XML
        );
    }

    private function writeLocalizationFile(): void
    {
        $this->writeFile(
            'Data/Localization/english/global.ini',
            "manufacturer_name=Fallback Industries\nmanufacturer_name_banu=Banu\nvehicle_name=Argo CSV-SM\\n\nvehicle_description=Manufacturer: Fallback Industries\\nFocus: Cargo\\n\\nFast hauler.\nvehicle_career=Combat\nvehicle_role=Light Fighter\nactor_vehicle_name=Argo ATLS IKTI\nactor_vehicle_description=Manufacturer: Banu\\nFocus: Combat\\n\\nHandcrafted by Wikelo.\nLOC_EMPTY="
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function makeLoadout(): array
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
                        'Manufacturer' => ['Name' => 'Fallback Industries'],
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
                    'Manufacturer' => ['Name' => 'Fallback Industries'],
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

    /**
     * @return array<int, array<string, mixed>>
     */
    private function makeShieldLoadout(): array
    {
        return [[
            'portName' => 'shield_mount',
            'className' => 'SHIELD_TEST',
            'entries' => [],
            'Item' => [
                'type' => 'Shield',
                'stdItem' => [
                    'ClassName' => 'SHIELD_TEST',
                    'UUID' => 'shield-uuid',
                    'Name' => 'Test Shield',
                    'Manufacturer' => ['Name' => 'Fallback Industries'],
                    'Type' => 'Shield.UNDEFINED',
                    'Grade' => 'A',
                    'Mass' => 10.0,
                    'Shield' => [
                        'MaxShieldHealth' => 1000.0,
                        'MaxShieldRegen' => 100.0,
                        'Resistance' => [
                            'Physical' => ['Minimum' => 0.1, 'Maximum' => 0.2],
                            'Energy' => ['Minimum' => 0.3, 'Maximum' => 0.4],
                        ],
                        'Absorption' => [
                            'Physical' => ['Minimum' => 0.5, 'Maximum' => 0.6],
                            'Energy' => ['Minimum' => 0.7, 'Maximum' => 0.8],
                        ],
                    ],
                    'Ports' => [],
                ],
            ],
        ]];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function makeCargoGridLoadout(string $uuid = 'cargo-grid-container-uuid'): array
    {
        return [[
            'portName' => 'hardpoint_cargogrid_main',
            'className' => 'TEST_CARGO_GRID_ITEM',
            'entries' => [],
            'ItemRaw' => [
                'className' => 'TEST_CARGO_GRID_ITEM',
                'Components' => [
                    'SAttachableComponentParams' => [
                        'AttachDef' => [
                            'Type' => 'CargoGrid',
                        ],
                    ],
                    'SCItemInventoryContainerComponentParams' => [
                        'containerParams' => $uuid,
                    ],
                ],
            ],
        ]];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function makeInlineCargoGridLoadout(): array
    {
        return [[
            'portName' => 'hardpoint_cargogrid_main',
            'className' => 'INLINE_CARGO_GRID_ITEM',
            'entries' => [],
            'ItemRaw' => [
                'className' => 'INLINE_CARGO_GRID_ITEM',
                'Components' => [
                    'SAttachableComponentParams' => [
                        'AttachDef' => [
                            'Type' => 'CargoGrid',
                        ],
                    ],
                    'SCItemInventoryContainerComponentParams' => [
                        'inventoryContainer' => [
                            'interiorDimensions' => [
                                'x' => 35.0,
                                'y' => 2.5,
                                'z' => 5.0,
                            ],
                            'inventoryType' => [
                                'InventoryOpenContainerType' => [
                                    'isExternalContainer' => false,
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ]];
    }

    /**
     * @throws JsonException
     */
    private function writeShipTestCacheFiles(string $manufacturerPath, ?string $inventoryContainerPath = null, array $extraManufacturers = []): void
    {
        $inventoryContainers = $inventoryContainerPath !== null ? [
            'TEST_CARGO_GRID' => [
                'uuid' => 'cargo-grid-container-uuid',
                'path' => $inventoryContainerPath,
            ],
        ] : [];

        $this->writeCacheFilesWithInventoryContainers($manufacturerPath, $inventoryContainers, $extraManufacturers);
    }

    /**
     * @param  array<string, array{uuid: string, path: string}>  $inventoryContainers
     *
     * @throws JsonException
     */
    private function writeCacheFilesWithInventoryContainers(string $manufacturerPath, array $inventoryContainers = [], array $extraManufacturers = []): void
    {
        $uuidToClassMap = [self::MANUFACTURER_UUID => 'FALLBACK'];
        $classToUuidMap = ['FALLBACK' => self::MANUFACTURER_UUID];
        $uuidToPathMap = [self::MANUFACTURER_UUID => $manufacturerPath];
        $inventoryContainerPaths = [];
        $manufacturerPaths = ['FALLBACK' => $manufacturerPath];

        foreach ($inventoryContainers as $class => $config) {
            $uuidToClassMap[$config['uuid']] = $class;
            $classToUuidMap[$class] = $config['uuid'];
            $uuidToPathMap[$config['uuid']] = $config['path'];
            $inventoryContainerPaths[$class] = $config['path'];
        }

        foreach ($extraManufacturers as $uuid => $config) {
            $uuidToClassMap[$uuid] = $config['class'];
            $classToUuidMap[$config['class']] = $uuid;
            $uuidToPathMap[$uuid] = $config['path'];
            $manufacturerPaths[$config['class']] = $config['path'];
        }

        $this->writeCacheFiles(
            classToPathMap: [
                'InventoryContainer' => $inventoryContainerPaths,
                'SCItemManufacturer' => $manufacturerPaths,
            ],
            uuidToClassMap: $uuidToClassMap,
            classToUuidMap: $classToUuidMap,
            uuidToPathMap: $uuidToPathMap,
        );
    }
}
