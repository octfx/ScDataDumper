<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Services;

use Generator;
use Octfx\ScDataDumper\DocumentTypes\EntityClassDefinition;
use Octfx\ScDataDumper\Services\Resource\CommodityEntityTags;
use PHPUnit\Framework\TestCase;

final class CommodityEntityTagsTest extends TestCase
{
    public function test_reuses_tags_from_the_first_matching_commodity(): void
    {
        $index = new CommodityEntityTags;
        $entities = [
            'other' => $this->entity('Iron', 'entities/ships/iron.xml', 'OTHER'),
            'first' => $this->entity('Iron', 'entities/COMMODITIES/iron.xml', 'FIRST', 'SECOND'),
            'duplicate' => $this->entity('IRON', 'entities/commodities/iron.xml', 'DUPLICATE'),
            'without-tags' => $this->entity('Copper', 'entities/commodities/copper.xml'),
            'late-tags' => $this->entity('COPPER', 'entities/commodities/copper.xml', 'LATE'),
        ];

        self::assertSame($entities, iterator_to_array($index->collectWhileIterating($entities)));
        self::assertSame(['iron' => ['first', 'second'], 'copper' => []], $index->resolve($this->unexpectedEntities()));
    }

    public function test_completed_empty_pass_does_not_read_entities_again(): void
    {
        $index = new CommodityEntityTags;

        iterator_to_array($index->collectWhileIterating([]));

        self::assertSame([], $index->resolve($this->unexpectedEntities()));
    }

    public function test_falls_back_when_the_resource_pass_is_skipped_or_incomplete(): void
    {
        $index = new CommodityEntityTags;
        $fallback = [$this->entity('Iron', 'entities/commodities/iron.xml', 'FALLBACK')];

        self::assertSame(['iron' => ['fallback']], $index->resolve($fallback));

        $partial = $index->collectWhileIterating([
            $this->entity('Iron', 'entities/commodities/iron.xml', 'PARTIAL'),
            $this->entity('Copper', 'entities/commodities/copper.xml', 'UNREAD'),
        ]);

        $partial->rewind();
        $partial->next();

        self::assertSame(['iron' => ['fallback']], $index->resolve($fallback));
    }

    private function entity(string $className, string $path, string ...$tags): EntityClassDefinition
    {
        $references = implode('', array_map(static fn (string $tag): string => '<Reference value="'.$tag.'"/>', $tags));
        $entity = new EntityClassDefinition;

        $entity->loadXML('<EntityClassDefinition.'.$className.' __path="'.$path.'"><tags>'.$references.'</tags></EntityClassDefinition.'.$className.'>');

        return $entity;
    }

    private function unexpectedEntities(): Generator
    {
        yield self::fail('The completed entity pass should supply the commodity tags.');
    }
}
