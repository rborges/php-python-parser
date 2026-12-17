<?php

declare(strict_types=1);

namespace RBorges\PythonParser;

use RBorges\PythonParser\Node\Module;

/** What `Parser::parseTolerant` could read. The body of a block is empty when all its statements have errors. */
final readonly class ParseResult
{
    /** @param list<SyntaxError> $errors In the order in which they were found; empty when the code is valid. */
    public function __construct(
        public Module $module,
        public array $errors,
    ) {
    }
}
