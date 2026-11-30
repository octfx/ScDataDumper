<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Formats\ScUnpacked;

use Octfx\ScDataDumper\DocumentTypes\Contract\ContractGeneratorRecord;
use Octfx\ScDataDumper\DocumentTypes\Contract\ContractHandler;
use Octfx\ScDataDumper\Formats\ScUnpacked\Contract;
use Octfx\ScDataDumper\Formats\ScUnpacked\MissionBroker;
use Octfx\ScDataDumper\Services\FoundryLookupService;
use Octfx\ScDataDumper\Services\ServiceFactory;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;
use PHPUnit\Framework\Attributes\TestWith;

final class ContractPropertyTokenTest extends ScDataTestCase
{
    private const string BROKER_UUID = 'ff000000-0000-0000-0000-000000000003';

    protected function setUp(): void
    {
        parent::setUp();
        $this->writeCacheFiles();
    }

    private function bootServices(array $translations = []): void
    {
        $this->initializeMinimalItemServices($translations);

        $foundryService = new FoundryLookupService($this->tempDir);
        $foundryService->initialize();
        $this->addServiceToFactory('FoundryLookupService', $foundryService);
    }

    private function createContractFromXml(string $handlerXml, array $translations = []): Contract
    {
        $this->writeFile(
            'Data/Libs/Foundry/Records/contracts/contractgenerator/test_prop.xml',
            '<ContractGenerator.Test __type="ContractGenerator" __ref="ff000000-0000-0000-0000-000000000001" __path="libs/foundry/records/contracts/contractgenerator/test_prop.xml"><generators /></ContractGenerator.Test>'
        );
        $this->bootServices($translations);

        $handler = new ContractHandler;

        $handler->loadXML($handlerXml);

        $entry = $handler->getContracts()[0];

        $record = new ContractGeneratorRecord;
        $record->load($this->tempDir.'/Data/Libs/Foundry/Records/contracts/contractgenerator/test_prop.xml');

        return new Contract($entry, $handler, $record);
    }

    private function writeBrokerEntry(string $title, string $description, string $properties): void
    {
        $uuid = self::BROKER_UUID;

        $this->writeFoundryRecord($uuid, 'records/missionbroker', <<<XML
        <MissionBrokerEntry.Test __type="MissionBrokerEntry" __ref="{$uuid}" __path="libs/foundry/records/missionbroker/{$uuid}.xml" title="{$title}" description="{$description}">
            <properties>{$properties}</properties>
        </MissionBrokerEntry.Test>
        XML);
    }

    private function exportBrokerEntry(): ?array
    {
        $entry = ServiceFactory::getFoundryLookupService()->getMissionBrokerEntryByReference(self::BROKER_UUID);

        self::assertNotNull($entry);

        return (new MissionBroker($entry))->toArray();
    }

    public function test_stringhash_token_resolved_from_override(): void
    {
        $xml = <<<'XML'
        <ContractGeneratorHandler_Recovery debugName="StringHashTest">
            <contractParams>
                <propertyOverrides>
                    <MissionProperty extendedTextToken="CargoGradeToken">
                        <value>
                            <MissionPropertyValue_StringHash>
                                <options>
                                    <MissionPropertyValueOption_StringHash textId="@cargo_grade_bulk" weighting="1" />
                                </options>
                            </MissionPropertyValue_StringHash>
                        </value>
                    </MissionProperty>
                </propertyOverrides>
            </contractParams>
            <contracts>
                <Contract id="sh1" debugName="StringHashContract">
                    <paramOverrides>
                        <stringParamOverrides>
                            <ContractStringParam param="Title" value="~mission(CargoGradeToken)" />
                            <ContractStringParam param="Description" value="Test" />
                        </stringParamOverrides>
                    </paramOverrides>
                    <generationParams><ContractGenerationParams_Legacy maxInstances="1" maxInstancesPerPlayer="1" respawnTime="0" respawnTimeVariation="0" /></generationParams>
                    <contractResults contractBuyInAmount="0" timeToComplete="-1" />
                </Contract>
            </contracts>
        </ContractGeneratorHandler_Recovery>
        XML;

        $contract = $this->createContractFromXml($xml, ['cargo_grade_bulk' => 'Bulk']);

        $tokens = $this->invokeMethod($contract, 'buildMissionTokens', '~mission(CargoGradeToken)', '', []);

        self::assertNotNull($tokens);
        self::assertArrayHasKey('CargoGradeToken', $tokens);
        self::assertContains('Bulk', $tokens['CargoGradeToken']);
    }

