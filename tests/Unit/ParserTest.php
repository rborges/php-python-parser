<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RBorges\PythonParser\NodeDumper;
use RBorges\PythonParser\Parser;
use RBorges\PythonParser\SyntaxError;
use RBorges\PythonParser\Tools\TreeComparator;

/** Expected trees and error lines come from tools/oracle_fixtures.py. */
final class ParserTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../fixtures';

    /** @param array<string, mixed> $expected */
    #[DataProvider('statements')]
    public function testTreeMatchesPython(string $code, array $expected): void
    {
        self::assertNull(TreeComparator::difference($expected, NodeDumper::toArray(Parser::parse($code))));
    }

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function statements(): iterable
    {
        foreach (self::lines('statements.jsonl') as $json) {
            /** @var array{code: string, tree: array<string, mixed>} $entry */
            $entry = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            yield $entry['code'] => [$entry['code'], $entry['tree']];
        }
    }

    #[DataProvider('invalidStatements')]
    public function testInvalidStatementIsRejectedAtTheSameLine(string $code, int $line): void
    {
        try {
            Parser::parse($code);
        } catch (SyntaxError $error) {
            self::assertSame($line, $error->pythonLine);

            return;
        }
        self::fail('accepted, but Python rejects it');
    }

    /** @return iterable<string, array{string, int}> */
    public static function invalidStatements(): iterable
    {
        foreach (self::lines('invalid_statements.jsonl') as $json) {
            /** @var array{code: string, line: int} $entry */
            $entry = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            yield $entry['code'] => [$entry['code'], $entry['line']];
        }
    }

    public function testNothingButTheTreeStaysInMemory(): void
    {
        gc_collect_cycles();
        Parser::parse("def a(b):\n    return f'{b}' 'c'\n");

        self::assertSame(0, gc_collect_cycles());
    }

    public function testEveryFixtureHasAnExpectedResult(): void
    {
        self::assertSame(self::snippets('statements.txt'), array_column([...self::statements()], 0));
        self::assertSame(self::snippets('invalid_statements.txt'), array_column([...self::invalidStatements()], 0));
    }

    /** @return list<string> */
    private static function snippets(string $file): array
    {
        $content = (string) file_get_contents(self::FIXTURES . '/' . $file);

        return explode("\n---\n", substr($content, 0, -1));
    }

    /** @return list<string> */
    private static function lines(string $file): array
    {
        return file(self::FIXTURES . '/' . $file, FILE_IGNORE_NEW_LINES) ?: [];
    }
}
