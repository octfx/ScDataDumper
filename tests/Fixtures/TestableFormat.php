<?php

namespace Octfx\ScDataDumper\Tests\Fixtures;

use Octfx\ScDataDumper\Formats\BaseFormat;

class TestableFormat extends BaseFormat
{
    protected ?string $elementKey = '@Code';

    public function toArray(): ?array
    {
        if ($this->item === null) {
            return null;
        }

        return [
            'code' => $this->get('@Code'),
            'name' => $this->get('@__type'),
            'description' => $this->get('Localization/@Description'),
        ];
    }

    public function testableToPascalCase(string $value): string
    {
        return $this->toPascalCase($value);
    }

    public function testableTransformArrayKeysToPascalCase(array|null|BaseFormat $data): array
    {
        return $this->transformArrayKeysToPascalCase($data);
    }

    public function testableRemoveNullValues(array $data): array
    {
        return $this->removeNullValues($data);
    }
}
