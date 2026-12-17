<?php

declare(strict_types=1);

namespace RBorges\PythonParser\Node;

final readonly class Compare extends Expr
{
    /**
     * @param list<ComparisonOperator> $ops
     * @param list<Expr> $comparators
     */
    public function __construct(
        public Expr $left,
        public array $ops,
        public array $comparators,
        int $lineno,
        int $col_offset,
        int $end_lineno,
        int $end_col_offset,
    ) {
        parent::__construct($lineno, $col_offset, $end_lineno, $end_col_offset);
    }

    public function kind(): string
    {
        return 'Compare';
    }
}
