<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Commands;

use Octfx\ScDataDumper\Commands\LoadContracts;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Console\Tester\CommandTester;

final class LoadContractsCommandTest extends ScDataTestCase
{
    private const string HURSTON_UUID = '551af60b-7727-4936-acc7-763d25d7a1de';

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

    #[TestWith(['hasPersonalCooldown="1" instanceHasLifeTime="0"', ['HasPersonalCooldown' => true], ['InstanceHasLifeTime' => false]], 'enabled cooldown and disabled lifetime')]
    #[TestWith(['hasPersonalCooldown="0" instanceHasLifeTime="1"', ['HasPersonalCooldown' => false], ['InstanceHasLifeTime' => true]], 'disabled cooldown and enabled lifetime')]
    #[TestWith(['', [], []], 'no authored timer flags')]
    public function test_broker_exports_authored_timer_flags_without_changing_durations(
        string $timerFlags,
        array $expectedCooldownFlag,
        array $expectedLifetimeFlag,
    ): void {
        $uuid = 'ee000000-0000-0000-0000-000000000075';
        $broker = $this->writeFile('Game2/libs/foundry/records/missionbroker/test_timers.xml', <<<XML
        <MissionBrokerEntry.TestTimers __type="MissionBrokerEntry" __ref="{$uuid}" {$timerFlags}
            personalCooldownTime="60" personalCooldownTimeVariation="0"
            abandonedCooldownTime="60" abandonedCooldownTimeVariation="0"
            instanceLifeTime="45" instanceLifeTimeVariation="15" />
        XML);

        $this->writeCacheFiles(
            classToPathMap: ['MissionBrokerEntry' => ['TestTimers' => $broker]],
            uuidToPathMap: [$uuid => $broker],
        );

        $this->writeFile('Data/Localization/english/global.ini', 'unused=Unused');

        $this->loadContracts();

        $contract = $this->readJsonFile('contracts/'.$uuid.'.json');

        self::assertSame([
            'AbandonedSeconds' => 60,
            'AbandonedVariationSeconds' => 0,
            'PersonalSeconds' => 60,
            'PersonalVariationSeconds' => 0,
            ...$expectedCooldownFlag,
        ], $contract['Cooldown']);

        self::assertSame([
            'InstanceLifeTime' => 45,
            'InstanceLifeTimeVariation' => 15,
            ...$expectedLifetimeFlag,
        ], $contract['Lifetime']);
    }

    #[TestWith(['hasPersonalCooldown="0"', ['HasPersonalCooldown' => false]], 'Rayari disabled cooldown')]
    #[TestWith(['hasPersonalCooldown="1"', ['HasPersonalCooldown' => true]], 'enabled handler cooldown')]
    #[TestWith(['', []], 'no authored handler flag')]
    public function test_generated_contract_exports_handler_cooldown_flag_without_changing_timing(
        string $cooldownFlag,
        array $expectedFlag,
    ): void {
        $entryUuid = '1035d0f0-82e7-4cee-8d10-789925b3d138';
        $generatorUuid = '23257f42-2028-46e0-8a5e-9cc5abbbdb49';
        $generator = $this->writeFile('Game2/libs/foundry/records/contracts/contractgenerator/test_rayari_timers.xml', <<<XML
        <ContractGenerator.Rayari_RecoverItem __type="ContractGenerator" __ref="{$generatorUuid}">
            <generators><ContractGeneratorHandler_Career debugName="Rayari_ResourceGathering">
                <defaultAvailability {$cooldownFlag} personalCooldownTime="60" personalCooldownTimeVariation="0"
                    abandonedCooldownTime="1" abandonedCooldownTimeVariation="1" />
                <contracts><CareerContract id="{$entryUuid}" debugName="Rayari_Intro">
                    <contractLifeTime><ContractLifeTime instanceLifeTime="15" instanceLifeTimeVariation="5" /></contractLifeTime>
                </CareerContract></contracts>
            </ContractGeneratorHandler_Career></generators>
        </ContractGenerator.Rayari_RecoverItem>
        XML);

        $this->writeCacheFiles(
            classToPathMap: ['ContractGenerator' => ['Rayari_RecoverItem' => $generator]],
            uuidToPathMap: [$generatorUuid => $generator],
        );

        $this->writeFile('Data/Localization/english/global.ini', 'unused=Unused');

        $this->loadContracts();

        $contract = $this->readJsonFile('contracts/'.$entryUuid.'.json');

        self::assertSame([
            'AbandonedSeconds' => 1,
            'AbandonedVariationSeconds' => 1,
            'PersonalSeconds' => 60,
            'PersonalVariationSeconds' => 0,
            ...$expectedFlag,
        ], $contract['Cooldown']);

        self::assertSame(['InstanceLifeTime' => 15, 'InstanceLifeTimeVariation' => 5], $contract['Lifetime']);
    }

    #[TestWith([[], [['Second', 7], ['Inline', 5], ['First', 3], ['Second', 7]]], 'explicit source slots')]
    #[TestWith([[' __slot="1"' => '', 'generators[1]' => 'generators[0]'], [['Inline', 5]]], 'unmarked handler')]
    #[TestWith([[' __slot="3"' => '', 'propertyOverrides[3]' => 'propertyOverrides[0]'], [['Inline', 5]]], 'unmarked properties')]
    #[TestWith([['__slot="4"' => '__slot="2"'], [['Inline', 5]]], 'missing and duplicate contract slots')]
    #[TestWith([['propertyOverrides[3]' => 'propertyOverrides[8]'], [['Inline', 5]]], 'wrong property type')]
    #[TestWith([['value="ContractGenerator.SlotPaths.' => 'value="ContractGenerator.Other.'], [['Inline', 5]]], 'foreign generator')]
    #[TestWith([['ContractGenerator.SlotPaths.generators[1].contracts[4].paramOverrides.propertyOverrides[3]' => 'MissionProperty[001E]'], [['Inline', 5], ['First', 3]]], 'opaque pointer')]
    public function test_exports_only_shared_spawn_properties_with_proven_slots(array $replacements, array $expected): void
    {
        $fixture = file_get_contents(__DIR__.'/../Fixtures/xml/contract-generator-slot-paths.xml');

        self::assertIsString($fixture);

        $this->writeFile('Data/libs/foundry/records/contracts/contractgenerator/slot_paths.xml', strtr($fixture, $replacements));
        $this->writeFile('Data/libs/foundry/records/contracts/contracttemplates/slot_paths.xml', <<<'XML'
        <ContractTemplate.SlotPaths __ref="ee000000-0000-0000-0000-000000000085">
            <contractProperties><MissionProperty><value><MissionPropertyValue_CombinedDataSetEntries>
                <dataSetEntryProperties>
                    <MissionProperty value="ContractGenerator.SlotPaths.generators[1].contracts[4].paramOverrides.propertyOverrides[3]" friendlyValue="SharedSpawn" />
                </dataSetEntryProperties>
            </MissionPropertyValue_CombinedDataSetEntries></value></MissionProperty></contractProperties>
        </ContractTemplate.SlotPaths>
        XML);

        $this->writeFile('Data/Localization/english/global.ini', 'unused=Unused');
        $this->loadContracts();

        $rows = $this->readJsonFile('contracts/ee000000-0000-0000-0000-000000000084.json')['EntitySpawns'];

        self::assertSame($expected, array_map(static fn (array $row): array => [$row['GroupName'], $row['Amount']], $rows));
    }

    public function test_northrock_exports_direct_certification_and_negative_tag_as_separate_gates(): void
    {
        $northRockUuid = '1096135f-98fd-4b6f-9258-6f2f5a37b76f';
        $certificationUuid = 'f57525b5-844a-4cea-9937-1c71ff26aba8';
        $introductionUuid = '37cbcf74-35d4-4531-9e10-0c28e3b24d57';
        $northRockPath = $this->writeFile('Game2/libs/foundry/records/missionbroker/northrock_intro.xml', <<<XML
        <MissionBrokerEntry.PU_Bounty_PVE_Group_NorthRock_Intro __type="MissionBrokerEntry" __ref="{$northRockUuid}">
            <completionTags><tags><Reference value="{$introductionUuid}" /></tags></completionTags>
            <requiredMissions><Reference value="{$certificationUuid}" /></requiredMissions>
            <requiredCompletedMissionTags><TagSearchTerm>
                <negativeTags><Reference value="{$introductionUuid}" /></negativeTags>
            </TagSearchTerm></requiredCompletedMissionTags>
        </MissionBrokerEntry.PU_Bounty_PVE_Group_NorthRock_Intro>
        XML);
        $certificationPath = $this->writeFile('Game2/libs/foundry/records/missionbroker/certification.xml', <<<XML
        <MissionBrokerEntry.PU_CertificationMission_PVE_Medium __type="MissionBrokerEntry" __ref="{$certificationUuid}" />
        XML);

        $this->writeCacheFiles(
            classToPathMap: ['MissionBrokerEntry' => [
                'PU_Bounty_PVE_Group_NorthRock_Intro' => $northRockPath,
                'PU_CertificationMission_PVE_Medium' => $certificationPath,
            ]],
            uuidToPathMap: [$northRockUuid => $northRockPath, $certificationUuid => $certificationPath],
        );

        $this->writeExtractedTagFiles([['uuid' => $introductionUuid, 'name' => 'Introduction']]);
        $this->writeFile('Data/Localization/english/global.ini', 'unused=Unused');

        $this->loadContracts();

        $northRock = $this->readJsonFile('contracts/'.$northRockUuid.'.json');
        $directMissions = [['UUID' => $certificationUuid, 'DebugName' => 'PU_CertificationMission_PVE_Medium']];
        $introduction = [['UUID' => $introductionUuid, 'Name' => 'Introduction']];

        self::assertSame($directMissions, $northRock['RequiredMissions']);
        self::assertSame($introduction, $northRock['CompletionTags']);
        self::assertSame([
            ['RequiredCount' => 1, 'ExcludedCount' => 0, 'RequiredTags' => [], 'ExcludedTags' => [], 'RequiredMissions' => $directMissions],
            ['RequiredTags' => [], 'ExcludedTags' => $introduction],
        ], $northRock['Prerequisites']);
    }

    public function test_family_low_reliability_exports_three_tag_groups_with_the_same_name(): void
    {
        $brokerUuid = '13bbf694-0484-46e2-a370-7c2e22577c75';
        $firstTag = '1e48b03e-73e8-437d-be96-d7ea0660915b';
        $secondTag = 'b0b460e8-2443-4a60-af56-2e1cccf15d23';
        $thirdTag = 'd7f7d169-2ae7-4792-8d7e-e70984b65039';
        $broker = $this->writeFile('Game2/libs/foundry/records/missionbroker/family_low_reliability.xml', <<<XML
        <MissionBrokerEntry.PU_Bounty_PVE_Family_LowReliability __type="MissionBrokerEntry" __ref="{$brokerUuid}">
            <requiredCompletedMissionTags>
                <TagSearchTerm><positiveTags><Reference value="{$firstTag}" /></positiveTags></TagSearchTerm>
                <TagSearchTerm><positiveTags><Reference value="{$secondTag}" /></positiveTags></TagSearchTerm>
                <TagSearchTerm><positiveTags><Reference value="{$thirdTag}" /></positiveTags></TagSearchTerm>
            </requiredCompletedMissionTags>
        </MissionBrokerEntry.PU_Bounty_PVE_Family_LowReliability>
        XML);

        $this->writeCacheFiles(
            classToPathMap: ['MissionBrokerEntry' => ['PU_Bounty_PVE_Family_LowReliability' => $broker]],
            uuidToPathMap: [$brokerUuid => $broker],
        );

        $this->writeExtractedTagFiles([
            ['uuid' => $firstTag, 'name' => 'Easy'],
            ['uuid' => $secondTag, 'name' => 'Easy'],
            ['uuid' => $thirdTag, 'name' => 'Easy'],
        ]);

        $this->writeFile('Data/Localization/english/global.ini', 'unused=Unused');

        $this->loadContracts();

        $contract = $this->readJsonFile('contracts/'.$brokerUuid.'.json');

        self::assertArrayNotHasKey('RequiredMissions', $contract);
        self::assertSame([
            ['RequiredTags' => [['UUID' => $firstTag, 'Name' => 'Easy']], 'ExcludedTags' => []],
            ['RequiredTags' => [['UUID' => $secondTag, 'Name' => 'Easy']], 'ExcludedTags' => []],
            ['RequiredTags' => [['UUID' => $thirdTag, 'Name' => 'Easy']], 'ExcludedTags' => []],
        ], $contract['Prerequisites'] ?? null);
    }

