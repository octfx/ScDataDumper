<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Lint;

use SplFileInfo;

final readonly class PhpPatch
{
    public function __construct(private array $hunksByFile) {}

    public function contains(SplFileInfo $file): bool
    {
        return isset($this->hunksByFile[$file->getRealPath()]);
    }

    public function touches(SplFileInfo $file, int $firstLine, int $lastLine): bool
    {
        foreach ($this->hunksByFile[$file->getRealPath()] ?? [] as [$start, $count]) {
            $deletionInRange = $count === 0 && $firstLine <= $start && $start < $lastLine;
            $additionInRange = $count > 0 && $start <= $lastLine && $start + $count > $firstLine;

            if ($deletionInRange || $additionInRange) {
                return true;
            }
        }

        return false;
    }
}
