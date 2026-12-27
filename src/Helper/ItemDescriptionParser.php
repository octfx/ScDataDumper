<?php

namespace Octfx\ScDataDumper\Helper;

class ItemDescriptionParser
{
    private const MANUFACTURER_FIXES = [
        'Lighting Power Ltd.' => 'Lightning Power Ltd.',
        'MISC' => 'Musashi Industrial & Starflight Concern',
        'Nav-E7' => 'Nav-E7 Gadgets',
        'RSI' => 'Roberts Space Industries',
        'YORM' => 'Yorm',
    ];

    private const PLACEHOLDER_PATTERNS = [
        '/^<= PLACEHOLDER =>$/i',
        '/\[PH\]/i',
        '/\{PH\}/i',
        '/PLACEHOLDER/i',
    ];

    private const NEWLINE_FORMATS = ["\r\n", "\r", '\n', '\\n'];

    private const UNICODE_REPLACEMENTS = [
        "\u{2018}" => "'",
        "\u{2019}" => "'",
        "\u{201C}" => '"',
        "\u{201D}" => '"',
        '`' => "'",
        "\u{00B4}" => "'",
        "\u{00A0}" => ' ',
        "\u{2013}" => '-',
        "\u{2014}" => '-',
    ];

    public const array STANDARD_KEYWORDS = [
        'Action Figure',
        'All Charge Rates',
        'Area of Effect',
        'Armor',
        'Attachment Point',
        'Attachments',
        'Badge',
        'Battery Size',
        'Box',
        'Capacity',
        'Carrying Capacity',
        'Catastrophic Charge Rate',
        'Class',
        'Cluster Modifier',
        'Collection Point Radius',
        'Collection Throughput',
        'Core Compatibility',
        'Damage Reduction',
        'Damage Type',
        'Duration',
        'Effect',
        'Effective Range',
        'Effects',
        'Extraction Laser Power',
        'Extraction Rate',
        'Extraction Throughput',
        'Focus',
        'Grade',
        'HEI',
        'Inert Materials',
        'Instability',
        'Item Type',
        'Laser Instability',
        'Magazine Size',
        'Magnification',
        'Manufacturer',
        'Maximum Range',
        'Mining Laser Power',
        'Missiles',
        'Model',
        'Module Slots',
        'Module',
        'NDR',
        'Optimal Charge Rate',
        'Optimal Charge Window Rate',
        'Optimal Charge Window Size',
        'Optimal Charge Window',
        'Optimal Range',
        'Overcharge Rate',
        'Plant',
        'Plaque',
        'Poster',
        'Power Transfer',
        'Radiation Protection',
        'Radiation Scrub Rate',
        'Rate Of Fire',
        'Resistance',
        'Schematic',
        'Shatter Damage',
        'Size',
        'Spaceglobe',
        'Temp. Rating',
        'Throttle Responsiveness Delay',
        'Throttle Speed',
        'Tracking Signal',
        'Trophy',
        'Type',
        'Uses',
    ];

    /**
     * Parse structured data from item description text
     * Automatically applies manufacturer name corrections
     *
     * Extracts "Keyword: Value" patterns from descriptions formatted as:
     * "Manufacturer: AEGIS\nSize: 3\n\nActual item description text..."
     *
     * @param  string  $description  Raw description text from item data
     * @param  array|null  $keywords  Keywords to extract (null = use STANDARD_KEYWORDS)
     *                                Can be:
     *                                - Array of strings: ['Size', 'Grade'] => outputs same keys
     *                                - Associative array: ['Temp. Rating' => 'temp_rating'] => maps to custom keys
     * @param  array|null  $manufacturerFixes  Override for MANUFACTURER_FIXES (used by tests)
     * @return array {
     *
     * @type array|null $data Extracted key-value pairs (null if no data found)
     * @type string $description Cleaned description with data section removed
     *              }
     */
    public static function parse(string $description, ?array $keywords = null, ?array $manufacturerFixes = null): array
    {
        if ($keywords === null) {
            $keywords = self::STANDARD_KEYWORDS;
        }

        $description = self::normalizeText($description);

        $parts = explode("\n", $description);

        if (count($parts) === 1) {
            $parts = explode('\n', $parts[0]);
        }

        $withColon = collect($parts)->filter(function (string $part) {
            return preg_match('/\w:/u', $part) === 1;
        })->implode("\n");

        if (array_is_list($keywords)) {
            $keywords = array_combine($keywords, $keywords);
        }

        $keywords = self::filterRelevantKeywords($withColon, $keywords);

        if (empty($keywords)) {
            return [
                'description' => $description,
                'data' => null,
            ];
        }

        $match = preg_match_all(
            '/('.implode('|', array_keys($keywords)).'):[ \t]?(.+?)(?:\n|$)/mu',
            $withColon,
            $matches
        );

        if ($match === false || $match === 0) {
            if (self::isPlaceholder($description)) {
                return [
                    'description' => '',
                    'data' => null,
                ];
            }

            return [
                'description' => $description,
                'data' => null,
            ];
        }

        $out = [];
        for ($i = 0, $iMax = count($matches[1]); $i < $iMax; $i++) {
            if (isset($keywords[$matches[1][$i]])) {
                $value = self::sanitizeValue($matches[2][$i]);
                if ($value !== '') {
                    $out[$keywords[$matches[1][$i]]] = $value;
                }
            }
        }

        $manufacturerFixes ??= self::MANUFACTURER_FIXES;

        foreach (['manufacturer', 'Manufacturer'] as $key) {
            if (! empty($out[$key])) {
                $name = $out[$key];
                $fixed = $manufacturerFixes[$name] ?? array_find(
                    $manufacturerFixes,
                    fn ($value, $fixKey) => strcasecmp($fixKey, $name) === 0
                );
                if ($fixed !== null) {
                    $out[$key] = $fixed;
                }
            }
        }

        return [
            'description' => self::getCleanText($description, array_keys($out)),
            'data' => $out ?: null,
        ];
    }

