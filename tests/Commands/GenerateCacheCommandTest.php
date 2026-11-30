<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Commands;

use Octfx\ScDataDumper\Commands\GenerateCache;
use Octfx\ScDataDumper\Services\ServiceFactory;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use ZipArchive;

final class GenerateCacheCommandTest extends ScDataTestCase
{
    private const string PLANET_UUID = '30000000-0000-0000-0000-000000000001';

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
            '<Game2><Tag.Extracted __ref="%s" __path="libs/tags/extracted.xml" /></Game2>',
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
