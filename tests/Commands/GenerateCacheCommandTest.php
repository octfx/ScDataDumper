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

        $this->generateCache('build-a');
        $this->warmPlanetLookup('build-a');

        $this->generateCache('build-b');

        $this->assertPlanetMaps('build-b', 'PlanetB');
    }

    public function test_generate_cache_overwrite_uses_rebuilt_records_for_cave_mappings(): void
    {
        $this->writePlanet('build-a', 'PlanetA');
        $this->writeCaveArchive('build-a');
        $this->generateCache('build-a');
        $this->assertPlanetMaps('build-a', 'PlanetA');
        $this->warmPlanetLookup('build-a');

        $this->writePlanet('build-a', 'PlanetB');
        $this->generateCache('build-a', overwrite: true);

        $this->assertPlanetMaps('build-a', 'PlanetB');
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

    private function generateCache(string $build, bool $overwrite = false): void
    {
        $tester = new CommandTester(new GenerateCache);
        $tester->execute(['path' => $this->tempDir.'/'.$build, '--overwrite' => $overwrite]);
        self::assertSame(Command::SUCCESS, $tester->getStatusCode(), $tester->getDisplay());
    }

    private function warmPlanetLookup(string $build): void
    {
        new ServiceFactory($this->tempDir.'/'.$build)->initialize();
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
