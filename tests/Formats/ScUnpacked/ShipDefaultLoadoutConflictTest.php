<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Formats\ScUnpacked;

use Octfx\ScDataDumper\Formats\ScUnpacked\Ship;
use Octfx\ScDataDumper\Services\ServiceFactory;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;
use PHPUnit\Framework\Attributes\TestWith;

final class ShipDefaultLoadoutConflictTest extends ScDataTestCase
{
    #[TestWith(['BedPort', 'BedPort', false, [null, null]], 'conflicting file defaults')]
    #[TestWith(['BedPort', 'BedPort', true, [null, null]], 'reversed conflicting file defaults')]
    #[TestWith(['BedPort2', 'BedPort2', false, ['BED_TEST', 'BED_2']], 'unique port names')]
    #[TestWith(['BedPort', null, false, ['BED_TEST', 'BED_TEST']], 'single choice for a repeated name')]
    #[TestWith(['BedPort2', 'BedPort', false, ['BED_TEST', null]], 'conflicting choices for a unique name')]
    public function test_bed_defaults_do_not_cross_sibling_ports_or_parents(string $secondPort, ?string $secondEntryPort, bool $reverse, array $expectedBeds): void
    {
        $bedEntries = ['<Item portName="BedPort" itemName="BED_TEST"/>'];

        if ($secondEntryPort !== null) {
            $bedEntries[] = '<Item portName="'.$secondEntryPort.'" itemName="BED_2"/>';
        }

        $bedDefaults = implode('', $reverse ? array_reverse($bedEntries) : $bedEntries);

        $this->writeFile('Data/Scripts/Loadouts/Test/room.xml', <<<XML
            <Loadout><Items>
                {$bedDefaults}
                <Item portName="StoragePort" itemName="TEST_STORAGE"/>
            </Items></Loadout>
            XML);

        $classes = [
            'BED_TEST' => $this->writeItem('BED_TEST', 'Bed', 'Captain'),
            'BED_2' => $this->writeItem('BED_2', 'Bed', 'Captain'),
            'TEST_STORAGE' => $this->writeItem('TEST_STORAGE', 'Storage', 'UNDEFINED'),
            'TEST_ROOM' => $this->writeItem('TEST_ROOM', 'Module', 'UNDEFINED', <<<XML
                <SItemPortContainerComponentParams><Ports>
                    <SItemPortDef Name="BedPort"><Types><SItemPortDefTypes Type="Bed"/></Types></SItemPortDef>
                    <SItemPortDef Name="{$secondPort}"><Types><SItemPortDefTypes Type="Bed"/></Types></SItemPortDef>
                    <SItemPortDef Name="StoragePort"><Types><SItemPortDefTypes Type="Storage"/></Types></SItemPortDef>
                </Ports></SItemPortContainerComponentParams>
                <SEntityComponentDefaultLoadoutParams><loadout>
                    <SItemPortLoadoutXMLParams loadoutPath="Scripts/Loadouts/Test/room.xml"/>
                </loadout></SEntityComponentDefaultLoadoutParams>
                XML),
            'TEST_CABIN' => $this->writeItem('TEST_CABIN', 'Module', 'UNDEFINED', <<<'XML'
                <SItemPortContainerComponentParams><Ports>
                    <SItemPortDef Name="BedPort"><Types><SItemPortDefTypes Type="Bed"/></Types></SItemPortDef>
                </Ports></SItemPortContainerComponentParams>
                XML),
        ];

        $ship = $this->exportShip($classes, <<<'XML'
            <SItemPortLoadoutEntryParams itemPortName="room" entityClassName="TEST_ROOM"/>
            <SItemPortLoadoutEntryParams itemPortName="left_cabin" entityClassName="TEST_CABIN">
                <loadout><SItemPortLoadoutManualParams><entries>
                    <SItemPortLoadoutEntryParams itemPortName="BedPort" entityClassName="BED_TEST"/>
                </entries></SItemPortLoadoutManualParams></loadout>
            </SItemPortLoadoutEntryParams>
            <SItemPortLoadoutEntryParams itemPortName="right_cabin" entityClassName="TEST_CABIN">
                <loadout><SItemPortLoadoutManualParams><entries>
                    <SItemPortLoadoutEntryParams itemPortName="BedPort" entityClassName="BED_2"/>
                </entries></SItemPortLoadoutManualParams></loadout>
            </SItemPortLoadoutEntryParams>
            XML, '');

        self::assertSame(['room', 'left_cabin', 'right_cabin'], array_column($ship['Loadout'], 'HardpointName'));

        [$room, $left, $right] = $ship['Loadout'];
        $children = $room['Loadout'];

        self::assertSame(['BedPort', $secondPort, 'StoragePort'], array_column($children, 'HardpointName'));
        self::assertSame(['loadout.0.loadout.0', 'loadout.0.loadout.1', 'loadout.0.loadout.2'], array_column($children, 'PortId'));
        self::assertSame(['loadout.0', 'loadout.0', 'loadout.0'], array_column($children, 'ParentPortId'));
        self::assertSame(['loadout.0', 'loadout.0', 'loadout.0'], array_column($children, 'RootPortId'));
        self::assertSame([['room', 'BedPort'], ['room', $secondPort], ['room', 'StoragePort']], array_column($children, 'Path'));
        self::assertSame([...$expectedBeds, 'TEST_STORAGE'], array_map(static fn (array $child): ?string => $child['ClassName'] ?? null, $children));
        self::assertSame(['BED_TEST'], array_column($left['Loadout'], 'ClassName'));
        self::assertSame(['BED_2'], array_column($right['Loadout'], 'ClassName'));
        self::assertSame(['loadout.1.loadout.0', 'loadout.2.loadout.0'], [$left['Loadout'][0]['PortId'], $right['Loadout'][0]['PortId']]);

        foreach ($expectedBeds as $index => $expectedBed) {
            if ($expectedBed === null) {
                self::assertArrayNotHasKey('UUID', $children[$index]);
                self::assertArrayNotHasKey('InstalledSize', $children[$index]);
            }
        }
    }

