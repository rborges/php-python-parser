<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Internal;

use RBorges\PythonParser\SyntaxError;
use RBorges\PythonParser\Token;
use RBorges\PythonParser\TokenType;

/**
 * Cursor over the tokens that matter to the grammar: comments and insignificant line breaks are left out.
 *
 * @internal
 */
final class TokenStream
{
    private const array KEYWORDS = [
        'False' => true, 'None' => true, 'True' => true, 'and' => true, 'as' => true, 'assert' => true,
        'async' => true, 'await' => true, 'break' => true, 'class' => true, 'continue' => true, 'def' => true,
        'del' => true, 'elif' => true, 'else' => true, 'except' => true, 'finally' => true, 'for' => true,
        'from' => true, 'global' => true, 'if' => true, 'import' => true, 'in' => true, 'is' => true,
        'lambda' => true, 'nonlocal' => true, 'not' => true, 'or' => true, 'pass' => true, 'raise' => true,
        'return' => true, 'try' => true, 'while' => true, 'with' => true, 'yield' => true,
    ];

    /** Keywords that continue a compound statement after one of its blocks. */
    private const array CLAUSES = ['elif', 'else', 'except', 'finally'];

    public Token $current;

    /** Last token consumed, except line breaks and indentation; the end of the node being built. */
    public Token $previous;

    /** @var non-empty-list<Token> */
    private readonly array $tokens;

    private int $index = 0;

    /** @var list<string>|null Lines of the decoded source, split only when a `{value=}` or a t-string needs them. */
    private ?array $lines = null;

    /** @param list<Token> $tokens */
    public function __construct(array $tokens, private readonly string $code)
    {
        $significant = [];
        foreach ($tokens as $token) {
            if ($token->type !== TokenType::Nl && $token->type !== TokenType::Comment) {
                $significant[] = $token;
            }
        }
        $this->tokens = $significant === [] ? [new Token(TokenType::EndMarker, '', 1, 0, 1, 0)] : $significant;
        $this->current = $this->previous = $this->tokens[0];
    }

    public function advance(): Token
    {
        $token = $this->current;
        if ($token->type !== TokenType::Newline && $token->type !== TokenType::Indent && $token->type !== TokenType::Dedent) {
            $this->previous = $token;
        }
        $this->index++;
        $this->current = $this->tokens[$this->index] ?? $token;

        return $token;
    }

    public function position(): int
    {
        return $this->index;
    }

    /** Goes back to the start of a statement and past it, with its decorators, its block and clauses such as `else`. */
    public function skipStatement(int $position): void
    {
        $this->index = $position;
        $this->current = $this->tokens[$position];
        do {
            $isDecorator = $this->is(TokenType::At);
            if (!$this->is(TokenType::Indent)) {
                $this->skipLine();
            }
            $this->skipBlock();
        } while (($isDecorator && !$this->is(TokenType::Dedent)) || ($this->is(TokenType::Name) && in_array($this->current->text, self::CLAUSES, true)));
    }

    private function skipLine(): void
    {
        while (!$this->is(TokenType::EndMarker) && $this->advance()->type !== TokenType::Newline);
    }

    private function skipBlock(): void
    {
        $depth = 0;
        while ($this->is(TokenType::Indent) || $depth > 0) {
            $depth += match ($this->advance()->type) {
                TokenType::Indent => 1,
                TokenType::Dedent => -1,
                default => 0,
            };
        }
    }

    public function next(): Token
    {
        return $this->tokens[$this->index + 1] ?? $this->current;
    }

    /** Whether the parentheses that open here have, at their own level, an `as` or a `:=`. */
    public function parenthesesContain(string $text): bool
    {
        $depth = 0;
        for ($index = $this->index; isset($this->tokens[$index]); $index++) {
            $token = $this->tokens[$index];
            $depth += match ($token->type) {
                TokenType::Lpar, TokenType::Lsqb, TokenType::LBrace => 1,
                TokenType::Rpar, TokenType::Rsqb, TokenType::RBrace => -1,
                default => 0,
            };
            if ($depth === 0) {
                return false;
            }
            if ($depth === 1 && $token->text === $text && ($token->type === TokenType::Name || $token->type === TokenType::ColonEqual)) {
                return true;
            }
        }

        return false;
    }

    /** Whether the line ends with a `:`, which no simple statement does. */
    public function lineOpensBlock(): bool
    {
        $index = $this->index;
        while (isset($this->tokens[$index + 1]) && $this->tokens[$index + 1]->type !== TokenType::Newline) {
            $index++;
        }

        return $this->tokens[$index]->type === TokenType::Colon;
    }

    public function is(TokenType $type): bool
    {
        return $this->current->type === $type;
    }

    public function accept(TokenType $type): bool
    {
        if ($this->current->type !== $type) {
            return false;
        }
        $this->advance();

        return true;
    }

    public function expect(TokenType $type): Token
    {
        if ($this->current->type !== $type) {
            $this->fail('invalid syntax: expected ' . $type->value);
        }

        return $this->advance();
    }

    public function isKeyword(string $keyword): bool
    {
        return $this->current->text === $keyword && $this->current->type === TokenType::Name;
    }

    public function acceptKeyword(string $keyword): bool
    {
        if (!$this->isKeyword($keyword)) {
            return false;
        }
        $this->advance();

        return true;
    }

    public function expectKeyword(string $keyword): void
    {
        if (!$this->acceptKeyword($keyword)) {
            $this->fail("invalid syntax: expected '$keyword'");
        }
    }

    /** At a name that is not a reserved word. */
    public function isIdentifier(): bool
    {
        return $this->current->type === TokenType::Name && !isset(self::KEYWORDS[$this->current->text]);
    }

    public function nextIsIdentifier(): bool
    {
        $next = $this->next();

        return $next->type === TokenType::Name && !isset(self::KEYWORDS[$next->text]);
    }

    public function expectIdentifier(): Token
    {
        if (!$this->isIdentifier()) {
            $this->fail('invalid syntax: expected a name');
        }

        return $this->advance();
    }

    /** The source from the end of one token to the start of another. */
    public function sourceBetween(Token $start, Token $end): string
    {
        $this->lines ??= explode("\n", SourceDecoder::decode($this->code));
        if ($start->endLine === $end->line) {
            return substr($this->lines[$end->line - 1], $start->endColumn, $end->column - $start->endColumn);
        }
        $lines = array_slice($this->lines, $start->endLine - 1, $end->line - $start->endLine);
        $lines[0] = substr($lines[0], $start->endColumn);
        $lines[] = substr($this->lines[$end->line - 1], 0, $end->column);

        return implode("\n", $lines);
    }

    /** @return array{int, int, int, int} From the given token to the last one consumed. */
    public function span(Token $start): array
    {
        return [$start->line, $start->column, $this->previous->endLine, $this->previous->endColumn];
    }

    public function fail(string $reason = 'invalid syntax', ?Token $at = null): never
    {
        $at ??= $this->current;
        if ($at->type === TokenType::EndMarker) {
            throw new SyntaxError($reason, $this->previous->endLine, $this->previous->endColumn);
        }

        throw new SyntaxError($reason, $at->line, $at->column);
    }
}
