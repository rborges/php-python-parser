<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Internal;

use RBorges\PythonParser\Node\Constant;
use RBorges\PythonParser\Node\ConstantType;
use RBorges\PythonParser\SyntaxError;
use RBorges\PythonParser\Token;

/**
 * Values of number and string tokens.
 *
 * @internal
 */
final class Literal
{
    private const string STRING_ESCAPE = '/\\\\(?:(\n)|([\\\\\'"abfnrtv])|([0-7]{1,3})'
        . '|(?:x([0-9a-fA-F]{2})|u([0-9a-fA-F]{4})|U([0-9a-fA-F]{8}))|(N\{[^{}]+\})|([xuUN]))/';

    private const string BYTES_ESCAPE = '/\\\\(?:(\n)|([\\\\\'"abfnrtv])|([0-7]{1,3})|x([0-9a-fA-F]{2})|(x))/';

    private const array SIMPLE_ESCAPES = [
        '\\' => '\\', "'" => "'", '"' => '"', 'a' => "\x07", 'b' => "\x08",
        'f' => "\f", 'n' => "\n", 'r' => "\r", 't' => "\t", 'v' => "\v",
    ];

    public static function number(Token $token): Constant
    {
        $text = strtolower(str_replace('_', '', $token->text));
        $radix = substr($text, 0, 2);

        if ($radix === '0x' || $radix === '0o' || $radix === '0b') {
            $value = match ($radix) {
                '0x' => hexdec(substr($text, 2)),
                '0o' => octdec(substr($text, 2)),
                '0b' => bindec(substr($text, 2)),
            };

            return self::constant(ConstantType::Int, is_int($value) ? $value : null, $token, $token);
        }
        if (str_ends_with($text, 'j')) {
            return self::constant(ConstantType::Complex, (float) substr($text, 0, -1), $token, $token);
        }
        if (strpbrk($text, '.e') !== false) {
            return self::constant(ConstantType::Float, (float) $text, $token, $token);
        }

        $digits = ltrim($text, '0');
        $value = (int) $digits;

        return self::constant(ConstantType::Int, $digits === '' || (string) $value === $digits ? $value : null, $token, $token);
    }

    /**
     * Adjacent string tokens form a single constant.
     *
     * @param non-empty-list<Token> $tokens
     */
    public static function string(array $tokens): Constant
    {
        $value = '';
        $isBytes = null;
        foreach ($tokens as $token) {
            $prefixSize = strcspn($token->text, '\'"');
            $prefix = strtolower(substr($token->text, 0, $prefixSize));
            $tokenIsBytes = str_contains($prefix, 'b');
            if ($isBytes !== null && $isBytes !== $tokenIsBytes) {
                throw new SyntaxError('cannot mix bytes and nonbytes literals', $tokens[0]->line, $tokens[0]->column);
            }
            $isBytes = $tokenIsBytes;

            $quoteSize = strspn($token->text, $token->text[$prefixSize], $prefixSize) >= 3 && strlen($token->text) >= $prefixSize + 6 ? 3 : 1;
            $body = substr($token->text, $prefixSize + $quoteSize, -$quoteSize);
            if ($isBytes && preg_match('/[\x80-\xff]/', $body) === 1) {
                throw new SyntaxError('bytes can only contain ASCII literal characters', $token->line, $token->column);
            }
            $value .= str_contains($prefix, 'r') || !str_contains($body, '\\') ? $body : self::unescape($body, $isBytes, $token);
        }

        $first = $tokens[0];

        return self::constant(
            $isBytes === true ? ConstantType::Bytes : ConstantType::Str,
            $value,
            $first,
            $tokens[count($tokens) - 1],
            implode(' ', array_column($tokens, 'text')),
            $first->text[0] === 'u' ? 'u' : null,
        );
    }

    /** Literal text of an f-string or t-string, possibly ending some bytes after its token. */
    public static function text(Token $token, bool $isRaw, int $extraColumns): Constant
    {
        $value = $isRaw || !str_contains($token->text, '\\') ? $token->text : self::unescape($token->text, false, $token);

        $endColumn = $token->endColumn + $extraColumns;

        return new Constant(ConstantType::Str, $value, $token->text, null, $token->line, $token->column, $token->endLine, $endColumn);
    }

    private static function unescape(string $body, bool $isBytes, Token $token): string
    {
        $replace = static function (array $match) use ($isBytes, $token): string {
            /** @var array<int, string|null> $match */
            if (isset($match[1])) {
                return '';
            }
            if (isset($match[2])) {
                return self::SIMPLE_ESCAPES[$match[2]];
            }
            if (isset($match[3])) {
                $code = (int) octdec($match[3]);

                return $isBytes ? chr($code & 0xFF) : self::utf8($code);
            }
            if ($isBytes && isset($match[4])) {
                return chr((int) hexdec($match[4]));
            }
            $digits = $match[4] ?? $match[5] ?? ($isBytes ? null : $match[6] ?? null);
            if (!$isBytes && isset($match[7])) {
                return '\\' . $match[7];
            }
            $code = $digits === null ? 0x110000 : (int) hexdec($digits);
            if ($code > 0x10FFFF) {
                throw new SyntaxError('invalid escape sequence in string literal', $token->line, $token->column);
            }

            return self::utf8($code);
        };

        return (string) preg_replace_callback(
            $isBytes ? self::BYTES_ESCAPE : self::STRING_ESCAPE,
            $replace,
            $body,
            flags: PREG_UNMATCHED_AS_NULL,
        );
    }

    /** Surrogates are encoded like any other code point, since Python accepts them in literals. */
    private static function utf8(int $code): string
    {
        return match (true) {
            $code < 0x80 => chr($code),
            $code < 0x800 => chr(0xC0 | $code >> 6) . chr(0x80 | $code & 0x3F),
            $code < 0x10000 => chr(0xE0 | $code >> 12) . chr(0x80 | $code >> 6 & 0x3F) . chr(0x80 | $code & 0x3F),
            default => chr(0xF0 | $code >> 18) . chr(0x80 | $code >> 12 & 0x3F) . chr(0x80 | $code >> 6 & 0x3F) . chr(0x80 | $code & 0x3F),
        };
    }

    public static function constant(
        ConstantType $type,
        string|int|float|bool|null $value,
        Token $first,
        Token $last,
        ?string $raw = null,
        ?string $kind = null,
    ): Constant {
        return new Constant($type, $value, $raw ?? $first->text, $kind, $first->line, $first->column, $last->endLine, $last->endColumn);
    }
}
