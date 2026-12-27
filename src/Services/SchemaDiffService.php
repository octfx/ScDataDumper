<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Services;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

final class SchemaDiffService
{
    public function compare(array $oldSnapshot, array $newSnapshot, ?array $typeFilter, array $errors): array
    {
        if ($typeFilter !== null) {
            foreach ($typeFilter as $type) {
                if ($type === '' || ! isset($oldSnapshot[$type]) && ! isset($newSnapshot[$type])) {
                    throw new RuntimeException($type === '' ? 'Empty document type in --type' : "Unknown document type: $type");
                }
            }

            $filterKeys = array_flip($typeFilter);
            $oldSnapshot = array_intersect_key($oldSnapshot, $filterKeys);
            $newSnapshot = array_intersect_key($newSnapshot, $filterKeys);
        }

        $report = $this->diff($oldSnapshot, $newSnapshot);
        $report['scope'] = $typeFilter === null ? 'All document types' : implode(', ', $typeFilter);
        $report['coverage'] = [
            'old' => $this->formatCoverage($oldSnapshot),
            'new' => $this->formatCoverage($newSnapshot),
        ];
        $hasChanges = array_sum($report['summary']) > 0;
        $codeReadHints = $hasChanges ? $this->findCodeReadHints($report, $this->extractCodeReferences()) : [];

        return [$this->formatReport($report, $codeReadHints, $errors), $hasChanges];
    }

    private function formatCoverage(array $snapshot): string
    {
        $count = array_sum(array_map(static fn (array $type) => count($type['records']), $snapshot));

        return sprintf('%d records in %d types', $count, count($snapshot));
    }

    private function diff(array $old, array $new): array
    {
        $report = [
            'summary' => [
                'new_paths' => 0,
                'removed_paths' => 0,
                'cardinality_changes' => 0,
                'new_attributes' => 0,
                'removed_attributes' => 0,
                'field_shape_changes' => 0,
                'added_records' => 0,
                'removed_records' => 0,
                'changed_records' => 0,
            ],
            'types' => [],
        ];

        $allTypes = array_unique(array_merge(array_keys($old), array_keys($new)));

        sort($allTypes);

        foreach ($allTypes as $docType) {
            $typeReport = $this->diffDocumentType($old[$docType]['paths'] ?? [], $new[$docType]['paths'] ?? []);
            $oldRecords = $old[$docType]['records'] ?? [];
            $newRecords = $new[$docType]['records'] ?? [];
            $typeReport['added_records'] = array_diff_key($newRecords, $oldRecords);
            $typeReport['removed_records'] = array_diff_key($oldRecords, $newRecords);
            $typeReport['changed_records'] = [];

            foreach (array_intersect_key($newRecords, $oldRecords) as $id => $record) {
                if ($record['shape'] !== $oldRecords[$id]['shape']) {
                    $typeReport['changed_records'][$id] = $record;
                }
            }

            $counts = array_map('count', array_intersect_key($typeReport, $report['summary']));

            if (array_sum($counts) === 0) {
                continue;
            }

            $report['types'][$docType] = $typeReport;

            foreach ($counts as $field => $count) {
                $report['summary'][$field] += $count;
            }
        }

        return $report;
    }

    private function diffDocumentType(array $oldPaths, array $newPaths): array
    {
        $addedPaths = array_diff_key($newPaths, $oldPaths);
        $result = [
            'old_path_count' => count($oldPaths),
            'new_path_count' => count($newPaths),
            'new_paths' => array_map(fn (array $fp) => array_map($this->formatFieldName(...), array_keys($fp['attributes'])), $addedPaths),
            'removed_paths' => array_diff_key($oldPaths, $newPaths),
            'cardinality_changes' => [],
            'new_attributes' => [],
            'removed_attributes' => [],
            'field_shape_changes' => [],
        ];

        foreach (array_intersect_key($newPaths, $oldPaths) as $path => $newFp) {
            $oldFp = $oldPaths[$path];
            $oldChildren = $oldFp['child_elements'];
            $newChildren = $newFp['child_elements'];

            foreach (array_keys($oldChildren + $newChildren) as $tag) {
                $oldMax = $oldChildren[$tag]['max_count'] ?? 0;
                $newMax = $newChildren[$tag]['max_count'] ?? 0;
                $oldMin = $this->minimumCount($oldFp, $tag);
                $newMin = $this->minimumCount($newFp, $tag);

                if ($newMax !== $oldMax || $newMin !== $oldMin) {
                    $result['cardinality_changes'][] = [
                        'path' => $path,
                        'child_tag' => $tag,
                        'old_max' => $oldMax,
                        'new_max' => $newMax,
                        'old_min' => $oldMin,
                        'new_min' => $newMin,
                        'change' => match (true) {
                            $oldMax === 0 => 'new_child',
                            $newMax === 0 => 'removed_child',
                            default => 'range_changed',
                        },
                    ];
                }
            }

            $oldAttrs = $oldFp['attributes'];
            $newAttrs = $newFp['attributes'];

            foreach (array_diff_key($newAttrs, $oldAttrs) as $attr => $field) {
                $result['new_attributes'][] = [
                    'path' => $path,
                    'attribute' => $attr,
                    'value_shapes' => array_keys($field['value_shapes']),
                ];
            }

            foreach (array_keys(array_diff_key($oldAttrs, $newAttrs)) as $attr) {
                $result['removed_attributes'][] = [
                    'path' => $path,
                    'attribute' => $attr,
                ];
            }

            foreach (array_intersect_key($newAttrs, $oldAttrs) as $attr => $newField) {
                $oldField = $oldAttrs[$attr];
                $added = array_keys(array_diff_key($newField['value_shapes'], $oldField['value_shapes']));
                $removed = array_keys(array_diff_key($oldField['value_shapes'], $newField['value_shapes']));
                $oldOptional = $oldField['frequency'] < $oldFp['occurrences'];
                $newOptional = $newField['frequency'] < $newFp['occurrences'];

                if ($added !== [] || $removed !== [] || $newOptional !== $oldOptional) {
                    $result['field_shape_changes'][] = [
                        'path' => $path,
                        'attribute' => $attr,
                        'added' => $added,
                        'removed' => $removed,
                        'old_optional' => $oldOptional,
                        'new_optional' => $newOptional,
                    ];
                }
            }
        }

        return $result;
    }

