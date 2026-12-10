<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Loader;

use Octfx\ScDataDumper\DocumentTypes\EntityClassDefinition;
use Octfx\ScDataDumper\Services\ServiceFactory;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;

final class ElementLoaderTest extends ScDataTestCase
{
    public function test_eager_hydration_visits_entity_references(): void
    {
        $this->writeFile('Data/Localization/english/global.ini', 'item_name=Test Item');
        new ServiceFactory($this->tempDir)->initialize();

        $document = new EntityClassDefinition;

        $document->setReferenceHydrationEnabled(true);
        $document->loadXML(<<<'XML'
            <!DOCTYPE EntityClassDefinition.Test [<!ENTITY labels "<Localization Name='@item_name'/>">]>
            <EntityClassDefinition.Test>&labels;</EntityClassDefinition.Test>
            XML);

        $reference = $document->documentElement->firstChild;
        $localization = $reference->firstChild->firstChild;

        self::assertSame('English', $localization->firstChild?->nodeName);
    }
}
