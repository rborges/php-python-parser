<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

final readonly class UnaryOp extends Expr
{
    public function __construct(
        public UnaryOperator $op,
        public Expr $operand,
        int $lineno,
        int $col_offset,
        int $end_lineno,
        int $end_col_offset,
    ) {
        parent::__construct($lineno, $col_offset, $end_lineno, $end_col_offset);
    }

    public function kind(): string
    {
        return 'UnaryOp';
    }
}
