<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Tests\Commands;

use Octfx\ScDataDumper\Tests\Fixtures\ScDataTestCase;

final class LintCommandTest extends ScDataTestCase
{
    public function test_lint_flags_new_comments_and_missing_padding_without_editing_files(): void
    {
        $baseline = <<<'PHP'
        <?php

        // Existing comment.
        function existingStyle(): int
        {
            /*
             * First line.
             * Second line.
             */
            return 1;
        }
        PHP;

        $file = $this->writeFile('sample with spaces.php', $baseline);

        $this->commitFixture();

        $lint = $this->fixerCommand('check');

        [$status, $output] = $this->runInFixture(...$lint);

        self::assertSame(0, $status, $output);

        $withoutComment = str_replace("// Existing comment.\n", '', $baseline);

        $this->writeFile('sample with spaces.php', $withoutComment);

        [$status, $output] = $this->runInFixture(...$lint);

        self::assertSame(0, $status, $output);
        self::assertSame($withoutComment.PHP_EOL, file_get_contents($file));

        $padded = <<<'PHP'
        function padded(): string
        {
            $left = '// string';
            $right = '/* string */';

            if ($right !== '') {
                return $right;
            }

            return $left;
        }
        PHP;

        $this->writeFile('sample with spaces.php', $baseline."\n\n".$padded);

        [$status, $output] = $this->runInFixture(...$lint);

        self::assertSame(0, $status, $output);

        $unedited = <<<'PHP'
        /** New PHPDoc. */
        function unpadded(): int
        {
            $value = 1; // New line comment.
            /* New block comment. */
            # New hash comment.
            if ($value === 1) {
                return/* Between tokens. */$value;
            }
            echo $value;

            return 0;
        }
        PHP;

        $edited = str_replace("     * Second line.\n", '', $baseline)."\n\n".$unedited;

        $this->writeFile('sample with spaces.php', $edited);

        [$status, $output] = $this->runInFixture(...$lint);

        self::assertSame(8, $status, $output);
        self::assertStringContainsString('ScDataDumper/no_new_comments', $output);
        self::assertStringContainsString('ScDataDumper/statement_padding', $output);
        self::assertMatchesRegularExpression('/\+ {8}return \$value;/', $output);
        self::assertMatchesRegularExpression('/^-     \* First line\./m', $output);
        self::assertStringNotContainsString('-// Existing comment.', $output);
        self::assertSame($edited.PHP_EOL, file_get_contents($file));
    }

    public function test_lint_pads_changed_statement_boundaries_without_splitting_assignment_groups(): void
    {
        $baseline = <<<'PHP'
        <?php

        function legacy(): void
        {
            $value = 1;
            strlen((string) $value);
        }

        function deletePadding(): void
        {
            $value = 2; // Stay on this line.

            // Stay with the call.
            strlen((string) $value);
        }
        PHP;

        $file = $this->writeFile('padding.php', $baseline);

        $this->commitFixture();

        $padded = <<<'PHP'
        function sample(): int
        {
            strlen('start');

            $left = 1;
            $right = 2;
            $right += $left;

            strlen('left');

            if ($left !== 0) {
                strlen('inside');
            }

            strlen(
                'multiline',
            );

            strlen('end');

            return $right;
        }
        PHP;

        $withoutPadding = str_replace("\n\n    // Stay with the call.", "\n    // Stay with the call.", $baseline);
        $unpadded = str_replace("\n\n", "\n", $padded);
        $unpadded = str_replace("strlen('start');\n    \$left", "strlen('start'); \$left", $unpadded);

        $this->writeFile('padding.php', $withoutPadding."\n\n".$unpadded);

        [$status, $output] = $this->runInFixture(...$this->fixerCommand('check'));

        self::assertSame(8, $status, $output);
        self::assertStringContainsString('ScDataDumper/statement_padding', $output);

        [$status, $output] = $this->runInFixture(...$this->fixerCommand('fix'));

        self::assertSame(0, $status, $output);
        self::assertSame($baseline."\n\n".$padded.PHP_EOL, file_get_contents($file));
    }

    public function test_lint_flags_comments_when_a_symlink_becomes_a_php_file(): void
    {
        $baseline = <<<'PHP'
        <?php

        return 1;
        PHP;

        $target = $this->writeFile('target.php', $baseline);
        $path = $this->tempDir.'/entry.php';

        self::assertTrue(symlink($target, $path));

        $this->commitFixture();

        self::assertTrue(unlink($path));

        $source = <<<'PHP'
        <?php

        // New comment.
        return 1;
        PHP;

        $this->writeFile('entry.php', $source);

        [$status, $output] = $this->runInFixture(...$this->fixerCommand('check'));

        self::assertSame(8, $status, $output);
        self::assertStringContainsString('ScDataDumper/no_new_comments', $output);
        self::assertSame($source.PHP_EOL, file_get_contents($path));
    }

    private function commitFixture(): void
    {
        self::assertSame(0, $this->runInFixture('git', 'init', '-q')[0]);
        self::assertSame(0, $this->runInFixture('git', 'add', '--all')[0]);
        self::assertSame(0, $this->runInFixture('git', '-c', 'user.name=Test', '-c', 'user.email=test@example.com', 'commit', '-qm', 'baseline', '--no-gpg-sign')[0]);
        self::assertSame(0, $this->runInFixture('git', 'update-ref', 'refs/remotes/origin/master', 'HEAD')[0]);
    }

    private function fixerCommand(string $mode): array
    {
        $project = dirname(__DIR__, 2);

        return [PHP_BINARY, $project.'/vendor/bin/php-cs-fixer', $mode, '--config='.$project.'/.php-cs-fixer.dist.php', '--diff', '--format=txt', '-v', '--no-ansi'];
    }

    private function runInFixture(string ...$command): array
    {
        $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['redirect', 1]], $pipes, $this->tempDir);

        self::assertIsResource($process);

        $output = stream_get_contents($pipes[1]);

        fclose($pipes[1]);

        return [proc_close($process), $output];
    }
}
