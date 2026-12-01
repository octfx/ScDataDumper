<?php

namespace Octfx\ScDataDumper\Formats;

final class LazyFormat
{
    private ?BaseFormat $inner = null;

    /**
     * @param  callable(): BaseFormat  $factory
     */
    public function __construct(
        private readonly mixed $factory,
    ) {}

    public function toArray(): ?array
    {
        $this->inner ??= ($this->factory)();

        return $this->inner->toArray();
    }
}
