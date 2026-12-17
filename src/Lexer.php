<?php

declare(strict_types=1);

namespace RBorges\PythonParser;

use RBorges\PythonParser\Internal\FStringState;
use RBorges\PythonParser\Internal\SourceDecoder;

/** Splits Python 3 source into the tokens of the `tokenize` module, comments included. */
final class Lexer
{
    private const int MAX_BRACKETS = 200;

    private const int MAX_INDENTATION = 100;

    private const int MAX_NESTED_FSTRINGS = 150;

    private const int MAX_FIELD_DEPTH = 3;

    private const int TAB_SIZE = 8;

    private const string TOKEN = '~[ \t\f]*+(?:'
        . '([A-Za-z_\x80-\xff][A-Za-z0-9_\x80-\xff]*+)(*MARK:name)'
        . '|(\n)(*MARK:newline)'
        . '|(\.(?![0-9])(?:\.\.)?|\*\*=?|//=?|>>=?|<<=?|->|[-+*/%&|^@=!<>:]=|[-+*/%&|^\~@=<>:,;()\[\]{}!])(*MARK:operator)'
        . '|(0[xX](?:_?[0-9a-fA-F])++|0[oO](?:_?[0-7])++|0[bB](?:_?[01])++'
        . '|(?:(?:[0-9](?:_?[0-9])*+)?\.[0-9](?:_?[0-9])*+|[0-9](?:_?[0-9])*+\.?)(?:[eE][-+]?[0-9](?:_?[0-9])*+)?[jJ]?)(*MARK:number)'
        . '|([\'"])(*MARK:string)'
        . '|(\#[^\n]*+)(*MARK:comment)'
        . '|(\\\\)(*MARK:continuation)'
        . '|(\z)(*MARK:end)'
        . ')~A';

    private const string STRING_PREFIX = '/\A(?:[bB][rR]?|[rR][bBfFtT]?|[uU]|[fFtT][rR]?)\z/';

    /** Keywords may follow a number without a space, as in `1if x else y`. */
    private const string AFTER_NUMBER = '/(?:and|else|for|i[fns]|or|not|[^A-Za-z0-9_]|\z)/A';

    private const string IDENTIFIER = '/\A[\p{L}\p{Nl}_\x{1885}\x{1886}\x{2118}\x{212E}\x{309B}\x{309C}]'
        . '[\p{L}\p{Nl}\p{Mn}\p{Mc}\p{Nd}\p{Pc}\x{B7}\x{387}\x{1369}-\x{1371}\x{19DA}\x{2118}\x{212E}\x{309B}\x{309C}'
        . '\x{200C}\x{200D}\x{30FB}\x{FF65}]*+\z/u';

    private string $code = '';

    private int $length = 0;

    private int $position = 0;

    private int $line = 1;

    private int $lineStart = 0;

    private bool $endsWithoutNewline = false;

    /** @var list<Token> */
    private array $tokens = [];

    /** @var list<array{string, int, int}> Open brackets: text, line and column. */
    private array $brackets = [];

    /** @var list<FStringState> */
    private array $fstrings = [];

    /** @var non-empty-list<array{int, int}> Width of the open blocks, with tabs as 8 columns and as 1. */
    private array $indentation = [[0, 0]];

    private function __construct()
    {
    }

    /**
     * @return list<Token>
     *
     * @throws SyntaxError
     */
    public static function tokenize(string $code): array
    {
        $lexer = new self();
        $lexer->read($code);

        return $lexer->tokens;
    }

    private function read(string $code): void
    {
        $this->code = SourceDecoder::decode($code);
        if ($this->code !== '' && !str_ends_with($this->code, "\n")) {
            $this->code .= "\n";
            $this->endsWithoutNewline = true;
        }
        $this->length = strlen($this->code);
        $this->run();
    }

    /**
     * The tokens of the complete lines before the first error, with the open blocks closed, and the error.
     *
     * @internal
     *
     * @return array{list<Token>, ?SyntaxError}
     */
    public static function tokenizeTolerant(string $code): array
    {
        $lexer = new self();
        try {
            $lexer->read($code);

            return [$lexer->tokens, null];
        } catch (SyntaxError $error) {
            return [$lexer->completeLines($error), $error];
        }
    }

