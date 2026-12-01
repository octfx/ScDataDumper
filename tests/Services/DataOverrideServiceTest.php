<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Services;

use Octfx\ScDataDumper\Services\DataOverrideService;
use Octfx\ScDataDumper\Services\ServiceFactory;
use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;

final class DataOverrideServiceTest extends ScDataTestCase
{
    private DataOverrideService $service;

    protected function setUp(): void
    {
        parent::setUp();

        DataOverrideService::reset();

        $this->writeCacheFiles();
        new ServiceFactory($this->tempDir)->initialize();
        $this->service = ServiceFactory::getDataOverrideService();
    }

    public function test_facts_for_known_uuid_returns_fact_bag(): void
    {
        $this->useWikiItems(['1782c749-a756-4244-96f9-26362c81abeb' => ['event' => 'Foundation Festival']]);

        $facts = $this->service->factsFor('1782c749-a756-4244-96f9-26362c81abeb');

        self::assertSame('Foundation Festival', $facts['event'] ?? null);
    }

    public function test_facts_for_unknown_uuid_returns_empty_array(): void
    {
        $facts = $this->service->factsFor('00000000-0000-0000-0000-000000000000');

        self::assertSame([], $facts);
    }

    public function test_facts_for_reloads_wiki_items_only_after_reset(): void
    {
        $uuid = '1782c749-a756-4244-96f9-26362c81abeb';
        $fixture = 'wiki_items.json';
        $original = ['event' => 'Foundation Festival'];
        $updated = ['event' => 'Ship Showdown'];
        $path = $this->writeFile($fixture, json_encode([$uuid => $original], JSON_THROW_ON_ERROR));

        DataOverrideService::useItemsPath($path);

        self::assertSame($original, $this->service->factsFor($uuid));

        $this->writeFile($fixture, json_encode([$uuid => $updated], JSON_THROW_ON_ERROR));

        self::assertSame($original, $this->service->factsFor($uuid));

        DataOverrideService::reset();

        self::assertSame($updated, $this->service->factsFor($uuid));
    }
}
