<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Formats\ScUnpacked;

use Octfx\ScDataDumper\Formats\ScUnpacked\Ship;
use Octfx\ScDataDumper\Services\ServiceFactory;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;
use PHPUnit\Framework\Attributes\TestWith;

final class ShipDoorTurretMountingPositionTest extends ScDataTestCase
{
    #[TestWith([true, 3], 'Asgard mount with installed controller')]
    #[TestWith([false, 1], 'Steel mount with empty controller socket')]
    public function test_articulated_standing_mount_keeps_turret_without_an_operator_role(bool $installController, int $mountSize): void
    {
        $ship = $this->loadShip($installController, $mountSize, 'turret_yaw');
        $position = $this->assertInstalledTurret($ship, $installController);
        $entry = $ship['Loadout'][0];

        self::assertArrayNotHasKey('TurretRole', $position);
        self::assertArrayNotHasKey('TurretRole', $entry);
        self::assertArrayNotHasKey('OperatingStations', $position);
    }

    public function test_mount_with_a_shared_joint_keeps_the_legacy_role(): void
    {
        $ship = $this->loadShip(true, 3, 'turret_pitch');
        $position = $this->assertInstalledTurret($ship, true);

        self::assertSame('Autonomous', $position['TurretRole']);
        self::assertSame('Autonomous', $ship['Loadout'][0]['TurretRole']);
    }

    private function assertInstalledTurret(array $ship, bool $installController): array
    {
        self::assertCount(1, $ship['MountingPositions']);

        $position = $ship['MountingPositions'][0];
        $entry = $ship['Loadout'][0];
        $children = array_column($entry['Loadout'], null, 'HardpointName');

        self::assertTrue($position['Occupied']);
        self::assertSame($entry['PortId'], $position['PortId']);
        self::assertSame('Turret', $position['MountType']);
        self::assertSame('Turret', $entry['MountType']);
        self::assertSame(['WeaponMount.WeaponControl', 'WeaponGun.Gun'], array_column($position['Payload'], 'Type'));
        self::assertSame(['TEST_WEAPON_MOUNT', 'TEST_MOUNTED_GUN'], array_column($position['Payload'], 'ClassName'));
        self::assertSame([$entry['PortId'], $children['weapon']['PortId']], array_column($position['Payload'], 'PortId'));
        self::assertSame($installController ? 'TEST_WEAPON_CONTROLLER' : null, $children['weapon_controller']['ClassName'] ?? null);

        return $position;
    }