    private function minimumCount(array $fingerprint, string $tag): int
    {
        $child = $fingerprint['child_elements'][$tag] ?? [];

        return ($child['frequency'] ?? 0) === $fingerprint['occurrences'] ? $child['min_count'] : 0;
    }

    private function extractCodeReferences(): array
    {
        $references = [];
        $baseDir = str_replace('\\', '/', dirname(__DIR__));

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($baseDir, FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $fileInfo) {
            if ($fileInfo->getExtension() !== 'php') {
                continue;
            }

            $relativePath = substr(str_replace('\\', '/', $fileInfo->getPathname()), strlen($baseDir) + 1);
            $folder = explode('/', $relativePath, 2)[0];

            if (! in_array($folder, ['DocumentTypes', 'Formats', 'Services'], true)) {
                continue;
            }

            $docType = $folder === 'DocumentTypes' ? $fileInfo->getBasename('.php') : '*';
            $docType = match ($docType) {
                'ContractGeneratorRecord' => 'ContractGenerator',
                'VehicleDefinition' => 'EntityClassDefinition',
                default => $docType,
            };
            $content = @file_get_contents($fileInfo->getPathname());

            if ($docType === 'RootDocument' || $content === false) {
                continue;
            }

            preg_match_all(
                <<<'REGEX'
                    ~(?:\$this)?->(getAll|get|getString|getInt|getFloat|getBool|getNullableBool|has|getHydratedDocument|hydrateAll|queryAttributeValues)\(\s*(['"])([\w./@:-]+)\2(?=\s*[,)])(?:\s*,\s*(['"])([\w:-]+)\4)?~
                    REGEX,
                $content,
                $matches,
                PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
            );

            $lineNum = 1;
            $previousOffset = 0;

            foreach ($matches as $match) {
                [, $offset] = $match[0];
                $lineNum += substr_count($content, "\n", $previousOffset, $offset - $previousOffset);
                $previousOffset = $offset;
                $path = $match[3][0];
                $path = str_starts_with($path, './') ? substr($path, 2) : $path;
                $path = str_replace('/@', '@', $path);

                if ($match[1][0] === 'queryAttributeValues' && isset($match[5])) {
                    $path .= '@'.$match[5][0];
                }

                if ($docType === '*' && ! str_contains($path, '/')) {
                    continue;
                }

                if (str_starts_with($path, '@')) {
                    if (! str_starts_with($match[0][0], '$this->')) {
                        continue;
                    }

                    $path = '.'.$path;
                }

                $references[$docType][$path][] = [
                    'file' => 'src/'.$relativePath,
                    'line' => $lineNum,
                ];
            }
        }

        return $references;
    }

    private function findCodeReadHints(array $report, array $codeReferences): array
    {
        $codeReadHints = [];

        foreach ($report['types'] as $docType => $typeReport) {
            $typeRefs = array_merge_recursive($codeReferences[$docType] ?? [], $codeReferences['*'] ?? []);
            $matchedChanges = [];

            foreach (['new_paths' => 'new_path', 'removed_paths' => 'removed_path'] as $field => $type) {
                foreach (array_keys($typeReport[$field]) as $path) {
                    $refs = $this->findMatchingRefs($path, null, $typeRefs);

                    if ($refs !== []) {
                        $matchedChanges[] = [
                            'type' => $type,
                            'path' => $path,
                            'references' => $refs,
                        ];
                    }
                }
            }

            foreach ($typeReport['cardinality_changes'] as $change) {
                $childPath = $change['path'] === '.' ? $change['child_tag'] : $change['path'].'/'.$change['child_tag'];
                $refs = $this->findMatchingRefs($childPath, null, $typeRefs);

                if ($refs !== []) {
                    $matchedChanges[] = [
                        'type' => 'cardinality_change',
                        'path' => $change['path'],
                        'detail' => $this->formatCardinality($change),
                        'references' => $refs,
                    ];
                }
            }

            foreach (['new_attributes' => 'new_attribute', 'removed_attributes' => 'removed_attribute', 'field_shape_changes' => 'field_shape_change'] as $field => $type) {
                foreach ($typeReport[$field] as $change) {
                    $refs = $this->findMatchingRefs($change['path'], $change['attribute'], $typeRefs);

                    if ($refs !== []) {
                        $matchedChanges[] = [
                            'type' => $type,
                            'path' => $change['path'],
                            'attribute' => $change['attribute'],
                            'references' => $refs,
                        ];
                    }
                }
            }

            if ($matchedChanges !== []) {
                $codeReadHints[$docType] = [
                    'score' => count($matchedChanges),
                    'changes' => $matchedChanges,
                ];
            }
        }

        uasort($codeReadHints, static fn (array $a, array $b) => $b['score'] <=> $a['score']);

        return $codeReadHints;
    }

    private function findMatchingRefs(string $path, ?string $attribute, array $typeRefs): array
    {
        $refs = [];

        foreach ($typeRefs as $refKey => $refList) {
            [$element, $field] = array_pad(explode('@', $refKey, 2), 2, null);

            if (($element === $path && ($attribute === null || $field === null || $field === $attribute))
                || ($attribute === null && str_starts_with($element, $path.'/'))) {
                foreach ($refList as $ref) {
                    $refs[$ref['file'].':'.$ref['line']] = $ref;
                }
            }
        }

        ksort($refs, SORT_NATURAL);

        return array_values($refs);
    }

    private function formatCardinality(array $change): string
    {
        $tag = $change['child_tag'];

        return match ($change['change']) {
            'new_child' => sprintf('<%s> (new child element, max_count: %d)', $tag, $change['new_max']),
            'removed_child' => sprintf('<%s> (removed child element, was max_count: %d)', $tag, $change['old_max']),
            'range_changed' => sprintf('<%s> max_count: %d -> %d; min_count: %d -> %d', $tag, $change['old_max'], $change['new_max'], $change['old_min'], $change['new_min']),
        };
    }

    private function formatFieldName(string $name): string
    {
        return $name === '#text' ? $name : '@'.$name;
    }

    private function formatFieldChange(array $change): string
    {
        $parts = [];

        foreach (['added', 'removed'] as $kind) {
            $shapes = $change[$kind];

            if ($shapes !== []) {
                sort($shapes, SORT_STRING);

                $parts[] = $kind.' ['.implode(', ', $shapes).']';
            }
        }

        if ($change['old_optional'] !== $change['new_optional']) {
            $parts[] = $change['old_optional'] ? 'optional -> required' : 'required -> optional';
        }

        return sprintf('%s %s: %s', $change['path'], $this->formatFieldName($change['attribute']), implode(', ', $parts));
    }

    private function formatReport(array $report, array $codeReadHints, array $errors): string
    {
        $lines = [];
        $s = $report['summary'];

        $lines[] = '# Schema Diff Report';
        $lines[] = '';
        $lines[] = 'Scope: '.$report['scope'];
        $lines[] = sprintf('Coverage: old %s; new %s', $report['coverage']['old'], $report['coverage']['new']);
        $lines[] = '';

        if ($errors !== []) {
            $lines[] = '## Incomplete Inputs';
            $lines[] = 'The comparison cannot pass. The counts below exclude failed extractions.';
            $lines[] = '';

            foreach ($errors as $side => $files) {
                ksort($files, SORT_STRING);

                foreach ($files as $file => $count) {
                    $lines[] = sprintf('- %s: %s (%d extraction errors)', $side, $file, $count);
                }
            }

            $lines[] = '';
        }

        $lines[] = sprintf(
            '## Summary: %d new paths, %d removed, %d cardinality changes, %d new fields, %d removed fields, %d field shape changes',
            $s['new_paths'],
            $s['removed_paths'],
            $s['cardinality_changes'],
            $s['new_attributes'],
            $s['removed_attributes'],
            $s['field_shape_changes'],
        );
        $lines[] = '';

        $lines[] = sprintf('Records: %d added, %d removed, %d matched records changed shape', $s['added_records'], $s['removed_records'], $s['changed_records']);
        $lines[] = '';

        if (array_sum($s) === 0) {
            $lines[] = $errors === [] ? 'No structural changes detected.' : 'No structural changes detected in the readable records.';

            return implode("\n", $lines)."\n";
        }

        if ($codeReadHints !== []) {
            $lines[] = '---';
            $lines[] = '';
            $lines[] = sprintf('# Code Read Hints (%d types; advisory only)', count($codeReadHints));
            $lines[] = '';

            foreach ($codeReadHints as $docType => $impact) {
                $lines[] = sprintf('## %s (%d change%s match code references)', $docType, $impact['score'], $impact['score'] === 1 ? '' : 's');
                $lines[] = '';

                foreach ($impact['changes'] as $change) {
                    $label = match ($change['type']) {
                        'new_path' => '+ NEW PATH',
                        'removed_path' => '- REMOVED PATH',
                        'cardinality_change' => '^ CARDINALITY',
                        'new_attribute' => '+ NEW ATTR',
                        'removed_attribute' => '- REMOVED ATTR',
                        'field_shape_change' => '~ FIELD SHAPE',
                        default => '? UNKNOWN',
                    };

                    $path = $change['path'];

                    if (isset($change['attribute'])) {
                        $path .= $this->formatFieldName($change['attribute']);
                    }

                    $lines[] = sprintf('  ! %s: %s', $label, $path);

                    if (isset($change['detail'])) {
                        $lines[] = sprintf('      %s', $change['detail']);
                    }

                    foreach ($change['references'] as $ref) {
                        $lines[] = sprintf('      -> %s:%d', $ref['file'], $ref['line']);
                    }
                }

                $lines[] = '';
            }
        }

        $lines[] = '---';
        $lines[] = '';
        $lines[] = '# Full Diff';
        $lines[] = '';

        foreach ($report['types'] as $docType => $typeReport) {
            $lines[] = sprintf('## %s (%d -> %d paths)', $docType, $typeReport['old_path_count'], $typeReport['new_path_count']);
            $lines[] = '';

            foreach (['added_records' => 'Added Records', 'removed_records' => 'Removed Records', 'changed_records' => 'Changed Record Shapes'] as $field => $title) {
                $records = $typeReport[$field];

                if ($records === []) {
                    continue;
                }

                $lines[] = sprintf('### %s (%d)', $title, count($records));

                ksort($records, SORT_STRING);

                foreach ($records as $id => $record) {
                    $lines[] = $id === strtolower($record['name']) ? '  - '.$record['name'] : sprintf('  - %s (%s)', $record['name'], $id);
                }

                $lines[] = '';
            }

            if ($typeReport['new_paths'] !== []) {
                $lines[] = '### New Paths';

                foreach ($typeReport['new_paths'] as $path => $fields) {
                    $attrs = $fields !== [] ? ' '.implode(', ', $fields) : '';
                    $lines[] = sprintf('  + %s%s', $path, $attrs);
                }

                $lines[] = '';
            }

            if ($typeReport['removed_paths'] !== []) {
                $lines[] = '### Removed Paths';

                foreach (array_keys($typeReport['removed_paths']) as $path) {
                    $lines[] = sprintf('  - %s', $path);
                }

                $lines[] = '';
            }

            if ($typeReport['cardinality_changes'] !== []) {
                $lines[] = '### Cardinality Changes';

                foreach ($typeReport['cardinality_changes'] as $change) {
                    $symbol = ['range_changed' => '^', 'new_child' => '+', 'removed_child' => '-'][$change['change']];
                    $lines[] = sprintf('  %s %s -> %s', $symbol, $change['path'], $this->formatCardinality($change));
                }

                $lines[] = '';
            }

            if ($typeReport['new_attributes'] !== []) {
                $lines[] = '### New Fields';

                foreach ($typeReport['new_attributes'] as $change) {
                    $shapes = $change['value_shapes'];

                    sort($shapes, SORT_STRING);

                    $detail = $shapes !== [] ? ' ['.implode(', ', $shapes).']' : '';
                    $lines[] = sprintf('  + %s %s%s', $change['path'], $this->formatFieldName($change['attribute']), $detail);
                }

                $lines[] = '';
            }

            if ($typeReport['removed_attributes'] !== []) {
                $lines[] = '### Removed Fields';

                foreach ($typeReport['removed_attributes'] as $change) {
                    $lines[] = sprintf('  - %s %s', $change['path'], $this->formatFieldName($change['attribute']));
                }

                $lines[] = '';
            }

            if ($typeReport['field_shape_changes'] !== []) {
                $lines[] = '### Field Shape Changes';

                foreach ($typeReport['field_shape_changes'] as $change) {
                    $lines[] = '  ~ '.$this->formatFieldChange($change);
                }

                $lines[] = '';
            }
        }

        return implode("\n", $lines)."\n";
    }
}
