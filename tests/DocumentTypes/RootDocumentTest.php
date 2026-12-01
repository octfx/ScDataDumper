<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\DocumentTypes;

use Octfx\ScDataDumper\Services\ServiceFactory;
use Octfx\ScDataDumper\Tests\Fixtures\TestRootDocument;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RootDocumentTest extends TestCase
{
    public function test_load_supports_xpath_without_service_factory(): void
    {
        ServiceFactory::reset();

        $file = tmpfile();

        self::assertIsResource($file);

        try {
            fwrite($file, <<<'XML'
                <EntityClassDefinition.Radar_Test>
                    <Components>
                        <SCItemRadarComponentParams sharedParams="10000000-0000-0000-0000-000000000001" />
                    </Components>
                </EntityClassDefinition.Radar_Test>
                XML);

            $document = new TestRootDocument;

            self::assertTrue($document->load(stream_get_meta_data($file)['uri']));
            self::assertSame(
                '10000000-0000-0000-0000-000000000001',
                $document->get('Components/SCItemRadarComponentParams@sharedParams')
            );
        } finally {
            fclose($file);
        }
    }

    public function test_load_rejects_malformed_xml(): void
    {
        $file = tmpfile();

        self::assertIsResource($file);

        $previous = libxml_use_internal_errors(true);

        try {
            fwrite($file, '<Document>');

            $document = new TestRootDocument;

            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('Failed to load document');

            $document->load(stream_get_meta_data($file)['uri']);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            fclose($file);
        }
    }

    public function test_interleaved_same_named_children_are_all_kept_in_document_order(): void
    {
        $tasks = $this->loadFixtureCarryableTasks();

        self::assertCount(7, $tasks);

        self::assertSame(
            ['fragmentId' => 'Take', 'bForceExactPositioning' => 0.0],
            $tasks[0]
        );
        self::assertSame(['fragmentId' => 'Take'], $tasks[1]);
        self::assertSame(
            ['fragmentId' => 'Place', 'bForceExactPositioning' => 0.0],
            $tasks[2]
        );
        self::assertSame(
            ['fragmentId' => 'Take', 'fragTag' => 'first_select', 'bForceExactPositioning' => 0.0],
            $tasks[3]
        );
        self::assertSame(
            ['fragmentId' => 'Take', 'fragTag' => 'first_select'],
            $tasks[4]
        );
        self::assertSame(
            ['fragmentId' => 'Place'],
            $tasks['SSequencerBespokePlaceCarryableTaskParams']
        );
        self::assertSame(
            ['state' => ['value' => 'SInteractionState[928B]']],
            $tasks['SSequencerSetInteractionStateCarryableTaskParams']
        );
    }

    public function test_adjacent_same_named_children_still_aggregate_into_a_list(): void
    {
        $component = $this->loadFixtureComponent();

        self::assertSame(
            [
                ['fragmentId' => 'Take'],
                ['fragmentId' => 'Place'],
            ],
            $component['adjacentTasks']
        );
    }

    public function test_single_occurrence_child_stays_keyed(): void
    {
        $component = $this->loadFixtureComponent();

        self::assertSame(
            ['fragmentId' => 'Place'],
            $component['singleTask']['SSequencerBespokePlaceCarryableTaskParams']
        );
    }

    private function loadFixtureCarryableTasks(): array
    {
        return $this->loadFixtureComponent()['carryableTasks'];
    }

    private function loadFixtureComponent(): array
    {
        $doc = new TestRootDocument;
        $doc->load(__DIR__.'/../Fixtures/xml/volt_carryable_tasks.xml');

        return $doc->toArray()['Components']['SEntityComponentCarryableParams'];
    }
}