    public function test_stringhash_uninitialized_skipped(): void
    {
        $xml = <<<'XML'
        <ContractGeneratorHandler_Recovery debugName="SentinelTest">
            <contractParams>
                <propertyOverrides>
                    <MissionProperty extendedTextToken="ReputationRank">
                        <value>
                            <MissionPropertyValue_StringHash>
                                <options>
                                    <MissionPropertyValueOption_StringHash textId="@LOC_UNINITIALIZED" weighting="1" />
                                </options>
                            </MissionPropertyValue_StringHash>
                        </value>
                    </MissionProperty>
                </propertyOverrides>
            </contractParams>
            <contracts>
                <Contract id="st1" debugName="SentinelContract">
                    <paramOverrides>
                        <stringParamOverrides>
                            <ContractStringParam param="Title" value="~mission(ReputationRank)" />
                            <ContractStringParam param="Description" value="Test" />
                        </stringParamOverrides>
                    </paramOverrides>
                    <generationParams><ContractGenerationParams_Legacy maxInstances="1" maxInstancesPerPlayer="1" respawnTime="0" respawnTimeVariation="0" /></generationParams>
                    <contractResults contractBuyInAmount="0" timeToComplete="-1" />
                </Contract>
            </contracts>
        </ContractGeneratorHandler_Recovery>
        XML;

        $contract = $this->createContractFromXml($xml);

        $tokens = $this->invokeMethod($contract, 'buildMissionTokens', '~mission(ReputationRank)', '', []);

        self::assertNull($tokens);
    }

    public function test_stringhash_empty_skipped(): void
    {
        $xml = <<<'XML'
        <ContractGeneratorHandler_Recovery debugName="EmptyTest">
            <contractParams>
                <propertyOverrides>
                    <MissionProperty extendedTextToken="Danger">
                        <value>
                            <MissionPropertyValue_StringHash>
                                <options>
                                    <MissionPropertyValueOption_StringHash textId="@LOC_EMPTY" weighting="1" />
                                </options>
                            </MissionPropertyValue_StringHash>
                        </value>
                    </MissionProperty>
                </propertyOverrides>
            </contractParams>
            <contracts>
                <Contract id="em1" debugName="EmptyContract">
                    <paramOverrides>
                        <stringParamOverrides>
                            <ContractStringParam param="Title" value="~mission(Danger)" />
                            <ContractStringParam param="Description" value="Test" />
                        </stringParamOverrides>
                    </paramOverrides>
                    <generationParams><ContractGenerationParams_Legacy maxInstances="1" maxInstancesPerPlayer="1" respawnTime="0" respawnTimeVariation="0" /></generationParams>
                    <contractResults contractBuyInAmount="0" timeToComplete="-1" />
                </Contract>
            </contracts>
        </ContractGeneratorHandler_Recovery>
        XML;

        $contract = $this->createContractFromXml($xml);

        $tokens = $this->invokeMethod($contract, 'buildMissionTokens', '~mission(Danger)', '', []);

        self::assertNull($tokens);
    }

