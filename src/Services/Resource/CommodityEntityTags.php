<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Services\Resource;

use Generator;

final class CommodityEntityTags
{
    private ?array $tagsByClass = null;

    public function collectWhileIterating(iterable $entities): Generator
    {
        $this->tagsByClass = null;
        $tagsByClass = [];

        foreach ($entities as $key => $entity) {
            yield $key => $entity;

            if (! str_contains(strtolower($entity->getPath()), 'commodit')) {
                continue;
            }

            $className = strtolower($entity->getClassName());

            if ($className !== '' && ! isset($tagsByClass[$className])) {
                $tagsByClass[$className] = array_map('strtolower', $entity->getEntityTagReferences());
            }
        }

        $this->tagsByClass = $tagsByClass;
    }

    public function resolve(iterable $fallback): array
    {
        if ($this->tagsByClass === null) {
            foreach ($this->collectWhileIterating($fallback) as $_) {}
        }

        return $this->tagsByClass ?? [];
    }
}