    /** @return list<Token> */
    private function completeLines(SyntaxError $error): array
    {
        $size = $depth = 0;
        foreach ($this->tokens as $index => $token) {
            $depth += match ($token->type) {
                TokenType::Indent => 1,
                TokenType::Dedent => -1,
                default => 0,
            };
            if (in_array($token->type, [TokenType::Newline, TokenType::Indent, TokenType::Dedent], true)) {
                $size = $index + 1;
            }
        }
        $tokens = array_slice($this->tokens, 0, $size);
        $position = [$error->pythonLine, $error->pythonColumn, $error->pythonLine, $error->pythonColumn];
        while ($depth-- > 0) {
            $tokens[] = new Token(TokenType::Dedent, '', ...$position);
        }
        $tokens[] = new Token(TokenType::EndMarker, '', ...$position);

        return $tokens;
    }

    private function run(): void
    {
        $blankLine = $this->startLine();

        while (true) {
            $fstring = $this->fstrings === [] ? null : $this->fstrings[count($this->fstrings) - 1];
            if ($fstring !== null && $fstring->inText && !$this->fstringText($fstring)) {
                continue;
            }

            if (preg_match(self::TOKEN, $this->code, $match, 0, $this->position) !== 1) {
                $this->position += strspn($this->code, " \t\f", $this->position);
                $this->fail('invalid character ' . $this->currentCharacter());
            }
            $text = $match[count($match) - 2] ?? '';
            $this->position += strlen($match[0]) - strlen($text);

            switch ($match['MARK'] ?? '') {
                case 'name':
                    $this->name($text);
                    break;
                case 'operator':
                    $this->operator($text, $fstring);
                    break;
                case 'number':
                    $this->number($text);
                    break;
                case 'string':
                    $this->string('', $text);
                    break;
                case 'comment':
                    $this->add(TokenType::Comment, $text);
                    break;
                case 'newline':
                    $this->newline($blankLine || $this->brackets !== []);
                    if ($this->brackets === []) {
                        $blankLine = $this->startLine();
                    }
                    break;
                case 'continuation':
                    $this->continuation();
                    break;
                default:
                    $this->end();

                    return;
            }
        }
    }

    private function name(string $text): void
    {
        $quote = $this->code[$this->position + strlen($text)] ?? '';
        if (($quote === '"' || $quote === "'") && preg_match(self::STRING_PREFIX, $text) === 1) {
            $this->string($text, $quote);

            return;
        }

        if (preg_match('/[\x80-\xff]/', $text) === 1 && preg_match(self::IDENTIFIER, $text) !== 1) {
            $this->fail('invalid character in identifier ' . $text);
        }
        $this->add(TokenType::Name, $text);
    }

    private function number(string $text): void
    {
        if (
            preg_match(self::AFTER_NUMBER, $this->code, $match, 0, $this->position + strlen($text)) !== 1
            || preg_match('/\A0[0_]*+[1-9][0-9_]*+\z/', $text) === 1
        ) {
            $this->fail('invalid number literal');
        }
        $this->add(TokenType::Number, $text);
    }

    private function string(string $prefix, string $quote): void
    {
        $start = $this->position + strlen($prefix);
        $triple = str_repeat($quote, 3);
        $quotes = substr($this->code, $start, 3) === $triple ? $triple : $quote;
        $kind = strtolower($prefix);

        if (strpbrk($kind, 'ft') !== false) {
            if (count($this->fstrings) >= self::MAX_NESTED_FSTRINGS) {
                $this->fail('too many nested f-strings or t-strings');
            }
            $template = str_contains($kind, 't');
            $this->fstrings[] = new FStringState(
                $quotes,
                str_contains($kind, 'r'),
                $template,
                $this->line,
                $this->position - $this->lineStart,
            );
            $this->add($template ? TokenType::TStringStart : TokenType::FStringStart, $prefix . $quotes);

            return;
        }

        $end = $this->stringEnd($start + strlen($quotes), $quotes);
        $this->add(TokenType::String, substr($this->code, $this->position, $end - $this->position));
    }

    /** Offset right after the closing quotes. */
    private function stringEnd(int $position, string $quotes): int
    {
        $isTriple = strlen($quotes) === 3;
        $stops = $isTriple ? '\\' . $quotes[0] : "\\\n" . $quotes;

        while (true) {
            $position += strcspn($this->code, $stops, $position);
            $character = $this->code[$position] ?? '';
            if ($character === '\\') {
                $position += 2;
            } elseif ($character === '' || $character === "\n") {
                $this->fail($isTriple ? 'unterminated triple-quoted string literal' : 'unterminated string literal');
            } elseif (!$isTriple || substr($this->code, $position, 3) === $quotes) {
                return $position + strlen($quotes);
            } else {
                $position++;
            }
        }
    }

