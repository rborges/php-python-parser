<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Internal;

use RBorges\PythonParser\Node\Constant;
use RBorges\PythonParser\Node\ConstantType;
use RBorges\PythonParser\Node\Expr;
use RBorges\PythonParser\Node\FormattedValue;
use RBorges\PythonParser\Node\Interpolation;
use RBorges\PythonParser\Node\JoinedStr;
use RBorges\PythonParser\Node\TemplateStr;
use RBorges\PythonParser\Token;
use RBorges\PythonParser\TokenType;

/**
 * Strings, f-strings and t-strings, with the adjacent ones joined as in CPython's Parser/action_helpers.c.
 *
 * @internal
 */
final class StringParser
{
    public function __construct(
        private readonly TokenStream $tokens,
        private readonly ExpressionParser $expressions,
    ) {
    }

    public function strings(): Expr
    {
        $start = $this->tokens->current;
        /** @var list<Token> $plain */
        $plain = [];
        $parts = [];
        $hasFString = $hasTemplate = false;
        while (true) {
            $token = $this->tokens->current;
            if ($token->type === TokenType::String) {
                $plain[] = $this->tokens->advance();
                $parts[] = Literal::string([$token]);
            } elseif ($token->type === TokenType::FStringStart) {
                $hasFString = true;
                array_push($parts, ...$this->formatted(TokenType::FStringMiddle, TokenType::FStringEnd));
            } elseif ($token->type === TokenType::TStringStart) {
                $hasTemplate = true;
                array_push($parts, ...$this->formatted(TokenType::TStringMiddle, TokenType::TStringEnd));
            } else {
                break;
            }
        }

        if ($hasTemplate && ($hasFString || $plain !== [])) {
            $this->tokens->fail('cannot mix t-string literals with string or bytes literals', $start);
        }
        if ($hasTemplate) {
            return new TemplateStr(self::fold($parts), ...$this->tokens->span($start));
        }
        if (!$hasFString) {
            return $plain === [] ? $this->tokens->fail() : Literal::string($plain);
        }
        foreach ($parts as $part) {
            if ($part instanceof Constant && $part->type === ConstantType::Bytes) {
                $this->tokens->fail('cannot mix bytes and nonbytes literals', $start);
            }
        }

        return new JoinedStr(self::fold($parts), ...$this->tokens->span($start));
    }

    /** @return list<Expr> The texts and fields of one f-string or t-string. */
    private function formatted(TokenType $text, TokenType $end): array
    {
        $isRaw = stripos($this->tokens->advance()->text, 'r') !== false;
        $isTemplate = $text === TokenType::TStringMiddle;
        $parts = [];
        while (!$this->tokens->accept($end)) {
            if ($this->tokens->is($text)) {
                array_push($parts, ...$this->text($isRaw));
            } else {
                array_push($parts, ...$this->field($text, $isRaw, $isTemplate));
            }
        }

        return $parts;
    }

    /** @return list<Constant> None when the text is empty. */
    private function text(bool $isRaw): array
    {
        $token = $this->tokens->advance();
        $next = $this->tokens->current;
        // The second brace of `{{` belongs to no token, but Python counts it in the position.
        $isDoubledBrace = $next->line === $token->endLine && $next->column === $token->endColumn + 1;
        $constant = Literal::text($token, $isRaw, $isDoubledBrace ? 1 : 0);

        return $constant->value === '' ? [] : [$constant];
    }

    /**
     * `{value!r:spec}`, preceded by its own source text when it is `{value=}`.
     *
     * @return non-empty-list<Expr>
     */
    private function field(TokenType $text, bool $isRaw, bool $isTemplate): array
    {
        $open = $this->tokens->expect(TokenType::LBrace);
        $value = $this->expressions->yieldOrStarExpressions();
        $isDebug = $this->tokens->accept(TokenType::Equal);
        $afterValue = $this->tokens->current;
        $conversion = $this->conversion();
        $format = $this->tokens->is(TokenType::Colon) ? $this->formatSpec($text, $isRaw) : null;
        $this->tokens->expect(TokenType::RBrace);

        $conversion ??= $isDebug && $format === null ? ord('r') : -1;
        $span = $this->tokens->span($open);
        $source = $isDebug || $isTemplate ? $this->sourceOf($open, $afterValue) : '';
        $field = $isTemplate
            ? new Interpolation($value, $isDebug ? self::withoutEqualSign($source) : $source, $conversion, $format, ...$span)
            : new FormattedValue($value, $conversion, $format, ...$span);
        if (!$isDebug) {
            return [$field];
        }

        $position = [$open->line, $open->column + 1, $afterValue->line, $afterValue->column];

        return [new Constant(ConstantType::Str, $source, $source, null, ...$position), $field];
    }

