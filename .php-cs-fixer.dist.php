<?php

declare(strict_types=1);

use Octfx\ScDataDumper\Lint\NoNewCommentsFixer;
use PhpCsFixer\Config;
use PhpCsFixer\Finder;

require_once __DIR__.'/scripts/NoNewCommentsFixer.php';

$base = getenv('LINT_BASE') ?: 'origin/master';
$options = '--merge-base --relative --no-prefix --no-color --no-ext-diff --no-textconv --no-renames --text --diff-filter=AM -U0 --inter-hunk-context=0';
exec('git diff '.$options.' --end-of-options '.escapeshellarg($base)." -- '*.php'", $patch, $status);

if ($status !== 0) {
    throw new RuntimeException('Cannot read PHP changes against '.$base);
}

$hunksByFile = [];
$file = null;

foreach ($patch as $line) {
    if (str_starts_with($line, 'diff --git ')) {
        $file = null;
    } elseif ($file === null && str_starts_with($line, '+++ ')) {
        $path = substr($line, 4);
        $path = str_starts_with($path, '"') ? stripcslashes(substr($path, 1, -1)) : $path;
        $file = is_link($path) ? false : realpath($path);
    } elseif ($file && preg_match('/^@@ -[\d,]+ \+(\d+)(?:,(\d+))? @@/', $line, $match)) {
        $hunksByFile[$file][] = [(int) $match[1], (int) ($match[2] ?? 1)];
    }
}

return (new Config)
    ->setFinder(Finder::create()->append(array_keys($hunksByFile)))
    ->setUsingCache(false)
    ->setRiskyAllowed(true)
    ->registerCustomFixers([new NoNewCommentsFixer($hunksByFile)])
    ->setRules([
        'ScDataDumper/no_new_comments' => true,
        'blank_line_before_statement' => [
            'statements' => ['return', 'if', 'for', 'foreach', 'while', 'do', 'switch', 'try'],
        ],
    ]);
