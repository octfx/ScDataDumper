<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Commands;

use Octfx\ScDataDumper\Commands\SchemaDiffCommand;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Tester\CommandTester;

final class SchemaDiffCommandTest extends ScDataTestCase
{
    public function test_directory_comparison_reads_live_record_root_attributes_without_maps(): void
    {
        $tag = '<StarMapObject.JumpPoint __ref="10000000-0000-0000-0000-000000000001"';

        $this->record('old', $tag.'/>');
        $this->record('new', $tag.' jurisdiction="10000000-0000-0000-0000-000000000002"/>');
        $this->writeFile('old/schema-snapshot.json', '{}');
        $this->writeFile('new/schema-snapshot.json', '{}');

        $tester = $this->compareInputs($this->tempDir.'/old', $this->tempDir.'/new');

        self::assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('@jurisdiction', $tester->getDisplay());
    }

    #[DataProvider('standaloneFiles')]
    public function test_gate_reads_standalone_xml(string $file, string $old, string $new, string $change): void
    {
        $tag = '<Fixture.A __ref="10000000-0000-0000-0000-000000000001" />';

        $this->record('old', $tag);
        $this->record('new', $tag);
        $this->writeFile('old/'.$file, $old);
        $this->writeFile('new/'.$file, $new);

        $tester = $this->compareInputs($this->tempDir.'/old', $this->tempDir.'/new');

        self::assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString($change, $tester->getDisplay());
    }

    public static function standaloneFiles(): iterable
    {
        yield 'vehicle implementation' => [
            'Data/Scripts/Entities/Vehicles/Implementations/Xml/centurion.xml',
            '<Vehicle><Gears first="10" second="5" /></Vehicle>',
            '<Vehicle><Gears first="10" /></Vehicle>',
            '@second',
        ];

        yield 'vehicle patch' => [
            'Data/Scripts/Entities/Vehicles/Implementations/Xml/Modifications/centurion.xml',
            '<Modifications><Part id="part" mass="10" /></Modifications>',
            '<Modifications><Part id="part" /></Modifications>',
            '@mass',
        ];

        yield 'standalone loadout' => [
            'Data/Scripts/Loadouts/example.xml',
            '<Loadout><Items><Item name="example" /></Items></Loadout>',
            '<Loadout><Items /></Loadout>',
            'Items/Item',
        ];
    }

    public function test_gate_compares_legacy_game2_and_grouped_records(): void
    {
        $first = '<Fixture.A __ref="10000000-0000-0000-0000-000000000002" __path="libs/foundry/records/example.xml"><Entry/></Fixture.A>';
        $tag = '<Tag.Example __ref="10000000-0000-0000-0000-000000000001" __path="libs/foundry/records/example.xml"';

        $this->writeFile('old/Data/Game2.xml', '<DataForge>'.$first.$tag.' obsolete="1"/></DataForge>');
        $this->record('new', '<Records>'.$first.$tag.'/></Records>');

        $tester = $this->compareInputs($this->tempDir.'/old', $this->tempDir.'/new');

        self::assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('- . @obsolete', $tester->getDisplay());
    }

    public function test_gate_reports_decreased_cardinality_of_a_surviving_child(): void
    {
        $tag = '<Fixture.A __ref="10000000-0000-0000-0000-000000000001">';

        $this->record('old', $tag.'<Rows><Row/><Row/></Rows></Fixture.A>');
        $this->record('new', $tag.'<Rows><Row/></Rows></Fixture.A>');

        $tester = $this->compareInputs($this->tempDir.'/old', $this->tempDir.'/new');

        self::assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('Rows -> <Row> max_count: 2 -> 1', $tester->getDisplay());
    }

    public function test_gate_reports_record_changes_that_leave_type_cardinality_unchanged(): void
    {
        $alpha = '<Fixture.Alpha __ref="10000000-0000-0000-0000-000000000001">';
        $beta = '<Fixture.Beta __ref="10000000-0000-0000-0000-000000000002">';

        $this->record('old', $alpha.'<Row/><Row/></Fixture.Alpha>', 'alpha');
        $this->record('old', $beta.'<Row/></Fixture.Beta>', 'beta');
        $this->record('new', $alpha.'<Row/></Fixture.Alpha>', 'alpha');
        $this->record('new', $beta.'<Row/><Row/></Fixture.Beta>', 'beta');

        $tester = $this->compareInputs($this->tempDir.'/old', $this->tempDir.'/new');

        self::assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('### Changed Record Shapes (2)', $tester->getDisplay());
        self::assertStringContainsString('Fixture.Alpha', $tester->getDisplay());
        self::assertStringContainsString('Fixture.Beta', $tester->getDisplay());
    }

