<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Services;

use Generator;
use FilesystemIterator;
use JsonException;
use Octfx\ScDataDumper\Services\DataDumper\Game2ExtractorService;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use XMLReader;

final class SchemaSnapshotService
{
    private const int VERSION = 3;

    private const string FOUNDRY = 'foundry';

    private const string LEGACY_SPLIT = 'legacy-split';

    private const string LEGACY_GAME2 = 'legacy-game2';

    private const string STANDALONE = 'standalone';

    private const string UUID = '[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}';

    private array $extractionErrors = [];

    public function __construct(private readonly string $scDataDir) {}

    public function extractionErrors(): array
    {
        return $this->extractionErrors;
    }

    public function buildSnapshot(): array
    {
        $this->extractionErrors = [];
        $census = [];

        foreach ($this->documents() as [$reader, $id, $name, $file]) {
            $type = explode('.', $reader->name, 2)[0];
            $census[$type] ??= ['paths' => [], 'records' => []];

            if (isset($census[$type]['records'][$id])) {
                throw new RuntimeException("Duplicate XML identity: $name");
            }

            $census[$type]['records'][$id] = [
                'name' => $name,
                'shape' => $this->walkElement($reader, '.', $file, $census[$type]['paths']),
            ];
        }

        ksort($census, SORT_STRING);

        foreach ($census as &$entry) {
            ksort($entry['records'], SORT_STRING);
            ksort($entry['paths'], SORT_STRING);

            foreach ($entry['paths'] as &$path) {
                ksort($path['attributes'], SORT_STRING);
                ksort($path['child_elements'], SORT_STRING);
            }

            unset($path);
        }

        unset($entry);

        return $census;
    }

    private function documents(): Generator
    {
        $game2 = $this->scDataDir.'/Data/Game2.xml';
        $hasGame2 = file_exists($game2) || is_link($game2);
        $known = [];

        foreach ($this->foundryFiles() as $file) {
            foreach ($this->recordsIn($file, $hasGame2 ? self::LEGACY_SPLIT : self::FOUNDRY) as $id => $reader) {
                if (isset($known[$id])) {
                    throw new RuntimeException("Duplicate record $id in $file and $known[$id]");
                }

                $known[$id] = $file;

                yield [$reader, $id, $reader->name, $file];
            }
        }

        $hasRecords = $known !== [];

        if ($hasGame2) {
            foreach ($this->recordsIn($game2, self::LEGACY_GAME2, $known) as $id => $reader) {
                $hasRecords = true;

                yield [$reader, $id, $reader->name, $game2];
            }
        }

        if (! $hasRecords && $this->extractionErrors === []) {
            throw new RuntimeException("No Foundry records found in $this->scDataDir");
        }

        foreach (['Data/Scripts/Entities/Vehicles/Implementations/Xml', 'Data/Scripts/Loadouts'] as $dir) {
            foreach ($this->xmlFiles($this->scDataDir.'/'.$dir) as $file) {
                foreach ($this->recordsIn($file, self::STANDALONE) as $reader) {
                    $path = str_replace('\\', '/', substr($file, strlen($this->scDataDir) + 1));

                    yield [$reader, strtolower($path), $path, $file];
                }
            }
        }
    }

    private function foundryFiles(): Generator
    {
        $seen = [];

        foreach (['Data/libs/foundry/records', 'Data/Libs/Foundry/Records'] as $relative) {
            $dir = $this->scDataDir.'/'.$relative;
            $stat = @stat($dir);

            if ($stat !== false) {
                $identity = $stat['dev'].':'.$stat['ino'];

                if (isset($seen[$identity])) {
                    continue;
                }

                $seen[$identity] = true;
            }

            yield from $this->xmlFiles($dir);
        }
    }

