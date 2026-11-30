<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Lint;

use PhpCsFixer\Fixer\FixerInterface;
use PhpCsFixer\FixerDefinition\FixerDefinition;
use PhpCsFixer\Tokenizer\Token;
use PhpCsFixer\Tokenizer\Tokens;
use SplFileInfo;

final readonly class NoNewCommentsFixer implements FixerInterface
{
    public function __construct(private array $hunksByFile) {}

    public function getName(): string
    {
        return 'ScDataDumper/no_new_comments';
    }

    public function getDefinition(): FixerDefinition
    {
        return new FixerDefinition(
            'PHP changes must not add or edit comments, including PHPDoc.',
            [],
            null,
            'Removing PHPDoc can change behavior when tools read it.',
        );
    }

    public function getPriority(): int
    {
        return 100;
    }

    public function isRisky(): bool
    {
        return true;
    }

    public function supports(SplFileInfo $file): bool
    {
        return isset($this->hunksByFile[$file->getRealPath()]);
    }

    public function isCandidate(Tokens $tokens): bool
    {
        return $tokens->isAnyTokenKindsFound([T_COMMENT, T_DOC_COMMENT]);
    }

    public function fix(SplFileInfo $file, Tokens $tokens): void
    {
        $hunks = $this->hunksByFile[$file->getRealPath()] ?? [];
        $startLine = 1;

        foreach ($tokens as $index => $token) {
            $endLine = $startLine + substr_count($token->getContent(), "\n");

            if ($token->isComment() && $this->touchesComment($hunks, $startLine, $endLine)) {
                $tokens[$index] = new Token([T_WHITESPACE, ' ']);
            }

            $startLine = $endLine;
        }
    }

    private function touchesComment(array $hunks, int $firstLine, int $lastLine): bool
    {
        foreach ($hunks as [$start, $count]) {
            $deletionInsideComment = $count === 0 && $firstLine <= $start && $start < $lastLine;
            $additionTouchesComment = $count > 0 && $start <= $lastLine && $start + $count > $firstLine;

            if ($deletionInsideComment || $additionTouchesComment) {
                return true;
            }
        }

        return false;
    }
}
