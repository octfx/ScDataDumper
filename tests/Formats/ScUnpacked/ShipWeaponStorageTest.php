<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Formats\ScUnpacked;

use Octfx\ScDataDumper\Formats\ScUnpacked\Ship;
use Octfx\ScDataDumper\Services\ServiceFactory;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;
use PHPUnit\Framework\Attributes\TestWith;
use ZipArchive;

final class ShipWeaponStorageTest extends ScDataTestCase
{
    #[TestWith([false], 'loadout')]
    #[TestWith([true], 'socpak')]
    public function test_weapon_storage_counts_firearm_and_accessory_slots(bool $socpak): void
    {
        $rack = $this->writeFile('records/weapon_rack.xml', <<<'XML'
            <EntityClassDefinition.Weapon_Rack_Test __ref="11111111-1111-4111-8111-111111111111">
                <Components>
                    <SAttachableComponentParams><AttachDef Type="Usable"/></SAttachableComponentParams>
                    <SItemPortContainerComponentParams>
                        <Ports>
                            <SItemPortDef Name="long_gun" MaxSize="2"><Types><SItemPortDefTypes Type="WeaponPersonal"/></Types></SItemPortDef>
                            <SItemPortDef Name="sidearm" MaxSize="4"><Types><SItemPortDefTypes Type="WeaponPersonal"><SubTypes><SItemPortDefType value="Small"/></SubTypes></SItemPortDefTypes></Types></SItemPortDef>
                            <SItemPortDef Name="compact" MaxSize="1"><Types><SItemPortDefTypes Type="WeaponPersonal"><SubTypes><SItemPortDefType value="Medium"/><SItemPortDefType value="Small"/></SubTypes></SItemPortDefTypes></Types></SItemPortDef>
                            <SItemPortDef Name="shared" MaxSize="4"><Types><SItemPortDefTypes Type="WeaponPersonal"><SubTypes><SItemPortDefType value="Medium"/><SItemPortDefType value="Gadget"/></SubTypes></SItemPortDefTypes></Types></SItemPortDef>
                            <SItemPortDef Name="tool" MaxSize="2"><Types><SItemPortDefTypes Type="WeaponPersonal"><SubTypes><SItemPortDefType value="Gadget"/></SubTypes></SItemPortDefTypes></Types></SItemPortDef>
                            <SItemPortDef Name="grenade" MaxSize="1"><Types><SItemPortDefTypes Type="WeaponPersonal"><SubTypes><SItemPortDefType value="Grenade"/></SubTypes></SItemPortDefTypes></Types></SItemPortDef>
                        </Ports>
                    </SItemPortContainerComponentParams>
                </Components>
            </EntityClassDefinition.Weapon_Rack_Test>
            XML);

        $this->writeCacheFiles(classToPathMap: ['EntityClassDefinition' => ['Weapon_Rack_Test' => $rack]]);
        $this->initializeMinimalItemServices();

        $container = '';
        $loadout = <<<'XML'
            <SEntityComponentDefaultLoadoutParams>
                <loadout><SItemPortLoadoutManualParams><entries>
                    <SItemPortLoadoutEntryParams itemPortName="hardpoint_rack" entityClassName="Weapon_Rack_Test"/>
                </entries></SItemPortLoadoutManualParams></loadout>
            </SEntityComponentDefaultLoadoutParams>
            XML;

        if ($socpak) {
            $zip = new ZipArchive;

            self::assertTrue($zip->open($this->tempDir.'/Data/racks.socpak', ZipArchive::CREATE));
            $zip->addFromString('racks_editor.xml', '<Objects><Object type="Weapon_Rack_Test" name="test_rack"/></Objects>');
            $zip->close();

            $container = '<objectContainers><SVehicleObjectContainerParams fileName="racks.socpak" boneName="interior"/></objectContainers>';
            $loadout = '';
        }

        $entity = $this->writeFile('records/ship.xml', <<<XML
            <VehicleDefinition.TEST_SHIP __ref="test-ship">
                <Components>
                    <SAttachableComponentParams><AttachDef Type="Vehicle"><Localization Name="Test Ship" Description="Test ship."/></AttachDef></SAttachableComponentParams>
                    <VehicleComponentParams vehicleDefinition="test_ship.xml">{$container}</VehicleComponentParams>
                    {$loadout}
                </Components>
            </VehicleDefinition.TEST_SHIP>
            XML);

        $this->writeFile('Data/Scripts/Entities/Vehicles/Implementations/Xml/test_ship.xml', <<<'XML'
            <Vehicle.TEST_SHIP>
                <Parts><Part name="hardpoint_rack"><ItemPort><Types><Type type="Usable"/></Types></ItemPort></Part></Parts>
            </Vehicle.TEST_SHIP>
            XML);

        $vehicle = ServiceFactory::getVehicleService()->load($entity);

        self::assertNotNull($vehicle);

        $storage = new Ship($vehicle)->toArray()['WeaponStorage'];
        $counts = ['SlotsTotal' => 4, 'SlotsRifle' => 2, 'SlotsPistol' => 2, 'SlotsGrenade' => 1, 'SlotsGadget' => 2];

        self::assertSame(1, $storage['Lockers']);
        self::assertSame($counts, array_intersect_key($storage, $counts));
        self::assertSame($socpak ? '<interior>' : 'hardpoint_rack', $storage['ByLocker'][0]['Port']);
        self::assertSame($counts, array_intersect_key($storage['ByLocker'][0], $counts));
    }
}
