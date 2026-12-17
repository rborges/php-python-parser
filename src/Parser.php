<?php

declare(strict_types=1);

namespace RBorges\PythonParser;

use RBorges\PythonParser\Internal\StatementParser;
use RBorges\PythonParser\Internal\TokenStream;
use RBorges\PythonParser\Node\Module;

/** Reads Python source into the same tree as `ast.parse`, without running it. */
final class Parser
{
    /** @throws SyntaxError At the first error. */
    public static function parse(string $code): Module
    {
        return (new StatementParser(new TokenStream(Lexer::tokenize($code), $code)))->module();
    }

    /**
     * Reads what it can of code with errors, without throwing. Valid code has the same tree as in `parse`.
     *
     * A statement with an error is left out, with its block when the error is in the header. An error that
     * prevents the reading of tokens, such as a string without its end, also leaves out everything after it.
     */
    public static function parseTolerant(string $code): ParseResult
    {
        [$tokens, $error] = Lexer::tokenizeTolerant($code);
        $parser = new StatementParser(new TokenStream($tokens, $code), isTolerant: true);
        $module = $parser->module();

        return new ParseResult($module, $error === null ? $parser->errors : [...$parser->errors, $error]);
    }
}
