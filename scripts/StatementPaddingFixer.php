<?php

declare(strict_types=1);

namespace Octfx\ScDataDumper\Lint;

use PhpCsFixer\Fixer\FixerInterface;
use PhpCsFixer\FixerDefinition\FixerDefinition;
use PhpCsFixer\Tokenizer\Tokens;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use SplFileInfo;

final readonly class StatementPaddingFixer implements FixerInterface
{
    public function __construct(private PhpPatch $patch) {}

    public function getName(): string
    {
        return 'ScDataDumper/statement_padding';
    }

    public function getDefinition(): FixerDefinition
    {
        return new FixerDefinition('Pad changed statement boundaries around blocks and assignment groups, before returns, and after multiline expressions.', []);
    }

    public function getPriority(): int
    {
        return 90;
    }

    public function isRisky(): bool
    {
        return false;
    }

    public function supports(SplFileInfo $file): bool
    {
        return $this->patch->contains($file);
    }

    public function isCandidate(Tokens $tokens): bool
    {
        return true;
    }

    public function fix(SplFileInfo $file, Tokens $tokens): void
    {
        $code = $tokens->generateCode();
        $parser = (new ParserFactory)->createForHostVersion();
        $statements = $parser->parse($code) ?? [];
        $sourceTokens = $parser->getTokens();
        $bodies = (new NodeFinder)->find($statements, static fn (Node $node): bool => is_array($node->stmts ?? $node->body ?? null));
        $statementLists = [$statements, ...array_map(static fn (Node $node): array => $node->stmts ?? $node->body, $bodies)];
        $lines = explode("\n", $code);
        $lineEnding = str_contains($code, "\r\n") ? "\r\n" : "\n";
        $edits = [];

        foreach ($statementLists as $siblings) {
            $previous = null;

            foreach ($siblings as $statement) {
                if ($statement instanceof Stmt\Nop || $statement instanceof Stmt\InlineHTML) {
                    $previous = null;

                    continue;
                }

                if ($previous !== null && $this->requiresPadding($previous, $statement) && $this->patch->touches($file, $previous->getEndLine(), $statement->getStartLine())) {
                    preg_match('/^[ \t]*/', $lines[$previous->getStartLine() - 1], $indent);

                    $edit = $this->paddingEdit($previous, $statement, $sourceTokens, $lineEnding, $indent[0]);

                    if ($edit !== null) {
                        $edits[$edit[0]] = $edit;
                    }
                }

                $previous = $statement;
            }
        }

        krsort($edits);

        foreach ($edits as [$offset, $length, $spacing]) {
            $code = substr_replace($code, $spacing, $offset, $length);
        }

        $tokens->setCode($code);
    }

    private function requiresPadding(Stmt $previous, Stmt $next): bool
    {
        $afterAssignment = $this->isAssignment($previous);
        $beforeAssignment = $this->isAssignment($next);

        if ($afterAssignment && $beforeAssignment) {
            return false;
        }

        return $afterAssignment || $beforeAssignment
            || $next instanceof Stmt\Return_
            || $this->isBlock($previous) || $this->isBlock($next)
            || ($previous instanceof Stmt\Expression && $previous->getStartLine() < $previous->getEndLine());
    }

    private function isAssignment(Stmt $statement): bool
    {
        return $statement instanceof Stmt\Expression
            && ($statement->expr instanceof Expr\Assign || $statement->expr instanceof Expr\AssignRef || $statement->expr instanceof Expr\AssignOp);
    }

    private function isBlock(Stmt $statement): bool
    {
        return isset($statement->stmts) || $statement instanceof Stmt\Switch_;
    }

    private function paddingEdit(Stmt $previous, Stmt $next, array $tokens, string $lineEnding, string $indent): ?array
    {
        $after = $previous->getEndTokenPos();

        for ($i = $after + 1; $i < $next->getStartTokenPos(); $i++) {
            $token = $tokens[$i];

            if ($token->is([T_OPEN_TAG, T_CLOSE_TAG]) || ($token->is(T_WHITESPACE) && substr_count($token->text, "\n") >= 2)) {
                return null;
            }

            if ($token->is([T_COMMENT, T_DOC_COMMENT]) && $token->line === $tokens[$after]->getEndLine()) {
                $after = $i;
            }
        }

        $gap = $tokens[$after + 1];

        if ($gap->is(T_WHITESPACE) && ($lineBreak = strpos($gap->text, "\n")) !== false) {
            return [$gap->pos + $lineBreak + 1, 0, $lineEnding];
        }

        return [$gap->pos, $gap->is(T_WHITESPACE) ? strlen($gap->text) : 0, $lineEnding.$lineEnding.$indent];
    }
}