    public function test_conflicting_weapon_defaults_keep_positions_without_payload_or_stations(): void
    {
        $classes = [
            'TEST_SEAT' => $this->writeItem('TEST_SEAT', 'Seat', 'Pilot'),
            'GUN_A' => $this->writeItem('GUN_A', 'WeaponGun', 'Gun'),
            'GUN_B' => $this->writeItem('GUN_B', 'WeaponGun', 'Gun'),
        ];
        $gunPort = <<<'XML'
            <ItemPort>
                <Types><Type type="WeaponGun"/></Types>
                <Controllers><Controller port="pilot" active="1"/></Controllers>
            </ItemPort>
            XML;
        $ship = $this->exportShip($classes, <<<'XML'
            <SItemPortLoadoutEntryParams itemPortName="pilot" entityClassName="TEST_SEAT"/>
            <SItemPortLoadoutEntryParams itemPortName="gun" entityClassName="GUN_A"/>
            <SItemPortLoadoutEntryParams itemPortName="GUN" entityClassName="GUN_B"/>
            <SItemPortLoadoutEntryParams itemPortName="verified_gun" entityClassName="GUN_A"/>
            XML, <<<XML
            <Part name="pilot"><ItemPort/></Part>
            <Part name="gun">{$gunPort}</Part>
            <Part name="gun">{$gunPort}</Part>
            <Part name="verified_gun">{$gunPort}</Part>
            XML);

        $positions = $ship['MountingPositions'];

        self::assertSame(['gun', 'gun', 'verified_gun'], array_column($positions, 'HardpointName'));
        self::assertSame(['loadout.1', 'loadout.2', 'loadout.3'], array_column($positions, 'PortId'));
        self::assertSame(['loadout.1', 'loadout.2', 'loadout.3'], array_column(array_slice($ship['Loadout'], 1), 'PortId'));

        for ($i = 0; $i < 2; $i++) {
            self::assertFalse($positions[$i]['Occupied']);
            self::assertSame([], $positions[$i]['Payload']);
            self::assertArrayNotHasKey('MountType', $positions[$i]);
            self::assertArrayNotHasKey('OperatingStations', $positions[$i]);
            self::assertArrayNotHasKey('ClassName', $ship['Loadout'][$i + 1]);
        }

        $verified = $positions[2];

        self::assertTrue($verified['Occupied']);
        self::assertSame('Fixed', $verified['MountType']);
        self::assertSame(['loadout.3'], array_column($verified['Payload'], 'PortId'));
        self::assertSame(['GUN_A'], array_column($verified['Payload'], 'ClassName'));
        self::assertSame([['Kind' => 'Pilot', 'SeatPortId' => 'loadout.0', 'Name' => 'Pilot seat']], $verified['OperatingStations']);
    }

    private function writeItem(string $className, string $type, string $subType, string $components = ''): string
    {
        $uuid = md5($className);

        return $this->writeFile("records/{$className}.xml", <<<XML
            <EntityClassDefinition.{$className} __ref="{$uuid}">
                <Components>
                    <SAttachableComponentParams><AttachDef Type="{$type}" SubType="{$subType}" Size="1"/></SAttachableComponentParams>
                    {$components}
                </Components>
            </EntityClassDefinition.{$className}>
            XML);
    }

    private function exportShip(array $classes, string $entries, string $parts): array
    {
        $this->writeCacheFiles(classToPathMap: ['EntityClassDefinition' => $classes]);
        $this->writeFile('Data/Localization/english/global.ini', 'LOC_EMPTY=');
        $this->writeFile('Data/Scripts/Entities/Vehicles/Implementations/Xml/test_ship.xml', <<<XML
            <Vehicle.TEST_SHIP_IMPL><Parts>{$parts}</Parts></Vehicle.TEST_SHIP_IMPL>
            XML);

        $entityPath = $this->writeFile('records/test_ship.xml', <<<XML
            <VehicleDefinition.TEST_SHIP __ref="test-ship">
                <Components>
                    <SAttachableComponentParams><AttachDef Type="Vehicle"><Localization Name="Test Ship" Description="Loadout test."/></AttachDef></SAttachableComponentParams>
                    <VehicleComponentParams vehicleDefinition="test_ship.xml"/>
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
