<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Commands;

use Octfx\ScDataDumper\Commands\WikiSyncCommand;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class WikiSyncCommandTest extends ScDataTestCase
{
    public function test_sync_writes_cargo_grid_overrides_by_inventory_container_uuid(): void
    {
        $tester = $this->syncWithCargoGridPage(<<<'WIKI'
{| class="wikitable"
! UUID !! Label !! Expected Max Size (m) !! Override Max Size (m) !! Source
|-
| 54e1e16b-4c06-43d5-b957-8ccd42d3c851 || RSI Hermes main grid || 1.25, 1.25, 1.25 || 2.5, 10.0, 2.5 || https://robertsspaceindustries.com/en/comm-link/engineering/20978-Q-A-RSI-Hermes
|-
| || || || ||
|}
WIKI);

        self::assertSame(Command::SUCCESS, $tester->getStatusCode());
        self::assertSame([
            '54e1e16b-4c06-43d5-b957-8ccd42d3c851' => [
                'expected_max_size' => ['x' => 1.25, 'y' => 1.25, 'z' => 1.25],
                'override_max_size' => ['x' => 2.5, 'y' => 10, 'z' => 2.5],
            ],
        ], $this->readJsonFile('wiki_cargo_grids.json'));
    }

    public function test_sync_fails_without_replacing_the_cargo_grid_file_when_the_page_is_unavailable(): void
    {
        $previousSync = "{}\n";
        $path = $this->writeFile('wiki_cargo_grids.json', $previousSync);

        $tester = $this->syncWithCargoGridPage(null);

        self::assertSame(Command::FAILURE, $tester->getStatusCode());
        self::assertStringContainsString('Could not fetch cargo grid overrides', $tester->getDisplay());
        self::assertSame($previousSync, file_get_contents($path));
    }

    private function syncWithCargoGridPage(?string $wikitext): CommandTester
    {
        $command = new class($wikitext) extends WikiSyncCommand
        {
            public function __construct(private readonly ?string $wikitext)
            {
                parent::__construct('wiki:sync');
            }

            protected function fetchPageContent(string $page): ?string
            {
                return match ($page) {
                    'Module:Manufacturers/data.json' => '{}',
                    'Star_Citizen_Wiki:SCWAPI/items', 'Star_Citizen_Wiki:SCWAPI/vehicles' => "{| class=\"wikitable\"\n! UUID\n|}",
                    'Star_Citizen_Wiki:SCWAPI/cargo_grids' => $this->wikitext,
                };
            }
        };
        $tester = new CommandTester($command);

        $tester->execute(['--import-dir' => $this->tempDir]);

        return $tester;
    }
}
