<?php

declare(strict_types=1);

namespace RBorges\PythonParser;

use RBorges\PythonParser\Internal\StatementParser;
use RBorges\PythonParser\Internal\TokenStream;
use RBorges\PythonParser\Node\Module;

/** Reads Python source into the same tree as `ast.parse`, without running it. */
final class Parser
{
    /** @throws SyntaxError at the first error */
    public static function parse(string $code): Module
    {
        return (new StatementParser(new TokenStream(Lexer::tokenize($code), $code)))->module();
    }
}