    private function xmlFiles(string $dir): Generator
    {
        if (is_link($dir) || (file_exists($dir) && ! is_dir($dir))) {
            throw new RuntimeException("Cannot read XML directory: $dir");
        }

        if (! is_dir($dir)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($iterator as $file) {
            if ($file->isLink()) {
                throw new RuntimeException('Unexpected link in XML directory: '.$file->getPathname());
            }

            if (! $file->isDir() && strtolower($file->getExtension()) === 'xml') {
                yield $file->getPathname();
            }
        }
    }

    private function recordsIn(string $file, string $source, array $known = []): Generator
    {
        $previous = libxml_use_internal_errors(true);

        libxml_clear_errors();

        $reader = null;

        try {
            $reader = is_file($file) && ! is_link($file) ? @XMLReader::open($file, null, LIBXML_NONET | LIBXML_COMPACT | LIBXML_NOBLANKS) : false;

            if ($reader === false) {
                throw new RuntimeException("Cannot read XML: $file");
            }

            while ($reader->read() && $reader->nodeType !== XMLReader::ELEMENT) {
                if ($reader->nodeType === XMLReader::DOC_TYPE) {
                    throw new RuntimeException("Unexpected DOCTYPE in $file");
                }
            }

            if ($reader->nodeType !== XMLReader::ELEMENT) {
                throw new RuntimeException("Cannot read XML root: $file");
            }

            $legacy = $source === self::LEGACY_GAME2;
            $standalone = $source === self::STANDALONE;
            $wrapped = $legacy || (! $standalone && $reader->name === 'Records');

            if ($wrapped && (($legacy ? $reader->name !== 'DataForge' : $source !== self::FOUNDRY) || $reader->getAttribute('__ref') !== null)) {
                throw new RuntimeException("Unexpected record wrapper in $file");
            }

            if ($wrapped && ! $reader->isEmptyElement && ! $reader->read()) {
                throw new RuntimeException("Cannot read record wrapper: $file");
            }

            $seen = [];

            do {
                if ($reader->nodeType !== XMLReader::ELEMENT || $reader->depth !== (int) $wrapped) {
                    continue;
                }

                $id = strtolower($reader->getAttribute('__ref') ?? '');

                if ($reader->name === 'Error' && $id === '') {
                    $this->extractionErrors[$file] = ($this->extractionErrors[$file] ?? 0) + 1;

                    continue;
                }

                if (! $standalone) {
                    if (! preg_match('/\A'.self::UUID.'\z/', $id)) {
                        throw new RuntimeException("Invalid record UUID for $reader->name in $file");
                    }

                    if ($wrapped && ! $legacy && ! Game2ExtractorService::isValidGroupedPath(str_replace('\\', '/', $reader->getAttribute('__path') ?? ''))) {
                        throw new RuntimeException("Invalid grouped record __path for $reader->name in $file");
                    }

                    if (isset($seen[$id])) {
                        throw new RuntimeException("Duplicate record $id in $file");
                    }

                    $seen[$id] = true;

                    if (isset($known[$id])) {
                        continue;
                    }
                }

                yield $id => $reader;
            } while ($reader->next());

            if (array_any(libxml_get_errors(), static fn (\LibXMLError $error) => $error->level >= LIBXML_ERR_ERROR)) {
                throw new RuntimeException("Malformed XML: $file");
            }
        } finally {
            if ($reader instanceof XMLReader) {
                $reader->close();
            }

            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    private function walkElement(XMLReader $reader, string $path, string $file, array &$fingerprints): string
    {
        $tagName = $reader->localName;
        $name = $reader->name;
        $namespace = $reader->namespaceURI;
        $depth = $reader->depth;
        $empty = $reader->isEmptyElement;

        if (! isset($fingerprints[$path])) {
            $fingerprints[$path] = [
                'attributes' => [],
                'child_elements' => [],
                'occurrences' => 0,
            ];
        }

        $fp = &$fingerprints[$path];

        $fp['occurrences']++;

        $fields = [];

        if ($reader->moveToFirstAttribute()) {
            do {
                if ($reader->namespaceURI !== 'http://www.w3.org/2000/xmlns/') {
                    $attribute = $reader->name;
                    $fields[$attribute] = $this->valueShape($attribute, $tagName, $reader->value);
                }
            } while ($reader->moveToNextAttribute());

            $reader->moveToElement();
        }

        $text = '';
        $childCounts = [];
        $childShapes = [];

        if (! $empty) {
            while ($reader->read() && $reader->nodeType !== XMLReader::END_ELEMENT) {
                if ($reader->nodeType === XMLReader::ELEMENT) {
                    $childTag = $reader->localName;
                    $childPath = $path === '.' ? $childTag : "$path/$childTag";
                    $childCounts[$childTag] = ($childCounts[$childTag] ?? 0) + 1;
                    $shape = $this->walkElement($reader, $childPath, $file, $fingerprints);
                    $childShapes[$shape] = ($childShapes[$shape] ?? 0) + 1;
                } elseif ($reader->nodeType === XMLReader::TEXT || $reader->nodeType === XMLReader::CDATA) {
                    $text .= $reader->value;
                }
            }

            if ($reader->nodeType !== XMLReader::END_ELEMENT || $reader->depth !== $depth) {
                throw new RuntimeException("Malformed XML: $file");
            }
        }

        if (trim($text) !== '') {
            $fields['#text'] = $this->valueShape('#text', $tagName, $text);
        }

        foreach ($fields as $attribute => $shape) {
            $fp['attributes'][$attribute] ??= ['frequency' => 0, 'value_shapes' => []];

            $fp['attributes'][$attribute]['frequency']++;

            $fp['attributes'][$attribute]['value_shapes'][$shape] = true;
        }

        foreach ($childCounts as $childTag => $count) {
            if (! isset($fp['child_elements'][$childTag])) {
                $fp['child_elements'][$childTag] = [
                    'frequency' => 0,
                    'min_count' => $count,
                    'max_count' => $count,
                ];
            }

            $fp['child_elements'][$childTag]['frequency']++;

            $fp['child_elements'][$childTag]['min_count'] = min($count, $fp['child_elements'][$childTag]['min_count']);
            $fp['child_elements'][$childTag]['max_count'] = max($count, $fp['child_elements'][$childTag]['max_count']);
        }

        ksort($fields, SORT_STRING);
        ksort($childShapes, SORT_STRING);

        return hash('xxh128', serialize([$name, $namespace, $fields, $childShapes]));
    }

    private function valueShape(string $name, string $tag, string $value): string
    {
        $value = trim($value);

        return match (true) {
            $value === '' => 'empty',
            $name === '__type', $name === '__polymorphicType' => 'enum:'.$value,
            $name === '__slot' => 'slot:'.$value,
            is_numeric($value) => 'number',
            strcasecmp($value, 'true') === 0, strcasecmp($value, 'false') === 0 => 'boolean',
            str_starts_with($value, '@') => 'localization-key',
            strlen($value) >= 36 && preg_match('/\A'.self::UUID.'(?:\|.*)?\z/is', $value) === 1 => str_contains($value, '|') ? 'uuid|path' : 'uuid',
            in_array($name, ['Type', 'type', 'SubType', 'subType', 'itemType', 'itemSubtype', 'category'], true),
            $tag === 'Enum' && $name === 'value' => 'enum:'.$value,
            default => 'string',
        };
    }

    /**
     * @throws JsonException
     */
    public static function saveSnapshot(array $snapshot, string $outputPath): void
    {
        $json = json_encode(['version' => self::VERSION, 'types' => $snapshot], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
        $file = @fopen($outputPath, 'xb');

        if ($file === false) {
            throw new RuntimeException("Cannot create snapshot: $outputPath");
        }

        $written = fwrite($file, $json);
        $closed = fclose($file);

        if ($written !== strlen($json) || ! $closed) {
            @unlink($outputPath);

            throw new RuntimeException("Cannot write snapshot: $outputPath");
        }
    }

    public static function loadSnapshot(string $path): array
    {
        $json = @file_get_contents($path);

        if ($json === false) {
            throw new RuntimeException("Cannot read snapshot: $path");
        }

        try {
            $snapshot = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $error) {
            throw new RuntimeException("Invalid snapshot $path: ".$error->getMessage(), previous: $error);
        }

        if (($snapshot['version'] ?? null) !== self::VERSION) {
            throw new RuntimeException("Unsupported snapshot $path. Rebuild it from the import directory.");
        }

        $types = $snapshot['types'] ?? null;

        if (! is_array($types) || $types === []) {
            throw new RuntimeException("Invalid snapshot $path: no document types");
        }

        foreach ($types as $type => $entry) {
            if (! is_string($type) || ! self::validType($entry)) {
                throw new RuntimeException("Invalid snapshot $path: invalid document type $type");
            }
        }

        return $types;
    }

    private static function validType(mixed $entry): bool
    {
        if (! is_array($entry) || ! is_array($entry['records'] ?? null) || $entry['records'] === [] || ! is_array($entry['paths'] ?? null)
            || ($entry['paths']['.']['occurrences'] ?? null) !== count($entry['records'])) {
            return false;
        }

        foreach ($entry['records'] as $id => $record) {
            if (! is_string($id) || ! is_string($record['name'] ?? null) || $record['name'] === ''
                || ! is_string($record['shape'] ?? null) || ! preg_match('/\A[0-9a-f]{32}\z/', $record['shape'])) {
                return false;
            }
        }

        $linkedPaths = ['.' => true];

        foreach ($entry['paths'] as $path => $profile) {
            $count = $profile['occurrences'] ?? null;

            if (! is_string($path) || ! is_int($count) || $count < 1 || ! is_array($profile['attributes'] ?? null) || ! is_array($profile['child_elements'] ?? null)) {
                return false;
            }

            foreach ($profile['attributes'] as $name => $field) {
                $frequency = $field['frequency'] ?? null;
                $shapes = $field['value_shapes'] ?? null;

                if (! is_string($name) || ! is_int($frequency) || $frequency < 1 || $frequency > $count || ! is_array($shapes) || $shapes === []
                    || count($shapes) > $frequency || array_any($shapes, static fn (mixed $present, int|string $kind) => $present !== true || ! is_string($kind))) {
                    return false;
                }
            }

            foreach ($profile['child_elements'] as $tag => $child) {
                $frequency = $child['frequency'] ?? null;
                $min = $child['min_count'] ?? null;
                $max = $child['max_count'] ?? null;
                $childPath = $path === '.' ? $tag : "$path/$tag";
                $occurrences = $entry['paths'][$childPath]['occurrences'] ?? null;

                if (! is_string($tag) || $tag === '' || $tag === '.' || str_contains($tag, '/') || ! is_int($occurrences)
                    || ! is_int($frequency) || $frequency < 1 || $frequency > $count
                    || ! is_int($min) || ! is_int($max) || $min < 1 || $max < $min
                    || $occurrences < ($frequency - 1) * $min + $max || $occurrences > ($frequency - 1) * $max + $min) {
                    return false;
                }

                $linkedPaths[$childPath] = true;
            }
        }

        return count($linkedPaths) === count($entry['paths']);
    }
}