    #[TestWith([false, false], 'no generator tag data')]
    #[TestWith([true, false], 'generator gates only')]
    #[TestWith([false, true], 'generator awards only')]
    public function test_linked_covalex_rehire_fills_only_missing_generator_tag_categories(bool $generatorGate, bool $generatorAward): void
    {
        $entryUuid = 'a6d62a67-ba06-4bb1-a3bb-99a4ebc9e3ec';
        $rehireBroker = 'b8f13f88-9184-4966-ac40-188ee92a127e';
        $introBroker = '88c3f363-6fbe-4324-862c-23563c0d34b3';
        $otherIntroBroker = 'ee000000-0000-0000-0000-000000000106';
        $peerUuid = 'ee000000-0000-0000-0000-000000000107';
        $introTag = '980f153f-be88-4ac0-a229-02fe1ac592b6';
        $rehireTag = '5110870f-543f-40cc-bb27-add243e50a86';
        $brokerPaths = [];

        foreach ([$introBroker, $otherIntroBroker] as $uuid) {
            $brokerPaths[$uuid] = $this->writeFile('Game2/libs/foundry/records/missionbroker/'.$uuid.'.xml', <<<XML
            <MissionBrokerEntry.Intro_{$uuid} __type="MissionBrokerEntry" __ref="{$uuid}">
                <completionTags><tags><Reference value="{$introTag}" /></tags></completionTags>
            </MissionBrokerEntry.Intro_{$uuid}>
            XML);
        }

        $brokerPaths[$rehireBroker] = $this->writeFile('Game2/libs/foundry/records/missionbroker/rehire.xml', <<<XML
        <MissionBrokerEntry.ReHire __type="MissionBrokerEntry" __ref="{$rehireBroker}">
            <requiredCompletedMissionTags><TagSearchTerm>
                <positiveTags><Reference value="{$introTag}" /></positiveTags>
                <negativeTags><Reference value="{$rehireTag}" /></negativeTags>
            </TagSearchTerm></requiredCompletedMissionTags>
            <completionTags><tags><Reference value="{$introTag}" /><Reference value="{$rehireTag}" /></tags></completionTags>
        </MissionBrokerEntry.ReHire>
        XML);
        $gate = <<<XML
        <additionalPrerequisites><ContractPrerequisite_CompletedContractTags requiredCountValue="3" excludedCountValue="0">
            <requiredCompletedContractTags><tags><Reference value="{$introTag}" /></tags></requiredCompletedContractTags>
        </ContractPrerequisite_CompletedContractTags></additionalPrerequisites>
        XML;
        $award = <<<XML
        <contractResults><contractResults><ContractResult_CompletionTags><completionTags>
            <ContractResult_CompletionTag tag="{$introTag}" count="5" />
        </completionTags></ContractResult_CompletionTags></contractResults></contractResults>
        XML;
        $entryGate = $generatorGate ? $gate : '';
        $entryAward = $generatorAward ? $award : '<contractResults />';
        $generator = $this->writeFile('Game2/libs/foundry/records/contracts/contractgenerator/covalex.xml', <<<XML
        <ContractGenerator.Covalex __type="ContractGenerator">
            <generators><ContractGeneratorHandler_Legacy><legacyContracts>
                <ContractLegacy id="{$entryUuid}" missionBrokerEntry="{$rehireBroker}">{$entryGate}{$entryAward}</ContractLegacy>
                <ContractLegacy id="{$peerUuid}">{$gate}{$award}</ContractLegacy>
            </legacyContracts></ContractGeneratorHandler_Legacy></generators>
        </ContractGenerator.Covalex>
        XML);

        $this->writeCacheFiles(
            classToPathMap: ['ContractGenerator' => ['Covalex' => $generator], 'MissionBrokerEntry' => $brokerPaths],
            uuidToPathMap: $brokerPaths,
        );

        $this->writeExtractedTagFiles([['uuid' => $introTag, 'name' => 'Intro']]);
        $this->writeFile('Data/Localization/english/global.ini', 'unused=Unused');

        $this->loadContracts();

        $linked = $this->readJsonFile('contracts/'.$entryUuid.'.json');
        $peer = $this->readJsonFile('contracts/'.$peerUuid.'.json');
        $intro = ['UUID' => $introTag, 'Name' => 'Intro'];
        $rehire = ['UUID' => $rehireTag];

        self::assertSame($entryUuid, $linked['UUID']);
        self::assertSame('legacy', $linked['entry_type']);
        self::assertFileDoesNotExist($this->tempDir.'/contracts/'.$rehireBroker.'.json');
        self::assertArrayNotHasKey('RequiredMissions', $linked);
        self::assertSame($generatorGate ? [[
            'RequiredCount' => 3,
            'ExcludedCount' => 0,
            'RequiredTags' => [$intro],
            'ExcludedTags' => [],
            'RequiredMissions' => [['UUID' => $peerUuid]],
        ]] : [['RequiredTags' => [$intro], 'ExcludedTags' => [$rehire]]], $linked['Prerequisites']);

        self::assertSame($generatorAward ? [
            $intro + ['UnlocksMissions' => [['UUID' => $peerUuid]], 'Count' => 5],
        ] : [$intro, $rehire], $linked['CompletionTags'] ?? null);

        self::assertSame($generatorAward ? [['UUID' => $entryUuid]] : [], $peer['Prerequisites'][0]['RequiredMissions']);
        self::assertSame($generatorGate ? [['UUID' => $entryUuid]] : [], $peer['CompletionTags'][0]['UnlocksMissions']);

        foreach ([$introBroker, $otherIntroBroker] as $uuid) {
            $standalone = $this->readJsonFile('contracts/'.$uuid.'.json');

            self::assertSame([$intro], $standalone['CompletionTags']);
            self::assertArrayNotHasKey('RequiredMissions', $standalone);
        }
    }

    public function test_subcontract_tag_gates_stay_with_their_variant_and_locations(): void
    {
        $parent = '3d3b9d80-bfab-45c6-8e50-b278b737d044';
        $first = 'bb45fb34-6a7a-44f8-9dbd-c2128d107612';
        $second = '8bc333f8-eb70-4cdc-815f-044b52f40599';
        $third = 'fcc6fb3c-14a2-4cbb-9c3b-0fd522746d4b';
        $ungated = 'db1892da-bf10-4768-a876-3c2512bc8d44';
        $award = 'ee000000-0000-0000-0000-000000000108';
        $shubinTag = '9bbb0de3-76b0-4021-a3b2-fbd236e6b136';
        $otherTag = 'ee000000-0000-0000-0000-000000000109';
        $pyro2 = '7a2e709c-042a-4c46-b776-0c66a587af4f';
        $pyro5 = '9a5db783-28de-42fc-97b8-4e9adb34d561';
        $monox = 'ee842006-2374-4fe9-939d-8f02ac8cd4f3';
        $ignis = 'ee000000-0000-0000-0000-000000000110';
        $hurston = self::HURSTON_UUID;
        $references = [];

        foreach ([$monox => 'Monox', $ignis => 'Ignis', $hurston => 'Hurston'] as $uuid => $name) {
            $references[$uuid] = $this->writeFile('Game2/libs/foundry/records/starmap/pu/'.$uuid.'.xml', <<<XML
            <StarMapObject.{$name} __type="StarMapObject" __ref="{$uuid}" name="@{$name}" />
            XML);
        }

        foreach ([$pyro2 => ['Pyro2', $monox], $pyro5 => ['Pyro5', $ignis]] as $uuid => [$name, $location]) {
            $references[$uuid] = $this->writeFile('Game2/libs/foundry/records/missiondata/pu_missionlocality/'.$uuid.'.xml', <<<XML
            <MissionLocality.{$name} __type="MissionLocality" __ref="{$uuid}">
                <availableLocations><Reference value="{$location}" /></availableLocations>
            </MissionLocality.{$name}>
            XML);
        }

        $this->writeFile('Data/Localization/english/global.ini', "Monox=Monox\nIgnis=Ignis\nHurston=Hurston\n");

        $contracts = <<<XML
        <CareerContract id="{$parent}">
            <subContracts>
                <SubContract id="{$first}"><additionalPrerequisites>
                    <ContractPrerequisite_Locality localityAvailable="{$pyro2}" />
                    %s
                </additionalPrerequisites></SubContract>
                <SubContract id="{$second}"><additionalPrerequisites>
                    <ContractPrerequisite_Locality localityAvailable="{$pyro5}" />
                    <ContractPrerequisite_Location locationAvailable="{$ignis}" />
                    %s
                </additionalPrerequisites></SubContract>
                <SubContract id="{$third}"><additionalPrerequisites>
                    <ContractPrerequisite_Locality localityAvailable="{$pyro2}" />
                    %s
                </additionalPrerequisites></SubContract>
                <SubContract id="{$ungated}"><additionalPrerequisites>
                    <ContractPrerequisite_Locality localityAvailable="{$pyro5}" />
                </additionalPrerequisites></SubContract>
            </subContracts>
            <additionalPrerequisites>
                <ContractPrerequisite_Location locationAvailable="{$hurston}" />
                <ContractPrerequisite_CompletedContractTags requiredCountValue="2" excludedCountValue="0">
                    <requiredCompletedContractTags><tags><Reference value="{$otherTag}" /></tags></requiredCompletedContractTags>
                </ContractPrerequisite_CompletedContractTags>
            </additionalPrerequisites>
        </CareerContract>
        <CareerContract id="{$award}"><contractResults><contractResults><ContractResult_CompletionTags><completionTags>
            <ContractResult_CompletionTag tag="{$shubinTag}" count="1" />
            <ContractResult_CompletionTag tag="{$otherTag}" count="1" />
        </completionTags></ContractResult_CompletionTags></contractResults></contractResults></CareerContract>
        XML;
        $requiredGate = <<<XML
        <ContractPrerequisite_CompletedContractTags requiredCountValue="1" excludedCountValue="1">
            <requiredCompletedContractTags><tags><Reference value="{$shubinTag}" /></tags></requiredCompletedContractTags>
        </ContractPrerequisite_CompletedContractTags>
        XML;
        $excludedGate = <<<XML
        <ContractPrerequisite_CompletedContractTags requiredCountValue="0" excludedCountValue="3">
            <excludedCompletedContractTags><tags><Reference value="{$otherTag}" /></tags></excludedCompletedContractTags>
        </ContractPrerequisite_CompletedContractTags>
        XML;
        $otherGate = <<<XML
        <ContractPrerequisite_CompletedContractTags requiredCountValue="4" excludedCountValue="0">
            <requiredCompletedContractTags><tags><Reference value="{$otherTag}" /></tags></requiredCompletedContractTags>
        </ContractPrerequisite_CompletedContractTags>
        XML;

        $this->writeContractGenerator(sprintf($contracts, '', '', ''), $references);
        $this->writeExtractedTagFiles([['uuid' => $shubinTag, 'name' => 'ShubinInterstellar']]);
        $this->loadContracts();

        $baseline = $this->readJsonFile('contracts/'.$parent.'.json');
        $baselineAward = $this->readJsonFile('contracts/'.$award.'.json');
        $baselineFiles = glob($this->tempDir.'/contracts/*.json');

        $this->writeContractGenerator(sprintf($contracts, $requiredGate.$excludedGate, $excludedGate, $otherGate), $references);
        $this->loadContracts(overwrite: true);

        $contract = $this->readJsonFile('contracts/'.$parent.'.json');
        $pyro2Row = ['Name' => 'Pyro2', 'ResolvedLocations' => [['UUID' => $monox, 'Name' => 'Monox']]];
        $pyro5Row = ['Name' => 'Pyro5', 'ResolvedLocations' => [['UUID' => $ignis, 'Name' => 'Ignis']]];
        $excluded = [
            'RequiredCount' => 0, 'ExcludedCount' => 3,
            'RequiredTags' => [], 'ExcludedTags' => [['UUID' => $otherTag]],
        ];

        self::assertArrayNotHasKey('SubContracts', $baseline);
        self::assertSame([$pyro2Row, $pyro5Row], $baseline['AvailabilityLocations']);
        self::assertSame([['UUID' => $hurston, 'Name' => 'Hurston']], $baseline['RequiredLocations']);
        self::assertSame([['UUID' => $award]], $baseline['Prerequisites'][0]['RequiredMissions']);
        self::assertSame($baseline, array_diff_key($contract, ['SubContracts' => true]));
        self::assertSame($baselineAward, $this->readJsonFile('contracts/'.$award.'.json'));
        self::assertSame([$parent.'.json', $award.'.json'], array_map(basename(...), $baselineFiles));
        self::assertSame($baselineFiles, glob($this->tempDir.'/contracts/*.json'));
        self::assertSame([
            [
                'UUID' => $first,
                'Prerequisites' => [
                    [
                        'RequiredCount' => 1, 'ExcludedCount' => 1,
                        'RequiredTags' => [['UUID' => $shubinTag, 'Name' => 'ShubinInterstellar']], 'ExcludedTags' => [],
                    ],
                    $excluded,
                ],
                'AvailabilityLocations' => [$pyro2Row],
                'RequiredLocations' => [],
            ],
            [
                'UUID' => $second,
                'Prerequisites' => [$excluded],
                'AvailabilityLocations' => [$pyro5Row],
                'RequiredLocations' => [['UUID' => $ignis, 'Name' => 'Ignis']],
            ],
            [
                'UUID' => $third,
                'Prerequisites' => [[
                    'RequiredCount' => 4, 'ExcludedCount' => 0,
                    'RequiredTags' => [['UUID' => $otherTag]], 'ExcludedTags' => [],
                ]],
                'AvailabilityLocations' => [$pyro2Row],
                'RequiredLocations' => [],
            ],
        ], $contract['SubContracts'] ?? null);
    }

