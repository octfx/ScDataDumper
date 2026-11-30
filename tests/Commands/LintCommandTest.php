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
        self::assertSame(0, $this->runInFixture('git', 'init', '-q')[0]);
        self::assertSame(0, $this->runInFixture('git', 'add', '--all')[0]);
        self::assertSame(0, $this->runInFixture('git', '-c', 'user.name=Test', '-c', 'user.email=test@example.com', 'commit', '-qm', 'baseline', '--no-gpg-sign')[0]);
        self::assertSame(0, $this->runInFixture('git', 'update-ref', 'refs/remotes/origin/master', 'HEAD')[0]);

        $project = dirname(__DIR__, 2);
        $lint = [PHP_BINARY, $project.'/vendor/bin/php-cs-fixer', 'check', '--config='.$project.'/.php-cs-fixer.dist.php', '--diff', '--format=txt', '-v', '--no-ansi'];

        [$status, $output] = $this->runInFixture(...$lint);
        self::assertSame(0, $status, $output);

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

            return 0;
        }
        PHP;

        $edited = str_replace("     * Second line.\n", '', $baseline)."\n\n".$unedited;

        $this->writeFile('sample with spaces.php', $edited);
        [$status, $output] = $this->runInFixture(...$lint);
        self::assertSame(8, $status, $output);
        self::assertStringContainsString('ScDataDumper/no_new_comments', $output);
        self::assertStringContainsString('blank_line_before_statement', $output);
        self::assertMatchesRegularExpression('/\+ {8}return \$value;/', $output);
        self::assertMatchesRegularExpression('/^-     \* First line\./m', $output);
        self::assertStringNotContainsString('-// Existing comment.', $output);
        self::assertSame($edited.PHP_EOL, file_get_contents($file));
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
