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
    public function __construct(private PhpPatch $patch) {}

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
        return $this->patch->contains($file);
    }

    public function isCandidate(Tokens $tokens): bool
    {
        return $tokens->isAnyTokenKindsFound([T_COMMENT, T_DOC_COMMENT]);
    }

    public function fix(SplFileInfo $file, Tokens $tokens): void
    {
        $startLine = 1;

        foreach ($tokens as $index => $token) {
            $text = $token->getContent();
            $endLine = $startLine + substr_count($text, "\n");

            if ($token->isComment() && $this->patch->touches($file, $startLine, $endLine)) {
                $spacing = preg_replace('/[^\r\n]+/', ' ', $text) ?? ' ';
                $tokens[$index] = new Token([T_WHITESPACE, $spacing]);
            }

            $startLine = $endLine;
        }
    }
}