    public function test_broker_availability_exports_the_direct_location_and_locality_separately(): void
    {
        $pyro = 'a14bec87-5801-4440-8ca8-35597487ac9a';
        $monox = 'ee842006-2374-4fe9-939d-8f02ac8cd4f3';
        $clinic = '50280c46-358d-4c22-a24f-5b258b4967a2';
        $locality = '7a2e709c-042a-4c46-b776-0c66a587af4f';
        $unknownLocation = 'ee000000-0000-0000-0000-000000000091';
        $unknownLocality = 'ee000000-0000-0000-0000-000000000092';
        $references = [
            $pyro => $this->writeFile('Game2/libs/foundry/records/starmap/pu/pyrostar.xml', <<<XML
            <StarMapObject.PyroStar __type="StarMapObject" __ref="{$pyro}" name="@PyroStar" />
            XML),
            $monox => $this->writeFile('Game2/libs/foundry/records/starmap/pu/pyro2.xml', <<<XML
            <StarMapObject.Pyro2 __type="StarMapObject" __ref="{$monox}" name="@Pyro2" />
            XML),
            $clinic => $this->writeFile('Game2/libs/foundry/records/starmap/pu/rr_p2_leo_clinic.xml', <<<XML
            <StarMapObject.RR_P2_Clinic __type="StarMapObject" __ref="{$clinic}" name="@RR_P2_Clinic" />
            XML),
            $locality => $this->writeFile('Game2/libs/foundry/records/missiondata/pu_missionlocality/pyro2.xml', <<<XML
            <MissionLocality.Pyro2 __type="MissionLocality" __ref="{$locality}">
                <availableLocations><Reference value="{$monox}" /><Reference value="{$clinic}" /><Reference value="{$unknownLocation}" /></availableLocations>
            </MissionLocality.Pyro2>
            XML),
        ];
        $brokerPaths = [];
        $localityRow = ['Name' => 'Pyro2', 'ResolvedLocations' => [
            ['UUID' => $monox, 'Name' => 'Monox'], ['UUID' => $clinic], ['UUID' => $unknownLocation],
        ]];
        $brokers = [
            'cf00fc51-8154-4459-8740-8628f2c35384' => [
                "locationMissionAvailable=\"{$pyro}\" localityAvailable=\"{$locality}\"",
                [['ResolvedLocations' => [['UUID' => $pyro, 'Name' => 'Pyro']]], $localityRow],
            ],
            '0a3bf0df-0f8b-4fa9-8b7c-cb381ba13885' => ["localityAvailable=\"{$locality}\"", [$localityRow]],
            'ee000000-0000-0000-0000-000000000093' => [
                "locationMissionAvailable=\"{$unknownLocation}\" localityAvailable=\"{$unknownLocality}\"",
                [['ResolvedLocations' => [['UUID' => $unknownLocation]]]],
            ],
            'ee000000-0000-0000-0000-000000000094' => ['', []],
        ];

        foreach ($brokers as $uuid => [$attributes]) {
            $class = 'Availability_'.$uuid;
            $brokerPaths[$class] = $references[$uuid] = $this->writeFile('Game2/libs/foundry/records/missionbroker/'.$uuid.'.xml', <<<XML
            <MissionBrokerEntry.{$class} __type="MissionBrokerEntry" __ref="{$uuid}" {$attributes} />
            XML);
        }

        $this->writeCacheFiles(classToPathMap: ['MissionBrokerEntry' => $brokerPaths], uuidToPathMap: $references);
        $this->writeFile('Data/Localization/english/global.ini', "PyroStar=Pyro\nPyro2=Monox\n");

        $this->loadContracts();

        foreach ($brokers as $uuid => [, $expected]) {
            $contract = $this->readJsonFile('contracts/'.$uuid.'.json');

            self::assertSame($expected, $contract['AvailabilityLocations'], $uuid);
            self::assertSame([], $contract['LocationPools'], $uuid);
        }
    }

    public function test_linked_covalex_intro_exports_broker_availability_without_generator_location_gates(): void
    {
        $contract = $this->exportCovalexIntroWithLocationGates('', '');

        self::assertSame('legacy', $contract['entry_type']);
        self::assertSame([['ResolvedLocations' => [['UUID' => self::HURSTON_UUID, 'Name' => 'Hurston']]]], $contract['AvailabilityLocations']);
        self::assertSame([], $contract['RequiredLocations']);
        self::assertSame(['PickupLocation' => ['Purpose' => 'Pickup', 'ResolvedLocations' => []]], $contract['LocationPools']);
    }

    #[TestWith(['<ContractPrerequisite_Locality localityAvailable="ee000000-0000-0000-0000-000000000092" />', ''], 'unresolved handler locality')]
    #[TestWith(['', '<ContractPrerequisite_Locality localityAvailable="ee000000-0000-0000-0000-000000000092" />'], 'unresolved entry locality')]
    public function test_linked_covalex_intro_does_not_replace_an_unresolved_locality_gate(string $handlerGate, string $entryGate): void
    {
        $contract = $this->exportCovalexIntroWithLocationGates($handlerGate, $entryGate);

        self::assertSame([], $contract['AvailabilityLocations']);
        self::assertSame([], $contract['RequiredLocations']);
    }

    public function test_linked_covalex_intro_keeps_the_generator_required_location(): void
    {
        $contract = $this->exportCovalexIntroWithLocationGates('', '<ContractPrerequisite_Location locationAvailable="'.self::HURSTON_UUID.'" />');

        self::assertSame([], $contract['AvailabilityLocations']);
        self::assertSame([['UUID' => self::HURSTON_UUID, 'Name' => 'Hurston']], $contract['RequiredLocations']);
    }

    #[TestWith(['<ContractPrerequisite_LocationProperty propertyVariableName="MissionLocation_BP" propertyExtendedTextToken="Location" locationLevelType="SolarSystem" />', ''], 'handler property gate')]
    #[TestWith(['', '<ContractPrerequisite_LocationProperty propertyVariableName="BP_MissionLocation" propertyExtendedTextToken="Location" locationLevelType="LocalSystem" />'], 'entry property gate')]
    #[TestWith(['', '<ContractPrerequisite_LocationProperty />'], 'property gate without attributes')]
    public function test_linked_covalex_intro_suppresses_broker_availability_without_exporting_property_gates(string $handlerGate, string $entryGate): void
    {
        $contract = $this->exportCovalexIntroWithLocationGates($handlerGate, $entryGate);

        self::assertSame([], $contract['AvailabilityLocations']);
        self::assertSame([], $contract['RequiredLocations']);
        self::assertSame([], $contract['Prerequisites']);
        self::assertSame(['PickupLocation' => ['Purpose' => 'Pickup', 'ResolvedLocations' => []]], $contract['LocationPools']);
    }

