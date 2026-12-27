<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Commands;

use JsonException;
use Octfx\ScDataDumper\Services\SchemaDiffService;
use Octfx\ScDataDumper\Services\SchemaSnapshotService;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'schema:diff',
    description: 'Check game XML for schema drift and incomplete inputs',
)]
class SchemaDiffCommand extends Command
{
    protected function configure(): void
    {
        $this->setHelp(<<<'EOF'
Compare two import directories (reads live XML, without export caches):
  php cli.php schema:diff import/ /path/to/new-patch/import/

Compare two pre-built snapshot files (faster):
  php cli.php schema:diff import/schema-snapshot.json /path/to/patch/schema-snapshot.json

Filter to specific document types:
  php cli.php schema:diff import/ /new/import/ --type=CraftingBlueprintRecord

Write the report to a file:
  php cli.php schema:diff import/ /new/import/ -o report.md

Exit status: 0 = unchanged, 1 = changes, 2 = invalid or incomplete comparison.
EOF
        );

        $this->addArgument('old', InputArgument::REQUIRED, 'Old snapshot JSON or import directory');
        $this->addArgument('new', InputArgument::REQUIRED, 'New snapshot JSON or import directory');
        $this->addOption('type', 't', InputOption::VALUE_REQUIRED, 'Comma-separated document types to compare (default: all)');
        $this->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'Write diff report to file instead of console');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('[ScDataDumper] Schema Diff');

        $oldPath = $input->getArgument('old');
        $newPath = $input->getArgument('new');

        $filter = $input->getOption('type');
        $typeFilter = $filter === null ? null : array_values(array_unique(array_map('trim', explode(',', $filter))));
        $outputFile = $input->getOption('output');

        try {
            $reportPath = $outputFile === null ? null : $this->reportPath($outputFile, [$oldPath, $newPath]);
            [$oldSnapshot, $oldErrors, $oldDirectory] = $this->resolveSnapshot($oldPath, 'old', $io);
            [$newSnapshot, $newErrors, $newDirectory] = $this->resolveSnapshot($newPath, 'new', $io);
            $errors = ['old' => $oldErrors, 'new' => $newErrors];
            $incomplete = $oldErrors !== [] || $newErrors !== [];

            [$formatted, $hasChanges] = new SchemaDiffService()->compare($oldSnapshot, $newSnapshot, $typeFilter, $incomplete ? $errors : []);

            $this->saveSnapshot($oldDirectory, $oldSnapshot, $oldErrors, $io);
            $this->saveSnapshot($newDirectory, $newSnapshot, $newErrors, $io);

            if ($reportPath !== null) {
                $this->writeReport($reportPath, $formatted);
                $io->text("Diff report written to $outputFile");
            } else {
                $output->write($formatted, options: OutputInterface::OUTPUT_RAW);
            }
        } catch (RuntimeException|JsonException $error) {
            $this->writeError($output, $error->getMessage());

            return Command::INVALID;
        }

        if ($incomplete) {
            $this->writeError($output, 'The imports contain extraction errors. The comparison cannot pass.');

            return Command::INVALID;
        }

        return $hasChanges ? Command::FAILURE : Command::SUCCESS;
    }

    private function writeError(OutputInterface $output, string $message): void
    {
        $errors = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;

        $errors->writeln('[ERROR] '.$message, OutputInterface::VERBOSITY_QUIET | OutputInterface::OUTPUT_RAW);
    }

    private function reportPath(string $file, array $inputs): string
    {
        $directory = realpath(dirname($file));

        if ($directory === false || ! is_dir($directory) || is_link($file) || (file_exists($file) && ! is_file($file))) {
            throw new RuntimeException("Cannot write report: $file");
        }

        $target = $directory.DIRECTORY_SEPARATOR.basename($file);

        foreach ($inputs as $input) {
            $source = realpath($input);

            if ($source === false) {
                continue;
            }

            for ($path = $target; ; $path = dirname($path)) {
                if ($this->samePath($path, $source)) {
                    throw new RuntimeException("Report destination overlaps an input: $file");
                }

                if (! is_dir($source) || $path === dirname($path)) {
                    break;
                }
            }
        }

        return $target;
    }

    private function samePath(string $left, string $right): bool
    {
        if (strcasecmp($left, $right) === 0) {
            return true;
        }

        $first = @stat($left);
        $second = @stat($right);

        return $first !== false && $second !== false && $first['ino'] !== 0
            && $first['ino'] === $second['ino'] && $first['dev'] === $second['dev'];
    }

    private function writeReport(string $path, string $contents): void
    {
        $temporary = @tempnam(dirname($path), '.schema-diff-');

        if ($temporary === false) {
            throw new RuntimeException("Cannot write report: $path");
        }

        try {
            if (@file_put_contents($temporary, $contents) !== strlen($contents) || ! @rename($temporary, $path)) {
                throw new RuntimeException("Cannot write report: $path");
            }
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    private function resolveSnapshot(string $path, string $label, SymfonyStyle $io): array
    {
        if (str_ends_with($path, '.json') && is_file($path)) {
            $io->text(sprintf('Loading %s snapshot: %s', $label, $path));

            return [SchemaSnapshotService::loadSnapshot($path), [], null];
        }

        $directory = realpath($path);

        if ($directory === false || ! is_dir($directory)) {
            throw new RuntimeException(sprintf('%s path is neither a JSON file nor a directory: %s', ucfirst($label), $path));
        }

        $io->text(sprintf('Building %s snapshot from: %s', $label, $path));

        $service = new SchemaSnapshotService($directory);
        $snapshot = $service->buildSnapshot();

        return [$snapshot, $service->extractionErrors(), $directory];
    }

    private function saveSnapshot(?string $directory, array $snapshot, array $errors, SymfonyStyle $io): void
    {
        if ($directory === null || $errors !== [] || ! is_writable($directory)) {
            return;
        }

        $snapshotFile = $directory.'/schema-snapshot.json';

        if (! file_exists($snapshotFile) && ! is_link($snapshotFile)) {
            SchemaSnapshotService::saveSnapshot($snapshot, $snapshotFile);
            $io->text("Saved snapshot to: $snapshotFile");
        }
    }
}
