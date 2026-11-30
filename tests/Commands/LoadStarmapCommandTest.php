<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Commands;

use Octfx\ScDataDumper\Commands\GenerateCache;
use Octfx\ScDataDumper\Commands\LoadStarmap;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Console\Tester\CommandTester;
use ZipArchive;

final class LoadStarmapCommandTest extends ScDataTestCase
{
    public function test_execute_writes_lazy_resolved_starmap_export(): void
    {
        $objectPath = $this->writeFile(
            'Game2/libs/foundry/records/starmap/pu/system/test/test_object.xml',
            <<<'XML'
            <StarMapObject.TestObject name="@loc_starmap_name" description="@loc_starmap_desc" locationHierarchyTag="tag-location" jurisdiction="30000000-0000-0000-0000-000000000003" type="30000000-0000-0000-0000-000000000002" affiliation="30000000-0000-0000-0000-000000000005" navIcon="planet" respawnLocationType="station" isScannable="1" hideInStarmap="0" hideInWorld="0" hideWhenInAdoptionRadius="0" blockTravel="0" onlyShowWhenParentSelected="0" showOrbitLine="1" noAutoBodyRecovery="0" size="100" minimumDisplaySize="10" __type="StarMapObject" __ref="30000000-0000-0000-0000-000000000001" __path="libs/foundry/records/starmap/pu/system/test/test_object.xml">
              <radarProperties>
                <SSCRadarContactProperites contactType="30000000-0000-0000-0000-000000000004" />
              </radarProperties>
              <amenities>
                <Reference value="30000000-0000-0000-0000-000000000006" />
              </amenities>
            </StarMapObject.TestObject>
            XML
        );
        $typePath = $this->writeFile(
            'Game2/libs/foundry/records/starmap/types/test_type.xml',
            <<<'XML'
            <StarMapObjectType.TestType name="@loc_type_name" classification="@loc_type_class" spawnNavPoints="1" validQuantumTravelDestination="1" __type="StarMapObjectType" __ref="30000000-0000-0000-0000-000000000002" __path="libs/foundry/records/starmap/types/test_type.xml" />
            XML
        );
        $jurisdictionPath = $this->writeFile(
            'Game2/libs/foundry/records/lawsystem/jurisdictions/test_jurisdiction.xml',
            <<<'XML'
            <Jurisdiction.TestJurisdiction name="@loc_jurisdiction_name" baseFine="500" maxStolenGoodsPossessionSCU="32" isPrison="0" __type="Jurisdiction" __ref="30000000-0000-0000-0000-000000000003" __path="libs/foundry/records/lawsystem/jurisdictions/test_jurisdiction.xml" />
            XML
        );
        $radarPath = $this->writeFile(
            'Game2/libs/foundry/records/radarsystem/test_radar_contact.xml',
            <<<'XML'
            <RadarContactTypeEntry.TestRadar name="@loc_radar_name" displayName="@loc_radar_display" tag="tag-radar" isObjectOfInterest="1" __type="RadarContactTypeEntry" __ref="30000000-0000-0000-0000-000000000004" __path="libs/foundry/records/radarsystem/test_radar_contact.xml" />
            XML
        );
        $factionPath = $this->writeFile(
            'Game2/libs/foundry/records/factions/test_faction.xml',
            <<<'XML'
            <Faction.TestFaction displayName="@loc_faction_name" name="FactionFallback" __type="Faction" __ref="30000000-0000-0000-0000-000000000005" __path="libs/foundry/records/factions/test_faction.xml" />
            XML
        );
        $amenityPath = $this->writeFile(
            'Game2/libs/foundry/records/starmapamenitytypes/test_amenity.xml',
            <<<'XML'
            <StarMapAmenityTypeEntry.TestAmenity name="@loc_amenity_name" displayName="@loc_amenity_display" __type="StarMapAmenityTypeEntry" __ref="30000000-0000-0000-0000-000000000006" __path="libs/foundry/records/starmapamenitytypes/test_amenity.xml" />
            XML
        );

        $this->writeCacheFiles(
            classToPathMap: [
                'StarMapObject' => ['TestObject' => $objectPath],
                'StarMapObjectType' => ['TestType' => $typePath],
                'Jurisdiction' => ['TestJurisdiction' => $jurisdictionPath],
                'RadarContactTypeEntry' => ['TestRadar' => $radarPath],
                'Faction' => ['TestFaction' => $factionPath],
                'StarMapAmenityTypeEntry' => ['TestAmenity' => $amenityPath],
            ],
            uuidToClassMap: [
                '30000000-0000-0000-0000-000000000001' => 'TestObject',
                '30000000-0000-0000-0000-000000000002' => 'TestType',
                '30000000-0000-0000-0000-000000000003' => 'TestJurisdiction',
                '30000000-0000-0000-0000-000000000004' => 'TestRadar',
                '30000000-0000-0000-0000-000000000005' => 'TestFaction',
                '30000000-0000-0000-0000-000000000006' => 'TestAmenity',
            ],
            classToUuidMap: [
                'TestObject' => '30000000-0000-0000-0000-000000000001',
                'TestType' => '30000000-0000-0000-0000-000000000002',
                'TestJurisdiction' => '30000000-0000-0000-0000-000000000003',
                'TestRadar' => '30000000-0000-0000-0000-000000000004',
                'TestFaction' => '30000000-0000-0000-0000-000000000005',
                'TestAmenity' => '30000000-0000-0000-0000-000000000006',
            ],
            uuidToPathMap: [
                '30000000-0000-0000-0000-000000000001' => $objectPath,
                '30000000-0000-0000-0000-000000000002' => $typePath,
                '30000000-0000-0000-0000-000000000003' => $jurisdictionPath,
                '30000000-0000-0000-0000-000000000004' => $radarPath,
                '30000000-0000-0000-0000-000000000005' => $factionPath,
                '30000000-0000-0000-0000-000000000006' => $amenityPath,
            ],
        );
        $this->writeFile(
            'Data/Localization/english/global.ini',
            implode(PHP_EOL, [
                'loc_starmap_name=Test Object',
                'loc_starmap_desc=Test Description',
                'loc_type_name=Planet',
                'loc_type_class=Navigation',
                'loc_jurisdiction_name=UEE',
                'loc_radar_name=Radar',
                'loc_radar_display=Radar Display',
                'loc_faction_name=UEE Navy',
                'loc_amenity_name=Refuel',
                'loc_amenity_display=Refuel Display',
            ])
        );
        $this->writeExtractedTagFiles([
            ['name' => 'tag-location', 'uuid' => 'tag-location'],
            ['name' => 'tag-radar', 'uuid' => 'tag-radar'],
        ]);

        $tester = new CommandTester(new LoadStarmap);
        $exitCode = $tester->execute([
            'scDataPath' => $this->tempDir,
            'jsonOutPath' => $this->tempDir,
            '--overwrite' => true,
        ]);

        self::assertSame(0, $exitCode);

        $export = $this->readJsonFile('starmap.json');

        self::assertCount(1, $export);
        self::assertSame('Test Object', $export[0]['Name']);
        self::assertSame('UEE', $export[0]['Jurisdiction']['Name']);
        self::assertSame('UEE Navy', $export[0]['Affiliation']['DisplayName']);
        self::assertSame('Radar Display', $export[0]['RadarContactType']['DisplayName']);
        self::assertSame('tag-radar', $export[0]['RadarContactType']['TagUUID']);
        self::assertSame('Refuel Display', $export[0]['Amenities'][0]['DisplayName']);
        self::assertSame('tag-location', $export[0]['LocationHierarchyTag']['Name']);
    }