    /**
     * Reads the literal text of an f-string. Returns true when code starts at the current position.
     *
     * Text is split where CPython splits it: at each `{{` and `}}`, whose second brace belongs to no token,
     * after `\N{...}` and around replacement fields, where it may be empty.
     */
    private function fstringText(FStringState $state): bool
    {
        $code = $this->code;
        $start = $this->position;
        $quoteSize = strlen($state->quotes);

        if (($code[$start] ?? '') === '{' && ($code[$start + 1] ?? '') !== '{') {
            $this->enterField($state);

            return true;
        }
        if (substr($code, $start, $quoteSize) === $state->quotes) {
            array_pop($this->fstrings);
            $this->add($state->template ? TokenType::TStringEnd : TokenType::FStringEnd, $state->quotes);

            return false;
        }

        $inFormatSpec = $state->inFormatSpec && $state->fieldDepth >= 0;
        $position = $start;
        $namedEscape = false;

        while (true) {
            $position += strcspn($code, "\\{}\n" . $state->quotes[0], $position);
            $character = $code[$position] ?? '';
            $next = $code[$position + 1] ?? '';

            if ($character === '' || ($character === "\n" && $quoteSize === 1)) {
                throw new SyntaxError('unterminated f-string or t-string literal', $state->line, $state->column);
            }
            if ($character === '\\') {
                if ($next === '{' || $next === '}') {
                    $position++;
                } elseif ($next === 'N' && !$state->raw && ($code[$position + 2] ?? '') === '{') {
                    $namedEscape = true;
                    $position += 3;
                } else {
                    $position += 2;
                }
            } elseif (
                ($character === '{' && $next === '{' && !$inFormatSpec)
                || ($character === '}' && !$namedEscape && $next === '}' && !$inFormatSpec && $state->bracketDepth === 0)
            ) {
                $this->addFStringText($state, $start, $position + 1);
                $this->position++;

                return false;
            } elseif ($character === '{') {
                $this->addFStringText($state, $start, $position);
                $this->enterField($state);

                return true;
            } elseif ($character === '}') {
                $this->addFStringText($state, $start, $namedEscape ? $position + 1 : $position);
                if ($namedEscape) {
                    return false;
                }
                $state->inText = false;
                $state->inFormatSpec = false;

                return true;
            } elseif (substr($code, $position, $quoteSize) === $state->quotes) {
                $this->addFStringText($state, $start, $position);

                return false;
            } else {
                $position++;
            }
        }
    }

    private function enterField(FStringState $state): void
    {
        $state->enterField();
        if ($state->fieldDepth >= self::MAX_FIELD_DEPTH) {
            $this->fail('f-string: expressions nested too deeply');
        }
    }

    private function addFStringText(FStringState $state, int $start, int $end): void
    {
        $this->add(
            $state->template ? TokenType::TStringMiddle : TokenType::FStringMiddle,
            substr($this->code, $start, $end - $start),
        );
    }

    private function operator(string $text, ?FStringState $fstring): void
    {
        $first = $text[0];

        // The colon that opens a format spec is never part of `:=`.
        if ($first === ':' && $fstring?->isAtFieldLevel() === true) {
            $this->add(TokenType::Colon, ':');
            $fstring->inText = true;
            $fstring->inFormatSpec = true;

            return;
        }

        if ($first === '(' || $first === '[' || $first === '{') {
            if (count($this->brackets) >= self::MAX_BRACKETS) {
                $this->fail('too many nested parentheses');
            }
            $this->brackets[] = [$first, $this->line, $this->position - $this->lineStart];
            if ($fstring !== null) {
                $fstring->bracketDepth++;
            }
        } elseif ($first === ')' || $first === ']' || $first === '}') {
            $this->closeBracket($first, $fstring);
        }

        $this->add(TokenType::OPERATORS[$text], $text);
    }

    private function closeBracket(string $text, ?FStringState $fstring): void
    {
        if ($fstring?->bracketDepth === 0) {
            $this->fail($text === '}' ? "f-string: single '}' is not allowed" : "f-string: unmatched '$text'");
        }

        $opening = array_pop($this->brackets);
        if ($opening === null) {
            $this->fail("unmatched '$text'");
        }
        if (!in_array($opening[0] . $text, ['()', '[]', '{}'], true)) {
            $this->fail("closing parenthesis '$text' does not match opening parenthesis '$opening[0]'");
        }

        if ($fstring !== null) {
            $fstring->bracketDepth--;
            if ($text === '}' && $fstring->bracketDepth === $fstring->fieldDepth) {
                $fstring->leaveField();
            }
        }
    }