    public function test_stringhash_multiple_options_resolved(): void
    {
        $xml = <<<'XML'
        <ContractGeneratorHandler_Recovery debugName="MultiOptionTest">
            <contractParams>
                <propertyOverrides>
                    <MissionProperty extendedTextToken="Hint_Tool">
                        <value>
                            <MissionPropertyValue_StringHash>
                                <options>
                                    <MissionPropertyValueOption_StringHash textId="@hint_multitool" weighting="1" />
                                    <MissionPropertyValueOption_StringHash textId="@hint_tractor" weighting="1" />
                                </options>
                            </MissionPropertyValue_StringHash>
                        </value>
                    </MissionProperty>
                </propertyOverrides>
            </contractParams>
            <contracts>
                <Contract id="mo1" debugName="MultiOptionContract">
                    <paramOverrides>
                        <stringParamOverrides>
                            <ContractStringParam param="Title" value="~mission(Hint_Tool)" />
                            <ContractStringParam param="Description" value="Test" />
                        </stringParamOverrides>
                    </paramOverrides>
                    <generationParams><ContractGenerationParams_Legacy maxInstances="1" maxInstancesPerPlayer="1" respawnTime="0" respawnTimeVariation="0" /></generationParams>
                    <contractResults contractBuyInAmount="0" timeToComplete="-1" />
                </Contract>
            </contracts>
        </ContractGeneratorHandler_Recovery>
        XML;

        $contract = $this->createContractFromXml($xml, [
            'hint_multitool' => 'Use the multitool',
            'hint_tractor' => 'Use the tractor beam',
        ]);

        $tokens = $this->invokeMethod($contract, 'buildMissionTokens', '~mission(Hint_Tool)', '', []);

        self::assertNotNull($tokens);
        self::assertArrayHasKey('Hint_Tool', $tokens);
        self::assertCount(2, $tokens['Hint_Tool']);
        self::assertContains('Use the multitool', $tokens['Hint_Tool']);
        self::assertContains('Use the tractor beam', $tokens['Hint_Tool']);
    }

    public function test_stringhash_plain_value_used_when_no_textid(): void
    {
        $xml = <<<'XML'
        <ContractGeneratorHandler_Recovery debugName="PlainValueTest">
            <contractParams>
                <propertyOverrides>
                    <MissionProperty extendedTextToken="System">
                        <value>
                            <MissionPropertyValue_StringHash>
                                <options>
                                    <MissionPropertyValueOption_StringHash textId="@LOC_UNINITIALIZED" weighting="1" />
                                    <MissionPropertyValueOption_StringHash value="Stanton" weighting="1" />
                                </options>
                            </MissionPropertyValue_StringHash>
                        </value>
                    </MissionProperty>
                </propertyOverrides>
            </contractParams>
            <contracts>
                <Contract id="pv1" debugName="PlainValueContract">
                    <paramOverrides>
                        <stringParamOverrides>
                            <ContractStringParam param="Title" value="~mission(System)" />
                            <ContractStringParam param="Description" value="Test" />
                        </stringParamOverrides>
                    </paramOverrides>
                    <generationParams><ContractGenerationParams_Legacy maxInstances="1" maxInstancesPerPlayer="1" respawnTime="0" respawnTimeVariation="0" /></generationParams>
                    <contractResults contractBuyInAmount="0" timeToComplete="-1" />
                </Contract>
            </contracts>
        </ContractGeneratorHandler_Recovery>
        XML;

        $contract = $this->createContractFromXml($xml);

        $tokens = $this->invokeMethod($contract, 'buildMissionTokens', '~mission(System)', '', []);

        self::assertNotNull($tokens);
        self::assertArrayHasKey('System', $tokens);
        self::assertContains('Stanton', $tokens['System']);
    }

