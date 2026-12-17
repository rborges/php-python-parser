<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RBorges\PythonParser\Node\AsyncFunctionDef;
use RBorges\PythonParser\Node\ClassDef;
use RBorges\PythonParser\Node\FunctionDef;
use RBorges\PythonParser\Node\If_;
use RBorges\PythonParser\Node\Stmt;
use RBorges\PythonParser\NodeDumper;
use RBorges\PythonParser\Parser;
use RBorges\PythonParser\SyntaxError;

final class TolerantParserTest extends TestCase
{
    /**
     * @param list<string> $kept
     * @param list<int> $errorLines
     */
    #[DataProvider('brokenCode')]
    public function testKeepsWhatIsValid(string $code, array $kept, array $errorLines): void
    {
        $result = Parser::parseTolerant($code);

        self::assertSame($kept, self::outline($result->module->body));
        self::assertSame($errorLines, array_map(static fn (SyntaxError $error): int => $error->pythonLine, $result->errors));
    }

    /** @return iterable<string, array{string, list<string>, list<int>}> */
    public static function brokenCode(): iterable
    {
        yield 'function between two valid ones' => ["def a(): pass\ndef b(x y):\n    return 1\ndef c(): pass\n", ['a', 'c'], [2]];
        yield 'statement in a body' => ["def a():\n    x = = 1\n    y = 2\ndef b(): pass\n", ['a', 'a/Assign', 'b'], [2]];
        yield 'only statement of a body' => ["def a():\n    x = = 1\ndef b(): pass\n", ['a', 'b'], [2]];
        yield 'bracket without end in a method' => ["class A:\n    def a(self: pass\n    def b(self): pass\n", ['A'], [2]];
        yield 'method header' => ["class A:\n    def a(self) pass\n    def b(self): pass\n", ['A', 'A/b'], [2]];
        yield 'header and its nested blocks' => ["def a(1):\n    def b():\n        pass\n    c\nd\n", ['Expr'], [1]];
        yield 'header after decorators' => ["@x\n@y\ndef a(1):\n    pass\ndef b(): pass\n", ['b'], [3]];
        yield 'decorator' => ["@x y\ndef a():\n    pass\ndef b(): pass\n", ['b'], [1]];
        yield 'decorator at the end of a block' => ["class A:\n    a\n    @b\nc\n", ['A', 'A/Expr', 'Expr'], [4]];
        yield 'if with its clauses' => ["if a b:\n    c\nelif d:\n    e\nelse:\n    f\ng\n", ['Expr'], [1]];
        yield 'elif' => ["if a:\n    b\nelif c d:\n    e\nelse:\n    f\ng\n", ['Expr'], [3]];
        yield 'except' => ["try:\n    a\nexcept b c:\n    d\nfinally:\n    e\nf\n", ['Expr'], [3]];
        yield 'case' => ["match a:\n    case b: c\n    case 1 +: d\ne\n", ['Expr'], [3]];
        yield 'clause without its statement' => ["else:\n    a\nb\n", ['Expr'], [1]];
        yield 'header without a block' => ["def a():\nb\n", ['Expr'], [2]];
        yield 'unexpected indent' => ["a\n    b\n    c\nd\n", ['Expr', 'Expr'], [2]];
        yield 'line with a semicolon' => ["a; b = = c\nd\n", ['Expr'], [1]];
        yield 'many errors' => ["a b\nc\nd e\nf\ng h\n", ['Expr', 'Expr'], [1, 3, 5]];
        yield 'invalid f-string' => ["a = f'{b c}'\nd\n", ['Expr'], [1]];
        yield 'string without end' => ["def a(): pass\nb = 'c\ndef d(): pass\n", ['a'], [2]];
        yield 'string without end in a method' => [
            "class A:\n    def a(self): pass\n    def b(self):\n        c\n        d = '''e\n",
            ['A', 'A/a', 'A/b', 'A/b/Expr'],
            [5],
        ];
        yield 'bracket without end' => ["a\nb = (c,\ndef d(): pass\n", ['Expr'], [2]];
        yield 'invalid encoding' => ["a = '\xff'\n", [], [1]];
        yield 'empty' => ['', [], []];
    }

    public function testValidCodeHasTheSameTree(): void
    {
        foreach (ParserTest::statements() as [$code]) {
            $result = Parser::parseTolerant($code);

            self::assertSame([], $result->errors, $code);
            self::assertSame(NodeDumper::toArray(Parser::parse($code)), NodeDumper::toArray($result->module), $code);
        }
    }

    public function testInvalidCodeReportsAnErrorAndDoesNotThrow(): void
    {
        foreach (ParserTest::invalidStatements() as [$code]) {
            self::assertNotSame([], Parser::parseTolerant($code)->errors, $code);
        }
    }

    public function testAnAbandonedExpressionDoesNotCountAsNesting(): void
    {
        $code = str_repeat(str_repeat('-', 900) . "\n", 5) . 'a = ' . str_repeat('-', 900) . "1\n";
        $result = Parser::parseTolerant($code);

        self::assertCount(5, $result->errors);
        self::assertCount(1, $result->module->body);
    }

    /**
     * @param list<Stmt> $body
     * @return list<string> Names of the functions and classes, and kinds of the other statements.
     */
    private static function outline(array $body, string $parent = ''): array
    {
        $outline = [];
        foreach ($body as $statement) {
            $isNamed = $statement instanceof FunctionDef || $statement instanceof AsyncFunctionDef || $statement instanceof ClassDef;
            $path = $parent . ($isNamed ? $statement->name : $statement->kind());
            $outline[] = $path;
            if (($isNamed || $statement instanceof If_) && !self::isOnlyPass($statement->body)) {
                array_push($outline, ...self::outline($statement->body, $path . '/'));
            }
        }

        return $outline;
    }

    /** @param list<Stmt> $body */
    private static function isOnlyPass(array $body): bool
    {
        return count($body) === 1 && $body[0]->kind() === 'Pass';
    }
}
