<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Commands;

use Octfx\ScDataDumper\Commands\LoadContracts;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;
use PHPUnit\Framework\Attributes\TestWith;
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

    #[TestWith(['Local', 'Local details', false, true, ['Title' => 'Local', 'Description' => 'Local details']], 'literal overrides with broker')]
    #[TestWith(['Local', 'Local details', true, false, ['Title' => 'Local', 'Description' => 'Local details']], 'literal overrides with template')]
    #[TestWith(['@entry_title', '@entry_description', true, true, ['Title' => 'Entry title', 'TitleKey' => 'entry_title', 'Description' => 'Entry details', 'DescriptionKey' => 'entry_description']], 'localized overrides')]
    #[TestWith(['@entry_title', null, true, true, ['Title' => 'Entry title', 'TitleKey' => 'entry_title', 'Description' => 'Template details', 'DescriptionKey' => 'template_description']], 'independent selection')]
    #[TestWith([null, null, true, true, ['Title' => 'Template title', 'TitleKey' => 'template_title', 'Description' => 'Template details', 'DescriptionKey' => 'template_description']], 'template text')]
    #[TestWith(['@missing_title', '@missing_description', true, true, ['Title' => 'Template title', 'TitleKey' => 'template_title', 'Description' => 'Template details', 'DescriptionKey' => 'template_description']], 'unresolved overrides with valid template')]
    #[TestWith(['@missing_title', '@missing_description', false, true, ['Title' => 'Broker title', 'TitleKey' => 'pickup', 'Description' => 'Broker details', 'DescriptionKey' => 'broker_description']], 'broker fallback')]
    #[TestWith(['@missing_title', '@missing_description', false, false, ['Title' => '', 'Description' => '']], 'no translations or fallback')]
    public function test_generated_contract_text_and_keys_use_the_same_source(
        ?string $titleOverride,
        ?string $descriptionOverride,
        bool $hasTemplateText,
        bool $hasBroker,
        array $expected,
    ): void {
        $entryUuid = 'ee000000-0000-0000-0000-000000000010';
        $templateUuid = 'ee000000-0000-0000-0000-000000000011';
        $brokerUuid = 'ee000000-0000-0000-0000-000000000012';
        $contractTemplate = $this->writeFile('Game2/libs/foundry/records/contracts/contracttemplates/test_text.xml', sprintf(
            <<<'XML'
            <ContractTemplate.TestText __type="ContractTemplate" __ref="%1$s">
                <contractDisplayInfo><ContractDisplayInfo><displayString>
                    <LocID value="%2$s" /><LocID value="%2$s" /><LocID value="%3$s" />
                </displayString></ContractDisplayInfo></contractDisplayInfo>
            </ContractTemplate.TestText>
            XML,
            $templateUuid,
            $hasTemplateText ? '@template_title' : '@LOC_UNINITIALIZED',
            $hasTemplateText ? '@template_description' : '@LOC_UNINITIALIZED',
        ));
        $broker = $this->writeFile('Game2/libs/foundry/records/missionbroker/test_text.xml', <<<XML
        <MissionBrokerEntry.TestText __type="MissionBrokerEntry" __ref="{$brokerUuid}" title="@pickup" description="@broker_description" />
        XML);
        $brokerAttribute = $hasBroker ? 'missionBrokerEntry="'.$brokerUuid.'"' : '';
        $overrides = '';

        foreach (['Title' => $titleOverride, 'Description' => $descriptionOverride] as $param => $value) {
            if ($value !== null) {
                $overrides .= '<ContractStringParam param="'.$param.'" value="'.$value.'" />';
            }
        }

        $this->writeContractGenerator(<<<XML
        <Contract id="{$entryUuid}" template="{$templateUuid}" {$brokerAttribute}>
            <paramOverrides><stringParamOverrides>{$overrides}</stringParamOverrides></paramOverrides>
        </Contract>
        XML, [$templateUuid => $contractTemplate, $brokerUuid => $broker]);

        $this->writeFile('Data/Localization/english/global.ini', <<<'INI'
        entry_title=Entry title
        entry_description=Entry details
        template_title=Template title
        template_description=Template details
        pickup=Broker title
        broker_description=Broker details
        INI);

        $this->loadContracts();

        $contract = $this->readJsonFile('contracts/'.$entryUuid.'.json');
        $fields = ['Title', 'TitleKey', 'Description', 'DescriptionKey'];

        self::assertSame($expected, array_intersect_key($contract, array_flip($fields)));
    }

    public function test_generated_contract_chain_summaries_use_the_linked_contract_title(): void
    {
        $firstUuid = 'ee000000-0000-0000-0000-000000000021';
        $secondUuid = 'ee000000-0000-0000-0000-000000000022';
        $brokerUuid = 'ee000000-0000-0000-0000-000000000023';
        $tagUuid = 'ee000000-0000-0000-0000-000000000024';
        $broker = $this->writeFile('Game2/libs/foundry/records/missionbroker/test_chain.xml', <<<XML
        <MissionBrokerEntry.TestChain __type="MissionBrokerEntry" __ref="{$brokerUuid}" title="@broker_title" />
        XML);

        $this->writeContractGenerator(<<<XML
        <Contract id="{$firstUuid}" missionBrokerEntry="{$brokerUuid}">
            <contractResults><contractResults><ContractResult_CompletionTags><completionTags>
                <ContractResult_CompletionTag tag="{$tagUuid}" count="1" />
            </completionTags></ContractResult_CompletionTags></contractResults></contractResults>
        </Contract>
        <Contract id="{$secondUuid}">
            <paramOverrides><stringParamOverrides>
                <ContractStringParam param="Title" value="@followup_title" />
            </stringParamOverrides></paramOverrides>
            <additionalPrerequisites><ContractPrerequisite_CompletedContractTags requiredCountValue="1">
                <requiredCompletedContractTags><tags><Reference value="{$tagUuid}" /></tags></requiredCompletedContractTags>
            </ContractPrerequisite_CompletedContractTags></additionalPrerequisites>
        </Contract>
        XML, [$brokerUuid => $broker]);

        $this->writeFile('Data/Localization/english/global.ini', <<<'INI'
        broker_title=Visit ~mission(Site)
        followup_title=Report ~mission(Site)
        INI);

        $this->loadContracts();

        $first = $this->readJsonFile('contracts/'.$firstUuid.'.json');
        $second = $this->readJsonFile('contracts/'.$secondUuid.'.json');

        self::assertSame('Visit ~mission(Site)', $first['Title']);
        self::assertSame('Visit [Site]', $first['DisplayTitle']);
        self::assertSame('Report ~mission(Site)', $second['Title']);
        self::assertSame('Report [Site]', $second['DisplayTitle']);
        self::assertSame([['UUID' => $firstUuid, 'Title' => $first['Title']]], $second['Prerequisites'][0]['RequiredMissions']);
        self::assertSame([['UUID' => $secondUuid, 'Title' => $second['Title']]], $first['CompletionTags'][0]['UnlocksMissions']);
    }

    private function writeContractGenerator(string $contracts, array $references): void
    {
        $uuid = 'ee000000-0000-0000-0000-000000000002';
        $path = $this->writeFile('Game2/libs/foundry/records/contracts/contractgenerator/test.xml', <<<XML
        <ContractGenerator.Test __type="ContractGenerator" __ref="{$uuid}">
            <generators><ContractGeneratorHandler_Recovery>
                <contracts>{$contracts}</contracts>
            </ContractGeneratorHandler_Recovery></generators>
        </ContractGenerator.Test>
        XML);

        $this->writeCacheFiles(
            classToPathMap: ['ContractGenerator' => ['Test' => $path]],
            uuidToPathMap: [$uuid => $path] + $references,
        );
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
