<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RBorges\PythonParser\Lexer;
use RBorges\PythonParser\SyntaxError;

/** Every source here is also rejected by Python 3.15, except the encodings this library does not support. */
final class LexerErrorsTest extends TestCase
{
    #[DataProvider('invalidSources')]
    public function testInvalidSourceIsRejectedWithItsPosition(string $code, int $line, int $column): void
    {
        try {
            Lexer::tokenize($code);
        } catch (SyntaxError $error) {
            self::assertSame([$line, $column], [$error->pythonLine, $error->pythonColumn], $error->getMessage());

            return;
        }

        self::fail('The source was accepted.');
    }

    /** @return iterable<string, array{string, int, int}> */
    public static function invalidSources(): iterable
    {
        yield 'string without end' => ["x = 1\ny = 'abc\n", 2, 4];
        yield 'triple string without end' => ["x = \"\"\"abc\n\n", 1, 4];
        yield 'string ending in a backslash' => ["x = '\\", 1, 4];
        yield 'bracket without end' => ["f(\n  [1,\n", 2, 2];
        yield 'unmatched bracket' => ["x = 1)\n", 1, 5];
        yield 'mismatched bracket' => ["x = (1]\n", 1, 6];
        yield 'dedent to unknown level' => ["if a:\n    b\n  c\n", 3, 2];
        yield 'ambiguous tabs on indent' => ["if a:\n        b\n\tc\n", 3, 1];
        yield 'ambiguous tabs on deeper block' => ["if a:\n  if b:\n\tc\n", 3, 1];
        yield 'null byte' => ["x = 1\ny\0\n", 2, 1];
        yield 'invalid UTF-8' => ["x = 1\ny = '\xff'\n", 2, 0];
        yield 'unknown character' => ["x = 1 ? 2\n", 1, 6];
        yield 'dollar sign' => ["\$x = 1\n", 1, 0];
        yield 'invalid identifier character' => ["x\u{20AC} = 1\n", 1, 0];
        yield 'text after continuation' => ["x = 1 \\ \n", 1, 6];
        yield 'continuation at end of file' => ["x = 1 \\", 1, 6];
        yield 'leading zeros' => ["x = 012\n", 1, 4];
        yield 'double underscore in number' => ["x = 1__0\n", 1, 4];
        yield 'underscore at end of number' => ["x = 1_\n", 1, 4];
        yield 'letter after number' => ["x = 1abc\n", 1, 4];
        yield 'octal digit' => ["x = 0o8\n", 1, 4];
        yield 'binary digit' => ["x = 0b12\n", 1, 4];
        yield 'empty exponent' => ["x = 1e+\n", 1, 4];
        yield 'f-string without end' => ["x = f'a{b}\n", 1, 4];
        yield 'triple f-string without end' => ["x = f'''a{b}\n", 1, 4];
        yield 'single closing brace in f-string' => ["f'}'\n", 1, 2];
        yield 'unmatched bracket in f-string' => ["f'{a)}'\n", 1, 4];
        yield 'newline in single-quoted format spec' => ["f'{a:x\n}'\n", 1, 0];
        yield 'BOM with another encoding' => ["\xEF\xBB\xBF# coding: latin-1\n", 1, 0];
        yield 'non-ASCII in an ASCII file' => ["# coding: ascii\nx = 'é'\n", 2, 5];
        yield 'unsupported encoding' => ["# coding: koi8-r\n", 1, 0];
    }

    public function testNestingLimitsAreErrorsAndNotCrashes(): void
    {
        $sources = [
            'too many nested parentheses' => str_repeat('(', 10_000),
            'too many levels of indentation' => implode("\n", array_map(static fn (int $level): string => str_repeat(' ', $level) . 'if a:', range(0, 150))),
            'too many nested f-strings' => str_repeat("f'{", 180),
        ];

        foreach ($sources as $reason => $code) {
            try {
                Lexer::tokenize($code);
                self::fail("Accepted: $reason");
            } catch (SyntaxError $error) {
                self::assertStringContainsString($reason, $error->reason);
            }
        }
    }

    public function testLatin1AliasesAreConvertedToUtf8(): void
    {
        foreach (['latin', 'latin1', 'latin_1', 'ISO-8859-1', 'iso8859-1', 'l1', 'cp819'] as $alias) {
            self::assertSame("'é'", Lexer::tokenize("# coding: $alias\n'\xE9'\n")[2]->text, $alias);
        }
    }

    public function testCodeInsideStringsIsNotTokenized(): void
    {
        $tokens = Lexer::tokenize("x = 'def a(): # b'\n");

        self::assertSame(["x", '=', "'def a(): # b'", "\n", ''], array_column($tokens, 'text'));
    }
}
