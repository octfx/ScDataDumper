<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Formats\ScUnpacked;

use Octfx\ScDataDumper\Formats\ScUnpacked\Ship;
use Octfx\ScDataDumper\Services\ServiceFactory;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;
use PHPUnit\Framework\Attributes\TestWith;

final class ShipCameraMountingPositionTest extends ScDataTestCase
{
    public function test_polaris_torpedo_camera_keeps_its_position_without_turret_labels(): void
    {
        $camera = 'c765234f-2f12-4027-81cb-32601ac81b7d';
        $rack = '30111111-1111-4111-8111-111111111111';
        $cameraPort = 'hardpoint_turret_torpedo_camera';
        $rackPort = 'hardpoint_torpedo_left_upper';
        $ship = $this->exportShip(
            [$cameraPort => $camera, $rackPort => $rack],
            [
                $camera => $this->writeRemoteAssembly('RSI_Polaris_SCItem_Remote_Turret_Torpedo', $camera),
                $rack => $this->writeFile('records/torpedo_rack.xml', <<<XML
                    <EntityClassDefinition.TORPEDO_RACK __ref="{$rack}">
                        <Components><SAttachableComponentParams><AttachDef Type="MissileLauncher" SubType="MissileRack"/></SAttachableComponentParams></Components>
                    </EntityClassDefinition.TORPEDO_RACK>
                    XML),
            ],
            <<<'XML'
                <Part name="hardpoint_turret_torpedo_camera">
                    <ItemPort flags="$uneditable"><Types><Type type="Turret" subtypes="GunTurret"/></Types></ItemPort>
                </Part>
                <Part name="hardpoint_torpedo_left_upper">
                    <ItemPort flags="$uneditable"><Types><Type type="MissileLauncher" subtypes="MissileRack"/></Types></ItemPort>
                </Part>
                XML,
        );
        $positions = array_column($ship['MountingPositions'], null, 'PortId');
        $loadout = array_column($ship['Loadout'], null, 'HardpointName');
        $cameraEntry = $loadout[$cameraPort];
        $cameraPosition = $positions[$cameraEntry['PortId']];

        self::assertSame($camera, $cameraEntry['UUID']);
        self::assertTrue($cameraPosition['Occupied']);
        self::assertSame([], $cameraPosition['Payload']);
        self::assertSame('Rack', $positions[$loadout[$rackPort]['PortId']]['MountType']);

        foreach ([$cameraEntry, $cameraPosition] as $row) {
            self::assertArrayNotHasKey('MountType', $row);
            self::assertArrayNotHasKey('TurretRole', $row);
        }
    }

    #[TestWith(['30e5fb7f-35c1-47af-92b9-0ebca8200464'], 'canonical UUID')]
    #[TestWith(['30E5FB7F-35C1-47AF-92B9-0EBCA8200464'], 'uppercase UUID')]
    public function test_polaris_hangar_camera_stays_in_loadout_only(string $camera): void
    {
        $port = 'hardpoint_copilot_turret_hangar';
        $ship = $this->exportShip(
            [$port => $camera],
            [$camera => $this->writeRemoteAssembly('RSI_Polaris_SCItem_Remote_Turret_HangarCam', $camera)],
            '',
            <<<'XML'
                <SItemPortDef Name="hardpoint_copilot_turret_hangar" Flags="uneditable" MinSize="4" MaxSize="4">
                    <interactions allowPlaceInteractionFromInventory="0"/>
                </SItemPortDef>
                XML,
        );
        $entry = array_column($ship['Loadout'], null, 'HardpointName')[$port];

        self::assertSame($camera, $entry['UUID']);
        self::assertFalse($entry['Editable']);
        self::assertSame([], $entry['CompatibleTypes']);
        self::assertNotContains($entry['PortId'], array_column($ship['MountingPositions'], 'PortId'));
        self::assertArrayNotHasKey('MountType', $entry);
        self::assertArrayNotHasKey('TurretRole', $entry);
    }

    #[TestWith(['RSI_Perseus_Remote_Turret_Torpedo', 'dbd219ff-eca1-4e6b-8426-783f119e102a', 'hardpoint_turret_torpedo_camera'])]
    #[TestWith(['MISC_Starlancer_Remote_Turret_Missile_Camera', 'e24dc01c-60df-4687-8010-c2fe558212ff', 'hardpoint_missile_turret_camera'])]
    #[TestWith(['RSI_Scorpius_Antares_SCItem_Remote_Turret_Missile', 'b854cb5f-38f1-435c-9d7a-3335a75f861f', 'hardpoint_turret_missile_camera'])]
    #[TestWith(['MISC_Reliant_Mako_Camera_Mount', '0de812e9-3003-4d7d-858c-51d16cfdb0de', 'Hardpoint_Weapon_Wing_Tip_S3_Right', true])]
    #[TestWith(['MISC_Reliant_Sen_Sensor_Mount', 'a587ba9e-7cc9-49c8-bf63-d6bae4a8a9b8', 'Hardpoint_Weapon_Wing_Tip_S3_Right', true])]
    public function test_camera_assemblies_keep_their_typed_position_without_turret_labels(string $className, string $uuid, string $port, bool $editable = false): void
    {
        $flags = $editable ? '$editable' : '$uneditable';
        $ship = $this->exportShip(
            [$port => $uuid],
            [$uuid => $this->writeRemoteAssembly($className, $uuid, remoteViewRequired: (int) ! $editable)],
            <<<XML
                <Part name="{$port}">
                    <ItemPort flags="{$flags}"><Types><Type type="Turret" subtypes="GunTurret"/></Types></ItemPort>
                </Part>
                XML,
        );
        $entry = array_column($ship['Loadout'], null, 'HardpointName')[$port];
        $position = array_column($ship['MountingPositions'], null, 'PortId')[$entry['PortId']];

        self::assertSame($uuid, $entry['UUID']);
        self::assertSame($editable, $entry['Editable']);
        self::assertTrue($position['Occupied']);
        self::assertSame([], $position['Payload']);

        foreach ([$entry, $position] as $row) {
            self::assertArrayNotHasKey('MountType', $row);
            self::assertArrayNotHasKey('TurretRole', $row);
        }
    }

