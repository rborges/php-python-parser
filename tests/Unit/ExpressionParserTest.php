<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RBorges\PythonParser\Internal\ExpressionParser;
use RBorges\PythonParser\Node\Constant;
use RBorges\PythonParser\NodeDumper;
use RBorges\PythonParser\SyntaxError;
use RBorges\PythonParser\Tools\TreeComparator;

/** Expected trees come from tools/oracle_fixtures.py, which also checks that Python rejects the invalid ones. */
final class ExpressionParserTest extends TestCase
{
    private const string FIXTURES = __DIR__ . '/../fixtures';

    /** @param array<string, mixed> $expected */
    #[DataProvider('expressions')]
    public function testTreeMatchesPython(string $code, array $expected): void
    {
        self::assertNull(TreeComparator::difference($expected, NodeDumper::toArray(ExpressionParser::parse($code))));
    }

    /** @return iterable<string, array{string, array<string, mixed>}> */
    public static function expressions(): iterable
    {
        foreach (self::lines('expressions.jsonl') as $json) {
            /** @var array{code: string, tree: array<string, mixed>} $entry */
            $entry = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            yield $entry['code'] => [$entry['code'], $entry['tree']];
        }
    }

    public function testEveryExpressionHasAnExpectedTree(): void
    {
        self::assertSame(self::lines('expressions.txt'), array_column([...self::expressions()], 0));
    }

    #[DataProvider('invalidExpressions')]
    public function testInvalidExpressionIsRejected(string $code): void
    {
        $this->expectException(SyntaxError::class);

        ExpressionParser::parse($code);
    }

    /** @return iterable<string, array{string}> */
    public static function invalidExpressions(): iterable
    {
        foreach (self::lines('invalid_expressions.txt') as $code) {
            yield $code => [$code];
        }
    }

    #[DataProvider('deepExpressions')]
    public function testDeepNestingIsAnErrorAndNotACrash(string $code): void
    {
        $this->expectException(SyntaxError::class);
        $this->expectExceptionMessageMatches('/too many nested/');

        ExpressionParser::parse($code);
    }

    /** @return iterable<string, array{string}> */
    public static function deepExpressions(): iterable
    {
        yield 'parentheses' => [str_repeat('(', 10_000)];
        yield 'signs' => [str_repeat('-', 10_000) . 'a'];
        yield 'not' => [str_repeat('not ', 10_000) . 'a'];
        yield 'lambda' => [str_repeat('lambda: ', 10_000) . 'a'];
        yield 'power' => [str_repeat('a ** ', 10_000) . 'a'];
        yield 'conditional' => [str_repeat('a if b else ', 10_000) . 'a'];
    }

    public function testNestedUnpackingIsReadOnce(): void
    {
        $code = str_repeat('(*', 100) . 'a' . str_repeat(',)', 100);
        $startedAt = hrtime(true);
        ExpressionParser::parse($code);

        self::assertLessThan(1.0, (hrtime(true) - $startedAt) / 1e9);
    }

    public function testConstantKeepsTheSourceText(): void
    {
        foreach (['0x_FF' => 255, '99999999999999999999' => null, "'a' r'\\b'" => 'a\b', "'\\N{BULLET}'" => '\N{BULLET}'] as $code => $value) {
            $constant = ExpressionParser::parse((string) $code);
            self::assertInstanceOf(Constant::class, $constant);
            self::assertSame([(string) $code, $value], [$constant->raw, $constant->value]);
        }
    }

    public function testDumpIsReadableJson(): void
    {
        $json = NodeDumper::dump(ExpressionParser::parse('é'));

        self::assertStringContainsString('"_type": "Name"', $json);
        self::assertStringContainsString('"id": "é"', $json);
    }

    /** @return list<string> */
    private static function lines(string $file): array
    {
        return file(self::FIXTURES . '/' . $file, FILE_IGNORE_NEW_LINES) ?: [];
    }
}