    #[TestWith([true, [], [], [true, true, true]], 'template flags only')]
    #[TestWith([
        true,
        ['CanBeShared' => 1, 'FailIfBecameCriminal' => 1, 'Illegal' => 1],
        ['CanBeShared' => 0, 'FailIfBecameCriminal' => 0, 'Illegal' => 0],
        [false, false, false],
    ], 'entry false overrides handler and template')]
    #[TestWith([
        true,
        ['CanBeShared' => 0, 'FailIfBecameCriminal' => 0, 'Illegal' => 0],
        [],
        [false, false, false],
    ], 'handler false overrides template')]
    #[TestWith([
        true,
        ['CanBeShared' => 1, 'FailIfBecameCriminal' => 0],
        ['CanBeShared' => 0],
        [false, false, true],
    ], 'each flag uses its own source')]
    #[TestWith([false, [], [], [false, false, false]], 'no authored flags')]
    public function test_generated_contract_exports_flags_from_entry_then_handler_then_template(
        bool $hasTemplateFlags,
        array $handlerFlags,
        array $entryFlags,
        array $expected,
    ): void {
        $entryUuid = 'ee000000-0000-0000-0000-000000000071';
        $generatorUuid = 'ee000000-0000-0000-0000-000000000072';
        $templateUuid = 'ee000000-0000-0000-0000-000000000073';
        $templateFlags = $hasTemplateFlags ? <<<'XML'
            <contractClass><ContractClass_Contract>
                <additionalParams canBeShared="1" />
                <autoFinishSettings failIfBecameCriminal="1" />
            </ContractClass_Contract></contractClass>
            <contractDisplayInfo><ContractDisplayInfo illegal="1" /></contractDisplayInfo>
            XML : '';
        $template = $this->writeFile('Game2/libs/foundry/records/contracts/contracttemplates/test_flags.xml', <<<XML
        <ContractTemplate.TestFlags __type="ContractTemplate" __ref="{$templateUuid}">
            {$templateFlags}
        </ContractTemplate.TestFlags>
        XML);
        $boolOverrides = static fn (array $flags): string => implode('', array_map(
            static fn (string $param, int $value): string => "<ContractBoolParam param=\"{$param}\" value=\"{$value}\" />",
            array_keys($flags),
            array_values($flags),
        ));

        $handlerOverrides = $boolOverrides($handlerFlags);
        $entryOverrides = $boolOverrides($entryFlags);
        $generator = $this->writeFile('Game2/libs/foundry/records/contracts/contractgenerator/test_flags.xml', <<<XML
        <ContractGenerator.TestFlags __type="ContractGenerator" __ref="{$generatorUuid}">
            <generators><ContractGeneratorHandler_Recovery>
                <contractParams><boolParamOverrides>{$handlerOverrides}</boolParamOverrides></contractParams>
                <contracts><Contract id="{$entryUuid}" template="{$templateUuid}">
                    <paramOverrides><boolParamOverrides>{$entryOverrides}</boolParamOverrides></paramOverrides>
                </Contract></contracts>
            </ContractGeneratorHandler_Recovery></generators>
        </ContractGenerator.TestFlags>
        XML);

        $this->writeCacheFiles(
            classToPathMap: ['ContractGenerator' => ['TestFlags' => $generator]],
            uuidToPathMap: [$generatorUuid => $generator, $templateUuid => $template],
        );

        $this->writeFile('Data/Localization/english/global.ini', 'unused=Unused');

        $this->loadContracts();

        $contract = $this->readJsonFile('contracts/'.$entryUuid.'.json');

        self::assertSame($expected, [$contract['Shareable'], $contract['FailIfBecameCriminal'], $contract['Illegal']]);
    }

    #[TestWith(['ContractTemplate', '', [true, true, true]], 'out-of-folder template flags')]
    #[TestWith([
        'ContractTemplate',
        '<ContractBoolParam param="CanBeShared" value="0" />',
        [false, true, true],
    ], 'InterSec entry sharing override')]
    #[TestWith(['MissionBrokerEntry', '', [false, false, false]], 'non-template XML type')]
    public function test_generated_contract_reads_only_flags_from_an_out_of_folder_assist_ship_in_combat_template(
        string $recordType,
        string $entryFlags,
        array $expected,
    ): void {
        $entryUuid = 'ee000000-0000-0000-0000-000000000074';
        $templateUuid = 'ee000000-0000-0000-0000-000000000075';
        $template = $this->writeFile('Game2/libs/foundry/records/contracts/assistshipincombat.xml', <<<XML
        <ContractTemplate.AssistShipInCombat __type="{$recordType}" __ref="{$templateUuid}">
            <contractClass><ContractClass_Contract>
                <additionalParams canBeShared="1" />
                <autoFinishSettings failIfBecameCriminal="1" />
            </ContractClass_Contract></contractClass>
            <contractDisplayInfo><ContractDisplayInfo illegal="1" /></contractDisplayInfo>
            <objectiveTokens><ObjectiveToken debugName="AssistShipInCombat" /></objectiveTokens>
            <partialRewardPayout><PartialContractRewards><percentageThresholds>
                <PartialContractRewardRange minPercentage="33" maxPercentage="99" currencyRewardMultiplier="0.76" />
            </percentageThresholds></PartialContractRewards></partialRewardPayout>
        </ContractTemplate.AssistShipInCombat>
        XML);

        $this->writeContractGenerator(<<<XML
        <Contract id="{$entryUuid}" debugName="InterSec_Nyx_TSG_Solo_AssistShipInCombat" template="{$templateUuid}">
            <paramOverrides><boolParamOverrides>{$entryFlags}</boolParamOverrides></paramOverrides>
        </Contract>
        XML, [$templateUuid => $template]);

        $this->writeFile('Data/Localization/english/global.ini', 'unused=Unused');

        $this->loadContracts();

        $contract = $this->readJsonFile('contracts/'.$entryUuid.'.json');

        self::assertSame($expected, [$contract['Shareable'], $contract['FailIfBecameCriminal'], $contract['Illegal']]);
        self::assertArrayNotHasKey('ObjectiveTokens', $contract);
        self::assertArrayNotHasKey('PartialRewardPayout', $contract);
    }

    public function test_repair_o2_kiosk_exports_the_same_fixed_reward_fields_as_a_broker(): void
    {
        $kioskUuid = '1464ed09-2099-4102-8672-25f764e278d2';
        $brokerUuid = 'ee000000-0000-0000-0000-000000000061';
        $linkedUuid = 'ee000000-0000-0000-0000-000000000062';
        $broker = $this->writeFile('Game2/libs/foundry/records/missionbroker/test_kiosk.xml', <<<XML
        <MissionBrokerEntry.TestKiosk __type="MissionBrokerEntry" __ref="{$brokerUuid}">
            <missionReward reward="3000" max="5000" plusBonuses="0" currencyType="MER" />
        </MissionBrokerEntry.TestKiosk>
        XML);

        $this->writeContractGenerator(<<<XML
        <Contract id="{$kioskUuid}" debugName="RepairO2Kiosk">
            <generationParams><ContractGenerationParams_Legacy /></generationParams>
            <contractResults><contractResults><ContractResult_Reward>
                <missionResults>
                    <Bool value="1" /><Bool value="0" /><Bool value="0" /><Bool value="0" /><Bool value="0" />
                </missionResults>
                <contractReward reward="3000" max="5000" plusBonuses="0" currencyType="MER" />
            </ContractResult_Reward></contractResults></contractResults>
        </Contract>
        <Contract id="{$linkedUuid}" missionBrokerEntry="{$brokerUuid}">
            <contractResults><contractResults><ContractResult_Reward>
                <contractReward reward="6000" max="0" plusBonuses="1" currencyType="UEC" />
            </ContractResult_Reward></contractResults></contractResults>
        </Contract>
        XML, [$brokerUuid => $broker], brokerPaths: ['TestKiosk' => $broker]);

        $this->writeFile('Data/Localization/english/global.ini', 'unused=Unused');

        $this->loadContracts();

        $expected = ['Amount' => 3000, 'Max' => 5000, 'BonusEligible' => false, 'Currency' => 'MER'];

        self::assertSame($expected, $this->readJsonFile('contracts/'.$brokerUuid.'.json')['FixedReward']);
        self::assertSame($expected, $this->readJsonFile('contracts/'.$linkedUuid.'.json')['FixedReward']);
        self::assertSame($expected, $this->readJsonFile('contracts/'.$kioskUuid.'.json')['FixedReward']);
    }

    #[TestWith([false], 'calculated only')]
    #[TestWith([true], 'calculated with reward override')]
    public function test_calculated_reward_keeps_a_fixed_reward_only_when_authored(bool $hasRewardOverride): void
    {
        $entryUuid = '7cecb648-085a-4fd6-9feb-d0c981f00227';
        $templateUuid = 'ee000000-0000-0000-0000-000000000063';
        $template = $this->writeFile('Game2/libs/foundry/records/contracts/contracttemplates/test_reward.xml', <<<XML
        <ContractTemplate.TestReward __type="ContractTemplate" __ref="{$templateUuid}">
            <contractProperties><MissionProperty missionVariableName="RewardPerKill_BP">
                <value><MissionPropertyValue_Reward>
                    <rewardDef reward="0" max="0" plusBonuses="0" currencyType="UEC" />
                </MissionPropertyValue_Reward></value>
            </MissionProperty></contractProperties>
        </ContractTemplate.TestReward>
        XML);
        $templateAttribute = $hasRewardOverride ? 'template="'.$templateUuid.'"' : '';

        $this->writeContractGenerator(<<<XML
        <Contract id="{$entryUuid}" {$templateAttribute}>
            <generationParams><ContractGenerationParams_Legacy /></generationParams>
            <contractResults><contractResults><ContractResult_CalculatedReward /></contractResults></contractResults>
        </Contract>
        XML, [$templateUuid => $template]);

        $this->writeFile('Data/Localization/english/global.ini', 'unused=Unused');

        $this->loadContracts();

        $contract = $this->readJsonFile('contracts/'.$entryUuid.'.json');

        self::assertTrue($contract['CalculatedReward']);

        if ($hasRewardOverride) {
            self::assertSame(['Amount' => 0, 'Max' => 0, 'BonusEligible' => false, 'Currency' => 'UEC'], $contract['FixedReward']);
        } else {
            self::assertArrayNotHasKey('FixedReward', $contract);
        }
    }

    public function test_load_contracts_preserves_broker_and_template_partial_reward_payouts(): void
    {
        $brokerUuid = 'ee000000-0000-0000-0000-000000000065';
        $linkedUuid = '4518132e-7299-465f-a42c-c3efdfdbd046';
        $templateUuid = '6ccca55d-0b84-42b7-a9bd-96b48e3f7839';
        $generatedUuid = 'ae40e703-be30-4fbb-80df-9de4e5447b61';
        $dualSourceUuid = 'ee000000-0000-0000-0000-000000000067';
        $scope = '4c086729-2be5-4c08-870f-2bfe1f170083';
        $broker = $this->writeFile('Game2/libs/foundry/records/missionbroker/test_partial_reward.xml', <<<XML
        <MissionBrokerEntry.TestPartialReward __type="MissionBrokerEntry" __ref="{$brokerUuid}">
            <missionReward reward="50250" max="0" plusBonuses="0" currencyType="UEC" />
            <objectiveTokens><ObjectiveToken id="5ddfa24e-a99a-4615-9174-d097b5ad5b7f"><rewardContribution>
                <ObjectiveRewardContribution_PercentOfMission percentContribution="100" doPartialRewardPayout="1" />
            </rewardContribution></ObjectiveToken></objectiveTokens>
            <partialRewardPayout><PartialContractRewards><percentageThresholds>
                <PartialContractRewardRange minPercentage="33" maxPercentage="99" currencyRewardMultiplier="0.76" />
                <PartialContractRewardRange minPercentage="0" maxPercentage="32" currencyRewardMultiplier="0" />
            </percentageThresholds></PartialContractRewards></partialRewardPayout>
        </MissionBrokerEntry.TestPartialReward>
        XML);
        $template = $this->writeFile('Game2/libs/foundry/records/contracts/contracttemplates/test_partial_reward.xml', <<<XML
        <ContractTemplate.TestPartialReward __type="ContractTemplate" __ref="{$templateUuid}">
            <objectiveTokens>
                <ObjectiveToken id="dc2f7a0c-c40b-4a11-95f0-fff459b61b15"><rewardContribution>
                    <ObjectiveRewardContribution_PercentOfMission percentContribution="100" doPartialRewardPayout="0" />
                </rewardContribution></ObjectiveToken>
                <ObjectiveToken id="ee000000-0000-0000-0000-000000000060"><rewardContribution>
                    <ObjectiveRewardContribution_PercentOfMission percentContribution="0" />
                </rewardContribution></ObjectiveToken>
            </objectiveTokens>
            <partialRewardPayout><PartialContractRewards><percentageThresholds>
                <PartialContractRewardRange minPercentage="76" maxPercentage="99" currencyRewardMultiplier="0.76">
                    <reputationMultipliers>
                        <PartialContractRewardRepAdjustment reputationScope="{$scope}" reputationRewardMultiplier="0.8" />
                    </reputationMultipliers>
                </PartialContractRewardRange>
                <PartialContractRewardRange minPercentage="0" maxPercentage="25" currencyRewardMultiplier="0">
                    <reputationMultipliers>
                        <PartialContractRewardRepAdjustment reputationScope="{$scope}" reputationRewardMultiplier="0" />
                    </reputationMultipliers>
                </PartialContractRewardRange>
            </percentageThresholds></PartialContractRewards></partialRewardPayout>
        </ContractTemplate.TestPartialReward>
        XML);

        $this->writeContractGenerator(<<<XML
        <Contract id="{$linkedUuid}" missionBrokerEntry="{$brokerUuid}" />
        <CareerContract id="{$generatedUuid}" template="{$templateUuid}">
            <contractResults><contractResults><ContractResult_CalculatedReward /></contractResults></contractResults>
        </CareerContract>
        <Contract id="{$dualSourceUuid}" template="{$templateUuid}" missionBrokerEntry="{$brokerUuid}" />
        XML, [$brokerUuid => $broker, $templateUuid => $template], brokerPaths: ['TestPartialReward' => $broker]);

        $this->writeFile('Data/Localization/english/global.ini', 'unused=Unused');

        $this->loadContracts();

        $brokerPayout = [
            'Ranges' => [
                ['MinPercentage' => 33, 'MaxPercentage' => 99, 'CurrencyRewardMultiplier' => 0.76],
                ['MinPercentage' => 0, 'MaxPercentage' => 32, 'CurrencyRewardMultiplier' => 0],
            ],
            'ObjectiveContributions' => [
                ['ObjectiveId' => '5ddfa24e-a99a-4615-9174-d097b5ad5b7f', 'PercentContribution' => 100, 'DoPartialRewardPayout' => true],
            ],
        ];

        foreach ([$brokerUuid, $linkedUuid] as $uuid) {
            $contract = $this->readJsonFile('contracts/'.$uuid.'.json');

            self::assertSame($brokerPayout, $contract['PartialRewardPayout'] ?? null);
            self::assertSame(['Amount' => 50250, 'Max' => 0, 'BonusEligible' => false, 'Currency' => 'UEC'], $contract['FixedReward']);
        }

        $templatePayout = [
            'Ranges' => [
                [
                    'MinPercentage' => 76,
                    'MaxPercentage' => 99,
                    'CurrencyRewardMultiplier' => 0.76,
                    'ReputationMultipliers' => [['ReputationScope' => $scope, 'ReputationRewardMultiplier' => 0.8]],
                ],
                [
                    'MinPercentage' => 0,
                    'MaxPercentage' => 25,
                    'CurrencyRewardMultiplier' => 0,
                    'ReputationMultipliers' => [['ReputationScope' => $scope, 'ReputationRewardMultiplier' => 0]],
                ],
            ],
            'ObjectiveContributions' => [
                ['ObjectiveId' => 'dc2f7a0c-c40b-4a11-95f0-fff459b61b15', 'PercentContribution' => 100, 'DoPartialRewardPayout' => false],
                ['ObjectiveId' => 'ee000000-0000-0000-0000-000000000060', 'PercentContribution' => 0],
            ],
        ];
        $generated = $this->readJsonFile('contracts/'.$generatedUuid.'.json');
        $dualSource = $this->readJsonFile('contracts/'.$dualSourceUuid.'.json');

        self::assertSame($templatePayout, $generated['PartialRewardPayout'] ?? null);
        self::assertSame($templatePayout, $dualSource['PartialRewardPayout'] ?? null);
        self::assertTrue($generated['CalculatedReward']);
        self::assertArrayNotHasKey('FixedReward', $generated);
    }

    #[TestWith([false], 'no objective tokens')]
    #[TestWith([true], 'flag without ranges')]
    public function test_load_contracts_omits_partial_reward_payout_when_the_selected_template_has_no_ranges(bool $hasObjective): void
    {
        $brokerUuid = 'ee000000-0000-0000-0000-000000000065';
        $templateUuid = 'ee000000-0000-0000-0000-000000000066';
        $entryUuid = 'ee000000-0000-0000-0000-000000000067';
        $broker = $this->writeFile('Game2/libs/foundry/records/missionbroker/test_partial_reward.xml', <<<XML
        <MissionBrokerEntry.TestPartialReward __type="MissionBrokerEntry" __ref="{$brokerUuid}">
            <partialRewardPayout><PartialContractRewards><percentageThresholds>
                <PartialContractRewardRange minPercentage="33" maxPercentage="99" currencyRewardMultiplier="0.76" />
            </percentageThresholds></PartialContractRewards></partialRewardPayout>
        </MissionBrokerEntry.TestPartialReward>
        XML);
        $objectives = $hasObjective ? <<<'XML'
        <objectiveTokens><ObjectiveToken id="ee000000-0000-0000-0000-000000000068"><rewardContribution>
            <ObjectiveRewardContribution_PercentOfMission doPartialRewardPayout="1" />
        </rewardContribution></ObjectiveToken></objectiveTokens>
        XML : '';
        $template = $this->writeFile('Game2/libs/foundry/records/contracts/contracttemplates/test_partial_reward.xml', <<<XML
        <ContractTemplate.TestPartialReward __type="ContractTemplate" __ref="{$templateUuid}">
            {$objectives}
        </ContractTemplate.TestPartialReward>
        XML);

        $this->writeContractGenerator(<<<XML
        <Contract id="{$entryUuid}" template="{$templateUuid}" missionBrokerEntry="{$brokerUuid}" />
        XML, [$brokerUuid => $broker, $templateUuid => $template]);

        $this->writeFile('Data/Localization/english/global.ini', 'unused=Unused');

        $this->loadContracts();

        self::assertArrayNotHasKey('PartialRewardPayout', $this->readJsonFile('contracts/'.$entryUuid.'.json'));
    }

    public function test_iasi_vehicle_rental_results_export_as_rewards_not_rental_ship_modifiers(): void
    {
        $iasiUuid = '92804a73-edf7-4dcb-80d5-48b0a3a2fa9e';
        $vehicleUuid = 'd26ba152-8cfb-4f2c-9995-2c5ec3f0707f';
        $unresolvedUuid = 'ee000000-0000-0000-0000-000000000081';
        $modifierOnlyUuid = 'ee000000-0000-0000-0000-000000000082';
        $templateUuid = 'ee000000-0000-0000-0000-000000000083';
        $tagUuid = 'd26f3e42-d9b4-41dc-a52b-174833256dac';
        $journalUuid = 'a57ccde1-dbf0-4217-b98e-c7184fa91b90';
        $vehicle = $this->writeFile('Game2/libs/foundry/records/entities/spaceships/rsi_constellation_mk5_centaurus.xml', <<<XML
        <EntityClassDefinition.RSI_Constellation_Mk5_Centaurus __type="EntityClassDefinition" __ref="{$vehicleUuid}">
            <Components><SAttachableComponentParams><AttachDef Type="NOITEM_Vehicle">
                <Localization Name="@vehicle_NameRSI_Constellation_Mk5_Andromeda" />
            </AttachDef></SAttachableComponentParams></Components>
        </EntityClassDefinition.RSI_Constellation_Mk5_Centaurus>
        XML);
        $template = $this->writeFile('Game2/libs/foundry/records/contracts/contracttemplates/test_rental.xml', <<<XML
        <ContractTemplate.TestRental __type="ContractTemplate" __ref="{$templateUuid}">
            <modifiers><MissionModifier_RequestRentShip modifierName="RentalShip" itemRecordGUID="{$vehicleUuid}"
                durationSeconds="7200" enabled="1" clearRentalOnFail="1" /></modifiers>
        </ContractTemplate.TestRental>
        XML);

        $this->writeContractGenerator(<<<XML
        <Contract id="{$iasiUuid}" debugName="Iasi_Courier_GoldItem_OnceOnly" template="{$templateUuid}">
            <contractResults contractBuyInAmount="0" timeToComplete="12"><contractResults>
                <ContractResult_VehicleRental vehicleEntityClass="{$vehicleUuid}" durationMinutes="7200" />
                <ContractResult_CalculatedReward />
                <ContractResult_CompletionTags><completionTags>
                    <ContractResult_CompletionTag count="250" tag="{$tagUuid}" />
                </completionTags></ContractResult_CompletionTags>
                <ContractResult_ScenarioProgress PointsToAward="250" />
                <ContractResult_JournalEntry><journalEntriesToAdd>
                    <Reference value="{$journalUuid}" />
                </journalEntriesToAdd></ContractResult_JournalEntry>
                <ContractResult_VehicleRental vehicleEntityClass="{$unresolvedUuid}" durationMinutes="45" />
            </contractResults></contractResults>
        </Contract>
        <Contract id="{$modifierOnlyUuid}" template="{$templateUuid}" />
        XML, [$vehicleUuid => $vehicle, $templateUuid => $template]);

        $this->writeFile('Data/Localization/english/global.ini', 'vehicle_NameRSI_Constellation_Mk5_Andromeda=RSI Constellation Mk V Centaurus');

        $this->loadContracts();

        $iasi = $this->readJsonFile('contracts/'.$iasiUuid.'.json');
        $modifierOnly = $this->readJsonFile('contracts/'.$modifierOnlyUuid.'.json');
        $expectedModifiers = [[
            'ModifierName' => 'RentalShip',
            'Enabled' => true,
            'ItemRecordGuid' => $vehicleUuid,
            'ItemName' => 'RSI Constellation Mk V Centaurus',
            'DurationSeconds' => 7200,
            'ClearRentalOnFail' => true,
            'Source' => 'template',
        ]];

        self::assertSame($expectedModifiers, $iasi['RentalShipModifiers']);
        self::assertSame($expectedModifiers, $modifierOnly['RentalShipModifiers']);
        self::assertArrayNotHasKey('VehicleRentalRewards', $modifierOnly);
        self::assertTrue($iasi['CalculatedReward']);
        self::assertSame([['UUID' => $tagUuid, 'UnlocksMissions' => [], 'Count' => 250]], $iasi['CompletionTags']);
        self::assertSame(250, $iasi['ScenarioProgress']);
        self::assertSame([$journalUuid], $iasi['JournalEntries']);
        self::assertSame(12, $iasi['TimeToComplete']);
        self::assertArrayNotHasKey('FixedReward', $iasi);
        self::assertArrayNotHasKey('Cost', $iasi);
        self::assertSame([
            ['VehicleUUID' => $vehicleUuid, 'DurationMinutes' => 7200, 'VehicleName' => 'RSI Constellation Mk V Centaurus'],
            ['VehicleUUID' => $unresolvedUuid, 'DurationMinutes' => 45],
        ], $iasi['VehicleRentalRewards'] ?? null);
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

    #[TestWith([true], 'self and other matches')]
    #[TestWith([false], 'self-only match')]
    public function test_generated_contract_excludes_self_from_inferred_mission_links(bool $hasOtherMatches): void
    {
        $entryUuid = 'ee000000-0000-0000-0000-000000000025';
        $beforeUuid = 'ee000000-0000-0000-0000-000000000027';
        $afterUuid = 'ee000000-0000-0000-0000-000000000026';
        $tagUuid = '92d14e87-a044-474a-807e-98a49f4ed49a';
        $mission = <<<XML
        <Contract id="%s">
            <additionalPrerequisites><ContractPrerequisite_CompletedContractTags requiredCountValue="1000" excludedCountValue="1">
                <requiredCompletedContractTags><tags><Reference value="{$tagUuid}" /></tags></requiredCompletedContractTags>
            </ContractPrerequisite_CompletedContractTags></additionalPrerequisites>
            <contractResults><contractResults><ContractResult_CompletionTags><completionTags>
                <ContractResult_CompletionTag tag="{$tagUuid}" count="600" />
            </completionTags></ContractResult_CompletionTags></contractResults></contractResults>
        </Contract>
        XML;
        $contracts = $hasOtherMatches
            ? sprintf($mission, $beforeUuid).sprintf($mission, $entryUuid).sprintf($mission, $afterUuid)
            : sprintf($mission, $entryUuid);

        $this->writeContractGenerator($contracts, []);
        $this->writeExtractedTagFiles([['uuid' => $tagUuid, 'name' => 'Transport']]);
        $this->writeFile('Data/Localization/english/global.ini', 'unused=Unused');

        $this->loadContracts();

        $contract = $this->readJsonFile('contracts/'.$entryUuid.'.json');
        $expectedLinks = $hasOtherMatches ? [['UUID' => $beforeUuid], ['UUID' => $afterUuid]] : [];

        self::assertCount(1, $contract['Prerequisites']);
        self::assertCount(1, $contract['CompletionTags']);

        $gate = $contract['Prerequisites'][0];
        $award = $contract['CompletionTags'][0];

        self::assertSame(1000, $gate['RequiredCount']);
        self::assertSame(1, $gate['ExcludedCount']);
        self::assertSame([['UUID' => $tagUuid, 'Name' => 'Transport']], $gate['RequiredTags']);
        self::assertSame($tagUuid, $award['UUID']);
        self::assertSame('Transport', $award['Name']);
        self::assertSame(600, $award['Count'] ?? null);
        self::assertSame([
            'RequiredMissions' => $expectedLinks,
            'UnlocksMissions' => $expectedLinks,
        ], [
            'RequiredMissions' => $gate['RequiredMissions'],
            'UnlocksMissions' => $award['UnlocksMissions'],
        ]);
    }

    public function test_generated_contract_preserves_each_completion_tag_award_count(): void
    {
        $entryUuid = 'ee000000-0000-0000-0000-000000000101';
        $firstTagUuid = 'ee000000-0000-0000-0000-000000000102';
        $secondTagUuid = 'ee000000-0000-0000-0000-000000000103';
        $zeroTagUuid = 'ee000000-0000-0000-0000-000000000104';
        $uncountedTagUuid = 'ee000000-0000-0000-0000-000000000105';

        $this->writeContractGenerator(<<<XML
        <Contract id="{$entryUuid}">
            <contractResults><contractResults><ContractResult_CompletionTags><completionTags>
                <ContractResult_CompletionTag tag="{$firstTagUuid}" count="465" />
                <ContractResult_CompletionTag tag="{$secondTagUuid}" count="600" />
                <ContractResult_CompletionTag tag="{$zeroTagUuid}" count="0" />
                <ContractResult_CompletionTag tag="{$uncountedTagUuid}" />
            </completionTags></ContractResult_CompletionTags></contractResults></contractResults>
        </Contract>
        XML, []);

        $this->writeFile('Data/Localization/english/global.ini', 'unused=Unused');

        $this->loadContracts();

        $contract = $this->readJsonFile('contracts/'.$entryUuid.'.json');

        self::assertSame([
            ['UUID' => $firstTagUuid, 'UnlocksMissions' => [], 'Count' => 465],
            ['UUID' => $secondTagUuid, 'UnlocksMissions' => [], 'Count' => 600],
            ['UUID' => $zeroTagUuid, 'UnlocksMissions' => [], 'Count' => 0],
            ['UUID' => $uncountedTagUuid, 'UnlocksMissions' => []],
        ], $contract['CompletionTags']);
    }

    #[TestWith([' exclude="1"', true, false], 'handler excludes range')]
    #[TestWith([' exclude="0"', false, false], 'handler requires range')]
    #[TestWith(['', null, false], 'handler omits flag')]
    #[TestWith([' exclude="1"', true, true], 'entry excludes range')]
    #[TestWith([' exclude="0"', false, true], 'entry requires range')]
    #[TestWith(['', null, true], 'entry omits flag')]
    public function test_load_contracts_preserves_exclusion_on_the_selected_reputation_gate(
        string $excludeAttribute,
        ?bool $exclude,
        bool $entryGate,
    ): void {
        $contractUuid = 'ee000000-0000-0000-0000-000000000031';
        $factionUuid = 'ee000000-0000-0000-0000-000000000032';
        $scopeUuid = 'ee000000-0000-0000-0000-000000000033';
        $minUuid = 'ee000000-0000-0000-0000-000000000034';
        $maxUuid = 'ee000000-0000-0000-0000-000000000035';
        $otherFactionUuid = 'ee000000-0000-0000-0000-000000000036';
        $root = 'Game2/libs/foundry/records/';
        $references = [
            $factionUuid => $this->writeFile($root.'factions/factionreputation/guild.xml', <<<XML
                <FactionReputation.Guild __ref="{$factionUuid}" displayName="Test Guild" />
                XML),
            $scopeUuid => $this->writeFile($root.'reputation/scopes/guild.xml', <<<XML
                <SReputationScopeParams.Guild __ref="{$scopeUuid}" scopeName="Test scope" />
                XML),
            $minUuid => $this->writeFile($root.'reputation/standings/min.xml', <<<XML
                <SReputationStandingParams.Min __ref="{$minUuid}" displayName="Lower rank" minReputation="800" />
                XML),
            $maxUuid => $this->writeFile($root.'reputation/standings/max.xml', <<<XML
                <SReputationStandingParams.Max __ref="{$maxUuid}" displayName="Upper rank" minReputation="95250" />
                XML),
        ];
        $selectedGate = <<<XML
        <ContractPrerequisite_Reputation factionReputation="{$factionUuid}" scope="{$scopeUuid}"
            minStanding="{$minUuid}" maxStanding="{$maxUuid}"{$excludeAttribute} />
        <ContractPrerequisite_Reputation exclude="1" />
        XML;
        $entryPrerequisites = $entryGate ? $selectedGate : '';
        $handlerPrerequisites = '<ContractPrerequisite_Reputation factionReputation="'.$otherFactionUuid.'" exclude="1" />';

        if (! $entryGate) {
            $handlerPrerequisites .= $selectedGate;
        }

        $this->writeContractGenerator(<<<XML
        <Contract id="{$contractUuid}">
            <additionalPrerequisites>{$entryPrerequisites}</additionalPrerequisites>
        </Contract>
        XML, $references, $handlerPrerequisites);

        $this->writeFile('Data/Localization/english/global.ini', 'unused=Unused');

        $this->loadContracts();

        $gate = $this->readJsonFile('contracts/'.$contractUuid.'.json')['ReputationPrerequisite'];

        self::assertSame('Test Guild', $gate['Faction']);
        self::assertSame($factionUuid, $gate['FactionUUID']);
        self::assertSame('Test scope', $gate['Scope']);
        self::assertSame($scopeUuid, $gate['ScopeUUID']);
        self::assertSame(['Name' => 'Lower rank', 'MinReputation' => 800], $gate['MinStanding']);
        self::assertSame(['Name' => 'Upper rank', 'MinReputation' => 95250], $gate['MaxStanding']);

        if ($exclude === null) {
            self::assertArrayNotHasKey('Exclude', $gate);
        } else {
            self::assertArrayHasKey('Exclude', $gate);
            self::assertSame($exclude, $gate['Exclude']);
        }
    }

    #[TestWith([null, ['cfp', 'headhunters'], 'headhunters'], 'two entry gates')]
    #[TestWith([null, ['headhunters', 'cfp'], 'cfp'], 'reversed entry order')]
    #[TestWith(['cfp', ['headhunters'], 'headhunters'], 'handler before entry')]
    #[TestWith([null, ['cfp'], 'cfp'], 'single gate with explicit false')]
    #[TestWith([null, ['cfp'], 'cfp', null], 'single gate with absent exclusion')]
    public function test_generated_contract_exports_authored_reputation_gates(
        ?string $handlerGate,
        array $entryGates,
        string $selectedGate,
        ?bool $cfpExclude = false,
    ): void {
        $contractUuid = '5d0d0508-0a59-474f-b231-96a5d5f84266';
        $cfp = '5a6914c9-3d56-47e0-9fe2-b264ee17b992';
        $cfpFaction = 'ee000000-0000-0000-0000-000000000032';
        $headhunters = '09efeef4-c646-408d-a979-3ae56a3b1beb';
        $cfpScope = 'd31bd373-35ab-4ea4-b0a7-0ccc867ef082';
        $headhunterScope = 'ee000000-0000-0000-0000-000000000033';
        $junior = 'fc15a087-8f8f-4cad-bc45-2e6617d7a363';
        $elite = '426da095-27b1-4ac3-8722-af57a973c79c';
        $neutral = 'a8f635c5-7fc0-4d27-8a08-27bb3476bfb8';
        $senior = 'ee000000-0000-0000-0000-000000000035';
        $root = 'Game2/libs/foundry/records/';
        $references = [
            $cfpFaction => $this->writeFile($root.'factions/cfp.xml', <<<XML
                <Faction.CFP __type="Faction" __ref="{$cfpFaction}" name="Citizens for Prosperity" factionReputationRef="{$cfp}" />
                XML),
            $cfp => $this->writeFile($root.'factions/factionreputation/cfp.xml', <<<XML
                <FactionReputation.CFP __ref="{$cfp}" displayName="CFP Reputation" />
                XML),
            $headhunters => $this->writeFile($root.'factions/factionreputation/headhunters.xml', <<<XML
                <FactionReputation.Headhunters __ref="{$headhunters}" displayName="Headhunters" />
                XML),
            $cfpScope => $this->writeFile($root.'reputation/scopes/cfp.xml', <<<XML
                <SReputationScopeParams.CFP __ref="{$cfpScope}" scopeName="FactionReputation" />
                XML),
            $headhunterScope => $this->writeFile($root.'reputation/scopes/headhunters.xml', <<<XML
                <SReputationScopeParams.Headhunters __ref="{$headhunterScope}" scopeName="HeadhunterReputation" />
                XML),
            $junior => $this->writeFile($root.'reputation/standings/junior.xml', <<<XML
                <SReputationStandingParams.Junior __ref="{$junior}" displayName="Jr. Contractor" minReputation="800" />
                XML),
            $elite => $this->writeFile($root.'reputation/standings/elite.xml', <<<XML
                <SReputationStandingParams.Elite __ref="{$elite}" displayName="Elite Contractor" minReputation="95250" />
                XML),
            $neutral => $this->writeFile($root.'reputation/standings/neutral.xml', <<<XML
                <SReputationStandingParams.Neutral __ref="{$neutral}" displayName="Neutral" minReputation="0" />
                XML),
            $senior => $this->writeFile($root.'reputation/standings/senior.xml', <<<XML
                <SReputationStandingParams.Senior __ref="{$senior}" displayName="Sr. Contractor" minReputation="10000" />
                XML),
        ];
        $cfpExcludeAttribute = $cfpExclude === false ? ' exclude="0"' : '';
        $gates = [
            'cfp' => <<<XML
                <ContractPrerequisite_Reputation factionReputation="{$cfp}" scope="{$cfpScope}"
                    minStanding="{$junior}" maxStanding="{$elite}"{$cfpExcludeAttribute} />
                XML,
            'headhunters' => <<<XML
                <ContractPrerequisite_Reputation factionReputation="{$headhunters}" scope="{$headhunterScope}"
                    minStanding="{$neutral}" maxStanding="{$senior}" exclude="1" />
                XML,
        ];
        $entryPrerequisites = implode('', array_map(static fn (string $key): string => $gates[$key], $entryGates));
        $handlerPrerequisites = $handlerGate !== null ? $gates[$handlerGate] : '';

        $this->writeContractGenerator(<<<XML
        <Contract id="{$contractUuid}" debugName="CFP_DisableCommsTowers_Easy">
            <additionalPrerequisites>{$entryPrerequisites}</additionalPrerequisites>
        </Contract>
        XML, $references, $handlerPrerequisites, factionPaths: ['CFP' => $references[$cfpFaction]]);

        $this->writeFile('Data/Localization/english/global.ini', 'unused=Unused');

        $this->loadContracts();

        $contract = $this->readJsonFile('contracts/'.$contractUuid.'.json');
        $cfpGate = [
            'Faction' => 'Citizens for Prosperity',
            'FactionUUID' => $cfpFaction,
            'Scope' => 'FactionReputation',
            'ScopeUUID' => $cfpScope,
            'MinStanding' => ['Name' => 'Jr. Contractor', 'MinReputation' => 800],
            'MaxStanding' => ['Name' => 'Elite Contractor', 'MinReputation' => 95250],
        ];

        if ($cfpExclude !== null) {
            $cfpGate['Exclude'] = $cfpExclude;
        }

        $headhunterGate = [
            'Faction' => 'Headhunters',
            'FactionUUID' => $headhunters,
            'Scope' => 'HeadhunterReputation',
            'ScopeUUID' => $headhunterScope,
            'MinStanding' => ['Name' => 'Neutral', 'MinReputation' => 0],
            'MaxStanding' => ['Name' => 'Sr. Contractor', 'MinReputation' => 10000],
            'Exclude' => true,
        ];

        $singularGates = ['cfp' => $cfpGate, 'headhunters' => $headhunterGate];
        $gateOrder = $handlerGate !== null ? [$handlerGate, ...$entryGates] : $entryGates;

        self::assertSame($singularGates[$selectedGate], $contract['ReputationPrerequisite']);

        if (count($gateOrder) === 1) {
            self::assertArrayNotHasKey('ReputationPrerequisites', $contract);

            return;
        }

        $listGates = [
            'cfp' => [...$cfpGate, 'FactionReputationUUID' => $cfp, 'MinStandingUUID' => $junior, 'MaxStandingUUID' => $elite],
            'headhunters' => [...$headhunterGate, 'FactionReputationUUID' => $headhunters, 'MinStandingUUID' => $neutral, 'MaxStandingUUID' => $senior],
        ];

        self::assertArrayHasKey('ReputationPrerequisites', $contract);
        self::assertSame(array_map(static fn (string $key): array => $listGates[$key], $gateOrder), $contract['ReputationPrerequisites']);
    }

    #[TestWith([1, 1, 1], 'single cargo slot')]
    #[TestWith([1, 0, 1], 'authored zero minimum')]
    #[TestWith([1, null, 1], 'absent minimum')]
    #[TestWith([1, 0, 0], 'both bounds are zero')]
    #[TestWith([3, 1, 1], 'three cargo slots')]
    #[TestWith([1, 1, 1, false], 'unnamed cargo slot')]
    public function test_generated_hauling_orders_use_effective_cargo_slots(int $slotCount, ?int $minItems, int $maxItems, bool $namedCargo = true): void
    {
        $entryUuid = 'ee000000-0000-0000-0000-000000000041';
        $templateUuid = 'ee000000-0000-0000-0000-000000000042';
        $root = 'Game2/libs/foundry/records/';
        $cargo = array_slice([
            ['UUID' => 'ee000000-0000-0000-0000-000000000051', 'Name' => 'MedGel'],
            ['UUID' => 'ee000000-0000-0000-0000-000000000052', 'Name' => 'Medical Supplies'],
            ['UUID' => 'ee000000-0000-0000-0000-000000000053', 'Name' => 'Processed Food'],
        ], 0, $slotCount);

        $references = [];
        $defaults = '';
        $overrides = '';
        $minAttribute = $minItems === null ? '' : ' minItemsToFind="'.$minItems.'"';

        foreach ($cargo as $index => ['UUID' => $entityUuid, 'Name' => $name]) {
            $slot = $index + 1;
            $itemUuid = 'ee000000-0000-0000-0000-00000000006'.$slot;
            $references[$itemUuid] = $this->writeFile($root.'missions/cargo'.$slot.'.xml', <<<XML
                <MissionItem.Cargo{$slot} __type="MissionItem" __ref="{$itemUuid}" entityClass="{$entityUuid}" />
                XML);
            $references[$entityUuid] = $this->writeFile($root.'entities/scitem/cargo'.$slot.'.xml', <<<XML
                <EntityClassDefinition.Cargo{$slot} __type="EntityClassDefinition" __ref="{$entityUuid}">
                    <Components><SAttachableComponentParams><AttachDef><Localization Name="{$name}" /></AttachDef></SAttachableComponentParams></Components>
                </EntityClassDefinition.Cargo{$slot}>
                XML);
            $defaults .= $namedCargo ? <<<XML
                <MissionProperty missionVariableName="Item{$slot}">
                    <value><MissionPropertyValue_MissionItem minItemsToFind="1" maxItemsToFind="1" /></value>
                </MissionProperty>
                XML : '';
            $variableAttribute = $namedCargo ? ' missionVariableName="Item'.$slot.'"' : '';
            $overrides = <<<XML
                <MissionProperty{$variableAttribute}>
                    <value><MissionPropertyValue_MissionItem{$minAttribute} maxItemsToFind="{$maxItems}">
                        <matchConditions><DataSetMatchCondition_SpecificItemsDef><items>
                            <Reference value="{$itemUuid}" />
                        </items></DataSetMatchCondition_SpecificItemsDef></matchConditions>
                    </MissionPropertyValue_MissionItem></value>
                </MissionProperty>
                XML
                .$overrides;
        }

        $references[$templateUuid] = $this->writeFile($root.'contracts/contracttemplates/test_cargo.xml', <<<XML
            <ContractTemplate.TestCargo __type="ContractTemplate" __ref="{$templateUuid}">
                <contractProperties>{$defaults}</contractProperties>
                <objectiveTokens><ObjectiveToken><properties>
                    <ObjectiveProperty_Referenced missionVariableName="PickupLocation" />
                    <ObjectiveProperty_Referenced missionVariableName="DropoffLocation" />
                    <ObjectiveProperty_Referenced missionVariableName="CargoOrders" />
                </properties><objectiveHandler><ObjectiveHandler_Hauling><haulingOrders>
                    <HaulingOrder_Property>
                        <pickUpLocation value="ObjectiveProperty_Referenced[0636]" />
                        <dropOffLocation value="ObjectiveProperty_Referenced[0637]" />
                        <haulingOrdersProperty value="ObjectiveProperty_Referenced[0638]" />
                    </HaulingOrder_Property>
                </haulingOrders></ObjectiveHandler_Hauling></objectiveHandler></ObjectiveToken></objectiveTokens>
            </ContractTemplate.TestCargo>
            XML);

        $extraOrders = $slotCount === 3 ? <<<'XML'
            <HaulingOrderContent_MissionItem minAmount="3" maxAmount="4"><item value="MissionProperty[15E2]" /></HaulingOrderContent_MissionItem>
            <HaulingOrderContent_MissionItem minAmount="1" maxAmount="1"><item value="MissionProperty[15E1]" /></HaulingOrderContent_MissionItem>
            XML : '';
        $otherSearch = $slotCount === 3 ? <<<'XML'
            <MissionProperty missionVariableName="OtherSearch">
                <value><MissionPropertyValue_MissionItem minItemsToFind="9" maxItemsToFind="9" /></value>
            </MissionProperty>
            XML : '';

        $this->writeContractGenerator(<<<XML
            <Contract id="{$entryUuid}" template="{$templateUuid}">
                <paramOverrides><propertyOverrides>{$overrides}
                    <MissionProperty missionVariableName="CargoOrders">
                        <value><MissionPropertyValue_HaulingOrders><haulingOrderContent>
                            <HaulingOrderContent_MissionItem minAmount="2" maxAmount="0"><item value="MissionProperty[15E0]" /></HaulingOrderContent_MissionItem>
                            {$extraOrders}
                        </haulingOrderContent></MissionPropertyValue_HaulingOrders></value>
                    </MissionProperty>
                    {$otherSearch}
                </propertyOverrides></paramOverrides>
            </Contract>
            XML, $references);

        $this->writeFile('Data/Localization/english/global.ini', 'unused=Unused');

        $this->loadContracts();

        $contract = $this->readJsonFile('contracts/'.$entryUuid.'.json');
        $orders = $contract['HaulingOrders'];
        $expectedOrder = $slotCount === 3 ? [$cargo[0], $cargo[2], $cargo[1]] : [$cargo[0]];
        $pools = array_fill(0, $slotCount, ['PickupLocation', 'DropoffLocation']);

        self::assertSame($expectedOrder, array_map(static fn (array $order): array => array_intersect_key($order, $cargo[0]), $orders));
        self::assertSame($slotCount === 3 ? [2, 3, 1] : [2], array_column($orders, 'MinAmount'));
        self::assertSame($slotCount === 3 ? [0, 4, 1] : [0], array_column($orders, 'MaxAmount'));
        self::assertSame($pools, array_map(static fn (array $order): array => [$order['PickupPool'], $order['DropoffPool']], $orders));
        self::assertSame([
            ...($minItems === null ? [] : ['MinItems' => $minItems * $slotCount]),
            'MaxItems' => $maxItems * $slotCount,
            'Items' => $cargo,
        ], $contract['ItemCounts']);
    }

    public function test_generated_hauling_order_keeps_candidates_on_the_referenced_slot(): void
    {
        $entryUuid = 'ee000000-0000-0000-0000-000000000071';
        $templateUuid = 'ee000000-0000-0000-0000-000000000072';
        $root = 'Game2/libs/foundry/records/';
        $cargo = [
            'ee000000-0000-0000-0000-000000000074' => ['UUID' => 'ee000000-0000-0000-0000-000000000076', 'Name' => 'Food'],
            'ee000000-0000-0000-0000-000000000073' => ['UUID' => 'ee000000-0000-0000-0000-000000000075', 'Name' => 'Medicine'],
        ];
        $references = [];
        $candidates = '';

        foreach ($cargo as $itemUuid => ['UUID' => $entityUuid, 'Name' => $name]) {
            $references[$itemUuid] = $this->writeFile($root.'missions/'.$itemUuid.'.xml', <<<XML
                <MissionItem.{$name} __type="MissionItem" __ref="{$itemUuid}" entityClass="{$entityUuid}" />
                XML);
            $references[$entityUuid] = $this->writeFile($root.'entities/scitem/'.$entityUuid.'.xml', <<<XML
                <EntityClassDefinition.{$name} __type="EntityClassDefinition" __ref="{$entityUuid}">
                    <Components><SAttachableComponentParams><AttachDef><Localization Name="{$name}" /></AttachDef></SAttachableComponentParams></Components>
                </EntityClassDefinition.{$name}>
                XML);
            $candidates .= '<Reference value="'.$itemUuid.'" />';
        }

        $fallbackUuid = 'ee000000-0000-0000-0000-000000000077';
        $references[$templateUuid] = $this->writeFile($root.'contracts/contracttemplates/test_cargo_candidates.xml', <<<XML
            <ContractTemplate.TestCargoCandidates __type="ContractTemplate" __ref="{$templateUuid}">
                <contractProperties><MissionProperty missionVariableName="Item1">
                    <value><MissionPropertyValue_MissionItem minItemsToFind="1" maxItemsToFind="1" /></value>
                </MissionProperty></contractProperties>
                <objectiveTokens><ObjectiveToken><properties>
                    <ObjectiveProperty_Referenced missionVariableName="PickupLocation" />
                    <ObjectiveProperty_Referenced missionVariableName="DropoffLocation" />
                    <ObjectiveProperty_Referenced missionVariableName="CargoOrders" />
                </properties><objectiveHandler><ObjectiveHandler_Hauling><haulingOrders>
                    <HaulingOrder_Property>
                        <pickUpLocation value="ObjectiveProperty_Referenced[0636]" />
                        <dropOffLocation value="ObjectiveProperty_Referenced[0637]" />
                        <haulingOrdersProperty value="ObjectiveProperty_Referenced[0638]" />
                    </HaulingOrder_Property>
                </haulingOrders></ObjectiveHandler_Hauling></objectiveHandler></ObjectiveToken></objectiveTokens>
            </ContractTemplate.TestCargoCandidates>
            XML);

        $this->writeContractGenerator(<<<XML
            <Contract id="{$entryUuid}" template="{$templateUuid}">
                <paramOverrides><propertyOverrides>
                    <MissionProperty missionVariableName="Item1">
                        <value><MissionPropertyValue_MissionItem minItemsToFind="1" maxItemsToFind="1">
                            <matchConditions><DataSetMatchCondition_SpecificItemsDef><items>
                                {$candidates}<Reference value="{$fallbackUuid}" />
                            </items></DataSetMatchCondition_SpecificItemsDef></matchConditions>
                        </MissionPropertyValue_MissionItem></value>
                    </MissionProperty>
                    <MissionProperty missionVariableName="CargoOrders">
                        <value><MissionPropertyValue_HaulingOrders><haulingOrderContent>
                            <HaulingOrderContent_MissionItem minAmount="5" maxAmount="0"><item value="MissionProperty[2D67]" /></HaulingOrderContent_MissionItem>
                        </haulingOrderContent></MissionPropertyValue_HaulingOrders></value>
                    </MissionProperty>
                </propertyOverrides></paramOverrides>
            </Contract>
            XML, $references);

        $this->writeFile('Data/Localization/english/global.ini', 'unused=Unused');

        $this->loadContracts();

        $contract = $this->readJsonFile('contracts/'.$entryUuid.'.json');
        $orders = $contract['HaulingOrders'];
        $resolvedCargo = array_values($cargo);

        self::assertCount(1, $orders);
        self::assertArrayNotHasKey('UUID', $orders[0]);
        self::assertArrayNotHasKey('Name', $orders[0]);
        self::assertSame([...$resolvedCargo, ['UUID' => $fallbackUuid]], $orders[0]['Items']);
        self::assertSame(5, $orders[0]['MinAmount']);
        self::assertSame(0, $orders[0]['MaxAmount']);
        self::assertSame('PickupLocation', $orders[0]['PickupPool']);
        self::assertSame('DropoffLocation', $orders[0]['DropoffPool']);
        self::assertSame(['MinItems' => 1, 'MaxItems' => 1, 'Items' => $resolvedCargo], $contract['ItemCounts']);
    }

    #[TestWith(['1772', true], 'Cornerstone relay')]
    #[TestWith(['1773', false], 'unresolved item and pickup target')]
    #[TestWith(['1772', true, 'ee000000-0000-0000-0000-000000000111'], 'multiple item candidates')]
    public function test_collect_only_exports_the_cornerstone_relay_item_and_pickup_reference(
        string $itemIndex,
        bool $hasTarget,
        ?string $otherItemUuid = null,
    ): void {
        $entryUuid = '76e05604-7cde-41f8-b83b-dd536671c49a';
        $templateUuid = '239eee1d-a97d-4b9b-89c8-4d5e5fd05e73';
        $itemUuid = '78038fd3-f147-41fd-a37e-1735c36793fc';
        $entityUuid = '1f024f7b-4b63-4b8f-897f-eede4f062ff0';
        $targetUuid = 'de32eadb-0836-4042-bf87-d4c815ca7c47';
        $targetName = 'DeliveryTarget_ItemPort_2H_Pickup_PlasmaBattery';
        $root = 'Game2/libs/foundry/records/';
        $references = [
            $templateUuid => $this->writeFile($root.'contracts/contracttemplates/poweron_relay_withbattery.xml', <<<XML
                <ContractTemplate.PowerOn_Relay_WithBattery __type="ContractTemplate" __ref="{$templateUuid}">
                    <contractProperties><MissionProperty missionVariableName="ItemToSpawn">
                        <value><MissionPropertyValue_MissionItem minItemsToFind="1" maxItemsToFind="1" /></value>
                    </MissionProperty></contractProperties>
                    <objectiveTokens><ObjectiveToken debugName="Spawn Battery"><properties>
                        <ObjectiveProperty_Referenced missionVariableName="PickupLocation"><property value="MissionProperty[887B]" /></ObjectiveProperty_Referenced>
                        <ObjectiveProperty_Referenced extendedTextToken="Organization"><property value="MissionProperty[8879]" /></ObjectiveProperty_Referenced>
                        <ObjectiveProperty_Referenced missionVariableName="ItemToSpawn"><property value="MissionProperty[887A]" /></ObjectiveProperty_Referenced>
                    </properties><objectiveHandler><ObjectiveHandler_Hauling><haulingOrders>
                        <HaulingOrder_CollectOnly minAmount="1" maxAmount="0">
                            <pickUpLocation value="ObjectiveProperty_Referenced[1770]" />
                            <pickUpTargetTypes><Reference value="{$targetUuid}" /></pickUpTargetTypes>
                            <item value="ObjectiveProperty_Referenced[{$itemIndex}]" />
                        </HaulingOrder_CollectOnly>
                    </haulingOrders></ObjectiveHandler_Hauling></objectiveHandler></ObjectiveToken></objectiveTokens>
                </ContractTemplate.PowerOn_Relay_WithBattery>
                XML),
            $itemUuid => $this->writeFile($root.'missiondata/pu_items/battery_plasmacanister.xml', <<<XML
                <MissionItem.Battery_PlasmaCanister __type="MissionItem" __ref="{$itemUuid}" entityClass="{$entityUuid}" />
                XML),
            $entityUuid => $this->writeFile($root.'entities/scitem/canister_plasma_1_b.xml', <<<XML
                <EntityClassDefinition.canister_plasma_1_b __type="EntityClassDefinition" __ref="{$entityUuid}">
                    <Components><SAttachableComponentParams><AttachDef><Localization Name="@canister_plasma_1_a_name" /></AttachDef></SAttachableComponentParams></Components>
                </EntityClassDefinition.canister_plasma_1_b>
                XML),
        ];

        if ($hasTarget) {
            $references[$targetUuid] = $this->writeFile($root.'missiondata/declarations/locationentitytypes/deliverytargets/pickup_plasmabattery.xml', <<<XML
                <LocationEntityDeclaration.{$targetName} __type="LocationEntityDeclaration" __ref="{$targetUuid}" />
                XML);
        }

        $otherItemReference = $otherItemUuid !== null ? '<Reference value="'.$otherItemUuid.'" />' : '';

        $this->writeContractGenerator(<<<XML
            <CareerContract id="{$entryUuid}" debugName="CB_URWG_R_Cornerstone_PowerOn-Relay_Single_M" template="{$templateUuid}">
                <paramOverrides><propertyOverrides>
                    <MissionProperty missionVariableName="PickupLocation" extendedTextToken="PickupLocation">
                        <value><MissionPropertyValue_ScopedLocation /></value>
                    </MissionProperty>
                    <MissionProperty missionVariableName="ItemToSpawn">
                        <value><MissionPropertyValue_MissionItem minItemsToFind="1" maxItemsToFind="1">
                            <matchConditions><DataSetMatchCondition_SpecificItemsDef><items>
                                <Reference value="{$itemUuid}" />{$otherItemReference}
                            </items></DataSetMatchCondition_SpecificItemsDef></matchConditions>
                        </MissionPropertyValue_MissionItem></value>
                    </MissionProperty>
                </propertyOverrides></paramOverrides>
            </CareerContract>
            XML, $references);

        $this->writeFile('Data/Localization/english/global.ini', 'canister_plasma_1_a_name=Plasma Battery');
        $this->loadContracts();

        $contract = $this->readJsonFile('contracts/'.$entryUuid.'.json');
        $item = ['UUID' => $entityUuid, 'Name' => 'Plasma Battery'];

        self::assertSame([
            [
                'Kind' => 'CollectOnly',
                ...($itemIndex === '1772' && $otherItemUuid === null ? $item : []),
                'MinAmount' => 1,
                'MaxAmount' => 0,
                'MaxContainerSize' => -1,
                'MinScu' => 0,
                'MaxScu' => 0,
                ...($otherItemUuid !== null ? ['Items' => [$item, ['UUID' => $otherItemUuid]]] : []),
                'PickUpLocationRef' => 'ObjectiveProperty_Referenced[1770]',
                'PickUpTargetTypes' => [['UUID' => $targetUuid, ...($hasTarget ? ['Name' => $targetName] : [])]],
            ],
        ], $contract['HaulingOrders']);

        self::assertSame(['MinItems' => 1, 'MaxItems' => 1, 'Items' => [$item]], $contract['ItemCounts']);
        self::assertSame([], $contract['LocationPools']);
    }

    private function exportCovalexIntroWithLocationGates(string $handlerGate, string $entryGate): array
    {
        $entryUuid = '9663d2cd-6e5a-4764-be19-08ad88df7507';
        $brokerUuid = '88c3f363-6fbe-4324-862c-23563c0d34b3';
        $generatorUuid = 'ee000000-0000-0000-0000-000000000002';
        $hurston = self::HURSTON_UUID;
        $broker = $this->writeFile('Game2/libs/foundry/records/missionbroker/covalex_intro.xml', <<<XML
        <MissionBrokerEntry.CovalexIntro __type="MissionBrokerEntry" __ref="{$brokerUuid}" locationMissionAvailable="{$hurston}">
            <properties><MissionProperty missionVariableName="PickupLocation" extendedTextToken="Pickup">
                <value><MissionPropertyValue_Location><matchConditions><DataSetMatchCondition_TagSearch>
                    <tagSearch><TagSearchTerm /></tagSearch>
                </DataSetMatchCondition_TagSearch></matchConditions></MissionPropertyValue_Location></value>
            </MissionProperty></properties>
        </MissionBrokerEntry.CovalexIntro>
        XML);
        $generator = $this->writeFile('Game2/libs/foundry/records/contracts/contractgenerator/covalex.xml', <<<XML
        <ContractGenerator.Covalex __type="ContractGenerator" __ref="{$generatorUuid}">
            <generators><ContractGeneratorHandler_Legacy>
                <defaultAvailability><prerequisites>{$handlerGate}</prerequisites></defaultAvailability>
                <legacyContracts><ContractLegacy id="{$entryUuid}" missionBrokerEntry="{$brokerUuid}">
                    <additionalPrerequisites>{$entryGate}</additionalPrerequisites>
                </ContractLegacy></legacyContracts>
            </ContractGeneratorHandler_Legacy></generators>
        </ContractGenerator.Covalex>
        XML);
        $location = $this->writeFile('Game2/libs/foundry/records/starmap/pu/stanton1.xml', <<<XML
        <StarMapObject.Stanton1 __type="StarMapObject" __ref="{$hurston}" name="@Stanton1" />
        XML);

        $this->writeCacheFiles(
            classToPathMap: ['ContractGenerator' => ['Covalex' => $generator], 'MissionBrokerEntry' => ['CovalexIntro' => $broker]],
            uuidToPathMap: [$generatorUuid => $generator, $brokerUuid => $broker, $hurston => $location],
        );

        $this->writeFile('Data/Localization/english/global.ini', 'Stanton1=Hurston');

        $this->loadContracts();

        return $this->readJsonFile('contracts/'.$entryUuid.'.json');
    }

    private function writeContractGenerator(
        string $contracts,
        array $references,
        string $handlerPrerequisites = '',
        array $brokerPaths = [],
        array $factionPaths = [],
    ): void
    {
        $uuid = 'ee000000-0000-0000-0000-000000000002';
        $path = $this->writeFile('Game2/libs/foundry/records/contracts/contractgenerator/test.xml', <<<XML
        <ContractGenerator.Test __type="ContractGenerator" __ref="{$uuid}">
            <generators><ContractGeneratorHandler_Recovery>
                <defaultAvailability><prerequisites>{$handlerPrerequisites}</prerequisites></defaultAvailability>
                <contracts>{$contracts}</contracts>
            </ContractGeneratorHandler_Recovery></generators>
        </ContractGenerator.Test>
        XML);

        $this->writeCacheFiles(
            classToPathMap: ['ContractGenerator' => ['Test' => $path], 'MissionBrokerEntry' => $brokerPaths, 'Faction' => $factionPaths],
            uuidToPathMap: [$uuid => $path] + $references,
        );
    }

    private function loadContracts(bool $overwrite = false): void
    {
        $this->writeFile('socpak_mappings.json', '{}');

        $tester = new CommandTester(new LoadContracts);

        $tester->execute([
            'scDataPath' => $this->tempDir,
            'jsonOutPath' => $this->tempDir,
            '--overwrite' => $overwrite,
        ]);

        $tester->assertCommandIsSuccessful();
    }
}