    public function test_entry_override_wins_over_handler_for_a_referenced_token(): void
    {
        $xml = <<<'XML'
        <ContractGeneratorHandler_Recovery debugName="PrecedenceTest">
            <contractParams>
                <propertyOverrides>
                    <MissionProperty extendedTextToken="CargoGradeToken">
                        <value>
                            <MissionPropertyValue_StringHash>
                                <options>
                                    <MissionPropertyValueOption_StringHash textId="@grade_handler" weighting="1" />
                                </options>
                            </MissionPropertyValue_StringHash>
                        </value>
                    </MissionProperty>
                </propertyOverrides>
            </contractParams>
            <contracts>
                <Contract id="pr1" debugName="PrecedenceContract">
                    <paramOverrides>
                        <stringParamOverrides>
                            <ContractStringParam param="Title" value="~mission(CargoGradeToken)" />
                            <ContractStringParam param="Description" value="Test" />
                        </stringParamOverrides>
                        <propertyOverrides>
                            <MissionProperty extendedTextToken="CargoGradeToken">
                                <value>
                                    <MissionPropertyValue_StringHash>
                                        <options>
                                            <MissionPropertyValueOption_StringHash textId="@grade_entry" weighting="1" />
                                        </options>
                                    </MissionPropertyValue_StringHash>
                                </value>
                            </MissionProperty>
                        </propertyOverrides>
                    </paramOverrides>
                    <generationParams><ContractGenerationParams_Legacy maxInstances="1" maxInstancesPerPlayer="1" respawnTime="0" respawnTimeVariation="0" /></generationParams>
                    <contractResults contractBuyInAmount="0" timeToComplete="-1" />
                </Contract>
            </contracts>
        </ContractGeneratorHandler_Recovery>
        XML;

        $contract = $this->createContractFromXml($xml, [
            'grade_handler' => 'Handler Grade',
            'grade_entry' => 'Entry Grade',
        ]);

        $data = $contract->toArray();

        self::assertSame(['Entry Grade'], $data['MissionTokens']['CargoGradeToken']);
        self::assertSame('Entry Grade', $data['DisplayTitle']);
    }

    public function test_entry_override_wins_over_handler_for_an_unreferenced_token(): void
    {
        $xml = <<<'XML'
        <ContractGeneratorHandler_Recovery debugName="PhaseBTest">
            <contractParams>
                <propertyOverrides>
                    <MissionProperty extendedTextToken="ScripAmount">
                        <value>
                            <MissionPropertyValue_StringHash>
                                <options>
                                    <MissionPropertyValueOption_StringHash textId="@scrip_handler" weighting="1" />
                                </options>
                            </MissionPropertyValue_StringHash>
                        </value>
                    </MissionProperty>
                </propertyOverrides>
            </contractParams>
            <contracts>
                <Contract id="pb1" debugName="PhaseBContract">
                    <paramOverrides>
                        <stringParamOverrides>
                            <ContractStringParam param="Title" value="No tokens in title" />
                            <ContractStringParam param="Description" value="No tokens here" />
                        </stringParamOverrides>
                        <propertyOverrides>
                            <MissionProperty extendedTextToken="ScripAmount">
                                <value>
                                    <MissionPropertyValue_StringHash>
                                        <options>
                                            <MissionPropertyValueOption_StringHash textId="@scrip_entry" weighting="1" />
                                        </options>
                                    </MissionPropertyValue_StringHash>
                                </value>
                            </MissionProperty>
                        </propertyOverrides>
                    </paramOverrides>
                    <generationParams><ContractGenerationParams_Legacy maxInstances="1" maxInstancesPerPlayer="1" respawnTime="0" respawnTimeVariation="0" /></generationParams>
                    <contractResults contractBuyInAmount="0" timeToComplete="-1" />
                </Contract>
            </contracts>
        </ContractGeneratorHandler_Recovery>
        XML;

        $contract = $this->createContractFromXml($xml, [
            'scrip_handler' => 'Handler Value',
            'scrip_entry' => 'Entry Value',
        ]);

        self::assertSame(['Entry Value'], $contract->toArray()['MissionTokens']['ScripAmount']);
    }

    public function test_targetname_denylisted_even_with_override(): void
    {
        $xml = <<<'XML'
        <ContractGeneratorHandler_Recovery debugName="DenyTest">
            <contractParams>
                <propertyOverrides>
                    <MissionProperty extendedTextToken="TargetName">
                        <value>
                            <MissionPropertyValue_StringHash>
                                <options>
                                    <MissionPropertyValueOption_StringHash value="Some Target" weighting="1" />
                                </options>
                            </MissionPropertyValue_StringHash>
                        </value>
                    </MissionProperty>
                </propertyOverrides>
            </contractParams>
            <contracts>
                <Contract id="dn1" debugName="DenyContract">
                    <paramOverrides>
                        <stringParamOverrides>
                            <ContractStringParam param="Title" value="~mission(TargetName)" />
                            <ContractStringParam param="Description" value="Test" />
                        </stringParamOverrides>
                    </paramOverrides>
                    <generationParams><ContractGenerationParams_Legacy maxInstances="1" maxInstancesPerPlayer="1" respawnTime="0" respawnTimeVariation="0" /></generationParams>
                    <contractResults contractBuyInAmount="0" timeToComplete="-1" />
                </Contract>
            </contracts>
        </ContractGeneratorHandler_Recovery>
        XML;

        $contract = $this->createContractFromXml($xml);

        $tokens = $this->invokeMethod($contract, 'buildMissionTokens', '~mission(TargetName)', '', []);

        self::assertNull($tokens);
    }

