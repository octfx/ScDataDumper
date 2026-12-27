<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Services\DataDumper;

use DOMDocument;
use FilesystemIterator;
use Generator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Symfony\Component\Console\Style\SymfonyStyle;
use XMLReader;

final readonly class Game2ExtractorService
{
    private const string GROUPED_MARKER = '.scdatadumper-unforge';

    private array $types;

    private string $gameDataPath;

    public function __construct(
        private string $scDataDir,
        private SymfonyStyle $io
    ) {
        $this->types = [
            'Tag.',
            'StarMapObjectType.',
            'ConsumableSubtype.',
            'RadarContactTypeEntry.',
            'ResourceType.',
            'ResourceTypeGroup.',
            'StarMapAmenityTypeEntry.',
        ];

        $this->gameDataPath = sprintf(
            '%s%sData%sGame2.xml',
            $scDataDir,
            DIRECTORY_SEPARATOR,
            DIRECTORY_SEPARATOR,
        );
    }

    public function extract(): void
    {
        $workDir = $this->scDataDir.'/.scdatadumper-game2';

        if (file_exists($workDir) || is_link($workDir)) {
            throw new RuntimeException("Game2 extraction workspace already exists at $workDir. Check for an active or interrupted rebuild.");
        }

        $previous = libxml_use_internal_errors(true);

        try {
            if ($this->extractGroups($workDir)) {
                return;
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (file_exists($this->gameDataPath)) {
            $this->extractLegacy();
        }
    }

    private function findGroups(): Generator
    {
        $sourceDir = $this->scDataDir.'/Data/libs/foundry/records';

        if (! is_dir($sourceDir)) {
            return;
        }

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sourceDir, FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'xml') {
                continue;
            }

            $source = $file->getPathname();
            $reader = $this->openXml($source);
            $hasDoctype = false;

            try {
                while ($reader->read() && $reader->nodeType !== XMLReader::ELEMENT) {
                    $hasDoctype = $hasDoctype || $reader->nodeType === XMLReader::DOC_TYPE;
                }

                if ($reader->nodeType !== XMLReader::ELEMENT) {
                    $this->rejectUnreadableGroupRoot($source);

                    continue;
                }

                if ($reader->name === 'Records') {
                    if ($hasDoctype || $reader->getAttribute('__ref') !== null) {
                        throw new RuntimeException("Invalid Records wrapper in $source");
                    }

                    yield $source => $reader;
                }
            } finally {
                $reader->close();
                libxml_clear_errors();
            }
        }
    }

    private function rejectUnreadableGroupRoot(string $source): void
    {
        $prefix = @file_get_contents($source, length: 4096);

        if ($prefix === false) {
            throw new RuntimeException("Failed to read $source");
        }

        $document = new DOMDocument;
        $document->recover = true;

        if ($prefix !== '' && $document->loadXML($prefix, LIBXML_NONET | LIBXML_COMPACT) && $document->documentElement?->tagName === 'Records') {
            throw new RuntimeException("Malformed record group $source");
        }
    }

    private function extractGroups(string $workDir): bool
    {
        $groups = $this->findGroups();
        $outputDir = $this->scDataDir.'/Game2';
        $marker = $outputDir.'/'.self::GROUPED_MARKER;
        $owned = ! is_link($outputDir) && is_file($marker) && ! is_link($marker);

        if (! $owned && ! $groups->valid()) {
            return false;
        }

        if (
            file_exists($this->gameDataPath)
            || is_link($this->gameDataPath)
            || is_link($outputDir)
            || (! $owned && file_exists($outputDir) && (! is_dir($outputDir) || new FilesystemIterator($outputDir)->valid()))
        ) {
            throw new RuntimeException('Mixed Game2 import. Use a fresh import without Data/Game2.xml or a pre-existing, unowned Game2 tree.');
        }

        if (! @mkdir($workDir)) {
            throw new RuntimeException("Cannot create Game2 extraction workspace at $workDir");
        }

        $recordsDir = $workDir.'/records';
        $backupDir = $workDir.'/previous';
        $published = false;

        try {
            if (! @mkdir($recordsDir) || @file_put_contents($recordsDir.'/'.self::GROUPED_MARKER, '') === false) {
                throw new RuntimeException("Cannot prepare grouped output at $workDir");
            }

            foreach ($groups as $source => $reader) {
                $this->splitGroup($source, $reader, $recordsDir);
            }

            $entries = implode("\n", iterator_to_array($this->outputEntries($recordsDir), false));

            if (@file_put_contents($recordsDir.'/'.self::GROUPED_MARKER, $entries) !== strlen($entries)) {
                throw new RuntimeException("Cannot write grouped output manifest at $recordsDir");
            }

            if ($owned) {
                $this->checkOwnership($outputDir, $marker);

                if (! @rename($outputDir, $backupDir)) {
                    throw new RuntimeException("Cannot move previous grouped records from $outputDir");
                }
            }

            if ((! $owned && is_dir($outputDir) && ! @rmdir($outputDir)) || ! @rename($recordsDir, $outputDir)) {
                throw new RuntimeException("Cannot publish grouped records at $outputDir");
            }

            $published = true;
        } finally {
            if (! $published && is_dir($backupDir) && ! @rename($backupDir, $outputDir)) {
                throw new RuntimeException("Cannot restore grouped records at $outputDir. Previous records remain at $backupDir.");
            }

            $this->removeDirectory($workDir);
        }

        return true;
    }

    private function splitGroup(string $source, XMLReader $reader, string $recordsDir): void
    {
        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT || $reader->depth !== 1) {
                continue;
            }

            $uuid = $reader->getAttribute('__ref') ?? '';
            $path = str_replace('\\', '/', $reader->getAttribute('__path') ?? '');
            $xml = $reader->readOuterXml();

            if (
                ! preg_match('/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/i', $uuid)
                || ! self::isValidGroupedPath($path)
                || $xml === ''
            ) {
                throw new RuntimeException("Invalid record XML, __ref or __path for $reader->name in $source");
            }

            $dir = dirname("$recordsDir/$path");
            $target = "$dir/$uuid.xml";

            if (
                (! is_dir($dir) && ! @mkdir($dir, 0777, true))
                || file_exists($target)
                || @file_put_contents($target, $xml) !== strlen($xml)
            ) {
                throw new RuntimeException("Cannot write $target for record group $source");
            }
        }

        if (array_any(libxml_get_errors(), static fn (\LibXMLError $error): bool => $error->level >= LIBXML_ERR_ERROR)) {
            throw new RuntimeException("Malformed record group $source");
        }
    }

    public static function isValidGroupedPath(string $path): bool
    {
        return ! array_any(explode('/', $path), static fn (string $part): bool => $part === ''
            || rtrim($part, '. ') !== $part
            || preg_match('/[\x00-\x1f<>:"|?*]/', $part) === 1);
    }

    private function checkOwnership(string $dir, string $marker): void
    {
        $entries = @file($marker, FILE_IGNORE_NEW_LINES);

        if ($entries === false) {
            throw new RuntimeException("Cannot read grouped output manifest at $marker");
        }

        $owned = array_fill_keys($entries, true);

        foreach ($this->outputEntries($dir) as $entry) {
            if (! isset($owned[$entry])) {
                throw new RuntimeException("Use a fresh import. Found an unowned entry in $dir: $entry");
            }
        }
    }

    private function outputEntries(string $dir): iterable
    {
        foreach ($this->outputTree($dir) as $file) {
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($dir) + 1));

            yield $file->getType().' '.$relative;
        }
    }

    private function openXml(string $source): XMLReader
    {
        $reader = XMLReader::open($source, null, LIBXML_NONET | LIBXML_COMPACT);

        if ($reader === false) {
            throw new RuntimeException("Failed to open $source");
        }

        return $reader;
    }

    private function outputTree(string $path): RecursiveIteratorIterator
    {
        return new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
    }

    private function removeDirectory(string $path): void
    {
        foreach ($this->outputTree($path) as $file) {
            $removed = $file->isDir() && (! $file->isLink() || PHP_OS_FAMILY === 'Windows')
                ? @rmdir($file->getPathname())
                : @unlink($file->getPathname());

            if (! $removed) {
                throw new RuntimeException("Cannot remove {$file->getPathname()} from Game2 extraction workspace");
            }
        }

        if (! @rmdir($path)) {
            throw new RuntimeException("Cannot remove Game2 extraction workspace at $path");
        }
    }

    private function extractLegacy(): void
    {
        $reader = $this->openXml($this->gameDataPath);
        $stats = [];
        $failedWrite = false;

        try {
            while ($reader->read()) {
                if (
                    $reader->nodeType !== XMLReader::ELEMENT
                    || ! array_any($this->types, fn (string $type) => str_starts_with($reader->name, $type))
                ) {
                    continue;
                }

                $uuid = $reader->getAttribute('__ref');
                $path = $reader->getAttribute('__path');
                $xml = $reader->readOuterXml();

                if (empty($path) || empty($uuid) || $xml === '') {
                    $this->io->error("Invalid data for $reader->name");

                    continue;
                }

                $outPath = $this->makeOutputDir($path, $uuid);
                if ($outPath === null) {
                    $this->io->error(sprintf('Invalid output path "%s" for %s', $path, $reader->name));

                    continue;
                }

                $success = file_put_contents($outPath, $xml);
                if ($success === false) {
                    $this->io->error(sprintf('Failed to write %s', $outPath));
                    $failedWrite = true;

                    continue;
                }

                $type = explode('.', $reader->name)[0];
                $stats[$type] ??= 0;
                $stats[$type]++;
            }
        } finally {
            $reader->close();
        }

        if ($failedWrite) {
            $this->io->error('One or more files failed to write during extraction');

            return;
        }

        $this->io->success('Game2.xml extracted successfully');
        $this->io->table(
            ['Type', 'Count'],
            array_map(
                static fn (string $type, int $count): array => [$type, $count],
                array_keys($stats),
                $stats
            )
        );
    }

    private function makeOutputDir(string $path, string $uuid): ?string
    {
        $parts = array_values(array_filter(
            explode('/', trim($path, '/')),
            static fn (string $segment): bool => $segment !== '' && ! in_array($segment, ['.', '..'], true)
        ));

        if ($parts === []) {
            return null;
        }

        $lastPart = array_last($parts);
        if ($lastPart !== null && str_ends_with($lastPart, '.xml')) {
            array_pop($parts);
        }

        $parts[] = "$uuid.xml";

        $path = implode(DIRECTORY_SEPARATOR, [
            $this->scDataDir,
            'Game2',
            ...$parts,
        ]);

        $outDir = dirname($path);
        if (is_dir($outDir)) {
            return $path;
        }

        if (! mkdir($outDir, 0777, true) && ! is_dir($outDir)) {
            throw new RuntimeException(sprintf('Directory "%s" was not created', $outDir));
        }

        return $path;
    }
}