    private function newline(bool $insignificant): void
    {
        $isImplicit = $this->endsWithoutNewline && $this->position === $this->length - 1;
        $column = $this->position - $this->lineStart;
        $this->tokens[] = new Token(
            $insignificant ? TokenType::Nl : TokenType::Newline,
            $isImplicit ? '' : "\n",
            $this->line,
            $column,
            $this->line,
            $column + 1,
        );
        $this->position++;
        $this->line++;
        $this->lineStart = $this->position;
    }

    private function continuation(): void
    {
        if (($this->code[$this->position + 1] ?? '') !== "\n") {
            $this->fail('unexpected character after line continuation character');
        }
        if ($this->position + 2 >= $this->length) {
            $this->fail('unexpected end of file after line continuation character');
        }
        $this->position += 2;
        $this->line++;
        $this->lineStart = $this->position;
    }

    /** Emits the INDENT or DEDENT tokens of a new logical line. Returns true for a blank or comment-only line. */
    private function startLine(): bool
    {
        $continued = null;
        while (true) {
            $start = $this->position;
            $size = strspn($this->code, " \t\f", $start);
            $indent = $this->width(substr($this->code, $start, $size));
            $this->position += $size;
            if (($this->code[$this->position] ?? '') !== '\\') {
                break;
            }
            // The first backslash after whitespace sets the indentation of what comes next.
            $continued ??= $indent[0] > 0 ? $indent : null;
            $this->continuation();
        }
        $indent = $continued ?? $indent;

        $character = $this->code[$this->position] ?? '';
        if ($character === '#' || $character === "\n") {
            return true;
        }
        if ($character === '') {
            return false;
        }

        $current = $this->indentation[count($this->indentation) - 1];
        if ($indent[0] > $current[0]) {
            if (count($this->indentation) >= self::MAX_INDENTATION) {
                $this->fail('too many levels of indentation');
            }
            if ($indent[1] <= $current[1]) {
                $this->fail('inconsistent use of tabs and spaces in indentation');
            }
            $this->indentation[] = $indent;
            $this->position = $start;
            $this->add(TokenType::Indent, substr($this->code, $start, $size));

            return false;
        }

        while ($indent[0] < $current[0] && count($this->indentation) > 1) {
            array_pop($this->indentation);
            $current = $this->indentation[count($this->indentation) - 1];
            $this->add(TokenType::Dedent, '');
        }
        if ($indent[0] !== $current[0]) {
            $this->fail('unindent does not match any outer indentation level');
        }
        if ($indent[1] !== $current[1]) {
            $this->fail('inconsistent use of tabs and spaces in indentation');
        }

        return false;
    }

    /**
     * Two widths, as CPython measures them, reveal ambiguous mixes of tabs and spaces.
     *
     * @return array{int, int}
     */
    private function width(string $whitespace): array
    {
        $formFeed = strrpos($whitespace, "\f");
        if ($formFeed !== false) {
            $whitespace = substr($whitespace, $formFeed + 1);
        }
        $size = strlen($whitespace);
        if (!str_contains($whitespace, "\t")) {
            return [$size, $size];
        }

        $width = 0;
        for ($index = 0; $index < $size; $index++) {
            $width = $whitespace[$index] === "\t" ? (intdiv($width, self::TAB_SIZE) + 1) * self::TAB_SIZE : $width + 1;
        }

        return [$width, $size];
    }

    private function end(): void
    {
        $open = $this->brackets[count($this->brackets) - 1] ?? null;
        if ($open !== null) {
            throw new SyntaxError("'$open[0]' was never closed", $open[1], $open[2]);
        }
        for ($level = count($this->indentation); $level > 1; $level--) {
            $this->add(TokenType::Dedent, '');
        }
        $this->add(TokenType::EndMarker, '');
    }

    private function add(TokenType $type, string $text): void
    {
        $line = $this->line;
        $column = $this->position - $this->lineStart;
        $this->position += strlen($text);

        $lastBreak = strrpos($text, "\n");
        if ($lastBreak !== false) {
            $this->line += substr_count($text, "\n");
            $this->lineStart = $this->position - strlen($text) + $lastBreak + 1;
        }

        $this->tokens[] = new Token($type, $text, $line, $column, $this->line, $this->position - $this->lineStart);
    }

    private function currentCharacter(): string
    {
        return preg_match('/\G./su', $this->code, $match, 0, $this->position) === 1 ? "'$match[0]'" : '';
    }

    private function fail(string $reason): never
    {
        throw new SyntaxError($reason, $this->line, $this->position - $this->lineStart);
    }
}