    private function conversion(): ?int
    {
        $mark = $this->tokens->current;
        if (!$this->tokens->accept(TokenType::Exclamation)) {
            return null;
        }
        $name = $this->tokens->expectIdentifier();
        if ($name->line !== $mark->line || $name->column !== $mark->endColumn) {
            $this->tokens->fail('conversion type must come right after the exclamation mark', $mark);
        }
        if (!in_array($name->text, ['s', 'r', 'a'], true)) {
            $this->tokens->fail("invalid conversion character: expected 's', 'r', or 'a'", $name);
        }

        return ord($name->text);
    }

    /** Fields inside a format spec are always a `FormattedValue`, also in a t-string. */
    private function formatSpec(TokenType $text, bool $isRaw): Expr
    {
        $start = $this->tokens->expect(TokenType::Colon);
        $parts = [];
        $onlyText = true;
        while (!$this->tokens->is(TokenType::RBrace)) {
            if ($this->tokens->is($text)) {
                array_push($parts, ...$this->text($isRaw));
            } else {
                $onlyText = false;
                array_push($parts, ...$this->field($text, $isRaw, false));
            }
        }
        $span = $this->tokens->span($start);

        // Text alone is in more than one part only after `\N{NAME}`, and then Python makes a constant of it.
        if ($onlyText && count($parts) > 1) {
            $constant = self::fold($parts)[0];
            if ($constant instanceof Constant) {
                return new Constant(ConstantType::Str, $constant->value, $constant->raw, null, ...$span);
            }
        }

        return new JoinedStr(self::fold($parts), ...$span);
    }

    /**
     * Joins the constants that are side by side and drops the empty ones.
     *
     * @param list<Expr> $parts
     * @return list<Expr>
     */
    private static function fold(array $parts): array
    {
        $folded = [];
        $count = count($parts);
        for ($index = 0; $index < $count; $index++) {
            $first = $last = $parts[$index];
            if (!$first instanceof Constant) {
                $folded[] = $first;
                continue;
            }
            $value = (string) $first->value;
            $raw = $first->raw;
            while (($next = $parts[$index + 1] ?? null) instanceof Constant) {
                $value .= $next->value;
                $raw .= $next->raw;
                $last = $next;
                $index++;
            }
            if ($value !== '') {
                $position = [$first->lineno, $first->col_offset, $last->end_lineno, $last->end_col_offset];
                $folded[] = $first === $last ? $first : new Constant(ConstantType::Str, $value, $raw, $first->kind, ...$position);
            }
        }

        return $folded;
    }

    /** The source between the `{` and the token after the value, without comments. */
    private function sourceOf(Token $open, Token $end): string
    {
        $source = $this->tokens->sourceBetween($open, $end);
        if (!str_contains($source, '#')) {
            return $source;
        }

        // Quotes are paired the way CPython pairs them: one at a time, also in a triple-quoted string.
        return (string) preg_replace('/(\\\\.|"(?:[^"\\\\]|\\\\.)*+(?:"|\z)|\'(?:[^\'\\\\]|\\\\.)*+(?:\'|\z))|#[^\n]*/s', '$1', $source);
    }

    /** The text of `{value = }` in a t-string goes up to the `=`, not included. */
    private static function withoutEqualSign(string $source): string
    {
        $text = rtrim($source, " \t\n\r\f\v");
        while (str_ends_with($text, '\\')) {
            $text = rtrim(substr($text, 0, -1), " \t\n\r\f\v");
        }

        return str_ends_with($text, '=') ? substr($text, 0, -1) : $source;
    }
}
