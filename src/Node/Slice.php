<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

final readonly class Slice extends Expr
{
    public function __construct(
        public ?Expr $lower,
        public ?Expr $upper,
        public ?Expr $step,
        int $lineno,
        int $col_offset,
        int $end_lineno,
        int $end_col_offset,
    ) {
        parent::__construct($lineno, $col_offset, $end_lineno, $end_col_offset);
    }

    public function kind(): string
    {
        return 'Slice';
    }
}