    public function test_nearbylocation_denylisted(): void
    {
        $contract = $this->createContractFromXml(
            '<ContractGeneratorHandler_Recovery debugName="Deny"><contractParams /><contracts><Contract id="d2" debugName="Deny"><paramOverrides><stringParamOverrides><ContractStringParam param="Title" value="~mission(NearbyLocation)" /><ContractStringParam param="Description" value="Test" /></stringParamOverrides></paramOverrides><generationParams><ContractGenerationParams_Legacy maxInstances="1" maxInstancesPerPlayer="1" respawnTime="0" respawnTimeVariation="0" /></generationParams><contractResults contractBuyInAmount="0" timeToComplete="-1" /></Contract></contracts></ContractGeneratorHandler_Recovery>'
        );

        $tokens = $this->invokeMethod($contract, 'buildMissionTokens', '~mission(NearbyLocation)', '', []);

        self::assertNull($tokens);
    }

    public function test_item_prefix_denylisted(): void
    {
        $contract = $this->createContractFromXml(
            '<ContractGeneratorHandler_Recovery debugName="ItemDeny"><contractParams /><contracts><Contract id="d3" debugName="ItemDeny"><paramOverrides><stringParamOverrides><ContractStringParam param="Title" value="~mission(Item1|SerialNumber)" /><ContractStringParam param="Description" value="Test" /></stringParamOverrides></paramOverrides><generationParams><ContractGenerationParams_Legacy maxInstances="1" maxInstancesPerPlayer="1" respawnTime="0" respawnTimeVariation="0" /></generationParams><contractResults contractBuyInAmount="0" timeToComplete="-1" /></Contract></contracts></ContractGeneratorHandler_Recovery>'
        );

        $tokens = $this->invokeMethod($contract, 'buildMissionTokens', '~mission(Item1|SerialNumber)', '', []);

        self::assertNull($tokens);
    }

    public function test_only_contract_exports_tokens_when_text_requests_none(): void
    {
        $property = <<<'XML'
        <MissionProperty extendedTextToken="FuelRate">
            <value>
                <MissionPropertyValue_StringHash>
                    <options>
                        <MissionPropertyValueOption_StringHash textId="@fuel_rate_standard" weighting="1" />
                    </options>
                </MissionPropertyValue_StringHash>
            </value>
        </MissionProperty>
        XML;

        $this->writeBrokerEntry('Title without tokens', 'Description without tokens', $property);

        $xml = <<<XML
        <ContractGeneratorHandler_Recovery debugName="UndeclaredTest">
            <contractParams><propertyOverrides>{$property}</propertyOverrides></contractParams>
            <contracts>
                <Contract id="un1" debugName="UndeclaredContract">
                    <paramOverrides>
                        <stringParamOverrides>
                            <ContractStringParam param="Title" value="Title without tokens" />
                            <ContractStringParam param="Description" value="Description without tokens" />
                        </stringParamOverrides>
                    </paramOverrides>
                    <generationParams><ContractGenerationParams_Legacy maxInstances="1" maxInstancesPerPlayer="1" respawnTime="0" respawnTimeVariation="0" /></generationParams>
                    <contractResults contractBuyInAmount="0" timeToComplete="-1" />
                </Contract>
            </contracts>
        </ContractGeneratorHandler_Recovery>
        XML;

        $contract = $this->createContractFromXml($xml, ['fuel_rate_standard' => 'Standard Fuel'])->toArray();
        $broker = $this->exportBrokerEntry();

        self::assertSame(['FuelRate' => ['Standard Fuel']], $contract['MissionTokens']);
        self::assertSame([], $broker['MissionTokens']);

        foreach ([$contract, $broker] as $data) {
            self::assertArrayNotHasKey('DisplayTitle', $data);
            self::assertArrayNotHasKey('DisplayDescription', $data);
        }
    }

