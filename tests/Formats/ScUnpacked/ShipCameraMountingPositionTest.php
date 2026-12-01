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
        $camera = '11111111-1111-4111-8111-111111111111';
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

    #[TestWith(['abcd1111-1111-4111-8111-111111111111'], 'canonical UUID')]
    #[TestWith(['ABCD1111-1111-4111-8111-111111111111'], 'uppercase UUID')]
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

    #[TestWith([false], 'required remote view')]
    #[TestWith([true], 'optional remote view')]
    public function test_view_assembly_keeps_its_typed_position_without_turret_labels(bool $editable): void
    {
        $uuid = '22222222-2222-4222-8222-222222222222';
        $port = 'hardpoint_attachment';
        $flags = $editable ? '$editable' : '$uneditable';
        $ship = $this->exportShip(
            [$port => $uuid],
            [$uuid => $this->writeRemoteAssembly('TEST_ASSEMBLY', $uuid, remoteViewRequired: (int) ! $editable)],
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

    #[TestWith(['', '00000000-0000-0000-0000-000000000000'], 'no camera reference')]
    #[TestWith(['<SCItemWeaponComponentParams><fireActions/></SCItemWeaponComponentParams>'], 'integral weapon')]
    #[TestWith(['<SInteractionStateMachineParams/>'], 'other authored behavior')]
    #[TestWith(['<SEntityComponentEffects><entityEffects><lightEffects/></entityEffects></SEntityComponentEffects>'], 'lighting equipment')]
    public function test_portless_turret_without_view_only_evidence_keeps_its_classification(string $components, string $remoteCamera = '33333333-3333-4333-8333-333333333333'): void
    {
        $uuid = '44444444-4444-4444-8444-444444444444';
        $ship = $this->exportShip(
            ['hardpoint_attachment' => $uuid],
            [$uuid => $this->writeRemoteAssembly('TEST_ASSEMBLY', $uuid, components: $components, remoteCamera: $remoteCamera)],
            '<Part name="hardpoint_attachment"><ItemPort><Types><Type type="Turret" subtypes="GunTurret"/></Types></ItemPort></Part>',
        );
        $entry = $ship['Loadout'][0];
        $position = array_column($ship['MountingPositions'], null, 'PortId')[$entry['PortId']];

        foreach ([$entry, $position] as $row) {
            self::assertSame('Turret', $row['MountType']);
            self::assertSame('Remote', $row['TurretRole']);
        }
    }

    private function writeRemoteAssembly(string $className, string $uuid, string $ports = '', int $remoteViewRequired = 1, string $components = '', string $remoteCamera = '33333333-3333-4333-8333-333333333333'): string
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
                            <SCItemTurretRemoteParams remoteCamera="{$remoteCamera}" turretOnlyUsableInRemoteCamera="{$remoteViewRequired}"/>
                        </remoteTurret>
                    </SCItemTurretParams>
                    <SItemPortContainerComponentParams><Ports>{$ports}</Ports></SItemPortContainerComponentParams>
                    {$components}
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
