<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

final readonly class Arg extends PositionedNode
{
    public function __construct(
        public string $arg,
        public ?Expr $annotation,
        public ?string $type_comment,
        int $lineno,
        int $col_offset,
        int $end_lineno,
        int $end_col_offset,
    ) {
        parent::__construct($lineno, $col_offset, $end_lineno, $end_col_offset);
    }

    public function kind(): string
    {
        return 'arg';
    }
}