    #[TestWith(['textId="@eight"', '8', ['8']], 'localized eight')]
    #[TestWith(['textId="@zero"', '0', ['0']], 'localized zero')]
    #[TestWith(['value="8"', '8', ['8']], 'literal eight')]
    #[TestWith(['value="0"', '0', ['0']], 'literal zero')]
    #[TestWith(['value="008"', '008', ['008']], 'literal numeric spelling')]
    #[TestWith(['textId="@eight";value="8"', '8', ['8']], 'duplicate eight')]
    #[TestWith(['textId="@eight";value="8";value="0"', '[Count]', ['8', '0']], 'distinct options in order')]
    #[TestWith(['textId="@eight";value="~mission(OtherCount)"', '[Count]', ['8', '8']], 'options equal after resolution')]
    public function test_numeric_stringhash_options_render_as_text_in_both_formats(string $options, string $display, array $values): void
    {
        $optionXml = implode('', array_map(
            static fn (string $attributes): string => '<MissionPropertyValueOption_StringHash '.$attributes.' />',
            explode(';', $options),
        ));
        $properties = <<<XML
        <MissionProperty extendedTextToken="Count">
            <value><MissionPropertyValue_StringHash><options>{$optionXml}</options></MissionPropertyValue_StringHash></value>
        </MissionProperty>
        <MissionProperty extendedTextToken="OtherCount">
            <value><MissionPropertyValue_StringHash><options>
                <MissionPropertyValueOption_StringHash textId="@eight" />
            </options></MissionPropertyValue_StringHash></value>
        </MissionProperty>
        XML;

        $this->writeBrokerEntry('Find ~mission(Count)', 'Target count: ~mission(Count).', $properties);

        $xml = <<<XML
        <ContractGeneratorHandler_Recovery>
            <contractParams><propertyOverrides>{$properties}</propertyOverrides></contractParams>
            <contracts><Contract id="counts">
                <paramOverrides><stringParamOverrides>
                    <ContractStringParam param="Title" value="Find ~mission(Count)" />
                    <ContractStringParam param="Description" value="Target count: ~mission(Count)." />
                </stringParamOverrides></paramOverrides>
            </Contract></contracts>
        </ContractGeneratorHandler_Recovery>
        XML;
        $contract = $this->createContractFromXml($xml, ['eight' => '8', 'zero' => '0']);

        foreach ([$contract->toJson(), json_encode($this->exportBrokerEntry(), JSON_THROW_ON_ERROR)] as $json) {
            $data = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

            self::assertSame('Find ~mission(Count)', $data['Title']);
            self::assertSame('Target count: ~mission(Count).', $data['Description']);
            self::assertSame('Find '.$display, $data['DisplayTitle']);
            self::assertSame('Target count: '.$display.'.', $data['DisplayDescription']);
            self::assertSame($values, $data['MissionTokens']['Count']);
        }
    }