    public function test_idris_camera_named_housing_with_empty_gun_sockets_keeps_turret_labels(): void
    {
        $housing = '5b3f8f7b-f645-448b-ab16-642c57c49df3';
        $port = 'hardpoint_camera_turret_lower';
        $ship = $this->exportShip(
            [$port => $housing],
            [$housing => $this->writeRemoteAssembly('AEGS_Idris_Remote_Camera_Turret_Lower', $housing, <<<'XML'
                <SItemPortDef Name="turret_left" MinSize="3" MaxSize="3" Flags="$uneditable">
                    <Types><SItemPortDefTypes Type="WeaponGun"><SubTypes><Enum value="Gun"/></SubTypes></SItemPortDefTypes></Types>
                </SItemPortDef>
                <SItemPortDef Name="turret_right" MinSize="3" MaxSize="3" Flags="$uneditable">
                    <Types><SItemPortDefTypes Type="WeaponGun"><SubTypes><Enum value="Gun"/></SubTypes></SItemPortDefTypes></Types>
                </SItemPortDef>
                XML)],
            <<<'XML'
                <Part name="hardpoint_camera_turret_lower">
                    <ItemPort flags="$uneditable"><Types><Type type="Turret" subtypes="GunTurret"/></Types></ItemPort>
                </Part>
                XML,
        );
        $entry = array_column($ship['Loadout'], null, 'HardpointName')[$port];
        $position = array_column($ship['MountingPositions'], null, 'PortId')[$entry['PortId']];

        self::assertSame($housing, $entry['UUID']);
        self::assertSame(['turret_left', 'turret_right'], array_column($entry['Loadout'], 'HardpointName'));
        self::assertSame([], array_column($entry['Loadout'], 'UUID'));
        self::assertTrue($position['Occupied']);
        self::assertSame([], $position['Payload']);

        foreach ([$entry, $position] as $row) {
            self::assertSame('Turret', $row['MountType']);
            self::assertSame('Remote', $row['TurretRole']);
        }
    }

    private function writeRemoteAssembly(string $className, string $uuid, string $ports = '', int $remoteViewRequired = 1): string
    {
        return $this->writeFile("records/{$className}.xml", <<<XML
            <EntityClassDefinition.{$className} __ref="{$uuid}">
                <Components>
                    <SAttachableComponentParams><AttachDef Type="Turret" SubType="GunTurret"/></SAttachableComponentParams>
                    <SCItemTurretParams rotationStyle="SingleAxis">
                        <movementList>
                            <SCItemTurretJointMovementParams jointName="turret_rotate">
                                <yawAxis><SCItemTurretJointMovementAxisParams/></yawAxis>
                            </SCItemTurretJointMovementParams>
                            <SCItemTurretJointMovementParams jointName="turret_pivot">
                                <pitchAxis><SCItemTurretJointMovementAxisParams/></pitchAxis>
                            </SCItemTurretJointMovementParams>
                        </movementList>
                        <remoteTurret>
                            <SCItemTurretRemoteParams remoteCamera="d3229aff-2599-4ec0-9251-9b4147363972" turretOnlyUsableInRemoteCamera="{$remoteViewRequired}"/>
                        </remoteTurret>
                    </SCItemTurretParams>
                    <SItemPortContainerComponentParams><Ports>{$ports}</Ports></SItemPortContainerComponentParams>
                </Components>
            </EntityClassDefinition.{$className}>
            XML);
    }

    private function exportShip(array $installedItems, array $itemPaths, string $parts, string $ports = ''): array
    {
        $entries = '';

        foreach ($installedItems as $portName => $uuid) {
            $entries .= "<SItemPortLoadoutEntryParams itemPortName=\"{$portName}\" entityClassReference=\"{$uuid}\"/>";
        }

        $this->writeCacheFiles(uuidToPathMap: $itemPaths);
        $this->writeFile('Data/Localization/english/global.ini', 'LOC_EMPTY=');
        $this->writeFile('Data/Scripts/Entities/Vehicles/Implementations/Xml/test_ship.xml', <<<XML
            <Vehicle.TEST_SHIP_IMPL><Parts>{$parts}</Parts></Vehicle.TEST_SHIP_IMPL>
            XML);

        $entityPath = $this->writeFile('records/test_ship.xml', <<<XML
            <VehicleDefinition.TEST_SHIP __ref="test-ship">
                <Components>
                    <SAttachableComponentParams><AttachDef Type="Vehicle"><Localization Name="Test Ship" Description="Camera mounting positions."/></AttachDef></SAttachableComponentParams>
                    <VehicleComponentParams vehicleDefinition="test_ship.xml"/>
                    <SItemPortContainerComponentParams><Ports>{$ports}</Ports></SItemPortContainerComponentParams>
                    <SEntityComponentDefaultLoadoutParams>
                        <loadout><SItemPortLoadoutManualParams><entries>{$entries}</entries></SItemPortLoadoutManualParams></loadout>
                    </SEntityComponentDefaultLoadoutParams>
                </Components>
            </VehicleDefinition.TEST_SHIP>
            XML);

        new ServiceFactory($this->tempDir)->initialize();

        $vehicle = ServiceFactory::getVehicleService()->load($entityPath);

        self::assertNotNull($vehicle);

        return new Ship($vehicle)->toArray();
    }
}
