<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Formats\ScUnpacked;

use Octfx\ScDataDumper\Formats\ScUnpacked\Ship;
use Octfx\ScDataDumper\Services\ServiceFactory;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;
use PHPUnit\Framework\Attributes\TestWith;

final class ShipDoorTurretMountingPositionTest extends ScDataTestCase
{
    private const ASGARD_LEFT = '1fc0f4a0-efb6-4562-90d4-df9661c74fea';

    #[TestWith([self::ASGARD_LEFT, true, 3], 'Asgard mount with installed controller')]
    #[TestWith(['ec1414ad-644c-43f8-9680-65944f2de131', false, 1], 'Steel mount with empty controller socket')]
    #[TestWith(['6DCD3145-0FE4-4082-BF11-970D78D793B5', null, 3], 'Asgard mount without a controller socket')]
    public function test_audited_articulated_standing_mount_keeps_turret_without_a_role(string $mountUuid, ?bool $installController, int $mountSize): void
    {
        $ship = $this->loadShip($mountUuid, $installController, $mountSize);
        $position = $this->assertInstalledTurret($ship, $installController);
        $entry = $ship['Loadout'][0];

        self::assertSame($mountUuid, $entry['UUID']);
        self::assertArrayNotHasKey('TurretRole', $position);
        self::assertArrayNotHasKey('TurretRole', $entry);
    }

    #[TestWith(['turret_pitch', true], 'shared joint')]
    #[TestWith(['turret_yaw', false], 'disabled standing channel')]
    public function test_audited_mount_without_required_evidence_keeps_the_legacy_role(string $yawJoint, bool $standingEnabled): void
    {
        $ship = $this->loadShip(self::ASGARD_LEFT, true, 3, $yawJoint, $standingEnabled);
        $position = $this->assertInstalledTurret($ship, true);

        self::assertSame('Autonomous', $position['TurretRole'] ?? null);
        self::assertSame('Autonomous', $ship['Loadout'][0]['TurretRole'] ?? null);
    }

    public function test_generic_articulated_standing_mount_keeps_the_legacy_role(): void
    {
        $mountClass = 'WeaponMount_Gun_S1_default_gatling_ballistic';
        $ship = $this->loadShip('defd7718-92b8-4679-a770-328ef2e4cf16', true, mountClass: $mountClass);
        $position = $this->assertInstalledTurret($ship, true, $mountClass);

        self::assertSame('Autonomous', $position['TurretRole'] ?? null);
        self::assertSame('Autonomous', $ship['Loadout'][0]['TurretRole'] ?? null);
    }

    private function assertInstalledTurret(array $ship, ?bool $installController, string $mountClass = 'TEST_WEAPON_MOUNT'): array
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
        self::assertSame([$mountClass, 'TEST_MOUNTED_GUN'], array_column($position['Payload'], 'ClassName'));
        self::assertSame([$entry['PortId'], $children['weapon']['PortId']], array_column($position['Payload'], 'PortId'));
        self::assertSame($installController !== null, isset($children['weapon_controller']));
        self::assertSame($installController ? 'TEST_WEAPON_CONTROLLER' : null, $children['weapon_controller']['ClassName'] ?? null);
        self::assertArrayNotHasKey('OperatingStations', $position);

        return $position;
    }

    private function loadShip(string $mountUuid, ?bool $installController, int $mountSize = 1, string $yawJoint = 'turret_yaw', bool $standingEnabled = true, string $mountClass = 'TEST_WEAPON_MOUNT'): array
    {
        $controllerEntry = $installController
            ? '<SItemPortLoadoutEntryParams itemPortName="weapon_controller" entityClassName="TEST_WEAPON_CONTROLLER"/>'
            : '';
        $controllerPort = $installController !== null
            ? '<SItemPortDef Name="weapon_controller"><Types><SItemPortDefTypes Type="WeaponController"/></Types></SItemPortDef>'
            : '';
        $channelEnabled = $standingEnabled ? '1' : '0';

        $mountPath = $this->writeFile('records/entity/test_weapon_mount.xml', <<<XML
            <EntityClassDefinition.{$mountClass} __ref="{$mountUuid}">
                <Components>
                    <SAttachableComponentParams><AttachDef Type="WeaponMount" SubType="WeaponControl" Size="{$mountSize}"/></SAttachableComponentParams>
                    <SCEntityWeaponMountParams>
                        <pitchAxis><SCMountRotationAxisParams jointName="turret_pitch" minRot="-45" maxRot="45"/></pitchAxis>
                        <yawAxis><SCMountRotationAxisParams jointName="{$yawJoint}" minRot="-40" maxRot="20"/></yawAxis>
                    </SCEntityWeaponMountParams>
                    <SActorUsableParams>
                        <useSlots><UsableUseSlot name="operate" available="1">
                            <useChannelInstances><UsableUseChannelInstance isEnabled="{$channelEnabled}">
                                <alignmentSlots><PointAlignmentSlot name="main" available="1" canPlayerUse="1" stance="Stand"/></alignmentSlots>
                            </UsableUseChannelInstance></useChannelInstances>
                        </UsableUseSlot></useSlots>
                    </SActorUsableParams>
                    <SItemPortContainerComponentParams>
                        <Ports>
                            <SItemPortDef Name="weapon" MinSize="1" MaxSize="1"><Types><SItemPortDefTypes Type="WeaponGun"/></Types></SItemPortDef>
                            {$controllerPort}
                        </Ports>
                    </SItemPortContainerComponentParams>
                    <SEntityComponentDefaultLoadoutParams>
                        <loadout><SItemPortLoadoutManualParams><entries>
                            <SItemPortLoadoutEntryParams itemPortName="weapon" entityClassName="TEST_MOUNTED_GUN"/>
                            {$controllerEntry}
                        </entries></SItemPortLoadoutManualParams></loadout>
                    </SEntityComponentDefaultLoadoutParams>
                </Components>
            </EntityClassDefinition.{$mountClass}>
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
                $mountClass => $mountPath,
                'TEST_MOUNTED_GUN' => $gunPath,
                'TEST_WEAPON_CONTROLLER' => $controllerPath,
            ]],
            uuidToPathMap: [$mountUuid => $mountPath],
        );

        $this->initializeMinimalItemServices();

        $entityPath = $this->writeFile('records/entity/test_ship.xml', <<<XML
            <VehicleDefinition.TEST_SHIP __ref="test-ship">
                <Components>
                    <SAttachableComponentParams><AttachDef Type="Vehicle"><Localization Name="Test Ship" Description="Test turret."/></AttachDef></SAttachableComponentParams>
                    <VehicleComponentParams vehicleDefinition="test_ship.xml"/>
                    <SEntityComponentDefaultLoadoutParams>
                        <loadout><SItemPortLoadoutManualParams><entries>
                            <SItemPortLoadoutEntryParams itemPortName="hardpoint_mount" entityClassName="{$mountClass}"/>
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
