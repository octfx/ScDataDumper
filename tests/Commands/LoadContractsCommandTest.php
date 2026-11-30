<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Commands;

use Octfx\ScDataDumper\Commands\LoadContracts;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class LoadContractsCommandTest extends ScDataTestCase
{
    public function test_load_contracts_exports_a_numeric_broker_token_as_text(): void
    {
        $uuid = 'ee000000-0000-0000-0000-000000000001';
        $recordPath = 'libs/foundry/records/missionbroker/test_count.xml';
        $path = $this->writeFile('Game2/'.$recordPath, <<<XML
        <MissionBrokerEntry.TestCount __type="MissionBrokerEntry" __ref="{$uuid}" __path="{$recordPath}" title="@objective_label">
            <properties>
                <MissionProperty extendedTextToken="KillCount">
                    <value><MissionPropertyValue_StringHash><options>
                        <MissionPropertyValueOption_StringHash textId="@objective_count" />
                    </options></MissionPropertyValue_StringHash></value>
                </MissionProperty>
            </properties>
        </MissionBrokerEntry.TestCount>
        XML);

        $this->writeCacheFiles(
            classToPathMap: ['MissionBrokerEntry' => ['TestCount' => $path]],
            uuidToPathMap: [$uuid => $path],
        );

        $this->writeFile('Data/Localization/english/global.ini', <<<'INI'
        objective_label=Defeat ~mission(KillCount) targets.
        objective_count=8
        INI);

        $this->loadContracts();

        $contract = $this->readJsonFile('contracts/'.$uuid.'.json');

        self::assertSame('Defeat 8 targets.', $contract['DisplayTitle']);
        self::assertSame(['8'], $contract['MissionTokens']['KillCount']);
    }

    private function loadContracts(): void
    {
        $this->writeFile('socpak_mappings.json', '{}');

        $tester = new CommandTester(new LoadContracts);

        $tester->execute([
            'scDataPath' => $this->tempDir,
            'jsonOutPath' => $this->tempDir,
        ]);

        $tester->assertCommandIsSuccessful();
    }
}
