<?php

namespace Octfx\ScDataDumper\Tests\Fixtures;

use Octfx\ScDataDumper\DocumentTypes\RootDocument;

final class TestRootDocument extends RootDocument
{
    public function load(string $filename, int $options = 0): bool
    {
        $success = \DOMDocument::load($filename, $options | LIBXML_NOCDATA | LIBXML_NOBLANKS | LIBXML_COMPACT);

        if (! $success) {
            throw new \RuntimeException('Failed to load document');
        }

        $this->initXPath();

        return $success;
    }
}
