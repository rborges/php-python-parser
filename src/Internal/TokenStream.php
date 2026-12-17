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

    public Token $current;

    /** Last token consumed; the end of the node being built. */
    public Token $previous;

    /** @var non-empty-list<Token> */
    private readonly array $tokens;

    private int $index = 0;

    /** @param list<Token> $tokens */
    public function __construct(array $tokens)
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
        $this->previous = $this->current;
        $this->index++;
        $this->current = $this->tokens[$this->index] ?? $this->current;

        return $this->previous;
    }

    public function next(): Token
    {
        return $this->tokens[$this->index + 1] ?? $this->current;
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

    /** @return array{int, int, int, int} From the given token to the last one consumed. */
    public function span(Token $start): array
    {
        return [$start->line, $start->column, $this->previous->endLine, $this->previous->endColumn];
    }

    public function fail(string $reason = 'invalid syntax', ?Token $at = null): never
    {
        $at ??= $this->current;

        throw new SyntaxError($reason, $at->line, $at->column);
    }
}
