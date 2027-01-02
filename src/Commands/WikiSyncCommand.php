<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Commands;

use Illuminate\Support\Str;
use JsonException;
use Octfx\ScDataDumper\Wiki\WikiTableParser;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'wiki:sync',
    description: 'Download SCWAPI override pages + manufacturer data into import/',
)]
class WikiSyncCommand extends Command
{
    private const string API = 'https://starcitizen.tools/api.php';

    private const string MANUFACTURERS_PAGE = 'Module:Manufacturers/data.json';

    private const array TABLE_PAGES = [
        'items' => 'Star_Citizen_Wiki:SCWAPI/items',
        'vehicles' => 'Star_Citizen_Wiki:SCWAPI/vehicles',
        'cargo_grids' => 'Star_Citizen_Wiki:SCWAPI/cargo_grids',
    ];

    private const string USER_AGENT = 'ScDataDumper/wiki-sync (+https://star-citizen.wiki)';

    protected function configure(): void
    {
        $this->setHelp('php cli.php wiki:sync');
        $this->addOption(
            'import-dir',
            null,
            InputOption::VALUE_REQUIRED,
            'Directory to write synced JSON into',
            dirname(__DIR__, 2).'/import',
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Syncing wiki override data');

        $importDir = (string) $input->getOption('import-dir');
        if (! is_dir($importDir) && ! mkdir($importDir, 0777, true) && ! is_dir($importDir)) {
            $io->error(sprintf('Could not create import directory: %s', $importDir));

            return Command::FAILURE;
        }

        $manufacturers = $this->syncManufacturers($importDir, $io);
        if ($manufacturers === null) {
            return Command::FAILURE;
        }
        $validCodes = array_keys($manufacturers);

        if (array_any(self::TABLE_PAGES, fn($page, $name) => $this->syncTable($name, $page, $importDir, $validCodes, $io) !== Command::SUCCESS)) {
            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    private function writeCargoGridOverrides(array $rows, string $page, string $path, SymfonyStyle $io): int
    {
        if (! isset($rows[0]['UUID'], $rows[0]['Expected Max Size (m)'], $rows[0]['Override Max Size (m)'])) {
            $io->error(sprintf('Could not read the cargo grid overrides table: %s', $page));

            return Command::FAILURE;
        }

        $records = [];

        foreach ($rows as $row) {
            $uuid = strtolower($row['UUID']);
            $expected = $row['Expected Max Size (m)'];
            $override = $row['Override Max Size (m)'];

            if ($uuid === '' && $expected === '' && $override === '') {
                continue;
            }

            $expectedSize = $this->parseCargoGridSize($expected);
            $overrideSize = $this->parseCargoGridSize($override);

            if (! Str::isUuid($uuid) || isset($records[$uuid]) || $expectedSize === null || $overrideSize === null) {
                $io->error(sprintf('Invalid or duplicate cargo grid override for UUID "%s"', $uuid));

                return Command::FAILURE;
            }

            $records[$uuid] = ['expected_max_size' => $expectedSize, 'override_max_size' => $overrideSize];
        }

        $this->writeJson($path, $records);
        $io->text(sprintf('  cargo grids: %d record(s)', count($records)));

        return Command::SUCCESS;
    }

    private function parseCargoGridSize(string $value): ?array
    {
        $parts = array_map('trim', explode(',', $value));

        if (count($parts) !== 3 || ! array_all($parts, static fn (string $part): bool => is_numeric($part) && is_finite((float) $part) && (float) $part > 0)) {
            return null;
        }

        return ['x' => (float) $parts[0], 'y' => (float) $parts[1], 'z' => (float) $parts[2]];
    }

    private function syncTable(string $name, string $page, string $importDir, array $validCodes, SymfonyStyle $io): int
    {
        $path = $importDir.'/wiki_'.$name.'.json';
        $wikitext = $this->fetchPageContent($page);

        if ($wikitext === null) {
            if ($name === 'cargo_grids') {
                $io->error(sprintf('Could not fetch cargo grid overrides: %s', $page));

                return Command::FAILURE;
            }

            $io->warning(sprintf('Page not found, writing empty overrides: %s', $page));
            $this->writeJson($path, []);

            return Command::SUCCESS;
        }

        $rows = WikiTableParser::parseTable($wikitext);

        if ($name === 'cargo_grids') {
            return $this->writeCargoGridOverrides($rows, $page, $path, $io);
        }

        $records = [];
        $duplicates = 0;
        $badCodes = 0;

        foreach ($rows as $row) {
            $uuid = trim($row['UUID'] ?? '');

            if ($uuid === '' || ! Str::isUuid($uuid)) {
                continue;
            }

            if (isset($records[$uuid])) {
                $duplicates++;
                $io->warning(sprintf('Duplicate UUID in %s, last wins: %s', $name, $uuid));
            }

            $facts = [];
            foreach (['Event', 'Manufacturer', 'Name'] as $column) {
                $value = trim($row[$column] ?? '');
                if ($value !== '') {
                    $facts[strtolower($column)] = $value;
                }
            }
            if (isset($facts['manufacturer']) && ! in_array($facts['manufacturer'], $validCodes, true)) {
                $badCodes++;
            }

            if ($facts !== []) {
                $records[$uuid] = $facts;
            }
        }

        if ($badCodes > 0) {
            $io->warning(sprintf('%s: %d row(s) reference unknown manufacturer codes -- check against Module:Manufacturers/data.json', $name, $badCodes));
        }

        $this->writeJson($path, $records);
        $io->text(sprintf('  %s: %d record(s)%s', $name, count($records), $duplicates ? ", {$duplicates} duplicate(s)" : ''));

        return Command::SUCCESS;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function syncManufacturers(string $importDir, SymfonyStyle $io): ?array
    {
        $raw = $this->fetchPageContent(self::MANUFACTURERS_PAGE);
        if ($raw === null) {
            $io->error('Could not fetch manufacturer master list');

            return null;
        }

        try {
            $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            $io->error(sprintf('Manufacturer page is not valid JSON: %s', $e->getMessage()));

            return null;
        }

        if (! is_array($data)) {
            $io->error('Manufacturer page did not decode to an object');

            return null;
        }

        $this->writeJson($importDir.'/wiki_manufacturers.json', $data);
        $io->text(sprintf('  manufacturers: %d code(s)', count($data)));

        return $data;
    }

    protected function fetchPageContent(string $page): ?string
    {
        $url = sprintf(
            '%s?action=query&prop=revisions&titles=%s&rvprop=content&rvslots=main&format=json&formatversion=2',
            self::API,
            rawurlencode($page),
        );

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => 'User-Agent: '.self::USER_AGENT."\r\n",
                'timeout' => 30,
                'ignore_errors' => true,
            ],
        ]);

        $body = @file_get_contents($url, false, $context);
        if ($body === false) {
            return null;
        }

        try {
            $payload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        $pageData = $payload['query']['pages'][0] ?? null;
        if ($pageData === null || ($pageData['missing'] ?? false) || ($pageData['invalid'] ?? false)) {
            return null;
        }

        return $pageData['revisions'][0]['slots']['main']['content'] ?? null;
    }

    /**
     * Atomic write: readers silently degrade on a truncated file, so stage to
     * a temp file and rename into place.
     *
     * @param  array<string, mixed>|list<mixed>  $data
     *
     * @throws RuntimeException when the file cannot be staged or committed
     */
    private function writeJson(string $path, array $data): void
    {
        ksort($data);

        $tmp = $path.'.tmp';
        $bytesWritten = file_put_contents(
            $tmp,
            json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n",
        );

        if ($bytesWritten === false) {
            throw new RuntimeException(sprintf('Failed to write wiki sync file: %s', $path));
        }

        if (! @rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException(sprintf('Failed to commit wiki sync file: %s', $path));
        }
    }
}
