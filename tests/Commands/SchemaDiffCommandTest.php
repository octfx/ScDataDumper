<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Commands;

use Octfx\ScDataDumper\Commands\SchemaDiffCommand;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Console\Tester\CommandTester;

final class SchemaDiffCommandTest extends ScDataTestCase
{
    public function test_removed_attribute_reports_change(): void
    {
        $path = 'Components/SAttachableComponentParams/AttachDef';
        $old = ['EntityClassDefinition' => [$path => ['attributes' => ['Type' => ['sample_values' => ['test']]]]]];
        $new = ['EntityClassDefinition' => [$path => ['attributes' => []]]];
        $tester = $this->compare($old, $new);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString($path, $tester->getDisplay());
        self::assertStringContainsString('@Type', $tester->getDisplay());
    }

    public function test_other_statuses_remain_unchanged(): void
    {
        $path = 'Components/AttachDef';
        $base = ['EntityClassDefinition' => [$path => ['attributes' => ['Type' => ['sample_values' => ['old']]]]]];
        $added = ['EntityClassDefinition' => [$path => ['attributes' => ['Type' => ['sample_values' => ['old']], 'Name' => []]]]];

        self::assertSame(0, $this->compare($base, $base)->getStatusCode());
        self::assertSame(1, $this->compare($base, $added)->getStatusCode());
        self::assertSame(1, $this->compare($base, ['EntityClassDefinition' => []])->getStatusCode());
    }

    public function test_new_attribute_value_alone_reports_change(): void
    {
        $path = 'Components/AttachDef';
        $old = ['EntityClassDefinition' => [$path => ['attributes' => ['Type' => ['sample_values' => ['old']]]]]];
        $new = ['EntityClassDefinition' => [$path => ['attributes' => ['Type' => ['sample_values' => ['old', 'new']]]]]];
        $tester = $this->compare($old, $new);

        self::assertStringContainsString('0 new paths, 0 removed, 0 cardinality changes, 0 new attributes, 0 removed attributes, 1 new attribute values', $tester->getDisplay());
        self::assertStringContainsString('~ Components/AttachDef @Type = [new]', $tester->getDisplay());
        self::assertSame(1, $tester->getStatusCode());
    }

    #[DataProvider('literalCollectionReads')]
    public function test_literal_collection_read_appears_in_impact_report(string $type, string $path, string $file): void
    {
        $tester = $this->compare([$type => [$path => []]], [$type => []]);
        $report = $tester->getDisplay();

        self::assertStringContainsString('! - REMOVED PATH: '.$path, $report);
        self::assertMatchesRegularExpression('~-> '.preg_quote($file, '~').':\d+~', $report);
    }

    public static function literalCollectionReads(): array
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
        ];
    }

    private function compare(array $old, array $new): CommandTester
    {
        $oldPath = $this->writeFile('old.json', json_encode($old, JSON_THROW_ON_ERROR));
        $newPath = $this->writeFile('new.json', json_encode($new, JSON_THROW_ON_ERROR));
        $tester = new CommandTester(new SchemaDiffCommand);

        $tester->execute(['old' => $oldPath, 'new' => $newPath]);

        return $tester;
    }
}