    public function test_execute_writes_starmap_positions_export(): void
    {
        $planetPath = $this->writeFile(
            'Game2/libs/foundry/records/starmap/pu/system/stanton/test_planet.xml',
            <<<'XML'
            <StarMapObject.TestPlanet name="Test Planet" __type="StarMapObject" __ref="31000000-0000-0000-0000-000000000001" __path="libs/foundry/records/starmap/pu/system/stanton/test_planet.xml" />
            XML
        );
        $moonPath = $this->writeFile(
            'Game2/libs/foundry/records/starmap/pu/system/stanton/test_moon.xml',
            <<<'XML'
            <StarMapObject.TestMoon name="Test Moon" __type="StarMapObject" __ref="31000000-0000-0000-0000-000000000002" __path="libs/foundry/records/starmap/pu/system/stanton/test_moon.xml" />
            XML
        );

        $this->writeCacheFiles(
            classToPathMap: [
                'StarMapObject' => [
                    'TestPlanet' => $planetPath,
                    'TestMoon' => $moonPath,
                ],
            ],
            uuidToClassMap: [
                '31000000-0000-0000-0000-000000000001' => 'TestPlanet',
                '31000000-0000-0000-0000-000000000002' => 'TestMoon',
            ],
            classToUuidMap: [
                'TestPlanet' => '31000000-0000-0000-0000-000000000001',
                'TestMoon' => '31000000-0000-0000-0000-000000000002',
            ],
            uuidToPathMap: [
                '31000000-0000-0000-0000-000000000001' => $planetPath,
                '31000000-0000-0000-0000-000000000002' => $moonPath,
            ],
        );

        $this->writeSocpak(
            'Data/ObjectContainers/PU/system/stanton/stantonsystem.socpak',
            'stantonsystem.xml',
            <<<'XML'
            <ObjectContainer>
              <ChildObjectContainers>
                <Child pos="10,20,30" rot="1,0,0,0" starMapRecord="31000000-0000-0000-0000-000000000001" entityName="planet_test">
                  <ChildObjectContainers>
                    <Child pos="1,2,3" starMapRecord="31000000-0000-0000-0000-000000000002" entityName="moon_test" />
                  </ChildObjectContainers>
                </Child>
              </ChildObjectContainers>
            </ObjectContainer>
            XML
        );

        $tester = new CommandTester(new LoadStarmap);
        $exitCode = $tester->execute([
            'scDataPath' => $this->tempDir,
            'jsonOutPath' => $this->tempDir,
            '--overwrite' => true,
        ]);

        self::assertSame(0, $exitCode);

        $positions = $this->readJsonFile('starmap_positions.json');

        self::assertCount(2, $positions['entities']);
        self::assertSame([], $positions['connections']);
        self::assertSame('Test Planet', $positions['entities'][0]['name']);
        self::assertSame([10, 20, 30], [
            $positions['entities'][0]['x'],
            $positions['entities'][0]['y'],
            $positions['entities'][0]['z'],
        ]);
        self::assertSame('Test Moon', $positions['entities'][1]['name']);
        self::assertSame([11, 22, 33], [
            $positions['entities'][1]['x'],
            $positions['entities'][1]['y'],
            $positions['entities'][1]['z'],
        ]);
    }

