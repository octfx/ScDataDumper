<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests;

use DOMDocument;
use Octfx\ScDataDumper\Definitions\ResourceType;
use Octfx\ScDataDumper\ElementDefinitionFactory;
use PHPUnit\Framework\TestCase;

final class ElementDefinitionFactoryTest extends TestCase
{
    public function test_dotted_root_and_repeated_child_definitions(): void
    {
        $document = new DOMDocument;

        $document->loadXML('<ResourceType.Ore><ResourceType/><resourcetype/><ResourceType.Extra/><ResourceType/></ResourceType.Ore>');

        $factory = new ElementDefinitionFactory;
        $root = $document->documentElement;

        self::assertInstanceOf(ResourceType::class, $factory->getElementDefinition($root));
        self::assertInstanceOf(ResourceType::class, $factory->getElementDefinition($root->childNodes[0]));
        self::assertInstanceOf(ResourceType::class, $factory->getElementDefinition($root->childNodes[1]));
        self::assertNull($factory->getElementDefinition($root->childNodes[2]));
        self::assertInstanceOf(ResourceType::class, $factory->getElementDefinition($root->childNodes[3]));
    }
}