    #[TestWith([null, 'Go to Orison.', ['Go to Orison.']], 'single option')]
    #[TestWith(['Go to Area18.', '[DescriptionToken]', ['Go to Orison.', 'Go to Area18.']], 'distinct options')]
    #[TestWith(['Go to Orison.', '[DescriptionToken]', ['Go to Orison.', 'Go to Orison.']], 'options equal after resolution')]
    public function test_nested_location_tokens_render_in_both_mission_formats(?string $otherOption, string $display, array $values): void
    {
        $path = $this->writeFile('Game2/libs/foundry/records/missiondata/pu_locations/templates/orison.xml', <<<'XML'
        <MissionLocationTemplate.Orison __type="MissionLocationTemplate" __ref="ff000000-0000-0000-0000-000000000002">
            <locationData>
                <stringVariants><variants>
                    <MissionStringVariant tag="0130de18-97e2-4d4c-9bb1-3e7ef5fd0490" string="@mission_location_orison" />
                </variants></stringVariants>
            </locationData>
        </MissionLocationTemplate.Orison>
        XML);

        $this->mergeCacheFile('classToPathMap', ['MissionLocationTemplate' => ['Orison' => $path]]);

        $extraOption = $otherOption !== null ? '<MissionPropertyValueOption_StringHash value="'.$otherOption.'" weighting="1" />' : '';
        $properties = <<<XML
        <MissionProperty extendedTextToken="DescriptionToken">
            <value>
                <MissionPropertyValue_StringHash>
                    <options>
                        <MissionPropertyValueOption_StringHash textId="@desc_with_location" weighting="1" />
                        {$extraOption}
                    </options>
                </MissionPropertyValue_StringHash>
            </value>
        </MissionProperty>
        <MissionProperty extendedTextToken="Location">
            <value>
                <MissionPropertyValue_Location>
                    <matchConditions><DataSetMatchCondition_TagSearch tagType="General">
                        <tagSearch><TagSearchTerm /></tagSearch>
                    </DataSetMatchCondition_TagSearch></matchConditions>
                </MissionPropertyValue_Location>
            </value>
        </MissionProperty>
        <MissionProperty extendedTextToken="Directions">
            <value>
                <MissionPropertyValue_StringHash>
                    <options><MissionPropertyValueOption_StringHash value="See ~mission(Address)." weighting="1" /></options>
                </MissionPropertyValue_StringHash>
            </value>
        </MissionProperty>
        XML;

        $this->writeBrokerEntry('@nested_title', '@nested_description', $properties);

        $xml = <<<XML
        <ContractGeneratorHandler_Recovery debugName="NestedTokenTest">
            <contractParams><propertyOverrides>{$properties}</propertyOverrides></contractParams>
            <contracts>
                <Contract id="nt1" debugName="NestedTokenContract">
                    <paramOverrides>
                        <stringParamOverrides>
                            <ContractStringParam param="Title" value="@nested_title" />
                            <ContractStringParam param="Description" value="@nested_description" />
                        </stringParamOverrides>
                    </paramOverrides>
                    <generationParams><ContractGenerationParams_Legacy maxInstances="1" maxInstancesPerPlayer="1" respawnTime="0" respawnTimeVariation="0" /></generationParams>
                    <contractResults contractBuyInAmount="0" timeToComplete="-1" />
                </Contract>
            </contracts>
        </ContractGeneratorHandler_Recovery>
        XML;

        $contract = $this->createContractFromXml($xml, [
            'nested_title' => '~mission(DescriptionToken)',
            'nested_description' => 'Instructions: ~mission(DescriptionToken)',
            'desc_with_location' => 'Go to ~mission(Location|Address).',
            'mission_location_orison' => 'Orison',
        ])->toArray();
        $broker = $this->exportBrokerEntry();

        foreach ([$contract, $broker] as $data) {
            self::assertSame('~mission(DescriptionToken)', $data['Title']);
            self::assertSame('Instructions: ~mission(DescriptionToken)', $data['Description']);
            self::assertSame($display, $data['DisplayTitle']);
            self::assertSame('Instructions: '.$display, $data['DisplayDescription']);
            self::assertSame(['Orison'], $data['MissionTokens']['Location|Address']);
            self::assertSame($values, $data['MissionTokens']['DescriptionToken']);
        }

        self::assertSame(['See [Address].'], $contract['MissionTokens']['Directions']);
        self::assertSame(['See Orison.'], $broker['MissionTokens']['Directions']);
    }