    public function test_positions_apply_nested_rotations_below_the_system_frame(): void
    {
        $this->writeFile('Data/Game2.xml', '<Game2 />');

        foreach (['Planet' => '001', 'Inline' => '002', 'External' => '003', 'Nested' => '004'] as $name => $suffix) {
            $this->writeFile('Game2/'.$name.'.xml', '<StarMapObject.'.$name.' name="'.$name.'" __type="StarMapObject" __ref="31000000-0000-0000-0000-000000000'.$suffix.'" />');
        }

        $base = 'Data/ObjectContainers/PU/system/stanton/';

        $this->writeSocpak($base.'stantonsystem.socpak', 'stantonsystem.xml', <<<'XML'
            <ObjectContainer><ChildObjectContainers>
              <Child pos="0,0,0" rot="0,0,0,1" name="Data/ObjectContainers/PU/system/stanton/stantonstar.socpak">
              <ChildObjectContainers>
              <Child pos="10,20,30" rot="0.7071067811865476,0,0,0.7071067811865476" external="1" name="Data/ObjectContainers/PU/system/stanton/planet.socpak" starMapRecord="31000000-0000-0000-0000-000000000001">
                <ChildObjectContainers><Child pos="2,0,0" starMapRecord="31000000-0000-0000-0000-000000000002" /></ChildObjectContainers>
              </Child>
              <Child pos="4,5,6" entityName="jumppoint_stanton_pyro" />
              </ChildObjectContainers></Child>
            </ChildObjectContainers></ObjectContainer>
            XML);

        $this->writeSocpak($base.'planet.socpak', 'planet.xml', <<<'XML'
            <ObjectContainer><ChildObjectContainers>
              <Child pos="0,2,0" rot="0,1,0,0" starMapRecord="31000000-0000-0000-0000-000000000003">
                <ChildObjectContainers><Child pos="0,1,0" starMapRecord="31000000-0000-0000-0000-000000000004" /></ChildObjectContainers>
              </Child>
            </ChildObjectContainers></ObjectContainer>
            XML);

        self::assertSame(0, (new CommandTester(new GenerateCache))->execute(['path' => $this->tempDir]));
        self::assertSame(0, (new CommandTester(new LoadStarmap))->execute(['scDataPath' => $this->tempDir, 'jsonOutPath' => $this->tempDir, '--overwrite' => true]));

        $entities = array_column($this->readJsonFile('starmap_positions.json')['entities'], null, 'uuid');

        foreach (['31000000-0000-0000-0000-000000000001' => [10, 20, 30], '31000000-0000-0000-0000-000000000002' => [10, 22, 30], '31000000-0000-0000-0000-000000000003' => [8, 20, 30], '31000000-0000-0000-0000-000000000004' => [9, 20, 30], '' => [4, 5, 6]] as $name => $expected) {
            self::assertArrayHasKey($name, $entities);

            foreach (['x', 'y', 'z'] as $index => $axis) {
                self::assertEqualsWithDelta($expected[$index], $entities[$name][$axis], 0.000001, $name.' '.$axis);
            }
        }
    }

