<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Commands;

use Octfx\ScDataDumper\Commands\GenerateCache;
use Octfx\ScDataDumper\Services\ServiceFactory;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use ZipArchive;

final class GenerateCacheCommandTest extends ScDataTestCase
{
    private const string PLANET_UUID = '30000000-0000-0000-0000-000000000001';

    private const string GROUP_PATH = 'Data/libs/foundry/records/shared.xml';

    private const string GROUP_OPEN = '<Records __path="libs/foundry/records/shared.xml">';

    public function test_generate_cache_uses_the_selected_input_for_cave_mappings(): void
    {
        $this->writePlanet('build-a', 'PlanetA');
        $this->writePlanet('build-b', 'PlanetB');
        $this->writeCaveArchive('build-b');

        $this->generateCache($this->tempDir.'/build-a');
        $this->warmPlanetLookup($this->tempDir.'/build-a');

        $this->generateCache($this->tempDir.'/build-b');

        $this->assertPlanetMaps('build-b', 'PlanetB');
    }

    public function test_generate_cache_resolves_relative_inputs_for_cave_mappings(): void
    {
        $this->writePlanet('build-a/input', 'PlanetA');
        $this->writePlanet('build-b/input', 'PlanetB');
        $this->generateCache($this->tempDir.'/build-a/input');
        $this->generateCache($this->tempDir.'/build-b/input');
        $this->writeCaveArchive('build-b/input');

        $originalDir = getcwd();

        self::assertNotFalse($originalDir);

        try {
            self::assertTrue(chdir($this->tempDir.'/build-a'));
            $this->warmPlanetLookup('input');

            self::assertTrue(chdir($this->tempDir.'/build-b'));
            $this->generateCache('input');
        } finally {
            self::assertTrue(chdir($originalDir));
        }

        $this->assertPlanetMaps('build-b/input', 'PlanetB');
    }

    public function test_generate_cache_overwrite_uses_rebuilt_records_for_cave_mappings(): void
    {
        $this->writePlanet('build-a', 'PlanetA');
        $this->writeCaveArchive('build-a');
        $this->generateCache($this->tempDir.'/build-a');
        $this->assertPlanetMaps('build-a', 'PlanetA');
        $this->warmPlanetLookup($this->tempDir.'/build-a');

        $this->writePlanet('build-a', 'PlanetB');
        $this->generateCache($this->tempDir.'/build-a/.', overwrite: true);

        $this->assertPlanetMaps('build-a', 'PlanetB');
    }

    public function test_empty_input_fails_without_maps_and_can_retry(): void
    {
        foreach (['empty', 'root-only'] as $build) {
            $this->writeFile("$build/Data/Game2.xml", '<Game2 />');

            if ($build === 'empty') {
                unlink($this->tempDir."/$build/Data/Game2.xml");
            }

            $tester = new CommandTester(new GenerateCache);

            $tester->execute(['path' => $this->tempDir."/$build"]);
            self::assertSame(Command::FAILURE, $tester->getStatusCode(), $tester->getDisplay());
            self::assertStringContainsString('records', $tester->getDisplay());
            self::assertSame([], glob($this->tempDir."/$build/*Map-*.json"));

            $this->writePlanet($build, 'PlanetA');
            $this->generateCache($this->tempDir."/$build");

            $map = $this->readJsonFile(sprintf('%s/uuidToClassMap-%s.json', $build, PHP_OS_FAMILY));

            self::assertSame('PlanetA', $map[self::PLANET_UUID] ?? null);
            $this->generateCache($this->tempDir."/$build");
            self::assertSame($map, $this->readJsonFile(sprintf('%s/uuidToClassMap-%s.json', $build, PHP_OS_FAMILY)));
        }
    }

