<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RBorges\PythonParser\Lexer;
use RBorges\PythonParser\Token;

/** Expected tokens come from tools/oracle_tokens.py, never written by hand. */
final class LexerFixturesTest extends TestCase
{
    private const string ROOT = __DIR__ . '/../..';

    /** @param list<list<string|int>> $expected */
    #[DataProvider('fixtures')]
    public function testTokensMatchPython(string $path, array $expected): void
    {
        $tokens = Lexer::tokenize((string) file_get_contents(self::ROOT . '/' . $path));

        self::assertSame($expected, array_map(
            static fn (Token $token): array => [$token->type->value, $token->text, $token->line, $token->column, $token->endLine, $token->endColumn],
            $tokens,
        ));
    }

    /** @return iterable<string, array{string, list<list<string|int>>}> */
    public static function fixtures(): iterable
    {
        foreach (file(self::ROOT . '/tests/fixtures/tokens.jsonl') ?: [] as $json) {
            /** @var array{path: string, valid: bool, tokens: list<list<string|int>>} $entry */
            $entry = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
            self::assertTrue($entry['valid'], $entry['path']);
            yield basename($entry['path']) => [$entry['path'], $entry['tokens']];
        }
    }

    public function testEveryFixtureHasExpectedTokens(): void
    {
        $files = array_map(basename(...), glob(self::ROOT . '/tests/fixtures/valid/*.py') ?: []);

        self::assertEqualsCanonicalizing($files, array_keys(iterator_to_array(self::fixtures())));
    }
}
