<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Tests\Unit;

use PHPUnit\Framework\TestCase;

/** A class is either in the public API of docs/specs/0001 or marked as internal. */
final class PublicApiTest extends TestCase
{
    private const array PUBLIC_API = ['Lexer.php', 'NodeDumper.php', 'NodeTraverser.php', 'NodeVisitor.php', 'ParseResult.php', 'Parser.php', 'SyntaxError.php', 'Token.php', 'TokenType.php'];

    public function testEveryOtherClassIsInternal(): void
    {
        $source = dirname(__DIR__, 2) . '/src';
        self::assertSame(self::PUBLIC_API, array_map(basename(...), glob($source . '/*.php') ?: []));

        $internal = glob($source . '/Internal/*.php') ?: [];
        self::assertNotEmpty($internal);
        foreach ($internal as $file) {
            self::assertStringContainsString('@internal', (string) file_get_contents($file), $file);
        }
    }
}
