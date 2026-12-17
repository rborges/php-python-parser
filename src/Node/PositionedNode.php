<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

/** Lines start at 1 and columns at 0, in UTF-8 bytes; the end is exclusive. */
abstract readonly class PositionedNode extends Node
{
    public function __construct(
        public int $lineno,
        public int $col_offset,
        public int $end_lineno,
        public int $end_col_offset,
    ) {
    }
}
