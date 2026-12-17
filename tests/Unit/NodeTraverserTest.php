<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RBorges\PythonParser\Node\FunctionDef;
use RBorges\PythonParser\Node\Node;
use RBorges\PythonParser\NodeTraverser;
use RBorges\PythonParser\NodeVisitor;
use RBorges\PythonParser\Parser;

final class NodeTraverserTest extends TestCase
{
    public function testEntersAndLeavesEveryNode(): void
    {
        self::assertSame(
            ['+Module', '+Assign', '+Name', '-Name', '+BinOp', '+Name', '-Name', '+Constant', '-Constant', '-BinOp', '-Assign', '-Module'],
            self::events("x = a + 1\n"),
        );
    }

    public function testSkipsTheChildrenAndStillLeavesTheNode(): void
    {
        self::assertSame(
            ['+Module', '+FunctionDef', '-FunctionDef', '+Pass', '-Pass', '-Module'],
            self::events("def f(a):\n    return a\npass\n", FunctionDef::class),
        );
    }

    public function testIgnoresEmptyPlacesInLists(): void
    {
        self::assertSame(
            ['+Module', '+Expr', '+Dict', '+Name', '-Name', '-Dict', '-Expr', '-Module'],
            self::events("{**a}\n"),
        );
    }

    /** The trees of the fixtures were written by Python and have every node type. */
    public function testSameNodesInTheSameOrderAsPython(): void
    {
        $fixtures = __DIR__ . '/../fixtures';
        $statements = file($fixtures . '/statements.jsonl', FILE_IGNORE_NEW_LINES) ?: [];
        $expressions = file($fixtures . '/expressions.jsonl', FILE_IGNORE_NEW_LINES) ?: [];
        $seen = [];
        foreach ([...$statements, ...$expressions] as $json) {
            /** @var array{code: string, tree: array<string, mixed>} $entry */
            $entry = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            $entered = array_values(array_filter(self::events($entry['code']), static fn (string $event): bool => $event[0] === '+'));

            $kinds = self::kinds($entry['tree']);
            if ($kinds[0] !== '+Module') {
                $kinds = ['+Module', '+Expr', ...$kinds];
            }
            self::assertSame($kinds, $entered, $entry['code']);
            $seen += array_flip($kinds);
        }
        self::assertCount(77, $seen);
    }

    /**
     * @param ?class-string<Node> $skip
     * @return list<string>
     */
    private static function events(string $code, ?string $skip = null): array
    {
        $visitor = new class ($skip) implements NodeVisitor {
            /** @var list<string> */
            public array $events = [];

            public function __construct(private readonly ?string $skip)
            {
            }

            public function enter(Node $node): bool
            {
                $this->events[] = '+' . $node->kind();

                return $this->skip === null || !$node instanceof $this->skip;
            }

            public function leave(Node $node): void
            {
                $this->events[] = '-' . $node->kind();
            }
        };
        NodeTraverser::traverse(Parser::parse($code), $visitor);

        return $visitor->events;
    }

    /**
     * @param array<mixed> $tree
     * @return list<string>
     */
    private static function kinds(array $tree): array
    {
        $kinds = isset($tree['_type']) && is_string($tree['_type']) ? ['+' . $tree['_type']] : [];
        foreach ($tree as $value) {
            if (is_array($value)) {
                array_push($kinds, ...self::kinds($value));
            }
        }

        return $kinds;
    }
}
