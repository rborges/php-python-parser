<?php

declare(strict_types=1);

namespace RBorges\PythonParser;

/** Lines start at 1 and columns at 0, in UTF-8 bytes; the end is exclusive. */
final readonly class Token
{
    public function __construct(
        public TokenType $type,
        public string $text,
        public int $line,
        public int $column,
        public int $endLine,
        public int $endColumn,
    ) {
    }
}
