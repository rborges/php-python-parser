<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Internal;

use RBorges\PythonParser\SyntaxError;

/**
 * Turns file bytes into UTF-8 text with `\n` line breaks, honoring the BOM and the `coding` line (PEP 263).
 *
 * @internal
 */
final class SourceDecoder
{
    private const string BOM = "\xEF\xBB\xBF";

    private const string CODING_LINE = '/\A(?:[ \t\f]*(?:#[^\r\n]*)?(?:\r\n|\r|\n))?[ \t\f]*#[^\r\n]*?coding[:=][ \t]*([-\w.]+)/';

    public static function decode(string $code): string
    {
        $hasBom = str_starts_with($code, self::BOM);
        if ($hasBom) {
            $code = substr($code, strlen(self::BOM));
        }

        $encoding = self::declaredEncoding($code);
        if ($hasBom && $encoding !== 'utf-8') {
            throw new SyntaxError('the file has a UTF-8 BOM but declares another encoding', 1, 0);
        }

        $code = str_replace(["\r\n", "\r"], "\n", $code);
        self::reject('/\0/', $code, 'source code cannot contain null bytes');
        if ($encoding === 'latin-1') {
            return self::latin1ToUtf8($code);
        }
        if ($encoding === 'ascii') {
            self::reject('/[\x80-\xFF]/', $code, 'non-ASCII byte in a file declared as ASCII');
        }
        if (preg_match('//u', $code) !== 1) {
            self::failOnInvalidUtf8($code);
        }

        return $code;
    }

    private static function declaredEncoding(string $code): string
    {
        if (preg_match(self::CODING_LINE, $code, $match) !== 1) {
            return 'utf-8';
        }
        $name = str_replace('_', '-', strtolower($match[1]));

        return match (1) {
            preg_match('/^utf-?8(?:-|$)/', $name) => 'utf-8',
            preg_match('/^(?:us-)?ascii$/', $name) => 'ascii',
            preg_match('/^(?:latin-?1?|iso-?8859-1|iso-latin-1|l1|cp819)(?:-|$)/', $name) => 'latin-1',
            default => throw new SyntaxError('unsupported encoding: ' . $match[1], 1, 0),
        };
    }

    private static function latin1ToUtf8(string $code): string
    {
        $map = [];
        for ($byte = 0x80; $byte <= 0xFF; $byte++) {
            $map[chr($byte)] = chr(0xC0 | $byte >> 6) . chr(0x80 | $byte & 0x3F);
        }

        return strtr($code, $map);
    }

    /** @param non-empty-string $pattern */
    private static function reject(string $pattern, string $code, string $reason): void
    {
        if (preg_match($pattern, $code, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return;
        }
        $before = substr($code, 0, $match[0][1]);
        $lineStart = strrpos("\n" . $before, "\n");

        throw new SyntaxError($reason, substr_count($before, "\n") + 1, strlen($before) - (int) $lineStart);
    }

    private static function failOnInvalidUtf8(string $code): never
    {
        foreach (explode("\n", $code) as $index => $line) {
            if (preg_match('//u', $line) !== 1) {
                throw new SyntaxError('invalid UTF-8', $index + 1, 0);
            }
        }

        throw new SyntaxError('invalid UTF-8', 1, 0);
    }
}