    private function loadShip(bool $installController, int $mountSize, string $yawJoint): array
    {
        $mountUuid = '11111111-1111-4111-8111-111111111111';
        $controllerEntry = $installController
            ? '<SItemPortLoadoutEntryParams itemPortName="weapon_controller" entityClassName="TEST_WEAPON_CONTROLLER"/>'
            : '';

        $mountPath = $this->writeFile('records/entity/test_weapon_mount.xml', <<<XML
            <EntityClassDefinition.TEST_WEAPON_MOUNT __ref="{$mountUuid}">
                <Components>
                    <SAttachableComponentParams><AttachDef Type="WeaponMount" SubType="WeaponControl" Size="{$mountSize}"/></SAttachableComponentParams>
                    <SCEntityWeaponMountParams>
                        <pitchAxis><SCMountRotationAxisParams jointName="turret_pitch" minRot="-45" maxRot="45"/></pitchAxis>
                        <yawAxis><SCMountRotationAxisParams jointName="{$yawJoint}" minRot="-40" maxRot="20"/></yawAxis>
                    </SCEntityWeaponMountParams>
                    <SActorUsableParams>
                        <useSlots><UsableUseSlot name="operate" available="1">
                            <useChannelInstances><UsableUseChannelInstance isEnabled="1">
                                <alignmentSlots><PointAlignmentSlot name="main" available="1" canPlayerUse="1" stance="Stand"/></alignmentSlots>
                            </UsableUseChannelInstance></useChannelInstances>
                        </UsableUseSlot></useSlots>
                    </SActorUsableParams>
                    <SItemPortContainerComponentParams>
                        <Ports>
                            <SItemPortDef Name="weapon" MinSize="1" MaxSize="1"><Types><SItemPortDefTypes Type="WeaponGun"/></Types></SItemPortDef>
                            <SItemPortDef Name="weapon_controller"><Types><SItemPortDefTypes Type="WeaponController"/></Types></SItemPortDef>
                        </Ports>
                    </SItemPortContainerComponentParams>
                    <SEntityComponentDefaultLoadoutParams>
                        <loadout><SItemPortLoadoutManualParams><entries>
                            <SItemPortLoadoutEntryParams itemPortName="weapon" entityClassName="TEST_MOUNTED_GUN"/>
                            {$controllerEntry}
                        </entries></SItemPortLoadoutManualParams></loadout>
                    </SEntityComponentDefaultLoadoutParams>
                </Components>
            </EntityClassDefinition.TEST_WEAPON_MOUNT>
            XML);

        $gunPath = $this->writeFile('records/entity/test_mounted_gun.xml', <<<'XML'
            <EntityClassDefinition.TEST_MOUNTED_GUN __ref="22222222-2222-4222-8222-222222222222">
                <Components>
                    <SAttachableComponentParams><AttachDef Type="WeaponGun" SubType="Gun" Size="1"/></SAttachableComponentParams>
                    <SCItemWeaponComponentParams>
                        <fireActions>
                            <SWeaponActionFireSingleParams name="Rapid" fireRate="1600">
                                <launchParams><SProjectileLauncher ammoCost="1" pelletCount="1" damageMultiplier="1"/></launchParams>
                            </SWeaponActionFireSingleParams>
                        </fireActions>
                    </SCItemWeaponComponentParams>
                </Components>
            </EntityClassDefinition.TEST_MOUNTED_GUN>
            XML);

        $controllerPath = $this->writeFile('records/entity/test_weapon_controller.xml', <<<'XML'
            <EntityClassDefinition.TEST_WEAPON_CONTROLLER __ref="33333333-3333-4333-8333-333333333333">
                <Components>
                    <SAttachableComponentParams><AttachDef Type="WeaponController" SubType="UNDEFINED" Size="1"/></SAttachableComponentParams>
                    <SCItemWeaponControllerParams allowAllGunsGroup="1" allowGunGroupEditing="1" numberOfCustomizablePresets="4"/>
                    <SCItemAimableControllerParams predictionAccelerationFactor="1"/>
                </Components>
            </EntityClassDefinition.TEST_WEAPON_CONTROLLER>
            XML);

        $this->writeCacheFiles(
            classToPathMap: ['EntityClassDefinition' => [
                'TEST_WEAPON_MOUNT' => $mountPath,
                'TEST_MOUNTED_GUN' => $gunPath,
                'TEST_WEAPON_CONTROLLER' => $controllerPath,
            ]],
            uuidToPathMap: [$mountUuid => $mountPath],
        );

        $this->initializeMinimalItemServices();

        $entityPath = $this->writeFile('records/entity/test_ship.xml', <<<'XML'
            <VehicleDefinition.TEST_SHIP __ref="test-ship">
                <Components>
                    <SAttachableComponentParams><AttachDef Type="Vehicle"><Localization Name="Test Ship" Description="Test turret."/></AttachDef></SAttachableComponentParams>
                    <VehicleComponentParams vehicleDefinition="test_ship.xml"/>
                    <SEntityComponentDefaultLoadoutParams>
                        <loadout><SItemPortLoadoutManualParams><entries>
                            <SItemPortLoadoutEntryParams itemPortName="hardpoint_mount" entityClassName="TEST_WEAPON_MOUNT"/>
                        </entries></SItemPortLoadoutManualParams></loadout>
                    </SEntityComponentDefaultLoadoutParams>
                </Components>
            </VehicleDefinition.TEST_SHIP>
            XML);

        $this->writeFile('Data/Scripts/Entities/Vehicles/Implementations/Xml/test_ship.xml', <<<XML
            <Vehicle.TEST_SHIP>
                <Parts><Part name="hardpoint_mount">
                    <ItemPort minSize="{$mountSize}" maxSize="{$mountSize}"><Types><Type type="WeaponMount" subtypes="WeaponControl"/></Types></ItemPort>
                </Part></Parts>
            </Vehicle.TEST_SHIP>
            XML);

        $vehicle = ServiceFactory::getVehicleService()->load($entityPath);

        self::assertNotNull($vehicle);

        return new Ship($vehicle)->toArray();
    }
}