    #[TestWith(['planet'], 'same case')]
    #[TestWith(['Planet'], 'mixed case')]
    public function test_execute_loads_station_from_first_socpak_search_folder(string $archiveStem): void
    {
        $this->writeFile('Data/Game2.xml', '<Game2 />');
        $this->writeFile(
            'Game2/libs/foundry/records/starmap/pu/system/stanton/test_planet.xml',
            <<<'XML'
            <StarMapObject.TestPlanet name="Test Planet" __type="StarMapObject" __ref="31000000-0000-0000-0000-000000000001" __path="libs/foundry/records/starmap/pu/system/stanton/test_planet.xml" />
            XML
        );

        $this->writeFile(
            'Game2/libs/foundry/records/starmap/pu/system/stanton/test_station.xml',
            <<<'XML'
            <StarMapObject.TestStation name="Test Station" __type="StarMapObject" __ref="31000000-0000-0000-0000-000000000003" __path="libs/foundry/records/starmap/pu/system/stanton/test_station.xml" />
            XML
        );

        $systemFolder = 'Data/ObjectContainers/PU/system/stanton';

        $this->writeSocpak(
            $systemFolder.'/stantonsystem.socpak',
            'stantonsystem.xml',
            <<<'XML'
            <ObjectContainer>
              <ChildObjectContainers>
                <Child external="1" name="Data/objectcontainers/pu/system/stanton/planet.socpak" pos="1000,2000,3000" starMapRecord="31000000-0000-0000-0000-000000000001" entityName="planet_test">
                  <ChildObjectContainers />
                </Child>
              </ChildObjectContainers>
            </ObjectContainer>
            XML
        );

        $this->writeSocpak(
            $systemFolder.'/'.$archiveStem.'.socpak',
            $archiveStem.'.xml',
            <<<'XML'
            <ObjectContainer>
              <ChildObjectContainers>
                <Child external="1" name="station.socpak" pos="500,600,700" starMapRecord="31000000-0000-0000-0000-000000000003" entityName="station_test">
                  <ChildObjectContainers />
                </Child>
              </ChildObjectContainers>
            </ObjectContainer>
            XML
        );

        if ($archiveStem === 'Planet' && is_file($this->tempDir.'/'.$systemFolder.'/planet.socpak')) {
            self::markTestSkipped('Set TMPDIR to case-sensitive storage to test mixed-case archives.');
        }

        $this->writeSocpak(
            $systemFolder.'/lagrangepoints/planet.socpak',
            'planet.xml',
            '<ObjectContainer />',
        );

        $cacheTester = new CommandTester(new GenerateCache);

        self::assertSame(0, $cacheTester->execute(['path' => $this->tempDir]));

        $tester = new CommandTester(new LoadStarmap);
        $exitCode = $tester->execute([
            'scDataPath' => $this->tempDir,
            'jsonOutPath' => $this->tempDir,
            '--overwrite' => true,
        ]);

        self::assertSame(0, $exitCode);

        $positions = $this->readJsonFile('starmap_positions.json');

        // Planet from inline system XML + Station from external planet socpak
        self::assertCount(2, $positions['entities']);

        // Build a name-keyed map for order-independent assertions
        $byName = [];

        foreach ($positions['entities'] as $entity) {
            $byName[$entity['name']] = $entity;
        }

        self::assertArrayHasKey('Test Planet', $byName);
        self::assertSame([1000, 2000, 3000], [
            $byName['Test Planet']['x'],
            $byName['Test Planet']['y'],
            $byName['Test Planet']['z'],
        ]);

        // Station: planet pos (1000,2000,3000) + station local pos (500,600,700)
        self::assertArrayHasKey('Test Station', $byName);
        self::assertSame([1500, 2600, 3700], [
            $byName['Test Station']['x'],
            $byName['Test Station']['y'],
            $byName['Test Station']['z'],
        ]);

        $parents = $this->readJsonFile('socpak_parent_mappings.json');

        self::assertSame('TestPlanet', $parents['TestStation'] ?? null);
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_qualified_child_uses_declared_archive(bool $declaredExists): void
    {
        $this->writeFile('Data/Game2.xml', '<Game2 />');

        foreach (['TestPlanet' => '001', 'TestStation' => '003', 'DecoyStation' => '004'] as $name => $suffix) {
            $this->writeFile('Game2/'.$name.'.xml', '<StarMapObject.'.$name.' name="'.$name.'" __type="StarMapObject" __ref="31000000-0000-0000-0000-000000000'.$suffix.'" />');
        }

        $this->writeSocpak('Data/ObjectContainers/PU/system/stanton/stantonsystem.socpak', 'stantonsystem.xml', '<ObjectContainer><ChildObjectContainers><Child external="1" name="dAtA/OBJECTcontainers/pu/system/stanton/LAGRANGEPOINTS/planet.socpak" pos="1000,2000,3000" starMapRecord="31000000-0000-0000-0000-000000000001" /></ChildObjectContainers></ObjectContainer>');
        $this->writeSocpak('Data/ObjectContainers/PU/system/stanton/planet.socpak', 'planet.xml', '<ObjectContainer><ChildObjectContainers><Child name="station.socpak" pos="500,600,700" starMapRecord="31000000-0000-0000-0000-000000000004" /></ChildObjectContainers></ObjectContainer>');

        if ($declaredExists) {
            $this->writeSocpak('Data/ObjectContainers/PU/system/stanton/lagrangepoints/Planet.socpak', 'Planet.xml', '<ObjectContainer><ChildObjectContainers><Child name="station.socpak" pos="500,600,700" starMapRecord="31000000-0000-0000-0000-000000000003" /></ChildObjectContainers></ObjectContainer>');
        }

        $this->writeSocpak('Data/ObjectContainers/PU/system/stanton/station.socpak', 'station.xml', '<ObjectContainer><ChildObjectContainers><Child name="untagged.socpak" /></ChildObjectContainers></ObjectContainer>');
        self::assertSame(0, (new CommandTester(new GenerateCache))->execute(['path' => $this->tempDir]));
        self::assertSame(0, (new CommandTester(new LoadStarmap))->execute(['scDataPath' => $this->tempDir, 'jsonOutPath' => $this->tempDir, '--overwrite' => true]));

        $parents = $this->readJsonFile('socpak_parent_mappings.json');

        self::assertArrayNotHasKey('DecoyStation', $parents);

        $positions = array_column($this->readJsonFile('starmap_positions.json')['entities'], null, 'name');

        self::assertArrayNotHasKey('DecoyStation', $positions);

        if ($declaredExists) {
            self::assertSame('TestPlanet', $parents['TestStation'] ?? null);

            $objects = array_column($this->readJsonFile('starmap.json'), null, 'UUID');

            self::assertSame('31000000-0000-0000-0000-000000000001', $objects['31000000-0000-0000-0000-000000000003']['ParentUUID'] ?? null);
            self::assertSame([1500, 2600, 3700], [$positions['TestStation']['x'], $positions['TestStation']['y'], $positions['TestStation']['z']]);
        } else {
            self::assertArrayNotHasKey('TestStation', $parents);
            self::assertArrayNotHasKey('TestStation', $positions);
        }
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_bare_child_uses_first_folder_and_first_case_match(bool $caseTie): void
    {
        $this->writeFile('Data/Game2.xml', '<Game2 />');

        foreach (['TestPlanet' => '001', 'TestStation' => '003', 'DecoyStation' => '004'] as $name => $suffix) {
            $this->writeFile('Game2/'.$name.'.xml', '<StarMapObject.'.$name.' __type="StarMapObject" __ref="31000000-0000-0000-0000-000000000'.$suffix.'" />');
        }

        $base = 'Data/ObjectContainers/PU/system/stanton/';

        $this->writeSocpak($base.'stantonsystem.socpak', 'stantonsystem.xml', '<ObjectContainer><ChildObjectContainers><Child name="planet.socpak" starMapRecord="31000000-0000-0000-0000-000000000001" /></ChildObjectContainers></ObjectContainer>');

        $station = '<ObjectContainer><ChildObjectContainers><Child name="station.socpak" starMapRecord="31000000-0000-0000-0000-000000000003" /></ChildObjectContainers></ObjectContainer>';
        $decoy = '<ObjectContainer><ChildObjectContainers><Child name="station.socpak" starMapRecord="31000000-0000-0000-0000-000000000004" /></ChildObjectContainers></ObjectContainer>';

        $this->writeSocpak($base.'Planet.socpak', 'Planet.xml', $station);
        $this->writeSocpak($base.($caseTie ? 'planet.socpak' : 'lagrangepoints/planet.socpak'), 'planet.xml', $decoy);
        self::assertSame(0, (new CommandTester(new GenerateCache))->execute(['path' => $this->tempDir]));

        $parents = $this->readJsonFile('socpak_parent_mappings.json');

        self::assertSame('TestPlanet', $parents['TestStation'] ?? null);
        self::assertArrayNotHasKey('DecoyStation', $parents);
    }

    public function test_parent_fallback_uses_starmap_uuid_and_explicit_parent_wins(): void
    {
        $this->writeFile('Game2/first.xml', '');
        $this->writeFile('Game2/second.xml', '');

        $files = array_values(array_filter(scandir($this->tempDir.'/Game2', SCANDIR_SORT_NONE), static fn ($name) => str_ends_with($name, '.xml')));

        $this->writeFile('Game2/'.$files[0], '<StarMapObject.Shared __ref="11111111-1111-1111-1111-111111111111" />');
        $this->writeFile('Game2/'.$files[1], '<Atmosphere.Shared __ref="22222222-2222-2222-2222-222222222222" />');
        $this->writeFile('Game2/child.xml', '<StarMapObject.Child __ref="33333333-3333-3333-3333-333333333333" />');
        $this->writeFile('Game2/explicit.xml', '<StarMapObject.Explicit parent="44444444-4444-4444-4444-444444444444" __ref="55555555-5555-5555-5555-555555555555" />');

        $cache = new CommandTester(new GenerateCache);

        self::assertSame(0, $cache->execute(['path' => $this->tempDir]));
        self::assertSame('22222222-2222-2222-2222-222222222222', $this->readJsonFile(sprintf('classToUuidMap-%s.json', PHP_OS_FAMILY))['Shared']);
        $this->writeFile('socpak_parent_mappings.json', '{"Child":"Shared","Explicit":"Shared"}');

        $tester = new CommandTester(new LoadStarmap);

        self::assertSame(0, $tester->execute(['scDataPath' => $this->tempDir, 'jsonOutPath' => $this->tempDir, '--overwrite' => true]));

        $byUuid = array_column($this->readJsonFile('starmap.json'), null, 'UUID');

        self::assertSame('11111111-1111-1111-1111-111111111111', $byUuid['33333333-3333-3333-3333-333333333333']['ParentUUID']);
        self::assertSame('44444444-4444-4444-4444-444444444444', $byUuid['55555555-5555-5555-5555-555555555555']['ParentUUID']);
    }

    public function test_filter_only_changes_starmap_and_preserves_companion_files(): void
    {
        $this->writeFile('Data/Game2.xml', '<Game2 />');
        $this->writeFile('Game2/planet.xml', '<StarMapObject.TestPlanet name="Planet" type="31000000-0000-0000-0000-000000000003" hideInStarmap="1" __type="StarMapObject" __ref="31000000-0000-0000-0000-000000000001" />');
        $this->writeFile('Game2/moon.xml', '<StarMapObject.TestMoon name="Moon" parent="31000000-0000-0000-0000-000000000001" type="31000000-0000-0000-0000-000000000003" __type="StarMapObject" __ref="31000000-0000-0000-0000-000000000002" />');
        $this->writeFile('Game2/type.xml', '<StarMapObjectType.TestType name="PlanetType" validQuantumTravelDestination="0" __type="StarMapObjectType" __ref="31000000-0000-0000-0000-000000000003" />');
        $this->writeFile('Game2/trade.xml', '<MissionLocationTemplate.TestTrade __type="MissionLocationTemplate" __ref="31000000-0000-0000-0000-000000000004"><locationData><producesTags><positiveTags><Reference value="trade-tag" /></positiveTags></producesTags></locationData></MissionLocationTemplate.TestTrade>');
        $this->writeSocpak('Data/ObjectContainers/PU/system/test/testsystem.socpak', 'testsystem.xml', '<ObjectContainer><ChildObjectContainers><Child pos="1,2,3" starMapRecord="31000000-0000-0000-0000-000000000001" entityName="planet" /><Child pos="4,5,6" starMapRecord="31000000-0000-0000-0000-000000000002" entityName="moon" /><Child starMapRecord="31000000-0000-0000-0000-000000000099" entityName="missing" /><Child starMapRecord="31000000-0000-0000-0000-000000000098" entityName="jumppoint_test_other" /><Child starMapRecord="31000000-0000-0000-0000-000000000097" entityName="jumppoint_other_test" /></ChildObjectContainers></ObjectContainer>');
        self::assertSame(0, (new CommandTester(new GenerateCache))->execute(['path' => $this->tempDir]));

        $run = function (string $directory, array $options = []): void {
            self::assertSame(0, (new CommandTester(new LoadStarmap))->execute(array_merge(['scDataPath' => $this->tempDir, 'jsonOutPath' => $this->tempDir.'/'.$directory], $options)));
        };

        $run('full');

        $fullPositions = $this->readJsonFile('full/starmap_positions.json');
        $fullTrade = $this->readJsonFile('full/trade_locations.json');

        self::assertCount(1, $fullTrade);
        self::assertSame('Planet', $fullPositions['entities'][0]['name']);
        self::assertSame('unknown', $fullPositions['entities'][2]['type']);
        self::assertTrue($fullPositions['entities'][0]['hidden']);
        self::assertFalse($fullPositions['entities'][0]['qt_valid']);
        self::assertSame('31000000-0000-0000-0000-000000000001', $fullPositions['entities'][1]['parent_uuid']);
        self::assertCount(1, $fullPositions['connections']);
        $run('filtered', ['--filter' => 'pLaNeT']);
        self::assertSame(['31000000-0000-0000-0000-000000000001'], array_column($this->readJsonFile('filtered/starmap.json'), 'UUID'));
        self::assertSame($fullPositions, $this->readJsonFile('filtered/starmap_positions.json'));
        self::assertSame($fullTrade, $this->readJsonFile('filtered/trade_locations.json'));
        $run('none', ['--filter' => 'no-match']);
        self::assertSame([], $this->readJsonFile('none/starmap.json'));
        self::assertSame($fullPositions, $this->readJsonFile('none/starmap_positions.json'));
        self::assertSame($fullTrade, $this->readJsonFile('none/trade_locations.json'));
        file_put_contents($this->tempDir.'/full/starmap_positions.json', '{"sentinel":true}');
        file_put_contents($this->tempDir.'/full/trade_locations.json', '{"sentinel":true}');
        $run('full', ['--filter' => 'moon']);
        self::assertSame(['sentinel' => true], $this->readJsonFile('full/starmap_positions.json'));
        self::assertSame(['sentinel' => true], $this->readJsonFile('full/trade_locations.json'));
        $run('full', ['--filter' => 'moon', '--overwrite' => true]);
        self::assertSame($fullPositions, $this->readJsonFile('full/starmap_positions.json'));
        self::assertSame($fullTrade, $this->readJsonFile('full/trade_locations.json'));
    }

    public function test_filter_does_not_overwrite_existing_companion_files(): void
    {
        $this->writeFile('Data/Game2.xml', '<Game2 />');
        $this->writeFile('Game2/moon.xml', '<StarMapObject.TestMoon name="Moon" __type="StarMapObject" __ref="31000000-0000-0000-0000-000000000002" />');
        self::assertSame(0, (new CommandTester(new GenerateCache))->execute(['path' => $this->tempDir]));
        $this->writeFile('starmap_positions.json', '{"sentinel":true}');
        $this->writeFile('trade_locations.json', '{"sentinel":true}');
        self::assertSame(0, (new CommandTester(new LoadStarmap))->execute(['scDataPath' => $this->tempDir, 'jsonOutPath' => $this->tempDir, '--filter' => 'moon']));
        self::assertSame(['sentinel' => true], $this->readJsonFile('starmap_positions.json'));
        self::assertSame(['sentinel' => true], $this->readJsonFile('trade_locations.json'));
    }

    private function writeSocpak(string $relativePath, string $entryName, string $xml): void
    {
        $path = $this->tempDir.DIRECTORY_SEPARATOR.$relativePath;
        $directory = dirname($path);

        if (! is_dir($directory)) {
            self::assertTrue(mkdir($directory, 0777, true));
        }

        $zip = new ZipArchive;
        self::assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        self::assertTrue($zip->addFromString($entryName, trim($xml).PHP_EOL));
        self::assertTrue($zip->close());
    }
}