    public function test_indexes_extracted_and_pre_extracted_records(): void
    {
        $this->writeFile('extracted/Data/Game2.xml', sprintf(
            '<DataForge><Tag.Extracted __ref="%s" __path="libs/tags/extracted.xml" /></DataForge>',
            self::PLANET_UUID,
        ));

        $this->generateCache($this->tempDir.'/extracted');

        $map = $this->readJsonFile(sprintf('extracted/uuidToClassMap-%s.json', PHP_OS_FAMILY));

        self::assertSame('Extracted', $map[self::PLANET_UUID] ?? null);

        $this->writeFile('pre-extracted/Game2/planet.xml', sprintf(
            '<StarMapObject.PlanetA __ref="%s" />', self::PLANET_UUID,
        ));

        $this->generateCache($this->tempDir.'/pre-extracted');

        $map = $this->readJsonFile(sprintf('pre-extracted/uuidToClassMap-%s.json', PHP_OS_FAMILY));

        self::assertSame('PlanetA', $map[self::PLANET_UUID] ?? null);
    }

    public function test_indexes_upstream_singletons_and_direct_children_of_groups(): void
    {
        $tag = <<<'XML'
            <Tag.First __type="Tag" __ref="10000000-0000-0000-0000-000000000001" __path="libs/foundry/records/shared.xml" __team="tags">
                <Nested __ref="10000000-0000-0000-0000-000000000004" __path="libs/foundry/records/nested.xml" value="a &amp; b" />
            </Tag.First>
            XML;
        $mission = '<MissionBrokerEntry.Second __ref="10000000-0000-0000-0000-000000000002" __path="libs/foundry/records/shared.xml" />';
        $group = self::GROUP_OPEN."\n$tag\n$mission\n</Records>";
        $singleton = '<Tag.Single __ref="10000000-0000-0000-0000-000000000003" __path="libs/foundry/records/single.xml" />';
        $groupPath = $this->writeFile(self::GROUP_PATH, $group);
        $singletonPath = $this->writeFile('Data/libs/foundry/records/single.xml', $singleton);
        $tester = new CommandTester(new GenerateCache);

        self::assertSame(Command::SUCCESS, $tester->execute(['path' => $this->tempDir]), $tester->getDisplay());

        $uuidPaths = $this->readJsonFile(sprintf('uuidToPathMap-%s.json', PHP_OS_FAMILY));
        $classPaths = $this->readJsonFile(sprintf('classToPathMap-%s.json', PHP_OS_FAMILY));
        $root = realpath($this->tempDir);

        self::assertNotFalse($root);

        $splitDir = str_replace('\\', '/', $root).'/Game2/libs/foundry/records';
        $tagPath = $splitDir.'/10000000-0000-0000-0000-000000000001.xml';
        $missionPath = $splitDir.'/10000000-0000-0000-0000-000000000002.xml';

        self::assertCount(3, $uuidPaths);
        self::assertSame($tagPath, $uuidPaths['10000000-0000-0000-0000-000000000001']);
        self::assertSame($missionPath, $uuidPaths['10000000-0000-0000-0000-000000000002']);
        self::assertSame($singletonPath, $uuidPaths['10000000-0000-0000-0000-000000000003']);
        self::assertSame($tagPath, $classPaths['Tag']['First']);
        self::assertSame($missionPath, $classPaths['MissionBrokerEntry']['Second']);
        self::assertSame($singletonPath, $classPaths['Tag']['Single']);
        self::assertXmlStringEqualsXmlFile($tagPath, $tag);
        self::assertXmlStringEqualsXmlFile($missionPath, $mission);
        self::assertFileDoesNotExist($splitDir.'/10000000-0000-0000-0000-000000000004.xml');
        self::assertSame($group.PHP_EOL, file_get_contents($groupPath));
        self::assertSame($singleton.PHP_EOL, file_get_contents($singletonPath));
        self::assertStringNotContainsString('Game2.xml not found', $tester->getDisplay());
    }

