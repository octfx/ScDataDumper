<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Services;

use Octfx\ScDataDumper\DocumentTypes\EntityClassDefinition;

final class ShipPoolResolver extends BaseService
{
    private bool $indexBuilt = false;

    /**
     * @var list<array{tags: array<string, true>, name: string, className: ?string}>
     */
    private array $entities = [];

    /**
     * @var array<string, true>
     */
    private array $tagUniverse = [];

    public function initialize(): void
    {
        if ($this->indexBuilt) {
            return;
        }
        $this->indexBuilt = true;

        $localization = ServiceFactory::getLocalizationService();

        foreach (self::$classToPathMap['EntityClassDefinition'] ?? [] as $path) {
            if (! str_contains($path, 'entities/spaceships/') || ! str_contains(basename($path), '_ai_')) {
                continue;
            }

            $entity = $this->loadDocument($path, EntityClassDefinition::class);

            $tags = [];
            foreach ($entity->getEntityTagReferences() as $uuid) {
                $lower = strtolower($uuid);
                $tags[$lower] = true;
                $this->tagUniverse[$lower] = true;
            }

            $name = $localization->translateValue($entity->get('Components/VehicleComponentParams@vehicleName'), true);
            $className = $entity->get('StaticEntityClassData/SEntityInsuranceProperties/shipInsuranceParams@shipEntityClassName');
            if (($name === null || $name === '') && $className !== null) {
                $name = $className;
            }
            if ($name === null || $name === '') {
                continue;
            }

            $this->entities[] = ['tags' => $tags, 'name' => $name, 'className' => $className];
        }
    }

    public function resolve(array $positiveTags, array $negativeTags): array
    {
        $this->initialize();

        $selection = [];
        foreach ($positiveTags as $uuid) {
            $lower = strtolower($uuid);
            if (isset($this->tagUniverse[$lower])) {
                $selection[$lower] = true;
            }
        }

        if ($selection === []) {
            return [];
        }

        $negative = [];
        foreach ($negativeTags as $uuid) {
            $negative[strtolower($uuid)] = true;
        }

        $results = [];
        foreach ($this->entities as $entity) {
            if (count(array_diff_key($selection, $entity['tags'])) > 0) {
                continue;
            }
            if (count(array_intersect_key($negative, $entity['tags'])) > 0) {
                continue;
            }
            $key = ($entity['className'] ?? '')."\0".$entity['name'];
            $results[$key] = ['className' => $entity['className'], 'name' => $entity['name']];
        }

        usort($results, static fn ($a, $b) => $a['name'] <=> $b['name']);

        return $results;
    }
}
