<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Services;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RegexIterator;
use RuntimeException;
use SplFileInfo;

final class LocalizationService
{
    private array $translations = [];

    public function __construct(string $scDataDir)
    {
        $basePath = sprintf(
            '%s%sData%sLocalization',
            $scDataDir,
            DIRECTORY_SEPARATOR,
            DIRECTORY_SEPARATOR,
        );

        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($basePath));
        $translations = new RegexIterator($iterator, '/\.ini/');

        foreach ($translations as $file) {
            if (! $file instanceof SplFileInfo) {
                continue;
            }

            $key = str_replace([$basePath, 'global.ini'], '', $file->getPathname());
            $key = trim($key, DIRECTORY_SEPARATOR);

            $this->translations[$key] = $this->loadTranslation($file->getRealPath());
        }

        if (! isset($this->translations['english'])) {
            throw new RuntimeException('No translations found');
        }
    }

    public function getLocales(): array
    {
        return array_keys($this->translations);
    }

    public function getTranslation(string $key, string $locale = 'english'): string
    {
        $cleanedKey = $this->cleanKey($key);
        $placeholderKey = sprintf('%s,P', $cleanedKey);

        return $this->translations[$locale][$cleanedKey] ?? $this->translations[$locale][$placeholderKey] ?? $key;
    }

    public function getTranslations(string $key): array
    {
        $out = [];

        foreach ($this->getLocales() as $locale) {
            $translation = $this->getTranslation($key, $locale);

            if ($translation !== $key) {
                $out[$locale] = $translation;
            }
        }

        return $out;
    }

    /**
     * Get all available translations.
     *
     * @return array Array of translations with locale keys
     */
    public function getAllTranslations(): array
    {
        return $this->translations;
    }

    private function cleanKey(string $key): string
    {
        return trim(ltrim($key, '@'));
    }

    private function loadTranslation(string $path): array
    {
        $fp = fopen($path, 'rb');

        $translations = [];

        if (fread($fp, 3) !== "\xEF\xBB\xBF") {
            rewind($fp);
        }

        while (! feof($fp)) {
            $line = fgets($fp);

            if (is_bool($line)) {
                break;
            }

            $line = trim($line);
            $parts = explode('=', $line, 2);

            if (count($parts) === 2) {
                $translations[$parts[0]] = $this->normalizeTranslationValue($parts[1]);
            }
        }

        fclose($fp);

        return $translations;
    }

    private function normalizeTranslationValue(string $value): string
    {
        $value = str_replace(['\\r\\n', '\\r', '\\n'], ["\n", "\n", "\n"], $value);

        return trim($value);
    }

    public function translateValue(mixed $value, bool $excludePlaceholder = false, ?string $locale = null): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $trimmed = trim($value);

        if ($excludePlaceholder && in_array($trimmed, ['@LOC_EMPTY', '@blank_space', '@LOC_PLACEHOLDER', '@LOC_UNINITIALIZED'], true)) {
            return null;
        }

        if (! str_starts_with($trimmed, '@')) {
            return $this->trimValue($trimmed);
        }

        try {
            $translated = $this->getTranslation($trimmed, $locale ?? 'english');
        } catch (RuntimeException) {
            return null;
        }

        if ($translated === $trimmed || in_array($translated, ['@LOC_EMPTY', '@blank_space'], true)) {
            return null;
        }

        return $this->trimValue($translated);
    }

    private function trimValue(string $value): string
    {
        $start = 0;
        $end = strlen($value);

        while ($start < $end) {
            if (str_contains(" \t\n\r\0\x0B", $value[$start])) {
                $start++;
            } elseif (substr($value, $start, 2) === "\xC2\xA0") {
                $start += 2;
            } else {
                break;
            }
        }

        while ($end > $start) {
            if (str_contains(" \t\n\r\0\x0B", $value[$end - 1])) {
                $end--;
            } elseif ($end - $start >= 2 && substr($value, $end - 2, 2) === "\xC2\xA0") {
                $end -= 2;
            } else {
                break;
            }
        }

        return substr($value, $start, $end - $start);
    }

    public function initialize(): void {}
}