    public function test_overwrite_removes_obsolete_grouped_records_even_after_the_last_group_disappears(): void
    {
        $firstId = '10000000-0000-0000-0000-000000000001';
        $secondId = '10000000-0000-0000-0000-000000000002';
        $first = '<Tag.First __ref="'.$firstId.'" __path="libs/foundry/records/shared.xml" />';
        $second = '<Tag.Second __ref="'.$secondId.'" __path="libs/foundry/records/shared.xml" />';
        $groupPath = $this->writeFile(self::GROUP_PATH, self::GROUP_OPEN.$first.$second.'</Records>');
        $singlePath = $this->writeFile('Data/libs/foundry/records/single.xml', '<Tag.Single __ref="'.self::PLANET_UUID.'" />');
        $uuidMapFile = sprintf('uuidToPathMap-%s.json', PHP_OS_FAMILY);
        $classMapFile = sprintf('classToPathMap-%s.json', PHP_OS_FAMILY);

        $this->generateCache($this->tempDir);

        $original = $this->readJsonFile($uuidMapFile);

        $this->writeFile(self::GROUP_PATH, self::GROUP_OPEN.$first.'</Records>');
        $this->generateCache($this->tempDir);
        self::assertSame($original, $this->readJsonFile($uuidMapFile));

        $this->generateCache($this->tempDir, overwrite: true);

        self::assertFileDoesNotExist($original[$secondId]);
        self::assertArrayNotHasKey($secondId, $this->readJsonFile($uuidMapFile));
        self::assertArrayNotHasKey('Second', $this->readJsonFile($classMapFile)['Tag']);
        self::assertFileExists($original[$firstId]);

        self::assertTrue(unlink($groupPath));
        $this->generateCache($this->tempDir, overwrite: true);

        self::assertFileDoesNotExist($original[$firstId]);
        self::assertSame([self::PLANET_UUID => $singlePath], $this->readJsonFile($uuidMapFile));
        self::assertSame(['Tag' => ['Single' => $singlePath]], $this->readJsonFile($classMapFile));
    }

    public function test_empty_grouped_rebuild_removes_stale_maps_and_can_retry(): void
    {
        $record = '<Tag.First __ref="'.self::PLANET_UUID.'" __path="libs/foundry/records/shared.xml" />';
        $groupPath = $this->writeFile(self::GROUP_PATH, self::GROUP_OPEN.$record.'</Records>');
        $mapFile = sprintf('uuidToPathMap-%s.json', PHP_OS_FAMILY);

        $this->generateCache($this->tempDir);

        $path = $this->readJsonFile($mapFile)[self::PLANET_UUID];

        self::assertTrue(unlink($groupPath));

        $tester = new CommandTester(new GenerateCache);

        self::assertSame(Command::FAILURE, $tester->execute(['path' => $this->tempDir, '--overwrite' => true]), $tester->getDisplay());
        self::assertStringContainsString('No usable records found', $tester->getDisplay());
        self::assertFileDoesNotExist($path);
        self::assertSame([], glob($this->tempDir.'/*Map-*.json'));

        $singleton = $this->writeFile('Data/libs/foundry/records/first.xml', $record);

        $this->generateCache($this->tempDir);
        self::assertSame([self::PLANET_UUID => $singleton], $this->readJsonFile($mapFile));
    }