    #[TestWith([false, 'Broker Grade Broker Note', ['Grade' => ['Broker Grade'], 'Note' => ['Broker Note']]], 'absent map')]
    #[TestWith([true, 'Contract Grade [Note]', ['Grade' => ['Contract Grade']]], 'partial map')]
    public function test_contract_uses_broker_tokens_only_when_its_own_map_is_absent(bool $hasOverride, string $display, array $tokens): void
    {
        $this->writeBrokerEntry('~mission(Grade) ~mission(Note)', 'Broker description', <<<'XML'
        <MissionProperty extendedTextToken="Grade">
            <value><MissionPropertyValue_StringHash>
                <options><MissionPropertyValueOption_StringHash value="Broker Grade" weighting="1" /></options>
            </MissionPropertyValue_StringHash></value>
        </MissionProperty>
        <MissionProperty extendedTextToken="Note">
            <value><MissionPropertyValue_StringHash>
                <options><MissionPropertyValueOption_StringHash value="Broker Note" weighting="1" /></options>
            </MissionPropertyValue_StringHash></value>
        </MissionProperty>
        XML);

        $override = $hasOverride ? <<<'XML'
        <MissionProperty extendedTextToken="Grade">
            <value><MissionPropertyValue_StringHash>
                <options><MissionPropertyValueOption_StringHash value="Contract Grade" weighting="1" /></options>
            </MissionPropertyValue_StringHash></value>
        </MissionProperty>
        XML : '';
        $uuid = self::BROKER_UUID;
        $xml = <<<XML
        <ContractGeneratorHandler_Recovery>
            <contractParams />
            <contracts>
                <Contract id="fallback" missionBrokerEntry="{$uuid}">
                    <paramOverrides><propertyOverrides>{$override}</propertyOverrides></paramOverrides>
                </Contract>
            </contracts>
        </ContractGeneratorHandler_Recovery>
        XML;

        $data = $this->createContractFromXml($xml)->toArray();

        self::assertSame('~mission(Grade) ~mission(Note)', $data['Title']);
        self::assertSame($display, $data['DisplayTitle']);
        self::assertSame($tokens, $data['MissionTokens']);
    }

    public function test_location_and_property_tokens_both_resolve(): void
    {
        $xml = <<<'XML'
        <ContractGeneratorHandler_Recovery debugName="MixedTest">
            <contractParams>
                <propertyOverrides>
                    <MissionProperty extendedTextToken="ReputationRank">
                        <value>
                            <MissionPropertyValue_StringHash>
                                <options>
                                    <MissionPropertyValueOption_StringHash textId="@rep_rank_3" weighting="1" />
                                </options>
                            </MissionPropertyValue_StringHash>
                        </value>
                    </MissionProperty>
                </propertyOverrides>
            </contractParams>
            <contracts>
                <Contract id="mx1" debugName="MixedContract">
                    <paramOverrides>
                        <stringParamOverrides>
                            <ContractStringParam param="Title" value="~mission(ReputationRank) Mission at ~mission(Location|Address)" />
                            <ContractStringParam param="Description" value="Test" />
                        </stringParamOverrides>
                    </paramOverrides>
                    <generationParams><ContractGenerationParams_Legacy maxInstances="1" maxInstancesPerPlayer="1" respawnTime="0" respawnTimeVariation="0" /></generationParams>
                    <contractResults contractBuyInAmount="0" timeToComplete="-1" />
                </Contract>
            </contracts>
        </ContractGeneratorHandler_Recovery>
        XML;

        $contract = $this->createContractFromXml($xml, ['rep_rank_3' => 'Veteran']);

        $pools = [
            'loc' => [
                'purpose' => 'Location',
                'resolved_locations' => [
                    ['uuid' => 'test', 'location_template_uuid' => null, 'name' => 'Grim HEX'],
                ],
            ],
        ];

        $tokens = $this->invokeMethod(
            $contract,
            'buildMissionTokens',
            '~mission(ReputationRank) Mission at ~mission(Location|Address)',
            '',
            $pools,
        );

        self::assertNotNull($tokens);
        self::assertArrayHasKey('Location|Address', $tokens);
        self::assertArrayHasKey('ReputationRank', $tokens);
        self::assertContains('Grim HEX', $tokens['Location|Address']);
        self::assertContains('Veteran', $tokens['ReputationRank']);
    }
}