    public static function parseAdvertisedRange(?string $rangeText): ?float
    {
        if ($rangeText === null) {
            return null;
        }

        $parts = explode('/', str_replace(',', '', $rangeText));
        $uncharged = array_filter($parts, static fn (string $part): bool => preg_match('/\bcharged\b/i', $part) !== 1);
        preg_match_all('/(\d+(?:\.\d+)?)\s*(km)?/i', implode('/', $uncharged ?: $parts), $matches, PREG_SET_ORDER);

        $range = 0.0;
        foreach ($matches as $match) {
            $range = max($range, (float) $match[1] * (isset($match[2]) ? 1000 : 1));
        }

        return $range > 0.0 ? $range : null;
    }

    /**
     * Extract clean description text, removing data section
     *
     * @param  string  $description  Raw description text
     * @param  array<string>  $matchedKeywords  Keywords that were actually matched and extracted
     * @return string Description with "Keyword: Value" section removed
     */
    private static function getCleanText(string $description, array $matchedKeywords): string
    {
        $description = self::normalizeText($description);

        if (empty($matchedKeywords)) {
            return $description;
        }

        $exploded = explode("\n\n", $description);

        if (count($exploded) === 1) {
            $exploded = explode('\n\n', $exploded[0]);
        }

        $escapedKeywords = array_map(static fn (string $kw) => preg_quote($kw, '/'), $matchedKeywords);
        $keywordPattern = '/^('.implode('|', $escapedKeywords).')\s*[：:]/m';

        $generalDataPattern = '/^(?![A-Z\s.\-]+[：:])[A-Z\d][A-Za-z\s.\-]{0,33}[：:]\s*\S/m';

        $cleaned = [];

        foreach ($exploded as $part) {
            $lines = explode("\n", $part);
            $prose = array_filter($lines, static function (string $line) use ($keywordPattern, $generalDataPattern) {
                return preg_match($keywordPattern, $line) !== 1
                    && preg_match($generalDataPattern, $line) !== 1;
            });
            $prose = implode("\n", $prose);

            if (trim($prose) !== '') {
                $cleaned[] = $prose;
            }
        }

        return trim(implode("\n\n", $cleaned));
    }

    private static function filterRelevantKeywords(string $description, array $keywords): array
    {
        if (count($keywords) < 10) {
            return $keywords;
        }

        $relevant = array_filter($keywords, static function ($key) use ($description) {
            return stripos($description, $key) !== false;
        }, ARRAY_FILTER_USE_KEY);

        return $relevant ?: $keywords;
    }

    private static function sanitizeValue(string $value): string
    {
        $value = trim($value);

        $value = rtrim($value, '.,;');

        $value = preg_replace('/\s+/', ' ', $value);

        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value);

        return trim($value);
    }

    private static function isPlaceholder(string $description): bool
    {
        return array_any(self::PLACEHOLDER_PATTERNS, fn ($pattern) => preg_match($pattern, $description));
    }

    private static function normalizeText(string $description): string
    {
        foreach (self::NEWLINE_FORMATS as $format) {
            $description = str_replace($format, "\n", $description);
        }

        $description = preg_replace('/\\\n\s+\\\n/', "\n\n", $description);

        $description = preg_replace('/\n[ \t\x{00A0}]+\n/u', "\n\n", $description);

        $description = str_replace(
            array_keys(self::UNICODE_REPLACEMENTS),
            array_values(self::UNICODE_REPLACEMENTS),
            $description
        );

        $description = preg_replace('/[ \t]+/', ' ', $description);

        return trim($description);
    }
}
