<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Commands;

use Octfx\ScDataDumper\Commands\SchemaDiffCommand;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;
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
        $sample = ['EntityClassDefinition' => [$path => ['attributes' => ['Type' => ['sample_values' => ['new']]]]]];

        self::assertSame(0, $this->compare($base, $base)->getStatusCode());
        self::assertSame(1, $this->compare($base, $added)->getStatusCode());
        self::assertSame(1, $this->compare($base, ['EntityClassDefinition' => []])->getStatusCode());
        self::assertSame(0, $this->compare($base, $sample)->getStatusCode());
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
