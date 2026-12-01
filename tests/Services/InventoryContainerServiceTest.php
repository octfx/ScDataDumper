<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Services;

use Octfx\ScDataDumper\Services\InventoryContainerService;
use Octfx\ScDataDumper\Services\ServiceFactory;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;

final class InventoryContainerServiceTest extends ScDataTestCase
{
    public function test_repeated_class_misses_do_not_need_the_class_path_cache_file(): void
    {
        $itemPath = $this->writeFile('item.xml', '<EntityClassDefinition.item __ref="uuid-item"/>');

        $this->writeCacheFiles(
            classToUuidMap: ['item' => 'uuid-item'],
            uuidToPathMap: ['uuid-item' => $itemPath],
        );

        $service = new InventoryContainerService($this->tempDir);

        $service->initialize();

        unlink(sprintf('%s/classToPathMap-%s.json', $this->tempDir, PHP_OS_FAMILY));

        $this->assertNull($service->getByClassName('missing'));
        $this->assertNull($service->getByClassName('missing'));
        $this->assertNull($service->getByClassName('item'));
        $this->assertNull($service->getByClassName('item'));
    }

    public function test_class_lookup_prefers_the_typed_container_and_keeps_uuid_fallback(): void
    {
        $typedPath = $this->writeFile('typed.xml', '<InventoryContainer.shared __ref="uuid-typed"/>');
        $collisionPath = $this->writeFile('collision.xml', '<InventoryContainer.shared __ref="uuid-collision"/>');
        $fallbackPath = $this->writeFile('fallback.xml', '<InventoryContainer.fallback __ref="uuid-fallback"/>');

        $this->writeCacheFiles(
            classToPathMap: ['InventoryContainer' => ['shared' => $typedPath]],
            classToUuidMap: ['shared' => 'uuid-collision', 'fallback' => 'uuid-fallback'],
            uuidToPathMap: ['uuid-collision' => $collisionPath, 'uuid-fallback' => $fallbackPath],
        );

        $service = new InventoryContainerService($this->tempDir);

        $service->initialize();

        $this->assertSame('uuid-typed', $service->getByClassName('shared')?->getUuid());
        $this->assertSame('uuid-fallback', $service->getByClassName('fallback')?->getUuid());
    }

    public function test_class_path_fallback_stays_with_its_index_after_a_cache_reset(): void
    {
        $this->writeCacheFiles();

        new ServiceFactory($this->tempDir)->initialize();

        $beforeReset = ServiceFactory::getInventoryContainerService();

        $newPath = $this->writeFile('new.xml', '<InventoryContainer.new __ref="uuid-new"/>');

        $this->writeCacheFiles(classToPathMap: ['InventoryContainer' => ['new' => $newPath]]);

        ServiceFactory::reset();
        new ServiceFactory($this->tempDir)->initialize();

        $this->assertSame('uuid-new', ServiceFactory::getInventoryContainerService()->getByClassName('new')?->getUuid());
        $this->assertNull($beforeReset->getByClassName('new'));
    }
}
