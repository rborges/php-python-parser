<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

final readonly class Tuple extends Expr
{
    /**
     * @param list<Expr> $elts
     */
    public function __construct(
        public array $elts,
        public ExprContext $ctx,
        int $lineno,
        int $col_offset,
        int $end_lineno,
        int $end_col_offset,
    ) {
        parent::__construct($lineno, $col_offset, $end_lineno, $end_col_offset);
    }

    public function kind(): string
    {
        return 'Tuple';
    }
}