    public function test_indexes_standalone_records_beside_xml_without_a_root(): void
    {
        $record = $this->writeFile('Data/libs/foundry/records/single.xml', '<Tag.Single __ref="'.self::PLANET_UUID.'" />');

        $this->writeFile('Data/libs/foundry/records/empty.xml', '');

        $previous = libxml_use_internal_errors(true);

        try {
            $this->generateCache($this->tempDir);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        self::assertSame([self::PLANET_UUID => $record], $this->readJsonFile(sprintf('uuidToPathMap-%s.json', PHP_OS_FAMILY)));
        self::assertDirectoryDoesNotExist($this->tempDir.'/Game2');
    }

    public function test_rejects_mixed_imports_without_changing_the_inputs(): void
    {
        foreach (['Data/Game2.xml', 'Game2/legacy.xml'] as $index => $legacyPath) {
            $build = "mixed-$index";
            $legacy = '<DataForge><Tag.Legacy __ref="'.self::PLANET_UUID.'" __path="libs/legacy.xml" /></DataForge>';
            $group = self::GROUP_OPEN.'<Tag.New __ref="10000000-0000-0000-0000-000000000001" __path="libs/foundry/records/shared.xml" /></Records>';
            $legacyFile = $this->writeFile("$build/$legacyPath", $legacy);
            $groupFile = $this->writeFile($build.'/'.self::GROUP_PATH, $group);
            $tester = new CommandTester(new GenerateCache);

            self::assertSame(Command::FAILURE, $tester->execute(['path' => $this->tempDir."/$build"]), $tester->getDisplay());
            self::assertStringContainsString('Use a fresh import', $tester->getDisplay());
            self::assertSame([], glob($this->tempDir."/$build/*Map-*.json"));
            self::assertSame($legacy.PHP_EOL, file_get_contents($legacyFile));
            self::assertSame($group.PHP_EOL, file_get_contents($groupFile));
        }
    }

    public function test_grouped_rebuild_rejects_unowned_files_in_generated_tree(): void
    {
        $record = '<Tag.First __ref="'.self::PLANET_UUID.'" __path="libs/foundry/records/shared.xml" />';

        $this->writeFile(self::GROUP_PATH, self::GROUP_OPEN.$record.'</Records>');
        $this->generateCache($this->tempDir);

        $path = $this->writeFile('Game2/libs/foundry/records/10000000-0000-0000-0000-000000000001.xml', '<MyNotes />');
        $tester = new CommandTester(new GenerateCache);

        self::assertSame(Command::FAILURE, $tester->execute(['path' => $this->tempDir, '--overwrite' => true]), $tester->getDisplay());
        self::assertStringContainsString('Use a fresh import', $tester->getDisplay());
        self::assertSame('<MyNotes />'.PHP_EOL, file_get_contents($path));
    }

    #[DataProvider('invalidRecordGroups')]
    public function test_rejects_invalid_groups_without_publishing_a_partial_cache(string $invalidChild, string $wrapperAttribute = ''): void
    {
        $firstId = '10000000-0000-0000-0000-000000000001';
        $first = '<Tag.First __ref="'.$firstId.'" __path="libs/foundry/records/shared.xml" />';
        $group = str_replace('<Records', '<Records'.$wrapperAttribute, self::GROUP_OPEN).$first.$invalidChild.'</Records>';
        $groupPath = $this->writeFile(self::GROUP_PATH, $group);
        $tester = new CommandTester(new GenerateCache);

        self::assertSame(Command::FAILURE, $tester->execute(['path' => $this->tempDir]), $tester->getDisplay());
        self::assertStringContainsString('shared.xml', $tester->getDisplay());
        self::assertSame([], glob($this->tempDir.'/*Map-*.json'));
        self::assertDirectoryDoesNotExist($this->tempDir.'/Game2');
        self::assertSame($group.PHP_EOL, file_get_contents($groupPath));

        $this->writeFile(self::GROUP_PATH, self::GROUP_OPEN.$first.'</Records>');
        $this->generateCache($this->tempDir);

        $uuidPaths = $this->readJsonFile(sprintf('uuidToPathMap-%s.json', PHP_OS_FAMILY));

        self::assertCount(1, $uuidPaths);
        self::assertFileExists($uuidPaths[$firstId]);
    }

    public static function invalidRecordGroups(): iterable
    {
        yield 'wrapper has a record UUID' => ['', ' __ref="10000000-0000-0000-0000-000000000002"'];
        yield 'malformed XML' => ['<Tag.Bad>'];
        yield 'missing UUID' => ['<Tag.Bad __path="libs/foundry/records/shared.xml" />'];
        yield 'missing path' => ['<Tag.Bad __ref="10000000-0000-0000-0000-000000000002" />'];
        yield 'unsafe path' => ['<Tag.Bad __ref="10000000-0000-0000-0000-000000000002" __path="../outside.xml" />'];
        yield 'blocked output directory' => ['<Tag.Bad __ref="10000000-0000-0000-0000-000000000002" __path="libs/foundry/records/10000000-0000-0000-0000-000000000001.xml/blocked.xml" />'];
    }

    public function test_failed_group_rebuild_keeps_the_previous_records_and_maps(): void
    {
        $record = '<Tag.Found __ref="'.self::PLANET_UUID.'" __path="libs/foundry/records/shared.xml" value="previous" />';
        $oldGroup = self::GROUP_OPEN.$record.'</Records>';
        $mapFile = sprintf('uuidToPathMap-%s.json', PHP_OS_FAMILY);

        $this->writeFile(self::GROUP_PATH, $oldGroup);
        $this->generateCache($this->tempDir);

        $map = $this->readJsonFile($mapFile);
        $invalidGroup = str_replace(['previous', '</Records>'], ['changed', '<Tag.Bad /></Records>'], $oldGroup);

        $this->writeFile(self::GROUP_PATH, $invalidGroup);

        $tester = new CommandTester(new GenerateCache);

        self::assertSame(Command::FAILURE, $tester->execute(['path' => $this->tempDir, '--overwrite' => true]), $tester->getDisplay());
        self::assertSame($map, $this->readJsonFile($mapFile));
        self::assertXmlStringEqualsXmlFile($map[self::PLANET_UUID], $record);
    }

    public function test_typed_services_use_their_own_record_uuid(): void
    {
        $this->writeFile('Game2/mission.xml', '<MissionBrokerEntry.Shared __ref="11111111-1111-1111-1111-111111111111" />');
        $this->writeFile('Game2/generator.xml', '<ContractGenerator.Shared __ref="22222222-2222-2222-2222-222222222222" />');
        $this->generateCache($this->tempDir);
        new ServiceFactory($this->tempDir)->initialize();

        $mission = ServiceFactory::getMissionBrokerService();
        $generator = ServiceFactory::getContractGeneratorService();

        self::assertSame('Shared', $mission->getByReference('11111111-1111-1111-1111-111111111111')?->getClassName());
        self::assertNull($mission->getByReference('22222222-2222-2222-2222-222222222222'));
        self::assertSame('Shared', $generator->getByReference('22222222-2222-2222-2222-222222222222')?->getClassName());
        self::assertNull($generator->getByReference('11111111-1111-1111-1111-111111111111'));
        self::assertCount(1, iterator_to_array($mission->iterator()));
        self::assertCount(1, iterator_to_array($generator->iterator()));
    }

    private function writePlanet(string $build, string $className): void
    {
        $this->writeFile("$build/Data/Game2.xml", '<Game2 />');
        $this->writeFile(
            "$build/Game2/libs/foundry/records/starmap/pu/system/stanton/planet.xml",
            sprintf('<StarMapObject.%s __type="StarMapObject" __ref="%s" />', $className, self::PLANET_UUID),
        );
    }

    private function writeCaveArchive(string $build): void
    {
        $systemDir = $this->tempDir."/$build/Data/ObjectContainers/PU/system/stanton";

        self::assertTrue(mkdir($systemDir, 0777, true));

        $archive = new ZipArchive;

        self::assertTrue($archive->open($systemDir.'/planet.socpak', ZipArchive::CREATE));
        self::assertTrue($archive->addFromString('planet.xml', sprintf(
            <<<'XML'
            <ObjectContainer>
                <ChildObjectContainers>
                    <Child name="Data/objectcontainers/cave/rock1/system/rock_occu_1.socpak" starMapRecord="%s" />
                </ChildObjectContainers>
            </ObjectContainer>
            XML,
            self::PLANET_UUID,
        )));

        self::assertTrue($archive->close());
    }

    private function generateCache(string $path, bool $overwrite = false): void
    {
        $tester = new CommandTester(new GenerateCache);

        $tester->execute(['path' => $path, '--overwrite' => $overwrite]);
        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
    }

    private function warmPlanetLookup(string $path): void
    {
        new ServiceFactory($path)->initialize();
        self::assertSame('PlanetA', ServiceFactory::getFoundryLookupService()->getStarMapObjectByReference(self::PLANET_UUID)?->getClassName());
    }

    private function assertPlanetMaps(string $build, string $className): void
    {
        $uuidToClassMap = $this->readJsonFile(sprintf('%s/uuidToClassMap-%s.json', $build, PHP_OS_FAMILY));

        self::assertSame($className, $uuidToClassMap[self::PLANET_UUID] ?? null);

        $caveMappings = $this->readJsonFile($build.'/cave_mappings.json');

        self::assertSame([$className], $caveMappings['Stanton']['rock']['occupied'] ?? null);
    }
}