    public function test_gate_ignores_tuning_and_display_text_changes(): void
    {
        $tag = '<Fixture.A __ref="10000000-0000-0000-0000-000000000001">';

        $this->record('old', $tag.'<Stats amount="12" name="Old" /></Fixture.A>');
        $this->record('new', $tag.'<Stats name="New" amount="28.5" /></Fixture.A>');

        $tester = $this->compareInputs($this->tempDir.'/old', $this->tempDir.'/new');

        self::assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
    }

    #[DataProvider('fieldChanges')]
    public function test_gate_reports_field_shape_changes(string $old, string $new, string $change): void
    {
        $tag = '<Fixture.A __ref="10000000-0000-0000-0000-000000000001">';

        $this->record('old', $tag.$old.'</Fixture.A>');
        $this->record('new', $tag.$new.'</Fixture.A>');

        $tester = $this->compareInputs($this->tempDir.'/old', $this->tempDir.'/new');

        self::assertSame(1, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString($change, $tester->getDisplay());
    }

    public static function fieldChanges(): iterable
    {
        yield 'removed discriminant' => [
            '<Choice __polymorphicType="Alpha"/><Choice __polymorphicType="Beta"/>',
            '<Choice __polymorphicType="Beta"/><Choice __polymorphicType="Beta"/>',
            'Choice @__polymorphicType: removed [enum:Alpha]',
        ];

        yield 'text replaces number' => [
            '<Count>12</Count>',
            '<Count>unknown</Count>',
            'Count #text: added [string], removed [number]',
        ];

        yield 'attribute becomes optional' => [
            '<Choice flag="1"/><Choice flag="0"/>',
            '<Choice/><Choice flag="0"/>',
            'Choice @flag: required -> optional',
        ];

        yield 'a child becomes optional' => [
            '<Choice><Option/></Choice><Choice><Option/></Choice>',
            '<Choice><Option/></Choice><Choice/>',
            'min_count: 1 -> 0',
        ];
    }

    public function test_gate_blocks_but_reports_when_an_import_contains_an_extraction_error(): void
    {
        $root = '<Fixture.A __ref="10000000-0000-0000-0000-000000000001" />';

        $this->record('old', $root);
        $this->record('new', str_replace(' />', ' newField="1" />', $root));
        $this->record('old', '<Error value="The record name is invalid." />', 'broken');

        $reportFile = $this->tempDir.'/report.md';

        $tester = $this->compareInputs($this->tempDir.'/old', $this->tempDir.'/new', ['--output' => $reportFile]);

        self::assertSame(2, $tester->getStatusCode(), $tester->getDisplay());
        self::assertFileDoesNotExist($this->tempDir.'/old/schema-snapshot.json');

        $report = file_get_contents($reportFile);

        self::assertStringContainsString('Incomplete Inputs', $report);
        self::assertStringContainsString('broken.xml', $report);
        self::assertStringContainsString('@newField', $report);
    }

    public function test_gate_reports_standalone_changes_when_no_foundry_record_survives(): void
    {
        $this->record('old', '<Error value="The record name is invalid." />');
        $this->record('new', '<Error value="The record name is invalid." />');
        $this->writeFile('old/Data/Scripts/Loadouts/example.xml', '<Loadout/>');
        $this->writeFile('new/Data/Scripts/Loadouts/example.xml', '<Loadout><Items/></Loadout>');

        $tester = $this->compareInputs($this->tempDir.'/old', $this->tempDir.'/new');

        self::assertSame(2, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('Incomplete Inputs', $tester->getDisplay());
        self::assertStringContainsString('+ Items', $tester->getDisplay());
    }

    #[DataProvider('invalidInputs')]
    public function test_gate_rejects_an_invalid_input(string $path, string $contents, string $message): void
    {
        $this->record('old', '<Fixture.A __ref="10000000-0000-0000-0000-000000000001" />');

        $file = $this->writeFile('new/'.$path, $contents);

        $tester = $this->compareInputs($this->tempDir.'/old', str_ends_with($file, '.json') ? $file : $this->tempDir.'/new');

        self::assertSame(2, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString($message, $tester->getDisplay());
        self::assertFileDoesNotExist($this->tempDir.'/new/schema-snapshot.json');
    }

    public static function invalidInputs(): iterable
    {
        yield 'legacy snapshot' => ['legacy.json', '{"Fixture":{}}', 'Unsupported snapshot'];
        yield 'incomplete snapshot' => ['partial.json', '{"version":3,"types":{}}', 'Invalid snapshot'];
        yield 'empty import' => ['README.txt', 'No records', 'No Foundry records found'];
        yield 'truncated record' => ['Data/libs/foundry/records/truncated.xml', '<Fixture.B __ref="10000000-0000-0000-0000-000000000002">', 'Malformed XML'];
        yield 'truncated legacy wrapper' => [
            'Data/Game2.xml',
            '<DataForge><Fixture.B __ref="10000000-0000-0000-0000-000000000002" />',
            'Game2.xml',
        ];

        yield 'unusable grouped record' => [
            'Data/libs/foundry/records/group.xml',
            '<Records><Fixture.B __ref="10000000-0000-0000-0000-000000000002" __path="../bad.xml" /></Records>',
            'Invalid grouped record',
        ];

        yield 'duplicate legacy record UUID' => [
            'Data/Game2.xml',
            '<DataForge><Fixture.A __ref="10000000-0000-0000-0000-000000000001" /><Fixture.B __ref="10000000-0000-0000-0000-000000000001" /></DataForge>',
            'Duplicate record',
        ];
    }

    #[DataProvider('invalidCensusChanges')]
    public function test_gate_rejects_an_inconsistent_snapshot(string $change): void
    {
        $this->record('old', '<Fixture.A __ref="10000000-0000-0000-0000-000000000001"><Row value="1"/></Fixture.A>');

        $directory = $this->tempDir.'/old';

        self::assertSame(0, $this->compareInputs($directory, $directory)->getStatusCode());

        $old = $directory.'/schema-snapshot.json';
        $snapshot = json_decode(file_get_contents($old), true, flags: JSON_THROW_ON_ERROR);
        $paths = &$snapshot['types']['Fixture']['paths'];

        if ($change === 'orphan') {
            $paths['Orphan'] = $paths['Row'];
        } elseif ($change === 'count') {
            $paths['Row']['occurrences'] = 2;
        } else {
            $paths['Row']['attributes']['value']['value_shapes']['boolean'] = true;
        }

        $new = $this->writeFile('invalid.json', json_encode($snapshot, JSON_THROW_ON_ERROR));
        $tester = $this->compareInputs($old, $new);

        self::assertSame(2, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('Invalid snapshot', $tester->getDisplay());
    }

    public static function invalidCensusChanges(): iterable
    {
        yield 'contradictory count' => ['count'];
        yield 'orphan path' => ['orphan'];
        yield 'more field shapes than occurrences' => ['field'];
    }

    public function test_gate_does_not_create_a_missing_snapshot_input(): void
    {
        $this->record('old', '<Fixture.A __ref="10000000-0000-0000-0000-000000000001" />');

        $directory = $this->tempDir.'/old';
        $missing = $directory.'/schema-snapshot.json';
        $tester = $this->compareInputs($directory, $missing);

        self::assertSame(2, $tester->getStatusCode(), $tester->getDisplay());
        self::assertFileDoesNotExist($missing);
    }

    public function test_gate_fails_if_the_report_cannot_be_written(): void
    {
        $this->record('old', '<Fixture.A __ref="10000000-0000-0000-0000-000000000001" />');

        $tester = $this->compareInputs($this->tempDir.'/old', $this->tempDir.'/old', ['--output' => $this->tempDir.'/missing/report.md']);

        self::assertSame(2, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('Cannot write report', $tester->getDisplay());
    }

    public function test_quiet_gate_still_prints_errors_to_stderr(): void
    {
        $tester = new CommandTester(new SchemaDiffCommand);
        $missing = $this->tempDir.'/missing';
        $status = $tester->execute(['old' => $missing, 'new' => $missing], [
            'verbosity' => OutputInterface::VERBOSITY_QUIET,
            'capture_stderr_separately' => true,
        ]);

        self::assertSame(2, $status);
        self::assertSame('', $tester->getDisplay());
        self::assertStringContainsString('Old path is neither', $tester->getErrorOutput());
    }

    public function test_gate_does_not_replace_xml_with_an_incomplete_report(): void
    {
        $this->record('old', '<Fixture.A __ref="10000000-0000-0000-0000-000000000001" />');

        $marker = '<Error value="The record name is invalid." />';
        $path = $this->writeFile('old/Data/libs/foundry/records/error.xml', $marker);
        $directory = $this->tempDir.'/old';
        $alias = dirname($path).'/../records/error.xml';

        $tester = $this->compareInputs($directory, $directory, ['--output' => $alias]);

        self::assertSame(2, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame($marker.PHP_EOL, file_get_contents($path));
        self::assertStringContainsString('Report destination overlaps an input', $tester->getDisplay());
    }

    public function test_gate_does_not_replace_an_explicit_snapshot_with_a_report(): void
    {
        $this->record('old', '<Fixture.A __ref="10000000-0000-0000-0000-000000000001" />');

        $directory = $this->tempDir.'/old';

        self::assertSame(0, $this->compareInputs($directory, $directory)->getStatusCode());

        $snapshot = $directory.'/schema-snapshot.json';
        $before = file_get_contents($snapshot);
        $tester = $this->compareInputs($snapshot, $snapshot, ['--output' => $snapshot]);

        self::assertSame(2, $tester->getStatusCode(), $tester->getDisplay());
        self::assertSame($before, file_get_contents($snapshot));
        self::assertStringContainsString('Report destination overlaps an input', $tester->getDisplay());
    }

    public function test_type_filter_applies_to_both_inputs_without_saving_partial_snapshots(): void
    {
        $fixture = '<Fixture.A __ref="10000000-0000-0000-0000-000000000001" />';
        $other = '<Other.B __ref="10000000-0000-0000-0000-000000000002"';

        $this->record('old', $fixture);
        $this->record('new', $fixture);
        $this->record('old', $other.'/>', 'other');
        $this->record('new', $other.' changed="1"/>', 'other');

        $old = $this->tempDir.'/old';
        $new = $this->tempDir.'/new';

        self::assertSame(0, $this->compareInputs($old, $new, ['--type' => 'Fixture'])->getStatusCode());

        $filtered = $this->compareInputs($old.'/schema-snapshot.json', $new, ['--type' => 'Fixture']);

        self::assertSame(0, $filtered->getStatusCode(), $filtered->getDisplay());
        self::assertStringContainsString('Scope: Fixture', $filtered->getDisplay());

        $unfiltered = $this->compareInputs($old.'/schema-snapshot.json', $new.'/schema-snapshot.json');

        self::assertSame(1, $unfiltered->getStatusCode(), $unfiltered->getDisplay());
        self::assertStringContainsString('@changed', $unfiltered->getDisplay());
    }

    public function test_gate_rejects_an_unknown_type_filter(): void
    {
        $this->record('old', '<Fixture.A __ref="10000000-0000-0000-0000-000000000001" />');

        $path = $this->tempDir.'/old';
        $tester = $this->compareInputs($path, $path, ['--type' => 'Fixture,Nonexistent']);

        self::assertSame(2, $tester->getStatusCode(), $tester->getDisplay());
        self::assertStringContainsString('Unknown document type: Nonexistent', $tester->getDisplay());
    }

    #[DataProvider('literalReads')]
    public function test_literal_read_appears_in_advisory_report(string $type, string $path, string $file): void
    {
        $tag = $type.'.Example';
        $start = '<'.$tag.' __ref="10000000-0000-0000-0000-000000000001"';
        $nodes = '';

        foreach (array_reverse(explode('/', $path)) as $node) {
            $nodes = '<'.$node.'>'.$nodes.'</'.$node.'>';
        }

        $this->record('old', $start.'>'.$nodes.'</'.$tag.'>');
        $this->record('new', $start.'/>');

        $tester = $this->compareInputs($this->tempDir.'/old', $this->tempDir.'/new');
        $report = $tester->getDisplay();

        self::assertStringContainsString('! - REMOVED PATH: '.$path, $report);
        self::assertMatchesRegularExpression('~-> '.preg_quote($file, '~').':\d+~', $report);
    }

    public static function literalReads(): array
    {
        return [
            'item award weights' => [
                'ItemAwardWeightingsRecord',
                'itemAwardStructure/ItemAwardWeightings',
                'src/DocumentTypes/ItemAwardWeightingsRecord.php',
            ],
            'mission reputation requirements' => [
                'MissionBrokerEntry',
                'reputationRequirements/SReputationMissionRequirementsParams/expression/SReputationMissionGiverRequirementParams',
                'src/DocumentTypes/Mission/MissionBrokerEntry.php',
            ],
            'different wrapper name' => [
                'ContractGenerator',
                'generators',
                'src/DocumentTypes/Contract/ContractGeneratorRecord.php',
            ],
            'reader of attribute on removed node' => [
                'StarMapObject',
                'radarProperties/SSCRadarContactProperites',
                'src/DocumentTypes/Starmap/StarMapObject.php',
            ],
            'export format reader' => [
                'ContractTemplate',
                'objectiveTokens/ObjectiveToken/objectiveHandler/ObjectiveHandler_Hauling/haulingOrders/HaulingOrder_Property',
                'src/Formats/ScUnpacked/Contract.php',
            ],
            'export service reader' => [
                'EntityClassDefinition',
                'Components/VehicleComponentParams',
                'src/Services/VehicleService.php',
            ],
        ];
    }

    private function record(string $side, string $xml, string $name = 'record'): void
    {
        $this->writeFile("$side/Data/libs/foundry/records/$name.xml", $xml);
    }

    private function compareInputs(string $oldPath, string $newPath, array $options = []): CommandTester
    {
        $tester = new CommandTester(new SchemaDiffCommand);

        $tester->execute(['old' => $oldPath, 'new' => $newPath] + $options);

        return $tester;
    }
}
